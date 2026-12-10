-- ============================================================
--  SCCMS - Smart College Complaint Management System
--  MySQL 8.0 / MariaDB 10.5+   |   Import this file once (phpMyAdmin > Import)
--  WARNING: re-importing drops and recreates all SCCMS tables (resets demo data).
--  Schema follows the DBMS technical report, with these additions needed by the app:
--    1) staff.password_hash   (staff must be able to log in)
--    2) AUTO_INCREMENT on student_id and staff_id (new student registration)
--    3) complaint.faculty_issue (Teaching / Misbehaviour) for Faculty-Related complaints (Round 2)
-- ============================================================
CREATE DATABASE IF NOT EXISTS sccms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sccms;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS access_log, feedback, escalation, status_history, complaint_media, complaint, staff, student, category, department;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE department (
  dept_id   INT PRIMARY KEY,
  dept_name VARCHAR(80) NOT NULL UNIQUE
);

CREATE TABLE category (
  category_id     INT PRIMARY KEY,
  category_name   VARCHAR(60) NOT NULL UNIQUE,
  dept_id         INT NOT NULL,
  is_confidential BOOLEAN NOT NULL DEFAULT FALSE,
  FOREIGN KEY (dept_id) REFERENCES department(dept_id)
);

CREATE TABLE student (
  student_id    INT PRIMARY KEY AUTO_INCREMENT,
  enrollment_no VARCHAR(20)  NOT NULL UNIQUE,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active     BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE staff (
  staff_id      INT PRIMARY KEY AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Faculty','Department Staff','HOD','Administrator','Grievance Committee') NOT NULL,
  dept_id       INT NOT NULL,
  is_active     BOOLEAN NOT NULL DEFAULT TRUE,
  FOREIGN KEY (dept_id) REFERENCES department(dept_id)
);

CREATE TABLE complaint (
  complaint_id     INT PRIMARY KEY AUTO_INCREMENT,
  complaint_code   VARCHAR(20) NOT NULL UNIQUE,
  student_id       INT NOT NULL,
  category_id      INT NOT NULL,
  subject          VARCHAR(150) NOT NULL,
  description      TEXT NOT NULL,
  status ENUM('Pending','Assigned','In Progress','Resolved','Reopened') NOT NULL DEFAULT 'Pending',
  assigned_to      INT NULL,
  subject_staff_id INT NULL,
  faculty_issue    ENUM('Teaching','Misbehaviour') NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  due_date         DATE NOT NULL,
  resolved_at      DATETIME NULL,
  FOREIGN KEY (student_id)       REFERENCES student(student_id),
  FOREIGN KEY (category_id)      REFERENCES category(category_id),
  FOREIGN KEY (assigned_to)      REFERENCES staff(staff_id),
  FOREIGN KEY (subject_staff_id) REFERENCES staff(staff_id),
  CHECK (due_date >= DATE(created_at)),
  CHECK (resolved_at IS NULL OR resolved_at >= created_at),
  CHECK (assigned_to IS NULL OR subject_staff_id IS NULL OR assigned_to <> subject_staff_id)
);

CREATE TABLE complaint_media (
  media_id     INT PRIMARY KEY AUTO_INCREMENT,
  complaint_id INT NOT NULL,
  file_path    VARCHAR(255) NOT NULL,
  media_type   ENUM('image','video') NOT NULL,
  uploaded_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaint(complaint_id)
);

CREATE TABLE status_history (
  history_id         INT PRIMARY KEY AUTO_INCREMENT,
  complaint_id       INT NOT NULL,
  old_status ENUM('Pending','Assigned','In Progress','Resolved','Reopened') NULL,
  new_status ENUM('Pending','Assigned','In Progress','Resolved','Reopened') NOT NULL,
  changed_by_staff   INT NULL,
  changed_by_student INT NULL,
  remarks            VARCHAR(255),
  changed_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id)       REFERENCES complaint(complaint_id),
  FOREIGN KEY (changed_by_staff)   REFERENCES staff(staff_id),
  FOREIGN KEY (changed_by_student) REFERENCES student(student_id),
  CHECK (changed_by_staff IS NULL OR changed_by_student IS NULL)
);

CREATE TABLE escalation (
  escalation_id INT PRIMARY KEY AUTO_INCREMENT,
  complaint_id  INT NOT NULL,
  escalated_to  INT NOT NULL,
  reason        VARCHAR(200) NOT NULL,
  escalated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaint(complaint_id),
  FOREIGN KEY (escalated_to) REFERENCES staff(staff_id)
);

