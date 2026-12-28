<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<script>
$(function () {
  var base = admin_url + 'task_control/mytodo/';
  var state = {filter: <?php echo json_encode($filter ?? 'open'); ?>, offset: 0, mode: <?php echo json_encode($mode); ?>, open: {}};
  function msg(r) { if (r && r.message) { alert_float(r.success ? 'success' : 'warning', r.message); } }
  function post(url, data) { return $.post(base + url, data || {}, null, 'json'); }
  function reload() { state.offset = 0; load(false); }
  function setCounts(c) {
    if (!c) { return; }
    $.each({open: 'open_n', today: 'today_n', overdue: 'overdue_n', week: 'week_n', nodate: 'nodate_n', managers: 'managers_n', done: 'done_n'}, function (k, f) { $('[data-count="' + k + '"]').text(c[f]); });
  }
  function load(append) {
    if (state.mode !== 'mine') { return; }
    $.getJSON(base + 'lst', {filter: state.filter, label: $('#td-label').val(), from: $('#td-from').val(), q: $('#td-q').val(), offset: state.offset}).done(function (r) {
      if (append) { $('#td-list').append(r.html); } else { $('#td-list').html(r.html); }
      // keep the details that were open
      $.each(state.open, function (id) {
        var $it = $('#td-list .td-item[data-id="' + id + '"]');
        if ($it.length) { $.get(base + 'detail/' + id).done(function (h) { $it.find('.td-detail').html(h).show(); }); } else { delete state.open[id]; }
      });
      $('#td-more').toggle(r.count >= 40);
      setCounts(r.counts);
      refreshGivers(r.givers);
    });
  }
  $('#td-chips').on('click', 'a', function (e) { e.preventDefault(); $('#td-chips a').removeClass('on'); $(this).addClass('on'); state.filter = $(this).data('filter'); reload(); });
  $('#td-q').on('input', function () { clearTimeout(window.__tdq); window.__tdq = setTimeout(reload, 250); });
  $('#td-label').on('change', reload);
  $('#td-from').on('change', reload);
  // keep the "added by" list and its counts current without losing the choice
  function refreshGivers(g) {
    if (!g) { return; }
    var $s = $('#td-from'), cur = $s.val(), h = '<option value=""><?php echo e(_l('task_control_todo_from_everyone')); ?></option><option value="self"><?php echo e(_l('task_control_todo_from_myself')); ?> (' + g.self.open + ')</option>';
    $.each(g.givers, function (i, x) { h += '<option value="' + x.id + '">' + $('<div>').text(x.name).html() + ' (' + x.open + ')</option>'; });
    $s.html(h).val(cur);
  }
  $('#td-more').on('click', function () { state.offset += 40; load(true); });
  $('#td-steps-toggle').on('click', function (e) { e.preventDefault(); $('#td-new-steps').toggle(); });
  function add() {
    var t = $.trim($('#td-new-text').val());
    if (!t) { $('#td-new-text').focus(); return; }
    post('save', {description: t, due_date: $('#td-new-due').val(), priority: $('#td-new-pri').val(), labels: $('#td-new-labels').val(), steps: $('#td-new-steps').val()}).done(function (r) {
      msg(r);
      if (r.success) { $('#td-new-text, #td-new-due, #td-new-labels, #td-new-steps').val(''); $('#td-new-pri').val(2); reload(); }
    });
  }
  $('#td-add-btn').on('click', add);
  $('#td-new-text').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); add(); } });

  var list = $(document);
  list.on('change', '.td-check', function () {
    var id = $(this).closest('.td-item').data('id');
    post('toggle/' + id, {finished: this.checked ? 1 : 0}).done(function (r) { msg(r); state.mode === 'mine' ? reload() : location.reload(); });
  });
  list.on('click', '.td-delete', function (e) {
    e.preventDefault();
    if (!confirm(<?php echo json_encode(_l('are_you_sure')); ?>)) { return; }
    var id = $(this).closest('.td-item').data('id');
    post('remove/' + id).done(function (r) { msg(r); if (r.success) { state.mode === 'mine' ? reload() : location.reload(); } });
  });
  list.on('click', '.td-reopen', function (e) {
    e.preventDefault();
    var id = $(this).closest('.td-item').data('id');
    post('reopen/' + id).done(function (r) { msg(r); if (r.success) { location.reload(); } });
  });
  list.on('click', '.td-edit', function (e) {
    e.preventDefault();
    var $a = $(this);
    $('#td-e-id').val($a.data('id')); $('#td-e-text').val($a.data('text')); $('#td-e-due').val($a.data('due')); $('#td-e-pri').val($a.data('priority')); $('#td-e-labels').val($a.data('labels'));
    var given = parseInt($a.data('given'), 10) === 1;
    $('#td-e-given').toggle(given); $('#td-e-text, #td-e-due, #td-e-pri').prop('disabled', given);
    $('#td-edit').modal('show');
  });
  $('#td-e-save').on('click', function () {
    post('save', {todoid: $('#td-e-id').val(), description: $('#td-e-text').val(), due_date: $('#td-e-due').val(), priority: $('#td-e-pri').val(), labels: $('#td-e-labels').val()}).done(function (r) {
      msg(r); if (r.success) { $('#td-edit').modal('hide'); state.mode === 'mine' ? reload() : location.reload(); }
    });
  });
  list.on('click', '.td-toggle-detail', function (e) {
    e.preventDefault();
    var $item = $(this).closest('.td-item'), $d = $item.find('.td-detail');
    if ($d.is(':visible')) { $d.hide(); delete state.open[$item.data('id')]; return; }
    state.open[$item.data('id')] = true;
    $.get(base + 'detail/' + $item.data('id')).done(function (h) { $d.html(h).show(); });
  });
  function refreshDetail($item) { $.get(base + 'detail/' + $item.data('id')).done(function (h) { $item.find('.td-detail').html(h); }); }
  list.on('click', '.td-comment-add', function () {
    var $b = $(this), $item = $b.closest('.td-item'), $in = $item.find('.td-comment-input');
    if (!$.trim($in.val())) { $in.focus(); return; }
    $b.prop('disabled', true);
    post('comment_add/' + $item.data('id'), {comment: $in.val()}).done(function (r) {
      msg(r);
      if (r.success) { refreshDetail($item); if (state.mode === 'mine' && !state.single) { load(false); } } else { $b.prop('disabled', false); }
    }).fail(function () { $b.prop('disabled', false); alert_float('danger', 'Error'); });
  });
  list.on('click', '.td-comment-del', function () {
    if (!confirm(<?php echo json_encode(_l('are_you_sure')); ?>)) { return; }
    var $item = $(this).closest('.td-item');
    post('comment_remove/' + $(this).closest('.td-comment').data('comment')).done(function (r) { msg(r); refreshDetail($item); if (state.mode === 'mine' && !state.single) { load(false); } });
  });
  // opened from a notification: show that to-do with its comments
  function openItem($it) {
    state.open[$it.data('id')] = true;
    $.get(base + 'detail/' + $it.data('id')).done(function (h) { $it.find('.td-detail').html(h).show(); });
    $('html, body').scrollTop(Math.max(0, $it.offset().top - 90));
  }
  function showFromLink() {
    var id = parseInt((window.location.search.match(/[?&]item=(\d+)/) || [])[1], 10);
    if (!id) { return false; }
    if (state.mode !== 'mine') {
      var $row = $('.td-list .td-item[data-id="' + id + '"]');
      if ($row.length) { openItem($row); }
      return false;
    }
    $.getJSON(base + 'one/' + id).done(function (r) {
      if (!r.success) { msg(r); reload(); return; }
      state.single = true;
      $('#td-list').html('<div style="padding:8px 12px;background:#eff6ff;"><a href="' + base.replace(/\/$/, '') + '"><?php echo e(_l('task_control_todo_show_all')); ?></a></div>' + r.html);
      $('#td-more').hide();
      openItem($('#td-list .td-item[data-id="' + id + '"]'));
    });
    return true;
  }
  list.on('click', '.td-step-add', function () {
    var $item = $(this).closest('.td-item'), $in = $item.find('.td-step-input');
    if (!$.trim($in.val())) { return; }
    post('step_add/' + $item.data('id'), {description: $in.val()}).done(function (r) { msg(r); refreshDetail($item); if (state.mode === 'mine') { load(false); } });
  });
  list.on('keydown', '.td-step-input', function (e) { if (e.which === 13) { e.preventDefault(); $(this).closest('.td-detail').find('.td-step-add').click(); } });
  list.on('change', '.td-step-check', function () {
    var $item = $(this).closest('.td-item');
    post('step_toggle/' + $(this).closest('.td-step').data('step'), {finished: this.checked ? 1 : 0}).done(function () { refreshDetail($item); if (state.mode === 'mine') { load(false); } });
  });
  list.on('click', '.td-step-del', function () {
    var $item = $(this).closest('.td-item');
    post('step_remove/' + $(this).closest('.td-step').data('step')).done(function () { refreshDetail($item); if (state.mode === 'mine') { load(false); } });
  });
  if (!showFromLink()) { load(false); }
});
</script>
