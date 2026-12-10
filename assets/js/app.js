/* SCCMS front end (jQuery). Every page calls api.php with AJAX; the server enforces all rules. */
(function ($) {
  'use strict';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const fmt = s => { const [y, m, d] = String(s).slice(0, 10).split('-'); return `${+d} ${MONTHS[m - 1]}`; };
  $.ajaxSetup({ headers: { 'X-CSRF-Token': $('meta[name=csrf]').attr('content') } });

  function toast(msg, isErr) {
    const $t = $('<div class="toast" role="status"></div>').toggleClass('err', !!isErr).text(msg).appendTo('#toasts');
    setTimeout(() => $t.fadeOut(200, () => $t.remove()), isErr ? 7000 : 4000);
  }
  function post(action, data, extra) {
    return new Promise((resolve, reject) => {
      $.ajax(Object.assign({ url: 'api.php?action=' + action, method: 'POST', data, dataType: 'json' }, extra))
        .done(r => r.ok ? resolve(r) : reject(r.error || 'Something went wrong.'))
        .fail(x => {
          if (x.status === 401 && action !== 'login') { location.href = 'index.php'; return; }
          reject((x.responseJSON && x.responseJSON.error) || 'Cannot reach the server. Check your connection and try again.');
        });
    });
  }
  const busy = ($b, on) => $b.prop('disabled', on).toggleClass('busy', on);
  const showErr = ($f, msg) => $f.find('.form-error').text(msg).prop('hidden', !msg);
  const flash = msg => { sessionStorage.setItem('toast', msg); location.reload(); };

  /* ---------------- sign in / register ---------------- */
  function pwToggle() {
    $('.pw-toggle').on('click', function () {
      const $i = $(this).siblings('input'), show = $i.attr('type') === 'password';
      $i.attr('type', show ? 'text' : 'password'); $(this).text(show ? 'Hide' : 'Show').attr('aria-label', show ? 'Hide password' : 'Show password');
    });
  }
  function initLogin() {
    const $f = $('#login-form'); pwToggle();
    $f.on('change', 'input[name=type]', function () {
      const staff = this.value === 'staff';
      $('#id-label').text(staff ? 'Staff email' : 'Enrollment number or email');
      $f.find('[name=identifier]').val('').trigger('focus');
    });
    $f.on('submit', function (e) {
      e.preventDefault(); const $b = $f.find('button[type=submit]'); showErr($f, '');
      busy($b, true);
      post('login', $f.serialize()).then(r => { location.href = r.redirect; }).catch(m => { showErr($f, m); busy($b, false); });
    });
  }
  function initRegister() {
    const $f = $('#register-form'); pwToggle();
    $f.find('[name=password]').on('input', function () {
      const v = this.value; let s = 0;
      if (v.length >= 8) s++; if (/[A-Za-z]/.test(v) && /\d/.test(v)) s++; if (v.length >= 12) s++; if (/[^A-Za-z0-9]/.test(v) || (/[a-z]/.test(v) && /[A-Z]/.test(v))) s++;
      $f.find('.meter i').css({ width: (v ? Math.max(s, 1) * 25 : 0) + '%', background: ['#c0392b', '#c0392b', '#e08a00', '#9aa81e', '#1d7a45'][v ? Math.max(s, 1) : 0] });
    });
    $f.on('submit', function (e) {
      e.preventDefault(); const $b = $f.find('button[type=submit]'); showErr($f, '');
      if ($f.find('[name=password]').val() !== $f.find('[name=confirm]').val()) return showErr($f, 'The two passwords do not match.');
      busy($b, true);
      post('register', $f.serialize()).then(r => { location.href = r.redirect; }).catch(m => { showErr($f, m); busy($b, false); });
    });
  }

  /* ---------------- dashboard ---------------- */
  function initDashboard() {
    const st = { status: '', overdue: 0, q: '', category: '', page: 1 }; let seq = 0, timer;
    const STATUSES = ['Pending', 'Assigned', 'In Progress', 'Resolved', 'Reopened'];

    function rowHtml(r) {
      const late = r.overdue > 0;
      const due = r.status === 'Resolved' ? 'Registered ' + fmt(r.created) : late ? `${r.overdue} day${r.overdue > 1 ? 's' : ''} overdue` : 'Due ' + fmt(r.due);
      const who = r.student ? `<small>Raised by ${esc(r.student)}${r.assignee ? ', assigned to ' + esc(r.assignee) : ', not assigned yet'}</small>` : (r.assignee ? `<small>Assigned to ${esc(r.assignee)}</small>` : '');
      return `<a class="row" href="complaint.php?id=${r.id}">
        <span class="code">${esc(r.code)}${r.confidential ? '<span class="tag">Confidential</span>' : ''}${r.escalated ? '<span class="tag esc">Escalated</span>' : ''}</span>
        <span class="subj"><b>${esc(r.subject)}</b><small>${esc(r.category)}, handled by ${esc(r.dept)}</small>${who}</span>
        <span><span class="badge st-${r.status.toLowerCase().replace(' ', '-')}">${esc(r.status)}</span></span>
        <span class="due ${late ? 'late' : ''}">${esc(due)}</span></a>`;
    }
    function renderStrip(r) {
      const items = [['', 0, 'All', r.all]].concat(STATUSES.map(s => [s, 0, s, r.counts[s]]), [['', 1, 'Overdue', r.overdue]]);
      let html = items.map(([s, od, label, n]) => {
        const on = od ? st.overdue : (!st.overdue && st.status === s);
        return `<button type="button" class="${on ? 'on' : ''} ${od ? 'late' : ''}" data-status="${esc(s)}" data-od="${od}" aria-pressed="${on}">${esc(label)} <b>${n}</b></button>`;
      }).join('');
      if (r.avg_days !== null) html += `<span class="avg">Average time to resolve: ${r.avg_days} days</span>`;
      $('#strip').html(html);
    }
    function renderDepts(r) {
      if (!r.depts) return;
      const max = Math.max(1, ...r.depts.map(d => d.total));
      $('#dept-bars').html(r.depts.map(d => `<div class="bar"><span>${esc(d.name)}</span>
        <span class="track" title="${d.resolved} of ${d.total} resolved"><i style="width:${d.resolved / max * 100}%"></i><i class="rest" style="width:${(d.total - d.resolved) / max * 100}%"></i></span>
        <small>${d.resolved} of ${d.total} resolved${d.avg_days !== null ? ', avg ' + d.avg_days + ' days' : ''}</small></div>`).join(''));
      $('#depts').prop('hidden', false);
    }
    function load(append) {
      const n = ++seq;
      $.getJSON('api.php', Object.assign({ action: 'complaints' }, st)).done(r => {
        if (n !== seq) return;
        if (!r.ok) return toast(r.error, true);
        renderStrip(r); renderDepts(r);
        const filtered = st.status || st.overdue || st.q || st.category;
        if (!append) $('#list').empty();
        if (!r.rows.length && !append) {
          $('#list').html(filtered
            ? '<div class="empty"><h2>No complaints match</h2><p>Try a different search or clear the filters.</p><button class="btn" id="clear" type="button">Clear filters</button></div>'
            : (document.querySelector('.page-head .btn') ? '<div class="empty"><h2>No complaints yet</h2><p>When something on campus needs fixing, register it here and follow it to resolution.</p><a class="btn primary" href="new.php">Register a complaint</a></div>' : '<div class="empty"><h2>Nothing to show</h2><p>No complaints are waiting in your queue.</p></div>'));
        } else $('#list').append(r.rows.map(rowHtml).join(''));
        $('#more').prop('hidden', r.page >= r.pages);
      }).fail(() => toast('Could not load complaints. Check your connection.', true));
    }
    const reload = () => { st.page = 1; load(false); };
    $('#strip').on('click', 'button', function () { st.status = $(this).data('status') || ''; st.overdue = +$(this).data('od') || 0; reload(); });
    $('#q').on('input', function () { clearTimeout(timer); timer = setTimeout(() => { st.q = this.value.trim(); reload(); }, 250); });
    $('#cat').on('change', function () { st.category = this.value; reload(); });
    $('#more').on('click', () => { st.page++; load(true); });
    $('#list').on('click', '#clear', () => { Object.assign(st, { status: '', overdue: 0, q: '', category: '' }); $('#q').val(''); $('#cat').val(''); reload(); });
    const qs = new URLSearchParams(location.search);          // e.g. dashboard.php?category=3&status=Pending (used by the heatmap)
    if (qs.get('category')) { st.category = qs.get('category'); $('#cat').val(st.category); }
    if (STATUSES.includes(qs.get('status'))) st.status = qs.get('status');
    load(false);
  }

  /* ---------------- new complaint ---------------- */
  function initNew() {
    const $f = $('#new-form'), $thumbs = $('#thumbs'); let files = [];
    const IMG = ['image/jpeg', 'image/png', 'image/webp'], VID = ['video/mp4', 'video/webm'];
    $f.on('change', '[name=category_id]', function () {
      const $c = $(this), conf = $c.data('conf') == 1;
      $('#faculty-fields').prop('hidden', !conf);
      $('#route').prop('hidden', false).toggleClass('conf', conf).text(conf
        ? 'Confidential. Only the Grievance Committee, the HOD and the administrator can read this complaint. It is recorded for review. The system does not decide whether it is true.'
        : `This goes to ${$c.data('dept')}. They have ${$f.data('sla')} days to resolve it.`);
    });
    $f.on('input', 'input[name=subject],textarea', function () {
      $f.find(`.count[data-for=${this.name}]`).text(`${this.value.length} / ${this.maxLength}`);
    });
    function drawThumbs() {
      $thumbs.html(files.map((f, i) => `<li data-i="${i}">${IMG.includes(f.type) ? '' : '<span>' + esc(f.name) + '</span>'}<button type="button" aria-label="Remove ${esc(f.name)}">&times;</button></li>`).join(''));
      files.forEach((f, i) => { if (IMG.includes(f.type)) $('<img alt="">').attr('src', URL.createObjectURL(f)).prependTo($thumbs.children().eq(i)); });
    }
    function addFiles(list) {
      const errs = [];
      [...list].forEach(f => {
        const img = IMG.includes(f.type), vid = VID.includes(f.type);
        if (!img && !vid) return errs.push(`${f.name} is not a JPG, PNG, WebP, MP4 or WebM file.`);
        if (f.size > (img ? 5 : 25) * 1048576) return errs.push(`${f.name} is too large (limit ${img ? 5 : 25} MB).`);
        if (files.some(x => x.name === f.name && x.size === f.size)) return;
        if (files.length >= 5) return errs.push('You can attach at most 5 files.');
        files.push(f);
      });
      drawThumbs(); showErr($f, errs.join(' '));
    }
    const $drop = $('#drop'), $in = $('#files');
    $drop.on('click', () => $in.trigger('click')).on('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $in.trigger('click'); } });
    $in.on('change', function () { addFiles(this.files); this.value = ''; });
    $drop.on('dragover dragenter', e => { e.preventDefault(); $drop.addClass('over'); })
         .on('dragleave drop', e => { e.preventDefault(); $drop.removeClass('over'); })
         .on('drop', e => addFiles(e.originalEvent.dataTransfer.files));
    $thumbs.on('click', 'button', function () { files.splice($(this).parent().data('i'), 1); drawThumbs(); });

    $f.on('submit', function (e) {
      e.preventDefault(); showErr($f, '');
      const cat = $f.find('[name=category_id]:checked').val(), sub = $f.find('[name=subject]').val().trim(), des = $f.find('[name=description]').val().trim();
      if (!cat) return showErr($f, 'Choose what the complaint is about.');
      const conf = $f.find('[name=category_id]:checked').data('conf') == 1, who = $f.find('[name=subject_staff_id]').val(), kind = $f.find('[name=faculty_issue]:checked').val();
      if (conf && !who) return showErr($f, 'Choose the faculty member this complaint is about.');
      if (conf && !kind) return showErr($f, 'Choose whether this is about teaching or about behaviour.');
      if (sub.length < 5) return showErr($f, 'Give the complaint a short subject (at least 5 characters).');
      if (des.length < 20) return showErr($f, 'Describe the problem in at least 20 characters so the department can act on it.');
      const fd = new FormData(); fd.append('category_id', cat); fd.append('subject', sub); fd.append('description', des);
      if (conf) { fd.append('subject_staff_id', who); fd.append('faculty_issue', kind); }
      files.forEach(f => fd.append('files[]', f));
      const $b = $f.find('button[type=submit]'), $p = $('#progress'); busy($b, true); $p.prop('hidden', !files.length).find('i').css('width', 0);
      post('create', fd, { processData: false, contentType: false, xhr: () => { const x = $.ajaxSettings.xhr(); if (x.upload) x.upload.onprogress = ev => { if (ev.lengthComputable) $p.find('i').css('width', ev.loaded / ev.total * 100 + '%'); }; return x; } })
        .then(r => {
          $f.prop('hidden', true); $('#done').prop('hidden', false);
          $('#done-code').text(r.code); $('#done-link').attr('href', 'complaint.php?id=' + r.id);
          $('#done-meta').text(`${r.category} complaint sent to ${r.dept}. Due ${fmt(r.due)}.${r.confidential ? ' Handled confidentially.' : ''}${r.files ? ` ${r.files} file${r.files > 1 ? 's' : ''} attached.` : ''}`);
          window.scrollTo({ top: 0, behavior: 'smooth' });
        }).catch(m => showErr($f, m)).finally(() => { busy($b, false); $p.prop('hidden', true); });
    });
    $('#copy-code').on('click', function () {
      const t = $('#done-code').text(), ok = () => toast('Complaint code copied.');
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(ok, () => toast(t));
      else { const i = $('<input>').val(t).appendTo('body').select(); document.execCommand('copy'); i.remove(); ok(); }
    });
    $('#another').on('click', () => {
      $f[0].reset(); files = []; drawThumbs(); $('#route').prop('hidden', true); $('#faculty-fields').prop('hidden', true); $f.find('.count').each(function () { $(this).text('0 / ' + (this.dataset.for === 'subject' ? 150 : 2000)); });
      $('#done').prop('hidden', true); $f.prop('hidden', false);
    });
  }

  /* ---------------- complaint detail ---------------- */
  function initComplaint() {
    const id = $('.detail').data('id');
    function act($btn, action, data, check) {
      const bad = check && check(); if (bad) return toast(bad, true);
      busy($btn, true);
      post(action, Object.assign({ complaint_id: id }, data)).then(r => flash(r.message)).catch(m => { toast(m, true); busy($btn, false); });
    }
    $('#assign-btn').on('click', function () {
      act($(this), 'assign', { staff_id: $('#assignee').val(), remarks: $('#assign-note').val() }, () => $('#assignee').val() ? '' : 'Choose a staff member first.');
    });
    $('.status-btn').on('click', function () {
      const s = $(this).data('status');
      act($(this), 'status', { new_status: s, remarks: $('#status-note').val() }, () => s === 'Resolved' && $('#status-note').val().trim().length < 5 ? 'Describe what was done to resolve it.' : '');
    });
    $('#reopen-btn').on('click', function () {
      act($(this), 'reopen', { remarks: $('#reopen-note').val() }, () => $('#reopen-note').val().trim().length < 5 ? 'Tell the department what is still wrong.' : '');
    });
    const $dup = $('#dup-body');
    if ($dup.length) {
      $.getJSON('api.php', { action: 'duplicates', complaint_id: id }).done(r => {
        if (!r.available) return $dup.html('<p class="sub">The duplicate check could not run because Python was not found on the server. Install Python 3, or set PYTHON_BIN in config.php.</p>');
        if (!r.matches.length) return $dup.html('<p class="sub">No similar complaints in this category in the last 90 days.</p>');
        $dup.html('<ul class="dups">' + r.matches.map(m => `<li><div><a href="complaint.php?id=${m.id}">${esc(m.code)}</a> <span class="pct">${m.percent}% similar</span><br><small>${esc(m.subject)} (${esc(m.status)})</small></div>
          <button class="btn sm" type="button" data-code="${esc(m.code)}" data-pct="${m.percent}">Note as duplicate</button></li>`).join('') + '</ul><p class="sub fine">Suggestions only. Nothing is merged automatically.</p>');
      }).fail(() => $dup.html('<p class="sub">Could not check for duplicates.</p>'));
      $dup.on('click', 'button', function () { act($(this), 'note', { text: `Reviewed: possible duplicate of ${$(this).data('code')} (${$(this).data('pct')}% similar)` }); });
    }
    $('#referral-btn').on('click', function () { act($(this), 'note', { text: 'Referred to the institutional grievance-handling process' }); });
    $('#fb-btn').on('click', function () {
      act($(this), 'feedback', { rating: $('input[name=rating]:checked').val() || 0, comments: $('#fb-note').val() }, () => $('input[name=rating]:checked').length ? '' : 'Choose a star rating first.');
    });
  }

  /* ---------------- heatmap ---------------- */
  function initHeatmap() {
    const $f = $('#hm-filters'); let tiles = [], timer;
    function load() {
      $.getJSON('api.php', Object.assign({ action: 'heatmap' }, Object.fromEntries(new FormData($f[0])))).done(r => {
        if (!r.ok) return toast(r.error, true);
        tiles = r.tiles;
        $('#hm-summary').html(`<b>${r.total}</b> complaint${r.total === 1 ? '' : 's'} in the selected period`);
        $('#tiles').html(tiles.map((t, i) => `<button type="button" class="tile lv-${t.level}" style="flex-grow:${t.count + 2}" data-i="${i}" aria-label="${esc(t.category)}: ${t.count} complaints, ${esc(t.label)}">
          <span class="t-name">${esc(t.category)}</span><span class="t-n">${t.count}</span><small>${esc(t.label)}</small></button>`).join(''));
        $('#hm-table tbody').html(tiles.map(t => `<tr><td>${esc(t.category)}</td><td>${esc(t.dept)}</td><td class="num">${t.count}</td><td><span class="swatch lv-${t.level}"></span>${esc(t.label)}</td>
          <td class="num">${t.overdue}</td><td class="num">${t.avg_days === null ? '-' : t.avg_days}</td></tr>`).join(''));
        $('#hm-detail').prop('hidden', true);
      }).fail(() => toast('Could not load the heatmap.', true));
    }
    $f.on('change input', () => { clearTimeout(timer); timer = setTimeout(load, 200); });
    $('#hm-reset').on('click', () => { $f[0].reset(); load(); });
    $('#tiles').on('click', '.tile', function () {
      const t = tiles[$(this).data('i')], status = $f.find('[name=status]').val();
      $('.tile').removeClass('sel'); $(this).addClass('sel');
      $('#hm-detail').html(`<h2>${esc(t.category)}</h2>
        <p>${t.count} complaint${t.count === 1 ? '' : 's'}, ${t.overdue} overdue${t.avg_days !== null ? ', resolved in ' + t.avg_days + ' days on average' : ''}. Handled by ${esc(t.dept)}.</p>
        ${t.confidential ? '<p class="sub">Confidential category. Only the count is shown here.</p>' : ''}
        <a class="btn primary" href="dashboard.php?category=${t.id}${status ? '&status=' + encodeURIComponent(status) : ''}">Open these complaints</a>`).prop('hidden', false)[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    load();
  }

  /* ---------------- manage (administrator) ---------------- */
  function initManage() {
    const reveal = (title, pw) => { $('#secret-title').text(title); $('#secret-pw').text(pw); $('#secret').prop('hidden', false)[0].scrollIntoView({ behavior: 'smooth' }); };
    const run = ($b, action, data, after) => { busy($b, true); post(action, data).then(after || (r => flash(r.message))).catch(m => { toast(m, true); busy($b, false); }); };
    $('#secret-done').on('click', () => location.reload());
    $('#secret-copy').on('click', () => { const t = $('#secret-pw').text(); if (navigator.clipboard) navigator.clipboard.writeText(t).then(() => toast('Password copied.')); else toast(t); });
    $('#staff-table').on('click', 'button', function () {
      const $b = $(this), id = $b.closest('tr').data('id');
      if ($b.data('do') === 'toggle') { if (!confirm('Change this account\'s access?')) return; run($b, 'staff_toggle', { staff_id: id }); }
      else run($b, 'staff_reset', { staff_id: id }, r => reveal('New password for ' + r.name, r.password));
    });
    $('#staff-form').on('submit', function (e) { e.preventDefault(); const $b = $(this).find('button[type=submit]'); run($b, 'staff_add', $(this).serialize(), r => reveal('Account created for ' + r.name, r.password)); });
    $('#dept-table').on('click', 'button', function () { const $r = $(this).closest('tr'); run($(this), 'dept_rename', { dept_id: $r.data('id'), name: $r.find('input').val() }); });
    $('#dept-form').on('submit', function (e) { e.preventDefault(); run($(this).find('button'), 'dept_add', $(this).serialize()); });
    $('#route-table').on('click', 'button', function () { const $r = $(this).closest('tr'); run($(this), 'route_set', { category_id: $r.data('id'), dept_id: $r.find('select').val() }); });
  }

  function initAccount() {
    const $f = $('#pw-form');
    $f.on('submit', function (e) {
      e.preventDefault(); showErr($f, ''); const $b = $f.find('button[type=submit]'); busy($b, true);
      post('password', $f.serialize()).then(r => { toast(r.message); $f[0].reset(); }).catch(m => showErr($f, m)).finally(() => busy($b, false));
    });
  }

  $(function () {
    const t = sessionStorage.getItem('toast'); if (t) { sessionStorage.removeItem('toast'); toast(t); }
    ({ login: initLogin, register: initRegister, dashboard: initDashboard, new: initNew, complaint: initComplaint, heatmap: initHeatmap, manage: initManage, account: initAccount })[document.body.dataset.page]?.();
  });
})(jQuery);
