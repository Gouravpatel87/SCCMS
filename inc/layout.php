<?php
/* Shared page frame. Auth pages get a plain body; signed-in pages get the sidebar shell. */
function icon(string $n): string {
    $p = ['grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
          'plus' => '<path d="M12 5v14M5 12h14"/>',
          'out'  => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 8l-4 4 4 4M6 12h10"/>',
          'map'  => '<path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/>',
          'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
          'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>',
          'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>'][$n];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function page_start(string $title, string $page, ?array $u = null): void { ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<title><?= h($title) ?> | SCCMS</title>
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="<?= $u ? 'app-body' : 'auth-body' ?>" data-page="<?= h($page) ?>">
<?php if ($u): ?>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
  <aside class="side">
    <a class="brand" href="dashboard.php"><span class="mark" aria-hidden="true"></span><span>SCCMS</span></a>
    <nav class="nav" aria-label="Main">
      <a href="dashboard.php" class="<?= $page === 'dashboard' ? 'on' : '' ?>"><?= icon('grid') ?><span>Complaints</span></a>
      <?php if ($u['type'] === 'student'): ?><a href="new.php" class="<?= $page === 'new' ? 'on' : '' ?>"><?= icon('plus') ?><span>New complaint</span></a><?php endif; ?>
      <?php if ($u['type'] === 'staff' && in_array($u['role'], ['Administrator', 'HOD'], true)): ?><a href="heatmap.php" class="<?= $page === 'heatmap' ? 'on' : '' ?>"><?= icon('map') ?><span>Heatmap</span></a><?php endif; ?>
      <?php if ($u['type'] === 'staff' && in_array($u['role'], ['Administrator', 'Grievance Committee'], true)): ?><a href="committee.php" class="<?= $page === 'committee' ? 'on' : '' ?>"><?= icon('shield') ?><span>Confidential</span></a><?php endif; ?>
      <?php if ($u['type'] === 'staff' && $u['role'] === 'Administrator'): ?><a href="manage.php" class="<?= $page === 'manage' ? 'on' : '' ?>"><?= icon('gear') ?><span>Manage</span></a><?php endif; ?>
      <a href="account.php" class="<?= $page === 'account' ? 'on' : '' ?>"><?= icon('user') ?><span>Account</span></a>
      <a href="logout.php" class="out"><?= icon('out') ?><span>Sign out</span></a>
    </nav>
    <div class="who"><strong><?= h($u['name']) ?></strong><span><?= h($u['type'] === 'student' ? $u['ref'] : $u['role']) ?></span></div>
  </aside>
  <main class="main" id="main">
<?php endif;
}

function page_end(): void { ?>
<?php if (me()): ?>
  </main>
</div>
<?php endif; ?>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script src="assets/js/jquery.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php }
