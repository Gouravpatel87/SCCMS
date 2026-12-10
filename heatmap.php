<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login('staff');
if (!in_array($u['role'], ['Administrator', 'HOD'], true)) { header('Location: dashboard.php'); exit; }
$depts = $u['role'] === 'Administrator' ? db()->query('SELECT DISTINCT d.dept_id, d.dept_name FROM department d JOIN category c ON c.dept_id = d.dept_id ORDER BY d.dept_name')->fetchAll() : [];
page_start('Heatmap', 'heatmap', $u);
?>
<header class="page-head"><div><h1>Complaint heatmap</h1><p class="sub">Darker tiles are categories that receive more complaints. Click a tile for details.</p></div></header>

<form class="hm-filters" id="hm-filters">
  <label class="field"><span>From</span><input type="date" name="from"></label>
  <label class="field"><span>To</span><input type="date" name="to"></label>
  <?php if ($depts): ?>
  <label class="field"><span>Department</span><select name="dept"><option value="">All departments</option>
    <?php foreach ($depts as $d): ?><option value="<?= (int)$d['dept_id'] ?>"><?= h($d['dept_name']) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <label class="field"><span>Status</span><select name="status"><option value="">Any status</option>
    <?php foreach (['Pending', 'Assigned', 'In Progress', 'Resolved', 'Reopened'] as $s): ?><option><?= h($s) ?></option><?php endforeach; ?></select></label>
  <button class="btn ghost" type="button" id="hm-reset">Reset</button>
</form>

<div class="hm-summary" id="hm-summary"></div>
<div class="tiles" id="tiles" aria-live="polite"><span class="skeleton"></span></div>
<div class="legend" aria-label="Colour scale"><span>Fewer complaints</span>
  <i class="lv-0"></i><i class="lv-1"></i><i class="lv-2"></i><i class="lv-3"></i><i class="lv-4"></i><i class="lv-5"></i><span>More complaints</span></div>
<section class="panel hm-detail" id="hm-detail" hidden></section>
<div class="tbl-wrap"><table class="tbl" id="hm-table"><thead><tr><th>Category</th><th>Department</th><th class="num">Complaints</th><th>Intensity</th><th class="num">Overdue</th><th class="num">Avg days to resolve</th></tr></thead><tbody></tbody></table></div>
<p class="sub fine">Faculty-related complaints appear here as counts only. Their content is visible only to authorised staff.</p>
<?php page_end();
