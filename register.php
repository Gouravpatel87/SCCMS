<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
if (me()) { header('Location: dashboard.php'); exit; }
page_start('Create account', 'register');
?>
<div class="auth auth-narrow">
  <section class="auth-panel">
    <a class="brand dark" href="index.php"><span class="mark" aria-hidden="true"></span><span>SCCMS</span></a>
    <form id="register-form" class="form" novalidate>
      <h2>Create a student account</h2>
      <label class="field"><span>Full name</span><input name="name" autocomplete="name" required maxlength="100"></label>
      <label class="field"><span>Enrollment number</span><input name="enrollment_no" required maxlength="20" autocapitalize="characters"></label>
      <label class="field"><span>College email</span><input name="email" type="email" autocomplete="email" required maxlength="120"></label>
      <label class="field"><span>Password</span>
        <span class="pw"><input name="password" type="password" autocomplete="new-password" required>
        <button type="button" class="pw-toggle" aria-label="Show password">Show</button></span>
        <span class="meter" aria-hidden="true"><i></i></span><small id="pw-hint">At least 8 characters, with a letter and a digit.</small></label>
      <label class="field"><span>Confirm password</span><input name="confirm" type="password" autocomplete="new-password" required></label>
      <p class="form-error" role="alert" hidden></p>
      <button class="btn primary block" type="submit">Create account</button>
      <p class="alt">Already registered? <a href="index.php">Sign in</a></p>
    </form>
  </section>
</div>
<?php page_end();
