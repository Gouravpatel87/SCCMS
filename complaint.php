<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$c = load_complaint($id);
if (!$c || !can_view($c, $u)) {
    http_response_code(404);
    page_start('Not found', 'notfound', $u);
    echo '<div class="empty"><h2>Complaint not found</h2><p>It may not exist, or you may not have access to it.</p><a class="btn" href="dashboard.php">Back to complaints</a></div>';
    page_end(); exit;
}
$isStaff = $u['type'] === 'staff';
if ($isStaff && $c['is_confidential']) log_access($id, $u['id'], 'view');

$hist = db()->prepare('SELECT h.*, s.name AS staff_name, st.name AS student_name FROM status_history h
                       LEFT JOIN staff s ON s.staff_id = h.changed_by_staff LEFT JOIN student st ON st.student_id = h.changed_by_student
                       WHERE h.complaint_id = ? ORDER BY h.changed_at, h.history_id');
$hist->execute([$id]); $hist = $hist->fetchAll();
$media = db()->prepare('SELECT media_id, media_type FROM complaint_media WHERE complaint_id = ? ORDER BY media_id'); $media->execute([$id]); $media = $media->fetchAll();
$fb = db()->prepare('SELECT rating, comments, submitted_at FROM feedback WHERE complaint_id = ?'); $fb->execute([$id]); $fb = $fb->fetch();
$esc = db()->prepare('SELECT e.reason, e.escalated_at, s.name FROM escalation e JOIN staff s ON s.staff_id = e.escalated_to WHERE e.complaint_id = ? ORDER BY e.escalated_at'); $esc->execute([$id]); $esc = $esc->fetchAll();

$overdue = $c['status'] !== 'Resolved' && strtotime($c['due_date']) < strtotime('today');
$daysOver = $overdue ? (int)floor((strtotime('today') - strtotime($c['due_date'])) / 86400) : 0;
$steps = ['Pending', 'Assigned', 'In Progress', 'Resolved'];
$cur = $c['status'] === 'Reopened' ? 1 : array_search($c['status'], $steps, true);
$canAssign = can_assign($c, $u) && $c['status'] !== 'Resolved';
$canUpdate = can_update($c, $u) && next_statuses($c['status']);
$assignees = [];
if ($canAssign) {
    $s = db()->prepare('SELECT staff_id, name, role FROM staff WHERE dept_id = ? AND is_active = TRUE ORDER BY name'); $s->execute([$c['cat_dept_id']]);
    $assignees = array_filter($s->fetchAll(), fn($r) => (int)$r['staff_id'] !== (int)$c['subject_staff_id']);
}
$isMis = $c['faculty_issue'] === 'Misbehaviour';
$canDup = can_assign($c, $u) && !$c['is_confidential'];
$accessLog = [];
if ($isStaff && $c['is_confidential'] && in_array($u['role'], ['Administrator', 'Grievance Committee'], true)) {
    $al = db()->prepare('SELECT l.action, l.accessed_at, s.name FROM access_log l JOIN staff s ON s.staff_id = l.staff_id WHERE l.complaint_id = ? ORDER BY l.log_id DESC LIMIT 12');
    $al->execute([$id]); $accessLog = $al->fetchAll();
}
$canReopen = !$isStaff && $c['status'] === 'Resolved';
$canRate = !$isStaff && $c['status'] === 'Resolved' && !$fb;
$d = fn($s, $f = 'j M Y') => date($f, strtotime($s));

page_start($c['complaint_code'], 'complaint', $u);
?>
<p class="crumb"><a href="dashboard.php">Complaints</a> / <span><?= h($c['complaint_code']) ?></span></p>

<div class="detail" data-id="<?= (int)$c['complaint_id'] ?>">
  <div class="detail-main">
    <div class="stub big">
      <div class="stub-top"><span class="code"><?= h($c['complaint_code']) ?></span><span class="badge <?= status_class($c['status']) ?>"><?= h($c['status']) ?></span></div>
      <h1 class="stub-subj"><?= h($c['subject']) ?></h1>
      <?php if ($c['is_confidential']): ?><p class="notice">Confidential. Only authorised staff can open this complaint, and every access is recorded.</p><?php endif; ?>
      <dl class="facts">
        <div><dt>Category</dt><dd><?= h($c['category_name']) ?></dd></div>
        <div><dt>Handled by</dt><dd><?= h($c['dept_name']) ?></dd></div>
        <div><dt>Assigned to</dt><dd><?= $c['assignee_name'] ? h($c['assignee_name']) : 'Not assigned yet' ?></dd></div>
        <div><dt>Registered</dt><dd><?= h($d($c['created_at'], 'j M Y, g:i a')) ?></dd></div>
        <div><dt>Due</dt><dd class="<?= $overdue ? 'late' : '' ?>"><?= h($d($c['due_date'])) ?><?= $overdue ? ' (' . $daysOver . ' day' . ($daysOver === 1 ? '' : 's') . ' overdue)' : '' ?></dd></div>
        <?php if ($c['subject_staff_name']): ?><div><dt>About</dt><dd><?= h($c['subject_staff_name']) ?> (<?= h($c['subject_dept']) ?>)</dd></div>
        <div><dt>Type</dt><dd><?= h($c['faculty_issue'] === 'Misbehaviour' ? 'Behaviour' : 'Teaching') ?></dd></div><?php endif; ?>
        <?php if ($isStaff): ?><div><dt>Student</dt><dd><?= h($c['student_name']) ?> (<?= h($c['enrollment_no']) ?>)</dd></div><?php endif; ?>
      </dl>
      <ol class="journey" aria-label="Progress">
        <?php foreach ($steps as $i => $s): ?>
        <li class="<?= $i < $cur ? 'done' : ($i === $cur ? 'now' : '') ?>"><i></i><?= h($s) ?></li>
        <?php endforeach; ?>
      </ol>
      <?php if ($isMis && $isStaff): ?><p class="notice warn">Serious allegation. This is recorded for review. Refer it to the institution's grievance-handling process; the system does not decide whether it is true.</p><?php endif; ?>
      <?php if ($c['status'] === 'Reopened'): ?><p class="notice warn">Reopened by the student. The department is working on it again.</p><?php endif; ?>
    </div>

    <section class="block">
      <h2>Description</h2>
      <p class="prose"><?= nl2br(h($c['description'])) ?></p>
    </section>

    <?php if ($media): ?>
    <section class="block">
      <h2>Evidence</h2>
      <div class="gallery">
        <?php foreach ($media as $m): $src = 'media.php?id=' . (int)$m['media_id']; ?>
          <?php if ($m['media_type'] === 'image'): ?>
            <a href="<?= h($src) ?>" target="_blank" rel="noopener"><img src="<?= h($src) ?>" alt="Evidence photo" loading="lazy"></a>
          <?php else: ?>
            <video src="<?= h($src) ?>" controls preload="metadata"></video>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="block">
      <h2>History</h2>
      <ol class="log">
        <?php foreach (array_reverse($hist) as $h): ?>
        <li>
          <span class="badge <?= status_class($h['new_status']) ?>"><?= h($h['new_status']) ?></span>
          <div><p><?= h($h['remarks']) ?></p>
          <small>By <?= h($h['staff_name'] ?? $h['student_name'] ?? 'the system') ?> on <?= h($d($h['changed_at'], 'j M Y, g:i a')) ?></small></div>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php foreach ($esc as $e): ?><p class="notice warn">Escalated to <?= h($e['name']) ?> on <?= h($d($e['escalated_at'])) ?>: <?= h($e['reason']) ?></p><?php endforeach; ?>
    </section>

    <?php if ($accessLog): ?>
    <section class="block">
      <h2>Who has accessed this</h2>
      <ol class="log slim">
        <?php foreach ($accessLog as $a): ?><li><span class="when"><?= h(date('j M, g:i a', strtotime($a['accessed_at']))) ?></span><p><?= h($a['name']) ?>: <?= h(str_starts_with($a['action'], 'status:') ? 'changed status to ' . substr($a['action'], 7) : ['view' => 'opened it', 'assign' => 'assigned it', 'media' => 'viewed evidence', 'note' => 'added a note'][$a['action']] ?? $a['action']) ?></p></li><?php endforeach; ?>
      </ol>
    </section>
    <?php endif; ?>

    <?php if ($fb): ?>
    <section class="block">
      <h2>Feedback</h2>
      <p class="stars-static" aria-label="<?= (int)$fb['rating'] ?> out of 5 stars"><?= str_repeat('★', (int)$fb['rating']) . '<span>' . str_repeat('★', 5 - (int)$fb['rating']) . '</span>' ?></p>
      <?php if ($fb['comments']): ?><p class="prose"><?= h($fb['comments']) ?></p><?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($canAssign || $canUpdate || $canReopen || $canRate || $canDup || ($isMis && $canAssign)): ?>
  <aside class="detail-side">
    <?php if ($canAssign): ?>
    <section class="panel" id="assign-panel">
      <h2><?= $c['assigned_to'] ? 'Reassign' : 'Assign' ?></h2>
      <label class="field"><span>Staff member</span>
        <select id="assignee"><option value="">Choose from <?= h($c['dept_name']) ?></option>
          <?php foreach ($assignees as $a): ?><option value="<?= (int)$a['staff_id'] ?>" <?= (int)$a['staff_id'] === (int)$c['assigned_to'] ? 'selected' : '' ?>><?= h($a['name']) ?> (<?= h($a['role']) ?>)</option><?php endforeach; ?>
        </select></label>
      <label class="field"><span>Note <em>(optional)</em></span><input id="assign-note" maxlength="150"></label>
      <button class="btn primary block" id="assign-btn" type="button"><?= $c['assigned_to'] ? 'Reassign' : 'Assign complaint' ?></button>
    </section>
    <?php endif; ?>

    <?php if ($canUpdate): ?>
    <section class="panel" id="status-panel">
      <h2>Update progress</h2>
      <label class="field"><span>Remarks <?= in_array('Resolved', next_statuses($c['status']), true) ? '(required to resolve)' : '(optional)' ?></span>
        <textarea id="status-note" rows="3" maxlength="200" placeholder="What was done?"></textarea></label>
      <?php foreach (next_statuses($c['status']) as $n): ?>
        <button class="btn <?= $n === 'Resolved' ? 'primary' : '' ?> block status-btn" type="button" data-status="<?= h($n) ?>"><?= $n === 'Resolved' ? 'Mark as resolved' : 'Start work' ?></button>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if ($isMis && $canAssign): ?>
    <section class="panel" id="referral-panel">
      <h2>Serious allegation</h2>
      <p class="sub">Once you have passed this to the institutional grievance process, record it so the history shows it.</p>
      <button class="btn block" id="referral-btn" type="button">Record referral</button>
    </section>
    <?php endif; ?>

    <?php if ($canDup): ?>
    <section class="panel" id="dup-panel"><h2>Possible duplicates</h2><div id="dup-body"><span class="skeleton"></span></div></section>
    <?php endif; ?>

    <?php if ($canRate): ?>
    <section class="panel" id="feedback-panel">
      <h2>Rate the resolution</h2>
      <div class="stars" role="radiogroup" aria-label="Rating">
        <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" name="rating" id="r<?= $i ?>" value="<?= $i ?>"><label for="r<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>">★</label><?php endfor; ?>
      </div>
      <label class="field"><span>Comments <em>(optional)</em></span><textarea id="fb-note" rows="3" maxlength="300"></textarea></label>
      <button class="btn primary block" id="fb-btn" type="button">Send feedback</button>
    </section>
    <?php endif; ?>

    <?php if ($canReopen): ?>
    <section class="panel" id="reopen-panel">
      <h2>Not fixed?</h2>
      <label class="field"><span>What is still wrong?</span><textarea id="reopen-note" rows="3" maxlength="200"></textarea></label>
      <button class="btn block" id="reopen-btn" type="button">Reopen complaint</button>
    </section>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>
<?php page_end();