CREATE TABLE feedback (
  feedback_id  INT PRIMARY KEY AUTO_INCREMENT,
  complaint_id INT NOT NULL UNIQUE,
  rating       TINYINT NOT NULL,
  comments     VARCHAR(300),
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaint(complaint_id),
  CHECK (rating BETWEEN 1 AND 5)
);

CREATE TABLE access_log (
  log_id       INT PRIMARY KEY AUTO_INCREMENT,
  complaint_id INT NOT NULL,
  staff_id     INT NOT NULL,
  action       VARCHAR(40) NOT NULL,
  accessed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaint(complaint_id),
  FOREIGN KEY (staff_id)     REFERENCES staff(staff_id)
);

CREATE INDEX idx_complaint_status_due ON complaint(status, due_date);
CREATE INDEX idx_complaint_student    ON complaint(student_id);
CREATE INDEX idx_history_complaint    ON status_history(complaint_id);

-- ------------------------------------------------------------
--  Master data
-- ------------------------------------------------------------
INSERT INTO department VALUES
 (1,'Maintenance / Electrical'),(2,'IT / Lab In-charge'),(3,'Library'),(4,'Hostel Warden'),
 (5,'Housekeeping'),(6,'Admin Office'),(7,'Transport In-charge'),(8,'Canteen Management'),
 (9,'Physical Education'),(10,'Grievance Committee'),
 (11,'Computer Science (Academic)'),(12,'Electronics (Academic)');

INSERT INTO category VALUES
 (1,'Classroom',1,FALSE),(2,'Laboratory',2,FALSE),(3,'Library',3,FALSE),(4,'Hostel',4,FALSE),
 (5,'Sanitation',5,FALSE),(6,'Administration',6,FALSE),(7,'Transportation',7,FALSE),
 (8,'Canteen',8,FALSE),(9,'Sports',9,FALSE),(10,'Faculty-Related',10,TRUE);

-- ------------------------------------------------------------
--  Demo accounts  (every demo password is:  Sccms@123  )
--  Delete this block before using the system for real.
-- ------------------------------------------------------------
INSERT INTO student (student_id, enrollment_no, name, email, password_hash) VALUES
 (1,'DEMO-0001','Rahul Verma','rahul@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC'),
 (2,'DEMO-0002','Priya Sharma','priya@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC'),
 (3,'DEMO-0003','Aman Gupta','aman@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC');

INSERT INTO staff (staff_id, name, email, password_hash, role, dept_id) VALUES
 (1,'Anil Kumar','anil@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','HOD',1),
 (2,'Sunita Rao','sunita@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Department Staff',1),
 (3,'Meera Joshi','meera@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Grievance Committee',10),
 (4,'Neha Sharma','neha@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','HOD',2),
 (5,'Vikram Singh','vikram@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Department Staff',2),
 (6,'Dr. R. K. Mishra','admin@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Administrator',6),
 (7,'Ramesh Patel','ramesh@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Department Staff',4),
 (8,'Kavita Yadav','kavita@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Department Staff',5),
 (9,'Suresh Nair','suresh@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Department Staff',3),
 (10,'Prof. Alok Tiwari','alok@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',11),
 (11,'Dr. Pooja Menon','pooja@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',11),
 (12,'Prof. S. Khan','khan@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',12);

-- ------------------------------------------------------------
--  Demo complaints covering every status (dates are relative to import day)
-- ------------------------------------------------------------
INSERT INTO complaint (complaint_id, complaint_code, student_id, category_id, subject, description, status, assigned_to, created_at, due_date, resolved_at) VALUES
 (1,'SCCMS-2026-00001',1,1,'Ceiling fan not working in Room 101','The ceiling fan in Room 101 has stopped working and the room gets very hot in the afternoon.','Pending',NULL,
    NOW() - INTERVAL 1 DAY, CURDATE() + INTERVAL 6 DAY, NULL),
 (2,'SCCMS-2026-00002',1,2,'Lab computer not booting','Computer 5 in Lab 2 does not start. The screen stays black after pressing the power button.','Assigned',5,
    NOW() - INTERVAL 3 DAY, CURDATE() + INTERVAL 4 DAY, NULL),
 (3,'SCCMS-2026-00003',2,4,'No hot water in hostel block B','There has been no hot water in block B washrooms for three mornings.','In Progress',7,
    NOW() - INTERVAL 5 DAY, CURDATE() + INTERVAL 2 DAY, NULL),
 (4,'SCCMS-2026-00004',2,5,'Washroom near library not cleaned','The ground floor washroom near the library has not been cleaned since Monday.','Resolved',8,
    NOW() - INTERVAL 6 DAY, CURDATE() + INTERVAL 1 DAY, NOW() - INTERVAL 4 DAY),
 (5,'SCCMS-2026-00005',3,3,'Reference books missing from CS shelf','Several reference books listed in the catalogue are not on the Computer Science shelf.','Assigned',9,
    NOW() - INTERVAL 12 DAY, CURDATE() - INTERVAL 5 DAY, NULL),
 (6,'SCCMS-2026-00006',1,1,'Projector flickers in Room 204','The projector flickers every few minutes and makes slides hard to read.','Reopened',2,
    NOW() - INTERVAL 9 DAY, CURDATE() + INTERVAL 3 DAY, NULL),
 (7,'SCCMS-2026-00007',3,5,'Garbage not collected near sports ground','Garbage bins near the sports ground were overflowing for two days.','Resolved',8,
    NOW() - INTERVAL 8 DAY, CURDATE() - INTERVAL 1 DAY, NOW() - INTERVAL 6 DAY),
 (8,'SCCMS-2026-00008',3,10,'Classes frequently cancelled without notice','Several scheduled lectures in this subject were cancelled at the last minute and the syllabus is behind.','Pending',NULL,
    NOW() - INTERVAL 2 DAY, CURDATE() + INTERVAL 5 DAY, NULL);

