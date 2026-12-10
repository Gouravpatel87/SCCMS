<?php
/* Calls python/duplicate_check.py. Returns null when Python cannot be run (the feature then degrades gracefully). */
function run_python(string $json): ?array {
    $script = __DIR__ . '/../python/duplicate_check.py';
    $bins = array_values(array_unique(array_filter([getenv('SCCMS_PYTHON') ?: '', PYTHON_BIN, 'python3', 'python', 'py'])));
    foreach ($bins as $bin) {
        $p = @proc_open([$bin, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) continue;
        fwrite($pipes[0], $json); fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($p) === 0 && $out !== '' && is_array($r = json_decode($out, true))) return $r;
    }
    return null;
}

/** Possible duplicates of complaint $c among other complaints of the same category in the last 90 days.
 *  Returns null if Python is unavailable, otherwise a list of matches (maybe empty). */
function find_duplicates(array $c): ?array {
    $st = db()->prepare('SELECT complaint_id, complaint_code, subject, description, status FROM complaint
                         WHERE category_id = ? AND complaint_id <> ? AND created_at >= NOW() - INTERVAL 90 DAY
                         ORDER BY complaint_id DESC LIMIT 300');
    $st->execute([$c['category_id'], $c['complaint_id']]);
    $rows = $st->fetchAll();
    if (!$rows) return [];
    $text = fn($r) => $r['subject'] . ' ' . $r['subject'] . ' ' . $r['description'];     // subject counts double
    $res = run_python(json_encode(['text' => $text($c), 'threshold' => 0.4,
        'candidates' => array_map(fn($r) => ['id' => (int)$r['complaint_id'], 'text' => $text($r)], $rows)]));
    if ($res === null) return null;
    $byId = []; foreach ($rows as $r) $byId[(int)$r['complaint_id']] = $r;
    $out = [];
    foreach ($res['matches'] ?? [] as $m) {
        $r = $byId[(int)$m['id']] ?? null;
        if ($r) $out[] = ['id' => (int)$r['complaint_id'], 'code' => $r['complaint_code'], 'subject' => $r['subject'], 'status' => $r['status'], 'percent' => (int)round($m['score'] * 100)];
    }
    return $out;
}
