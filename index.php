<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
if (me()) { header('Location: dashboard.php'); exit; }
page_start('Sign in', 'login');
?>
<div class="auth">
  <section class="auth-hero">
    <a class="brand" href="index.php"><span class="mark" aria-hidden="true"></span><span>SCCMS</span></a>
    <div class="hero-copy">
      <h1>Report a campus problem. Follow it until it is fixed.</h1>
      <p>Every complaint gets its own code, goes to the department that handles it, and shows each step until it is resolved.</p>
    </div>
    <div class="stub" aria-hidden="true">
      <div class="stub-top"><span class="code">SCCMS-2026-00042</span><span class="badge st-in-progress">In Progress</span></div>
      <p class="stub-subj">Projector in Lab 2 flickers</p>
      <p class="stub-meta">Handled by IT / Lab In-charge. Due in 4 days.</p>
      <ol class="journey">
        <li style="--i:0"><i></i>Pending</li>
        <li style="--i:1"><i></i>Assigned</li>
        <li style="--i:2"><i></i>In Progress</li>
        <li style="--i:3" class="last"><i></i>Resolved</li>
      </ol>
    </div>
  </section>

  <section class="auth-panel">
    <form id="login-form" class="form" novalidate>
      <h2>Sign in</h2>
      <div class="seg" role="radiogroup" aria-label="Account type">
        <label><input type="radio" name="type" value="student" checked><span>Student</span></label>
        <label><input type="radio" name="type" value="staff"><span>Staff</span></label>
      </div>
      <label class="field"><span id="id-label">Enrollment number or email</span>
        <input name="identifier" autocomplete="username" required></label>
      <label class="field"><span>Password</span>
        <span class="pw"><input name="password" type="password" autocomplete="current-password" required>
        <button type="button" class="pw-toggle" aria-label="Show password">Show</button></span></label>
      <p class="form-error" role="alert" hidden></p>
      <button class="btn primary block" type="submit">Sign in</button>
      <p class="alt">New student? <a href="register.php">Create an account</a></p>
    </form>
    <details class="demo">
      <summary>Demo logins</summary>
      <p>Password for every demo account: <b>Sccms@123</b></p>
      <ul>
        <li>Student: <b>DEMO-0001</b></li>
        <li>Administrator: <b>admin@example.edu</b></li>
        <li>HOD (Maintenance): <b>anil@example.edu</b></li>
        <li>Staff (Maintenance): <b>sunita@example.edu</b></li>
        <li>Grievance Committee: <b>meera@example.edu</b></li>
      </ul>
    </details>
  </section>
</div>
<?php page_end();
