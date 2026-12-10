<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
require __DIR__ . '/inc/escalate.php';
require __DIR__ . '/inc/duplicates.php';
header('X-Content-Type-Options: nosniff');

function fail(string $msg, int $code = 422): never { json_out(['ok' => false, 'error' => $msg], $code); }
function field(string $k, int $max = 0): string {
    $v = trim((string)($_POST[$k] ?? ''));
    return $max ? mb_substr($v, 0, $max) : $v;
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
// When an upload is bigger than the server limit, PHP silently drops the whole request body.
if ($isPost && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)
    fail('The files are larger than this server allows (' . ini_get('post_max_size') . ' in total). Attach smaller files.', 413);
if ($isPost) check_csrf();

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
match ($action) {
    'login'      => act_login(),
    'register'   => act_register(),
    'complaints' => act_complaints(),
    'create'     => act_create(),
    'assign'     => act_assign(),
    'status'     => act_status(),
    'reopen'     => act_reopen(),
    'feedback'   => act_feedback(),
    'heatmap'    => act_heatmap(),
    'duplicates' => act_duplicates(),
    'note'       => act_note(),
    'password'   => act_password(),
    'staff_add'  => act_staff_add(),
    'staff_toggle' => act_staff_toggle(),
    'staff_reset'  => act_staff_reset(),
    'dept_add'   => act_dept_add(),
    'dept_rename' => act_dept_rename(),
    'route_set'  => act_route_set(),
    default      => fail('Unknown request.', 404),
};

/* ---------------- Accounts ---------------- */
function start_session(array $u): void {
    session_regenerate_id(true);
    $_SESSION['u'] = $u;
}

function act_login(): never {
    $type = ($_POST['type'] ?? '') === 'staff' ? 'staff' : 'student';
    $ident = field('identifier', 120); $pw = (string)($_POST['password'] ?? '');
    if ($ident === '' || $pw === '') fail('Enter your ID and password.');
    if ($type === 'student') {
        $st = db()->prepare('SELECT * FROM student WHERE enrollment_no = ? OR email = ? LIMIT 1'); $st->execute([$ident, $ident]);
    } else {
        $st = db()->prepare('SELECT * FROM staff WHERE email = ? LIMIT 1'); $st->execute([$ident]);
    }
    $r = $st->fetch();
    if (!$r || !password_verify($pw, $r['password_hash'])) { usleep(400000); fail('Incorrect ID or password.', 401); }
    if (!$r['is_active']) fail('This account is inactive. Contact the college office.', 403);
    start_session($type === 'student'
        ? ['type' => 'student', 'id' => (int)$r['student_id'], 'name' => $r['name'], 'role' => 'Student', 'dept_id' => null, 'ref' => $r['enrollment_no']]
        : ['type' => 'staff', 'id' => (int)$r['staff_id'], 'name' => $r['name'], 'role' => $r['role'], 'dept_id' => (int)$r['dept_id'], 'ref' => $r['role']]);
    json_out(['ok' => true, 'redirect' => 'dashboard.php']);
}

function act_register(): never {
    $enr = strtoupper(field('enrollment_no', 20)); $name = field('name', 100); $email = strtolower(field('email', 120));
    $pw = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[A-Z0-9\-\/]{4,20}$/', $enr)) fail('Enrollment number must be 4-20 letters, digits, - or /.');
    if (mb_strlen($name) < 2) fail('Enter your full name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) fail('Password needs 8 or more characters with at least one letter and one digit.');
    if ($pw !== (string)($_POST['confirm'] ?? '')) fail('The two passwords do not match.');
    try {
        db()->prepare('INSERT INTO student (enrollment_no, name, email, password_hash) VALUES (?,?,?,?)')
            ->execute([$enr, $name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('That enrollment number or email is already registered.', 409);
        throw $e;
    }
    start_session(['type' => 'student', 'id' => (int)db()->lastInsertId(), 'name' => $name, 'role' => 'Student', 'dept_id' => null, 'ref' => $enr]);
    json_out(['ok' => true, 'redirect' => 'dashboard.php']);
}

/* ---------------- Complaint list + dashboard numbers ---------------- */
function act_complaints(): never {
    $u = require_login();
    $staff = $u['type'] === 'staff';
    if ($staff) { try { run_escalations(); } catch (Throwable $e) { error_log('[SCCMS] escalation: ' . $e->getMessage()); } }
    $sp = []; $scope = scope_where($u, $sp);
    $p = $sp; $where = [$scope];

    $status = (string)($_GET['status'] ?? '');
    if (in_array($status, ['Pending', 'Assigned', 'In Progress', 'Resolved', 'Reopened'], true)) { $where[] = 'c.status = :st'; $p[':st'] = $status; }
    if (($_GET['overdue'] ?? '') === '1') $where[] = "(c.status <> 'Resolved' AND c.due_date < CURDATE())";
    if ($cat = (int)($_GET['category'] ?? 0)) { $where[] = 'c.category_id = :cat'; $p[':cat'] = $cat; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') {
        $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
        $p[':q1'] = $p[':q2'] = $like;
        if ($staff) { $p[':q3'] = $like; $where[] = '(c.complaint_code LIKE :q1 OR (cat.is_confidential = 0 AND (c.subject LIKE :q2 OR s.name LIKE :q3)))'; }
        else $where[] = '(c.complaint_code LIKE :q1 OR c.subject LIKE :q2)';
    }
    $from = 'FROM complaint c JOIN category cat ON cat.category_id = c.category_id JOIN department d ON d.dept_id = cat.dept_id
             JOIN student s ON s.student_id = c.student_id LEFT JOIN staff a ON a.staff_id = c.assigned_to';
    $w = implode(' AND ', $where);

    $page = max(1, (int)($_GET['page'] ?? 1)); $per = 10; $off = ($page - 1) * $per;
    $cnt = db()->prepare("SELECT COUNT(*) $from WHERE $w"); $cnt->execute($p);
    $total = (int)$cnt->fetchColumn();

    $order = $staff ? "(c.status = 'Resolved'), c.due_date ASC, c.complaint_id DESC" : 'c.created_at DESC, c.complaint_id DESC';
    $st = db()->prepare("SELECT c.complaint_id, c.complaint_code, c.subject, c.status, c.due_date, c.created_at, cat.category_name, cat.is_confidential,
                                d.dept_name, s.name AS student_name, a.name AS assignee,
                                EXISTS(SELECT 1 FROM escalation e WHERE e.complaint_id = c.complaint_id) AS escalated,
                                IF(c.status <> 'Resolved' AND c.due_date < CURDATE(), DATEDIFF(CURDATE(), c.due_date), 0) AS days_overdue
                         $from WHERE $w ORDER BY $order LIMIT $per OFFSET $off");
    $st->execute($p);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $mask = $staff && $r['is_confidential'];
        $rows[] = ['id' => (int)$r['complaint_id'], 'code' => $r['complaint_code'],
            'subject' => $mask ? 'Confidential complaint (opening it is logged)' : $r['subject'],
            'status' => $r['status'], 'due' => $r['due_date'], 'created' => $r['created_at'], 'category' => $r['category_name'],
            'dept' => $r['dept_name'], 'confidential' => (bool)$r['is_confidential'], 'overdue' => (int)$r['days_overdue'],
            'student' => $staff ? $r['student_name'] : null, 'assignee' => $r['assignee'], 'escalated' => (bool)$r['escalated']];
    }

    // numbers for the status strip (scope only, not the current filters)
    $ss = db()->prepare("SELECT c.status, COUNT(*) n, SUM(c.due_date < CURDATE() AND c.status <> 'Resolved') od,
                                AVG(IF(c.status = 'Resolved', TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at), NULL)) / 24 avg_days
                         FROM complaint c JOIN category cat ON cat.category_id = c.category_id WHERE $scope GROUP BY c.status");
    $ss->execute($sp);
    $counts = ['Pending' => 0, 'Assigned' => 0, 'In Progress' => 0, 'Resolved' => 0, 'Reopened' => 0]; $over = 0; $days = null;
    foreach ($ss->fetchAll() as $r) { $counts[$r['status']] = (int)$r['n']; $over += (int)$r['od']; if ($r['avg_days'] !== null) $days = round((float)$r['avg_days'], 1); }
    $out = ['ok' => true, 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / $per),
            'counts' => $counts, 'all' => array_sum($counts), 'overdue' => $over, 'avg_days' => $staff ? $days : null];

    if ($staff && $u['role'] === 'Administrator') {
        $ds = db()->query("SELECT d.dept_name, COUNT(c.complaint_id) total, COALESCE(SUM(c.status = 'Resolved'), 0) resolved,
                                  ROUND(AVG(TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)) / 24, 1) avg_days
                           FROM department d JOIN category cat ON cat.dept_id = d.dept_id LEFT JOIN complaint c ON c.category_id = cat.category_id
                           GROUP BY d.dept_id, d.dept_name ORDER BY total DESC, d.dept_name");
        $out['depts'] = array_map(fn($r) => ['name' => $r['dept_name'], 'total' => (int)$r['total'], 'resolved' => (int)$r['resolved'], 'avg_days' => $r['avg_days']], $ds->fetchAll());
    }
    json_out($out);
}

/* ---------------- Register a complaint (student) ---------------- */
function incoming_files(): array {
    $f = $_FILES['files'] ?? null; if (!$f) return [];
    $allowed = ['image/jpeg' => ['jpg', 'image'], 'image/png' => ['png', 'image'], 'image/webp' => ['webp', 'image'],
                'video/mp4' => ['mp4', 'video'], 'video/webm' => ['webm', 'video']];
    $fi = new finfo(FILEINFO_MIME_TYPE); $out = [];
    foreach ((array)$f['name'] as $i => $name) {
        $err = (array)$f['error'];
        if ($err[$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($err[$i] !== UPLOAD_ERR_OK) fail('"' . $name . '" could not be uploaded' . ($err[$i] === UPLOAD_ERR_INI_SIZE || $err[$i] === UPLOAD_ERR_FORM_SIZE ? ': it is larger than the server limit (' . ini_get('upload_max_filesize') . ').' : '.'));
        $tmp = $f['tmp_name'][$i]; $mime = (string)$fi->file($tmp);
        if (!isset($allowed[$mime])) fail('"' . $name . '" is not allowed. Attach JPG, PNG, WebP, MP4 or WebM files.');
        [$ext, $kind] = $allowed[$mime]; $size = (int)$f['size'][$i];
        if ($size > ($kind === 'image' ? MAX_IMAGE_BYTES : MAX_VIDEO_BYTES))
            fail('"' . $name . '" is too large. Images can be up to ' . (MAX_IMAGE_BYTES >> 20) . ' MB and videos up to ' . (MAX_VIDEO_BYTES >> 20) . ' MB.');
        $out[] = ['tmp' => $tmp, 'ext' => $ext, 'kind' => $kind];
    }
    if (count($out) > MAX_FILES) fail('Attach at most ' . MAX_FILES . ' files.');
    return $out;
}

function act_create(): never {
    $u = require_login('student');
    $cat = (int)($_POST['category_id'] ?? 0); $subject = field('subject', 150); $desc = field('description', 2000);
    $c = db()->prepare('SELECT cat.category_name, cat.is_confidential, d.dept_name FROM category cat JOIN department d ON d.dept_id = cat.dept_id WHERE cat.category_id = ?');
    $c->execute([$cat]); $cr = $c->fetch();
    if (!$cr) fail('Choose a complaint category.');
    if (mb_strlen($subject) < 5) fail('Give the complaint a short subject (at least 5 characters).');
    if (mb_strlen($desc) < 20) fail('Describe the problem in at least 20 characters so the department can act on it.');
    $subjStaff = null; $issue = null;
    if ($cr['is_confidential']) {                       // Faculty-Related: say what it is about and who it is about
        $issue = field('faculty_issue', 20);
        if (!in_array($issue, ['Teaching', 'Misbehaviour'], true)) fail('Choose whether this is about teaching or about behaviour.');
        $subjStaff = (int)($_POST['subject_staff_id'] ?? 0);
        $f = db()->prepare("SELECT 1 FROM staff WHERE staff_id = ? AND role = 'Faculty' AND is_active = TRUE"); $f->execute([$subjStaff]);
        if (!$f->fetchColumn()) fail('Choose the faculty member this complaint is about.');
    }
    $files = incoming_files();

    $pdo = db(); $moved = [];
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('INSERT INTO complaint (complaint_code, student_id, category_id, subject, description, subject_staff_id, faculty_issue, due_date)
                              SELECT ?, ?, ?, ?, ?, ?, ?, CURDATE() + INTERVAL ' . (int)SLA_DAYS . ' DAY
                              FROM DUAL WHERE EXISTS (SELECT 1 FROM student WHERE student_id = ? AND is_active = TRUE)');
        $ins->execute(['TMP-' . bin2hex(random_bytes(6)), $u['id'], $cat, $subject, $desc, $subjStaff, $issue, $u['id']]);
        if ($ins->rowCount() !== 1) { $pdo->rollBack(); fail('Your account is inactive, so complaints cannot be registered.', 403); }
        $id = (int)$pdo->lastInsertId(); $code = complaint_code($id);
        $pdo->prepare('UPDATE complaint SET complaint_code = ? WHERE complaint_id = ?')->execute([$code, $id]);
        add_history($id, null, 'Pending', $u, 'Complaint registered');
        $mi = $pdo->prepare('INSERT INTO complaint_media (complaint_id, file_path, media_type) VALUES (?,?,?)');
        foreach ($files as $f) {
            $name = bin2hex(random_bytes(16)) . '.' . $f['ext'];
            if (!move_uploaded_file($f['tmp'], UPLOAD_DIR . $name)) throw new RuntimeException('Cannot save upload (is the uploads folder writable?)');
            $moved[] = UPLOAD_DIR . $name;
            $mi->execute([$id, $name, $f['kind']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($moved as $m) @unlink($m);
        throw $e;
    }
    $due = $pdo->prepare('SELECT due_date FROM complaint WHERE complaint_id = ?'); $due->execute([$id]);
    json_out(['ok' => true, 'id' => $id, 'code' => $code, 'category' => $cr['category_name'], 'dept' => $cr['dept_name'],
              'confidential' => (bool)$cr['is_confidential'], 'due' => $due->fetchColumn(), 'files' => count($files)]);
}

/* ---------------- Staff actions (each runs in a transaction with a row lock) ---------------- */
function lock_complaint(int $id): array {
    $st = db()->prepare('SELECT c.*, cat.is_confidential, cat.dept_id AS cat_dept_id FROM complaint c JOIN category cat ON cat.category_id = c.category_id
                         WHERE c.complaint_id = ? FOR UPDATE');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) { db()->rollBack(); fail('Complaint not found.', 404); }
    return $c;
}
function remark_text(string $base, string $extra): string { return mb_substr($extra === '' ? $base : $base . ': ' . $extra, 0, 255); }

function act_assign(): never {
    $u = require_login('staff'); $id = (int)($_POST['complaint_id'] ?? 0); $sid = (int)($_POST['staff_id'] ?? 0); $note = field('remarks', 150);
    db()->beginTransaction();
    $c = lock_complaint($id);
    if (!can_assign($c, $u)) { db()->rollBack(); fail('You are not allowed to assign this complaint.', 403); }
    if ($c['status'] === 'Resolved') { db()->rollBack(); fail('A resolved complaint cannot be reassigned. It must be reopened first.', 409); }
    $s = db()->prepare('SELECT staff_id, name FROM staff WHERE staff_id = ? AND is_active = TRUE AND dept_id = ?');
    $s->execute([$sid, $c['cat_dept_id']]);
    $to = $s->fetch();
    if (!$to) { db()->rollBack(); fail('Choose an active staff member from the responsible department.'); }
    if ((int)$c['subject_staff_id'] === $sid) { db()->rollBack(); fail('A complaint cannot be assigned to the staff member it is about.'); }
    $new = in_array($c['status'], ['Pending', 'Reopened'], true) ? 'Assigned' : $c['status'];
    db()->prepare('UPDATE complaint SET assigned_to = ?, status = ? WHERE complaint_id = ?')->execute([$sid, $new, $id]);
    add_history($id, $c['status'], $new, $u, remark_text(($c['assigned_to'] ? 'Reassigned to ' : 'Assigned to ') . $to['name'], $note));
    if ($c['is_confidential']) log_access($id, $u['id'], 'assign');
    db()->commit();
    json_out(['ok' => true, 'message' => 'Assigned to ' . $to['name'] . '.']);
}

function act_status(): never {
    $u = require_login('staff'); $id = (int)($_POST['complaint_id'] ?? 0); $new = field('new_status', 20); $note = field('remarks', 200);
    db()->beginTransaction();
    $c = lock_complaint($id);
    if (!can_update($c, $u)) { db()->rollBack(); fail('You are not allowed to update this complaint.', 403); }
    if (!in_array($new, next_statuses($c['status']), true)) { db()->rollBack(); fail('A complaint that is ' . $c['status'] . ' cannot be changed to ' . ($new ?: 'that status') . '.', 409); }
    if ($new === 'Resolved' && mb_strlen($note) < 5) { db()->rollBack(); fail('Describe what was done to resolve it (at least 5 characters).'); }
    $up = db()->prepare('UPDATE complaint SET status = ?, resolved_at = IF(? = \'Resolved\', NOW(), resolved_at) WHERE complaint_id = ? AND status = ?');
    $up->execute([$new, $new, $id, $c['status']]);
    if ($up->rowCount() !== 1) { db()->rollBack(); fail('The complaint was changed by someone else. Refresh and try again.', 409); }
    add_history($id, $c['status'], $new, $u, $note !== '' ? $note : 'Status updated');
    if ($c['is_confidential']) log_access($id, $u['id'], 'status:' . $new);
    db()->commit();
    json_out(['ok' => true, 'message' => 'Status changed to ' . $new . '.']);
}

/* ---------------- Student actions ---------------- */
function own_complaint(array $u): array {
    $id = (int)($_POST['complaint_id'] ?? 0);
    db()->beginTransaction();
    $c = lock_complaint($id);
    if ((int)$c['student_id'] !== (int)$u['id']) { db()->rollBack(); fail('Complaint not found.', 404); }
    return $c;
}

function act_reopen(): never {
    $u = require_login('student'); $note = field('remarks', 200);
    $c = own_complaint($u);
    if ($c['status'] !== 'Resolved') { db()->rollBack(); fail('Only a resolved complaint can be reopened.', 409); }
    if (mb_strlen($note) < 5) { db()->rollBack(); fail('Tell the department what is still wrong (at least 5 characters).'); }
    db()->prepare("UPDATE complaint SET status = 'Reopened', resolved_at = NULL, due_date = CURDATE() + INTERVAL 3 DAY WHERE complaint_id = ?")->execute([$c['complaint_id']]);
    add_history((int)$c['complaint_id'], 'Resolved', 'Reopened', $u, $note);
    db()->commit();
    json_out(['ok' => true, 'message' => 'Complaint reopened. The department has 3 days to respond.']);
}

function act_feedback(): never {
    $u = require_login('student'); $rating = (int)($_POST['rating'] ?? 0); $note = field('comments', 300);
    $c = own_complaint($u);
    if ($c['status'] !== 'Resolved') { db()->rollBack(); fail('You can rate a complaint after it is resolved.', 409); }
    if ($rating < 1 || $rating > 5) { db()->rollBack(); fail('Choose a rating from 1 to 5 stars.'); }
    try {
        db()->prepare('INSERT INTO feedback (complaint_id, rating, comments) VALUES (?,?,?)')->execute([$c['complaint_id'], $rating, $note ?: null]);
    } catch (PDOException $e) {
        db()->rollBack();
        if ($e->getCode() === '23000') fail('You have already sent feedback for this complaint.', 409);
        throw $e;
    }
    db()->commit();
    json_out(['ok' => true, 'message' => 'Thanks for your feedback.']);
}


/* ================= Round 2 ================= */

/* ---------------- Complaint Category Heatmap ---------------- */
function act_heatmap(): never {
    $u = require_login('staff');
    if (!in_array($u['role'], ['Administrator', 'HOD'], true)) fail('The heatmap is available to the administrator and HODs.', 403);
    $p = [':me' => $u['id']]; $on = ['c.category_id = cat.category_id', '(c.subject_staff_id IS NULL OR c.subject_staff_id <> :me)'];
    $catWhere = '1=1';
    if ($u['role'] === 'HOD') { $catWhere = 'cat.dept_id = :hd'; $p[':hd'] = $u['dept_id']; }
    elseif ($dept = (int)($_GET['dept'] ?? 0)) { $catWhere = 'cat.dept_id = :hd'; $p[':hd'] = $dept; }
    $from = (string)($_GET['from'] ?? ''); $to = (string)($_GET['to'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $on[] = 'c.created_at >= :from'; $p[':from'] = $from; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $on[] = 'c.created_at < :to + INTERVAL 1 DAY'; $p[':to'] = $to; }
    $status = (string)($_GET['status'] ?? '');
    if (in_array($status, ['Pending', 'Assigned', 'In Progress', 'Resolved', 'Reopened'], true)) { $on[] = 'c.status = :st'; $p[':st'] = $status; }
    $st = db()->prepare("SELECT cat.category_id, cat.category_name, cat.is_confidential, d.dept_name, COUNT(c.complaint_id) n,
                                COALESCE(SUM(c.status <> 'Resolved' AND c.due_date < CURDATE()), 0) od,
                                ROUND(AVG(TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)) / 24, 1) avg_days
                         FROM category cat JOIN department d ON d.dept_id = cat.dept_id
                         LEFT JOIN complaint c ON " . implode(' AND ', $on) . "
                         WHERE $catWhere GROUP BY cat.category_id, cat.category_name, cat.is_confidential, d.dept_name ORDER BY n DESC, cat.category_id");
    $st->execute($p);
    $rows = $st->fetchAll(); $max = max(array_map(fn($r) => (int)$r['n'], $rows) ?: [0]); $total = 0; $tiles = [];
    $labels = [0 => 'None', 1 => 'Very low', 2 => 'Low', 3 => 'Medium', 4 => 'High', 5 => 'Very high'];
    foreach ($rows as $r) {
        $n = (int)$r['n']; $total += $n; $ratio = $max ? $n / $max : 0;
        $lv = $n === 0 ? 0 : ($ratio >= .75 ? 5 : ($ratio >= .5 ? 4 : ($ratio >= .25 ? 3 : ($ratio >= .1 ? 2 : 1))));
        $tiles[] = ['id' => (int)$r['category_id'], 'category' => $r['category_name'], 'dept' => $r['dept_name'], 'count' => $n, 'level' => $lv, 'label' => $labels[$lv],
                    'overdue' => (int)$r['od'], 'avg_days' => $r['avg_days'], 'confidential' => (bool)$r['is_confidential']];
    }
    json_out(['ok' => true, 'tiles' => $tiles, 'total' => $total, 'max' => $max]);
}

/* ---------------- Duplicate suggestions (Python) ---------------- */
function act_duplicates(): never {
    $u = require_login('staff');
    $c = load_complaint((int)($_GET['complaint_id'] ?? 0));
    if (!$c || !can_assign($c, $u) || $c['is_confidential']) fail('Not available.', 403);
    $m = find_duplicates($c);
    json_out(['ok' => true, 'available' => $m !== null, 'matches' => $m ?? []]);
}

/* A staff note on the history (used for "reviewed as duplicate" and "referred to the institutional process"). */
function act_note(): never {
    $u = require_login('staff'); $id = (int)($_POST['complaint_id'] ?? 0); $text = field('text', 200);
    db()->beginTransaction();
    $c = lock_complaint($id);
    if (!can_update($c, $u)) { db()->rollBack(); fail('You are not allowed to add a note to this complaint.', 403); }
    if (mb_strlen($text) < 5) { db()->rollBack(); fail('Write a note of at least 5 characters.'); }
    add_history($id, $c['status'], $c['status'], $u, mb_substr('Note: ' . $text, 0, 255));
    if ($c['is_confidential']) log_access($id, $u['id'], 'note');
    db()->commit();
    json_out(['ok' => true, 'message' => 'Note added to the history.']);
}

/* ---------------- Account ---------------- */
function valid_password(string $pw): bool { return strlen($pw) >= 8 && preg_match('/[A-Za-z]/', $pw) && preg_match('/\d/', $pw); }
function temp_password(): string {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; $s = '';
    for ($i = 0; $i < 9; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s . random_int(2, 9);
}
function act_password(): never {
    $u = require_login(); $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? '');
    $tbl = $u['type'] === 'student' ? ['student', 'student_id'] : ['staff', 'staff_id'];
    $st = db()->prepare("SELECT password_hash FROM {$tbl[0]} WHERE {$tbl[1]} = ?"); $st->execute([$u['id']]);
    if (!password_verify($cur, (string)$st->fetchColumn())) { usleep(400000); fail('Your current password is not correct.', 403); }
    if (!valid_password($new)) fail('The new password needs 8 or more characters with at least one letter and one digit.');
    if ($new !== (string)($_POST['confirm'] ?? '')) fail('The two new passwords do not match.');
    db()->prepare("UPDATE {$tbl[0]} SET password_hash = ? WHERE {$tbl[1]} = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    json_out(['ok' => true, 'message' => 'Password changed.']);
}

/* ---------------- Administration (Administrator only) ---------------- */
function require_admin(): array {
    $u = require_login('staff');
    if ($u['role'] !== 'Administrator') fail('Only the administrator can do this.', 403);
    return $u;
}
function act_staff_add(): never {
    require_admin();
    $name = field('name', 100); $email = strtolower(field('email', 120)); $role = field('role', 30); $dept = (int)($_POST['dept_id'] ?? 0);
    if (mb_strlen($name) < 2) fail('Enter the staff member\'s name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    if (!in_array($role, ['Faculty', 'Department Staff', 'HOD', 'Administrator', 'Grievance Committee'], true)) fail('Choose a role.');
    $d = db()->prepare('SELECT 1 FROM department WHERE dept_id = ?'); $d->execute([$dept]);
    if (!$d->fetchColumn()) fail('Choose a department.');
    $pw = temp_password();
    try {
        db()->prepare('INSERT INTO staff (name, email, password_hash, role, dept_id) VALUES (?,?,?,?,?)')->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $dept]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('A staff account with that email already exists.', 409);
        throw $e;
    }
    json_out(['ok' => true, 'message' => 'Account created for ' . $name . '.', 'name' => $name, 'password' => $pw]);
}
function act_staff_toggle(): never {
    $u = require_admin(); $id = (int)($_POST['staff_id'] ?? 0);
    db()->beginTransaction();
    $s = db()->prepare('SELECT * FROM staff WHERE staff_id = ? FOR UPDATE'); $s->execute([$id]); $s = $s->fetch();
    if (!$s) { db()->rollBack(); fail('Staff member not found.', 404); }
    if ($id === (int)$u['id']) { db()->rollBack(); fail('You cannot deactivate your own account.', 409); }
    if ($s['is_active'] && $s['role'] === 'Administrator') {
        $n = (int)db()->query("SELECT COUNT(*) FROM staff WHERE role = 'Administrator' AND is_active = TRUE")->fetchColumn();
        if ($n <= 1) { db()->rollBack(); fail('At least one active administrator must remain.', 409); }
    }
    db()->prepare('UPDATE staff SET is_active = NOT is_active WHERE staff_id = ?')->execute([$id]);
    db()->commit();
    json_out(['ok' => true, 'message' => $s['name'] . ($s['is_active'] ? ' deactivated.' : ' reactivated.')]);
}
function act_staff_reset(): never {
    require_admin(); $id = (int)($_POST['staff_id'] ?? 0); $pw = temp_password();
    $st = db()->prepare('UPDATE staff SET password_hash = ? WHERE staff_id = ?'); $st->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
    $n = db()->prepare('SELECT name FROM staff WHERE staff_id = ?'); $n->execute([$id]); $name = $n->fetchColumn();
    if ($name === false) fail('Staff member not found.', 404);
    json_out(['ok' => true, 'message' => 'Password reset for ' . $name . '.', 'name' => $name, 'password' => $pw]);
}
function act_dept_add(): never {
    require_admin(); $name = field('name', 80);
    if (mb_strlen($name) < 2) fail('Enter a department name.');
    try {
        db()->prepare('INSERT INTO department (dept_id, dept_name) SELECT COALESCE(MAX(dept_id), 0) + 1, ? FROM department')->execute([$name]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('A department with that name already exists.', 409);
        throw $e;
    }
    json_out(['ok' => true, 'message' => 'Department added.']);
}
function act_dept_rename(): never {
    require_admin(); $id = (int)($_POST['dept_id'] ?? 0); $name = field('name', 80);
    if (mb_strlen($name) < 2) fail('Enter a department name.');
    try {
        $st = db()->prepare('UPDATE department SET dept_name = ? WHERE dept_id = ?'); $st->execute([$name, $id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('A department with that name already exists.', 409);
        throw $e;
    }
    json_out(['ok' => true, 'message' => 'Department renamed.']);
}
function act_route_set(): never {
    require_admin(); $cat = (int)($_POST['category_id'] ?? 0); $dept = (int)($_POST['dept_id'] ?? 0);
    $d = db()->prepare('SELECT 1 FROM department WHERE dept_id = ?'); $d->execute([$dept]);
    if (!$d->fetchColumn()) fail('Choose a department.');
    $st = db()->prepare('UPDATE category SET dept_id = ? WHERE category_id = ?'); $st->execute([$dept, $cat]);
    json_out(['ok' => true, 'message' => 'Routing updated. New and existing complaints of this category now go to that department.']);
}
