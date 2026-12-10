<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login();
$staff = $u['type'] === 'staff';
$cats = $staff ? db()->query('SELECT category_id, category_name FROM category ORDER BY category_id')->fetchAll() : [];
$sub = '';
if ($staff) {
    $d = db()->prepare('SELECT dept_name FROM department WHERE dept_id = ?'); $d->execute([$u['dept_id']]);
    $sub = match ($u['role']) {
        'Administrator' => 'All departments',
        'HOD' => 'Department: ' . $d->fetchColumn(),
        'Grievance Committee' => 'Confidential faculty-related complaints',
        default => 'Complaints assigned to you',
    };
}
page_start('Complaints', 'dashboard', $u);
?>
<header class="page-head">
  <div>
    <h1><?= $staff ? 'Complaints' : 'My complaints' ?></h1>
    <?php if ($sub): ?><p class="sub"><?= h($sub) ?></p><?php endif; ?>
  </div>
  <?php if (!$staff): ?><a class="btn primary" href="new.php">New complaint</a><?php endif; ?>
</header>

<div class="strip" id="strip" aria-label="Filter by status"><span class="skeleton"></span></div>

<?php if ($staff && $u['role'] === 'Administrator'): ?>
<section class="depts" id="depts" hidden>
  <h2>By department</h2>
  <div id="dept-bars"></div>
</section>
<?php endif; ?>

<div class="toolbar">
  <label class="search"><span class="sr">Search complaints</span>
    <input id="q" type="search" placeholder="<?= $staff ? 'Search by code, subject or student' : 'Search by code or subject' ?>" autocomplete="off"></label>
  <?php if ($staff): ?>
  <label class="select"><span class="sr">Category</span>
    <select id="cat"><option value="">All categories</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= h($c['category_name']) ?></option><?php endforeach; ?>
    </select></label>
  <?php endif; ?>
</div>

<div class="list" id="list" aria-live="polite"></div>
<div class="more"><button class="btn ghost" id="more" hidden>Show more</button></div>
<?php page_end();
