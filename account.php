<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login();
page_start('Account', 'account', $u);
?>
<header class="page-head"><div><h1>Account</h1><p class="sub"><?= h($u['name']) ?>, <?= h($u['type'] === 'student' ? 'student ' . $u['ref'] : $u['role']) ?></p></div></header>
<form id="pw-form" class="compose" novalidate>
  <h2 class="form-title">Change password</h2>
  <label class="field"><span>Current password</span><input name="current" type="password" autocomplete="current-password" required></label>
  <label class="field"><span>New password</span><input name="new" type="password" autocomplete="new-password" required><small>At least 8 characters, with a letter and a digit.</small></label>
  <label class="field"><span>Confirm new password</span><input name="confirm" type="password" autocomplete="new-password" required></label>
  <p class="form-error" role="alert" hidden></p>
  <button class="btn primary" type="submit">Change password</button>
</form>
<?php page_end();
