<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
/* Streams an evidence file only to people who are allowed to see its complaint. */
$u = require_login();
$st = db()->prepare('SELECT m.file_path, m.media_type, m.complaint_id FROM complaint_media m WHERE m.media_id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$m = $st->fetch();
$c = $m ? load_complaint((int)$m['complaint_id']) : null;
$path = $m ? UPLOAD_DIR . basename($m['file_path']) : '';
if (!$m || !$c || !can_view($c, $u) || !is_file($path)) { http_response_code(404); exit('Not found'); }
if ($u['type'] === 'staff' && $c['is_confidential']) log_access((int)$c['complaint_id'], $u['id'], 'media');

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
$size = filesize($path); $start = 0; $end = $size - 1;
session_write_close();
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
header('Accept-Ranges: bytes');
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {   // lets videos seek in Safari/Chrome
    if ($r[1] !== '') $start = (int)$r[1];
    if ($r[2] !== '') $end = min((int)$r[2], $end);
    if ($r[1] === '' && $r[2] !== '') { $start = max(0, $size - (int)$r[2]); $end = $size - 1; }
    if ($start > $end) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
$fp = fopen($path, 'rb'); fseek($fp, $start); $left = $end - $start + 1;
while ($left > 0 && !feof($fp)) { $chunk = fread($fp, min(8192, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
fclose($fp);
