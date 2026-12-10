<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/layout.php';
$u = require_login('student');
$cats = db()->query('SELECT cat.category_id, cat.category_name, cat.is_confidential, d.dept_name FROM category cat JOIN department d ON d.dept_id = cat.dept_id ORDER BY cat.category_id')->fetchAll();
$faculty = db()->query("SELECT s.staff_id, s.name, d.dept_name FROM staff s JOIN department d ON d.dept_id = s.dept_id WHERE s.role = 'Faculty' AND s.is_active = TRUE ORDER BY d.dept_name, s.name")->fetchAll();
page_start('New complaint', 'new', $u);
?>
<header class="page-head"><div><h1>New complaint</h1><p class="sub">It goes straight to the department that handles the problem.</p></div></header>

<form id="new-form" class="compose" data-sla="<?= (int)SLA_DAYS ?>" novalidate>
  <fieldset class="cats">
    <legend>What is the complaint about?</legend>
    <div class="chips">
      <?php foreach ($cats as $c): ?>
      <label class="chip"><input type="radio" name="category_id" value="<?= (int)$c['category_id'] ?>"
        data-dept="<?= h($c['dept_name']) ?>" data-conf="<?= (int)$c['is_confidential'] ?>"><span><?= h($c['category_name']) ?></span></label>
      <?php endforeach; ?>
    </div>
    <p class="route" id="route" hidden></p>
  </fieldset>

  <div id="faculty-fields" hidden>
    <label class="field"><span>Which faculty member is this about?</span>
      <select name="subject_staff_id"><option value="">Choose a faculty member</option>
        <?php foreach ($faculty as $f): ?><option value="<?= (int)$f['staff_id'] ?>"><?= h($f['name']) ?> (<?= h($f['dept_name']) ?>)</option><?php endforeach; ?>
      </select></label>
    <fieldset class="cats"><legend>What kind of problem is it?</legend>
      <div class="chips">
        <label class="chip"><input type="radio" name="faculty_issue" value="Teaching"><span>Teaching (classes, syllabus, punctuality, guidance)</span></label>
        <label class="chip"><input type="radio" name="faculty_issue" value="Misbehaviour"><span>Behaviour (rude, abusive, unfair, threatening, harassment)</span></label>
      </div>
    </fieldset>
  </div>

  <label class="field"><span>Subject</span>
    <input name="subject" maxlength="150" placeholder="For example: Ceiling fan not working in Room 101" required>
    <small class="count" data-for="subject">0 / 150</small></label>

  <label class="field"><span>What happened?</span>
    <textarea name="description" rows="6" maxlength="2000" placeholder="Where is it, since when, and how does it affect you?" required></textarea>
    <small class="count" data-for="description">0 / 2000</small></label>

  <div class="field">
    <span>Photos or videos <em>(optional)</em></span>
    <div class="drop" id="drop" tabindex="0" role="button" aria-label="Add photos or videos">
      <p><b>Drop files here</b> or tap to choose</p>
      <small>JPG, PNG, WebP up to 5 MB. MP4, WebM up to 25 MB. At most 5 files.</small>
      <input type="file" id="files" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" multiple hidden>
    </div>
    <ul class="thumbs" id="thumbs"></ul>
  </div>

  <p class="form-error" role="alert" hidden></p>
  <div class="progress" id="progress" hidden><i></i></div>
  <button class="btn primary" type="submit">Register complaint</button>
</form>

<section class="sent" id="done" hidden>
  <div class="stub big">
    <div class="stub-top"><span class="code" id="done-code"></span><span class="badge st-pending">Pending</span></div>
    <p class="stub-subj">Complaint registered</p>
    <p class="stub-meta" id="done-meta"></p>
    <div class="stub-actions">
      <button class="btn" id="copy-code" type="button">Copy code</button>
      <a class="btn primary" id="done-link" href="#">Track this complaint</a>
    </div>
  </div>
  <button class="btn ghost" id="another" type="button">Register another complaint</button>
</section>
<?php page_end();
