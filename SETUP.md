# SCCMS - Smart College Complaint Management System (Rounds 1 and 2)

PHP + MySQL backend, HTML5/CSS3 + JavaScript/jQuery front end, Python for duplicate detection. No frameworks, no build step.

## Run it on your computer (XAMPP, about 5 minutes)

1. Install **XAMPP** (PHP 8.1 or newer) and **Python 3** (python.org; tick "Add Python to PATH"). Start **Apache** and **MySQL** in the XAMPP control panel.
   Python is only used for the duplicate suggestions. Everything else works without it. If Python is installed but not found, put its full path in `PYTHON_BIN` in `config.php`.
2. Copy this whole `sccms` folder into `C:\xampp\htdocs\` (Mac/Linux: the `htdocs` folder of your install).
3. Open **http://localhost/phpmyadmin**, click **Import**, choose `database.sql`, click **Import**.
   This creates the `sccms` database, all tables and demo data. (Importing again resets the demo data.)
   Already imported the Round 1 file? Either import this new `database.sql` (clean start, recommended), or import `upgrade_round2.sql` to keep your data.
4. Open **http://localhost/sccms/** and sign in with a demo account.

If MySQL has a root password, or you use another port, change the settings at the top of `config.php`.

No XAMPP? With PHP installed, run `php -S localhost:8000` inside the `sccms` folder and open http://localhost:8000 (MySQL still required).

## Demo accounts (password for all: `Sccms@123`)

| Role | Sign-in | What to try |
|---|---|---|
| Student | `DEMO-0001` (Student tab) | Register a complaint with photos, track it, reopen, rate |
| Administrator | `admin@example.edu` (Staff tab) | Sees everything, assigns any complaint, department statistics |
| HOD, Maintenance | `anil@example.edu` | Assigns complaints of own department |
| Staff, Maintenance | `sunita@example.edu` | Updates progress of assigned complaints |
| Grievance Committee | `meera@example.edu` | The only role (with Administrator and the department HOD) that can open confidential complaints |

Other accounts, all `@example.edu`: `neha@` (HOD, IT), `vikram@` (staff, IT), `ramesh@` (Hostel), `kavita@` (Housekeeping), `suresh@` (Library), faculty `alok@`, `pooja@`, `khan@`, students `priya@` and `aman@`.

## What is in Round 1

- Student registration and login, role-based staff login (5 roles), hashed passwords, CSRF protection, prepared statements everywhere.
- Complaint registration: 10 categories routed to their department, unique code like `SCCMS-2026-00001`, photo/video evidence (type checked by file content, size limited, stored outside public access and served only to people allowed to see the complaint).
- Student dashboard with live status filters and search; complaint page with journey tracker and full status history.
- Staff dashboard scoped by role, overdue highlighting, average resolution time, department statistics (Administrator).
- Assignment and reassignment (same department only, never to the staff member a complaint is about), status flow Assigned > In Progress > Resolved with required remarks, student reopening, one feedback rating per complaint.
- Confidential Faculty-Related complaints: hidden from general lists, subject masked, every open/assign/update/evidence view written to `access_log`.
- Every status change and the status itself are written in one transaction with a row lock, as in the DBMS report.

## What is in Round 2

- **Duplicate suggestions (Python).** On a complaint page, the administrator or HOD sees similar complaints from the same category in the last 90 days, with a similarity percentage (TF-IDF + cosine similarity in `python/duplicate_check.py`, standard library only). Nothing is merged; "Note as duplicate" just records a note in the history. Not run for confidential complaints.
- **Complaint Category Heatmap** (Administrator and HOD, menu: Heatmap). Colour intensity by number of complaints, filters for date range, department and status, click a tile for details and a link to those complaints. Faculty-related shows counts only.
- **Automatic escalation of overdue complaints.** First overdue: to the department HOD (to the Administrator if the department has no HOD). Still unresolved 3 days later: to the Administrator. Recorded in `escalation` and in the history, shown as an "Escalated" tag. It runs whenever staff open the dashboard. Optional: schedule `php cron_escalate.php` hourly (Windows Task Scheduler or cron).
- **Faculty-related complaints.** The student names the faculty member and chooses Teaching or Behaviour. Nobody can open, be assigned or handle a complaint about themselves. Behaviour complaints show a "serious allegation" notice and a "Record referral" button for the institutional process.
- **Confidential workspace** (Grievance Committee and Administrator, menu: Confidential). Counts by status and type, plus the access log of everyone who opened, assigned or changed a confidential complaint.
- **Manage** (Administrator). Add, deactivate and reactivate staff accounts, reset passwords (a temporary password is shown once), add and rename departments, and change which department each category is routed to.
- **Account** (everyone). Change your own password.

## Notes for your DBMS report

The schema follows your technical report. Three additions were needed for a working app: `staff.password_hash` (staff must log in), `AUTO_INCREMENT` on `student_id` and `staff_id` (new registrations), and `complaint.faculty_issue` (Teaching or Misbehaviour). Two academic departments and three faculty accounts were added as demo data. Mention these as implementation changes.

## Before real use

- Remove the **Demo logins** block in `index.php` and the demo accounts/complaints in `database.sql`.
- Large uploads: in `php.ini` set `upload_max_filesize = 30M` and `post_max_size = 40M`, then restart Apache.
- `uploads/.htaccess` blocks direct access on Apache. On other servers, block direct access to the `uploads` folder yourself.
- On Linux/Mac make `uploads/` writable by the web server user.
- Use HTTPS in production.
