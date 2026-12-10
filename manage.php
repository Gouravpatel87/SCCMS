<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login('staff');
if ($u['role'] !== 'Administrator') { header('Location: dashboard.php'); exit; }
$depts = db()->query('SELECT d.dept_id, d.dept_name, (SELECT COUNT(*) FROM staff s WHERE s.dept_id = d.dept_id) staff FROM department d ORDER BY d.dept_id')->fetchAll();
$staff = db()->query('SELECT s.*, d.dept_name FROM staff s JOIN department d ON d.dept_id = s.dept_id ORDER BY s.is_active DESC, s.role, s.name')->fetchAll();
$cats = db()->query('SELECT category_id, category_name, dept_id FROM category ORDER BY category_id')->fetchAll();
$roles = ['Faculty', 'Department Staff', 'HOD', 'Administrator', 'Grievance Committee'];
$opts = fn($sel) => implode('', array_map(fn($d) => '<option value="' . (int)$d['dept_id'] . '"' . ((int)$d['dept_id'] === (int)$sel ? ' selected' : '') . '>' . h($d['dept_name']) . '</option>', $depts));
page_start('Manage', 'manage', $u);
?>
<header class="page-head"><div><h1>Manage</h1><p class="sub">Staff accounts, departments and where each category of complaint is routed.</p></div></header>

<div class="secret" id="secret" hidden>
  <p><b id="secret-title"></b></p>
  <p>Temporary password: <code id="secret-pw"></code> <button class="btn" type="button" id="secret-copy">Copy</button></p>
  <p class="sub">This is shown only once. Share it privately and ask the person to change it under Account.</p>
  <button class="btn primary" type="button" id="secret-done">Done</button>
</div>

<section class="block">
  <h2>Staff accounts</h2>
  <div class="tbl-wrap"><table class="tbl" id="staff-table">
    <thead><tr><th>Name</th><th>Role</th><th>Department</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr class="<?= $s['is_active'] ? '' : 'off' ?>" data-id="<?= (int)$s['staff_id'] ?>">
        <td><b><?= h($s['name']) ?></b><br><small><?= h($s['email']) ?></small></td><td><?= h($s['role']) ?></td><td><?= h($s['dept_name']) ?></td>
        <td><?= $s['is_active'] ? 'Active' : 'Inactive' ?></td>
        <td class="acts"><button class="btn sm" data-do="reset" type="button">Reset password</button>
          <?php if ((int)$s['staff_id'] !== (int)$u['id']): ?><button class="btn sm" data-do="toggle" type="button"><?= $s['is_active'] ? 'Deactivate' : 'Reactivate' ?></button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <form id="staff-form" class="inline-form" novalidate>
    <h3>Add a staff member</h3>
    <label class="field"><span>Name</span><input name="name" maxlength="100" required></label>
    <label class="field"><span>Email</span><input name="email" type="email" maxlength="120" required></label>
    <label class="field"><span>Role</span><select name="role"><?php foreach ($roles as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Department</span><select name="dept_id"><?= $opts(0) ?></select></label>
    <button class="btn primary" type="submit">Create account</button>
  </form>
</section>

<section class="block">
  <h2>Departments</h2>
  <div class="tbl-wrap"><table class="tbl" id="dept-table"><thead><tr><th>Name</th><th>Staff</th><th></th></tr></thead><tbody>
    <?php foreach ($depts as $d): ?>
      <tr data-id="<?= (int)$d['dept_id'] ?>"><td><input value="<?= h($d['dept_name']) ?>" maxlength="80" aria-label="Department name"></td><td><?= (int)$d['staff'] ?></td>
        <td class="acts"><button class="btn sm" data-do="rename" type="button">Save name</button></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <form id="dept-form" class="inline-form" novalidate>
    <label class="field"><span>New department</span><input name="name" maxlength="80" required></label>
    <button class="btn" type="submit">Add department</button>
  </form>
</section>

<section class="block">
  <h2>Complaint routing</h2>
  <p class="sub">Each category goes to one department. Changing this re-routes every complaint of that category.</p>
  <div class="tbl-wrap"><table class="tbl" id="route-table"><thead><tr><th>Category</th><th>Handled by</th><th></th></tr></thead><tbody>
    <?php foreach ($cats as $c): ?>
      <tr data-id="<?= (int)$c['category_id'] ?>"><td><?= h($c['category_name']) ?></td><td><select aria-label="Department for <?= h($c['category_name']) ?>"><?= $opts($c['dept_id']) ?></select></td>
        <td class="acts"><button class="btn sm" data-do="route" type="button">Save</button></td></tr>
    <?php endforeach; ?></tbody></table></div>
</section>
<?php page_end();
