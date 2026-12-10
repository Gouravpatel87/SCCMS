<?php
declare(strict_types=1);
/* SCCMS core: settings, database, session, security helpers and role permissions.
   Requires PHP 8.1+ (XAMPP 8.1 or newer). */

/* ===== Settings: change these if your MySQL setup is different ===== */
define('DB_HOST', getenv('SCCMS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('SCCMS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('SCCMS_DB_NAME') ?: 'sccms');
define('DB_USER', getenv('SCCMS_DB_USER') ?: 'root');
define('DB_PASS', getenv('SCCMS_DB_PASS') ?: '');      // XAMPP default password is empty
define('PYTHON_BIN', '');                               // optional: full path to python, e.g. 'C:/Python312/python.exe' (auto-detected if empty)
define('SLA_DAYS', 7);                                  // days allowed to resolve a complaint
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_FILES', 5);
define('MAX_IMAGE_BYTES', 5 * 1024 * 1024);
define('MAX_VIDEO_BYTES', 25 * 1024 * 1024);

date_default_timezone_set('Asia/Kolkata');

set_exception_handler(function (Throwable $e) {
    error_log('[SCCMS] ' . $e->getMessage());
    $isApi = str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', 'api.php');
    $dbDown = $e instanceof PDOException && in_array((int)$e->getCode(), [1044, 1045, 1049, 2002], true);
    $msg = $dbDown ? 'Cannot connect to the database. Start MySQL in XAMPP, import database.sql, and check the settings in config.php.'
                   : 'Something went wrong on the server. Please try again.';
    if (!headers_sent()) http_response_code(500);
    if ($isApi) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => $msg]); return; }
    echo '<!doctype html><meta charset="utf-8"><title>SCCMS</title><body style="font:16px system-ui;padding:2rem;max-width:42rem"><h1>SCCMS is not ready</h1><p>'
        . htmlspecialchars($msg) . '</p></body>';
});

ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+05:30'",
        ]);
    }
    return $pdo;
}

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function json_out(array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function check_csrf(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string)$t)) json_out(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 419);
}

/* ---------- Current user ---------- */
function me(): ?array { return $_SESSION['u'] ?? null; }
function require_login(?string $type = null): array {
    $u = me();
    if (!$u || ($type !== null && $u['type'] !== $type)) {
        if (str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', 'api.php')) json_out(['ok' => false, 'error' => 'Please sign in again.'], 401);
        header('Location: index.php'); exit;
    }
    return $u;
}

/* ---------- Complaint helpers ---------- */
function complaint_code(int $id): string { return sprintf('SCCMS-%s-%05d', date('Y'), $id); }
function status_class(string $s): string { return 'st-' . strtolower(str_replace(' ', '-', $s)); }
function next_statuses(string $s): array {
    return ['Assigned' => ['In Progress'], 'In Progress' => ['Resolved'], 'Reopened' => ['In Progress']][$s] ?? [];
}

function load_complaint(int $id): ?array {
    $st = db()->prepare(
        'SELECT c.*, cat.category_name, cat.is_confidential, cat.dept_id AS cat_dept_id, d.dept_name,
                s.name AS student_name, s.enrollment_no, a.name AS assignee_name, a.role AS assignee_role,
                sf.name AS subject_staff_name, sd.dept_name AS subject_dept
           FROM complaint c
           JOIN category cat ON cat.category_id = c.category_id
           JOIN department d ON d.dept_id = cat.dept_id
           JOIN student s ON s.student_id = c.student_id
      LEFT JOIN staff a ON a.staff_id = c.assigned_to
      LEFT JOIN staff sf ON sf.staff_id = c.subject_staff_id
      LEFT JOIN department sd ON sd.dept_id = sf.dept_id
          WHERE c.complaint_id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* ---------- Role permissions ----------
   Student ........... own complaints only
   Administrator ..... every complaint
   HOD ............... complaints of own department
   Grievance Committee only confidential (faculty-related) complaints
   Faculty / Dept Staff only complaints assigned to them (never confidential unless they are on the committee) */
function can_view(array $c, array $u): bool {
    if ($u['type'] === 'student') return (int)$c['student_id'] === (int)$u['id'];
    if ((int)($c['subject_staff_id'] ?? 0) === (int)$u['id']) return false;     // nobody can open a complaint about themselves
    return match ($u['role']) {
        'Administrator'       => true,
        'Grievance Committee' => (bool)$c['is_confidential'],
        'HOD'                 => (int)$c['cat_dept_id'] === (int)$u['dept_id'],
        default               => (int)$c['assigned_to'] === (int)$u['id'] && !$c['is_confidential'],
    };
}
function can_assign(array $c, array $u): bool {
    if ($u['type'] !== 'staff' || !can_view($c, $u)) return false;
    return in_array($u['role'], ['Administrator', 'HOD', 'Grievance Committee'], true);
}
function can_update(array $c, array $u): bool {
    return $u['type'] === 'staff' && can_view($c, $u) && (can_assign($c, $u) || (int)$c['assigned_to'] === (int)$u['id']);
}
/** SQL fragment limiting a complaint list to what this user may see (aliases: c = complaint, cat = category). */
function scope_where(array $u, array &$p): string {
    if ($u['type'] === 'student') { $p[':sc_uid'] = $u['id']; return 'c.student_id = :sc_uid'; }
    $p[':sc_me'] = $u['id'];
    $notSubject = ' AND (c.subject_staff_id IS NULL OR c.subject_staff_id <> :sc_me)';
    switch ($u['role']) {
        case 'Administrator':       return '1=1' . $notSubject;
        case 'Grievance Committee': return 'cat.is_confidential = 1' . $notSubject;
        case 'HOD':                 $p[':sc_dept'] = $u['dept_id']; return 'cat.dept_id = :sc_dept' . $notSubject;
        default:                    $p[':sc_uid'] = $u['id']; return 'c.assigned_to = :sc_uid AND cat.is_confidential = 0' . $notSubject;
    }
}
function log_access(int $complaintId, int $staffId, string $action): void {
    db()->prepare('INSERT INTO access_log (complaint_id, staff_id, action) VALUES (?,?,?)')->execute([$complaintId, $staffId, $action]);
}
function add_history(int $cid, ?string $old, string $new, ?array $u, string $remarks): void {
    db()->prepare('INSERT INTO status_history (complaint_id, old_status, new_status, changed_by_staff, changed_by_student, remarks) VALUES (?,?,?,?,?,?)')
        ->execute([$cid, $old, $new, $u && $u['type'] === 'staff' ? $u['id'] : null, $u && $u['type'] === 'student' ? $u['id'] : null, $remarks]);
}