UPDATE complaint SET subject_staff_id = 10, faculty_issue = 'Teaching' WHERE complaint_id = 8;

INSERT INTO status_history (complaint_id, old_status, new_status, changed_by_staff, changed_by_student, remarks, changed_at) VALUES
 (1,NULL,'Pending',NULL,1,'Complaint registered', NOW() - INTERVAL 1 DAY),
 (2,NULL,'Pending',NULL,1,'Complaint registered', NOW() - INTERVAL 3 DAY),
 (2,'Pending','Assigned',4,NULL,'Assigned to Vikram Singh', NOW() - INTERVAL 3 DAY + INTERVAL 2 HOUR),
 (3,NULL,'Pending',NULL,2,'Complaint registered', NOW() - INTERVAL 5 DAY),
 (3,'Pending','Assigned',6,NULL,'Assigned to Ramesh Patel', NOW() - INTERVAL 5 DAY + INTERVAL 1 HOUR),
 (3,'Assigned','In Progress',7,NULL,'Plumber called, geyser needs a new heating element', NOW() - INTERVAL 4 DAY),
 (4,NULL,'Pending',NULL,2,'Complaint registered', NOW() - INTERVAL 6 DAY),
 (4,'Pending','Assigned',6,NULL,'Assigned to Kavita Yadav', NOW() - INTERVAL 6 DAY + INTERVAL 1 HOUR),
 (4,'Assigned','In Progress',8,NULL,'Cleaning in progress', NOW() - INTERVAL 5 DAY),
 (4,'In Progress','Resolved',8,NULL,'Washroom cleaned and restocked', NOW() - INTERVAL 4 DAY),
 (5,NULL,'Pending',NULL,3,'Complaint registered', NOW() - INTERVAL 12 DAY),
 (5,'Pending','Assigned',6,NULL,'Assigned to Suresh Nair', NOW() - INTERVAL 11 DAY),
 (6,NULL,'Pending',NULL,1,'Complaint registered', NOW() - INTERVAL 9 DAY),
 (6,'Pending','Assigned',1,NULL,'Assigned to Sunita Rao', NOW() - INTERVAL 9 DAY + INTERVAL 1 HOUR),
 (6,'Assigned','In Progress',2,NULL,'Checking the lamp and cable', NOW() - INTERVAL 8 DAY),
 (6,'In Progress','Resolved',2,NULL,'Cable replaced', NOW() - INTERVAL 6 DAY),
 (6,'Resolved','Reopened',NULL,1,'Still flickering after the repair', NOW() - INTERVAL 1 DAY),
 (7,NULL,'Pending',NULL,3,'Complaint registered', NOW() - INTERVAL 8 DAY),
 (7,'Pending','Assigned',6,NULL,'Assigned to Kavita Yadav', NOW() - INTERVAL 8 DAY + INTERVAL 1 HOUR),
 (7,'Assigned','In Progress',8,NULL,'Collection scheduled', NOW() - INTERVAL 7 DAY),
 (7,'In Progress','Resolved',8,NULL,'Bins emptied, daily pickup added', NOW() - INTERVAL 6 DAY),
 (8,NULL,'Pending',NULL,3,'Complaint registered', NOW() - INTERVAL 2 DAY);

INSERT INTO feedback (complaint_id, rating, comments) VALUES
 (7, 4, 'Fixed quickly. Daily pickup is a good change.');
