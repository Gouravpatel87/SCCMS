<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login('staff');
if (!in_array($u['role'], ['Administrator', 'Grievance Committee'], true)) { header('Location: dashboard.php'); exit; }
$me = (int)$u['id'];
$st = db()->prepare("SELECT c.status, c.faculty_issue, COUNT(*) n FROM complaint c JOIN category cat ON cat.category_id = c.category_id
                     WHERE cat.is_confidential = 1 AND (c.subject_staff_id IS NULL OR c.subject_staff_id <> ?) GROUP BY c.status, c.faculty_issue");
$st->execute([$me]);
$by = ['Pending' => 0, 'Assigned' => 0, 'In Progress' => 0, 'Resolved' => 0, 'Reopened' => 0]; $type = ['Teaching' => 0, 'Misbehaviour' => 0];
foreach ($st->fetchAll() as $r) { $by[$r['status']] += (int)$r['n']; if ($r['faculty_issue']) $type[$r['faculty_issue']] += (int)$r['n']; }
$open = $by['Pending'] + $by['Assigned'] + $by['In Progress'] + $by['Reopened'];
$log = db()->prepare("SELECT l.action, l.accessed_at, c.complaint_id, c.complaint_code, s.name, s.role FROM access_log l
                      JOIN complaint c ON c.complaint_id = l.complaint_id JOIN staff s ON s.staff_id = l.staff_id
                      WHERE c.subject_staff_id IS NULL OR c.subject_staff_id <> ? ORDER BY l.log_id DESC LIMIT 100");
$log->execute([$me]); $log = $log->fetchAll();
$label = function (string $a): string {
    if (str_starts_with($a, 'status:')) return 'Changed status to ' . substr($a, 7);
    return ['view' => 'Opened the complaint', 'assign' => 'Assigned or reassigned', 'media' => 'Viewed evidence', 'note' => 'Added a note'][$a] ?? $a;
};
page_start('Confidential complaints', 'committee', $u);
?>
<header class="page-head"><div><h1>Confidential complaints</h1><p class="sub">Faculty-related complaints and the record of everyone who has accessed them.</p></div>
  <a class="btn primary" href="dashboard.php">Open the queue</a></header>
<div class="strip static">
  <span><b><?= $open ?></b> open</span><span><b><?= $by['Pending'] ?></b> waiting to be assigned</span><span><b><?= $by['Resolved'] ?></b> resolved</span>
  <span><b><?= $type['Teaching'] ?></b> about teaching</span><span><b><?= $type['Misbehaviour'] ?></b> about behaviour</span>
</div>
<section class="block">
  <h2>Access log</h2>
  <p class="sub">Every time confidential complaint details or evidence are opened, assigned or changed, it is recorded here. Latest 100 entries.</p>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Complaint</th></tr></thead>
    <tbody>
    <?php foreach ($log as $r): ?>
      <tr><td><?= h(date('j M Y, g:i a', strtotime($r['accessed_at']))) ?></td><td><?= h($r['name']) ?> <small>(<?= h($r['role']) ?>)</small></td>
          <td><?= h($label($r['action'])) ?></td><td><a href="complaint.php?id=<?= (int)$r['complaint_id'] ?>"><?= h($r['complaint_code']) ?></a></td></tr>
    <?php endforeach; if (!$log): ?><tr><td colspan="4" class="muted">No access recorded yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php page_end();
