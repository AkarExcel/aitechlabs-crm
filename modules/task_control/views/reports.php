<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_css'); ?>
<?php
$presets = ['this_week' => 'task_control_p_week', 'last_week' => 'task_control_p_last_week', 'this_month' => 'task_control_p_month', 'last_month' => 'task_control_p_last_month',
    'this_quarter' => 'task_control_p_quarter', 'last_30' => 'task_control_p_30', 'this_year' => 'task_control_p_year', 'custom' => 'task_control_p_custom'];
$keep = ['department' => $f['department'] ?: '', 'staff' => $f['staff'] ?: '', 'priority' => $f['priority'] ?: '', 'status' => $f['status'], 'creator' => $f['creator'] ?: ''];
$in_scope = function ($sid) use ($f) {
    return $f['scope'] === null || in_array((int) $sid, $f['scope'], true);
};
?>
<div id="wrapper"><div class="content"><div class="tc-wrap">
    <div class="tc-head">
        <div>
            <h4><?php echo _l('task_control_reports'); ?></h4>
            <div class="tc-sub"><?php echo _l('task_control_period_line2', [_d($f['from']), _d($f['to']), _d($prev_from), _d($prev_to)]); ?><?php echo $team_only ? ' &middot; ' . _l('task_control_team_only') : ''; ?></div>
        </div>
        <div class="tc-noprint">
            <a class="btn btn-default" target="_blank" href="<?php echo admin_url('task_control/reports_print?' . $query . '&auto=1'); ?>"><i class="fa fa-print"></i> <?php echo _l('task_control_print_pdf'); ?></a>
            <div class="btn-group">
                <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown"><i class="fa fa-file-csv"></i> <?php echo _l('task_control_export_csv'); ?> <span class="caret"></span></button>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a href="<?php echo admin_url('task_control/reports_csv?what=people&' . $query); ?>"><?php echo _l('task_control_csv_people'); ?></a></li>
                    <li><a href="<?php echo admin_url('task_control/reports_csv?what=departments&' . $query); ?>"><?php echo _l('task_control_csv_departments'); ?></a></li>
                    <li><a href="<?php echo admin_url('task_control/reports_csv?what=tasks&kind=completed&' . $query); ?>"><?php echo _l('task_control_csv_completed'); ?></a></li>
                    <li><a href="<?php echo admin_url('task_control/reports_csv?what=tasks&kind=overdue&' . $query); ?>"><?php echo _l('task_control_csv_overdue'); ?></a></li>
                </ul>
            </div>
        </div>
    </div>

    <form method="get" class="tc-bar tc-noprint" id="tc-filter-form">
        <div class="tc-chips">
            <?php foreach ($presets as $k => $l) { ?>
            <a class="tc-chip-btn <?php echo $f['period'] === $k ? 'on' : ''; ?>" href="<?php echo admin_url('task_control/reports?' . http_build_query(array_merge($keep, ['period' => $k]))); ?>" <?php echo $k === 'custom' ? 'onclick="document.getElementById(\'tc-custom\').style.display=\'grid\'; return false;"' : ''; ?>><?php echo _l($l); ?></a>
            <?php } ?>
        </div>
        <input type="hidden" name="period" value="<?php echo $f['period'] === 'custom' ? 'custom' : html_escape($f['period']); ?>" id="tc-period">
        <div class="tc-filters" id="tc-custom" style="display:<?php echo $f['period'] === 'custom' ? 'grid' : 'none'; ?>;margin-bottom:8px;">
            <div><label><?php echo _l('task_control_from'); ?></label><input type="text" name="from" class="form-control datepicker" value="<?php echo $f['period'] === 'custom' ? _d($f['from']) : ''; ?>" autocomplete="off"></div>
            <div><label><?php echo _l('task_control_to'); ?></label><input type="text" name="to" class="form-control datepicker" value="<?php echo $f['period'] === 'custom' ? _d($f['to']) : ''; ?>" autocomplete="off"></div>
        </div>
        <div class="tc-filters">
            <div><label><?php echo _l('department'); ?></label><select name="department" class="form-control"><option value=""><?php echo _l('task_control_all_departments'); ?></option>
                <?php foreach ($departments_list as $d) { ?><option value="<?php echo (int) $d['departmentid']; ?>" <?php echo (int) $f['department'] === (int) $d['departmentid'] ? 'selected' : ''; ?>><?php echo html_escape($d['name']); ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_control_person'); ?></label><select name="staff" class="form-control"><option value=""><?php echo _l('task_control_everyone'); ?></option>
                <?php foreach ($staff_list as $s) { if (!$in_scope($s['staffid'])) { continue; } ?><option value="<?php echo (int) $s['staffid']; ?>" <?php echo (int) $f['staff'] === (int) $s['staffid'] ? 'selected' : ''; ?>><?php echo html_escape($s['firstname'] . ' ' . $s['lastname']); ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_add_edit_priority'); ?></label><select name="priority" class="form-control"><option value=""><?php echo _l('task_control_any'); ?></option>
                <?php foreach ($priorities_list as $p) { ?><option value="<?php echo (int) $p['id']; ?>" <?php echo (int) $f['priority'] === (int) $p['id'] ? 'selected' : ''; ?>><?php echo html_escape($p['name']); ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_status'); ?></label><select name="status" class="form-control"><option value=""><?php echo _l('task_control_any'); ?></option>
                <?php foreach (['open' => 'task_control_s_open', 'awaiting' => 'task_control_s_awaiting', 'complete' => 'task_control_s_complete'] as $k => $l) { ?><option value="<?php echo $k; ?>" <?php echo $f['status'] === $k ? 'selected' : ''; ?>><?php echo _l($l); ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_control_creator'); ?></label><select name="creator" class="form-control"><option value=""><?php echo _l('task_control_anyone'); ?></option>
                <?php foreach ($staff_list as $s) { ?><option value="<?php echo (int) $s['staffid']; ?>" <?php echo (int) $f['creator'] === (int) $s['staffid'] ? 'selected' : ''; ?>><?php echo html_escape($s['firstname'] . ' ' . $s['lastname']); ?></option><?php } ?></select></div>
            <div style="display:flex;gap:6px;"><button type="submit" class="btn btn-primary btn-sm" style="height:32px;" onclick="if(document.getElementById('tc-custom').style.display!=='none'){document.getElementById('tc-period').value='custom';}"><?php echo _l('task_control_apply'); ?></button>
                <a href="<?php echo admin_url('task_control/reports'); ?>" class="btn btn-default btn-sm" style="height:32px;line-height:20px;"><?php echo _l('task_control_reset'); ?></a></div>
        </div>
    </form>

    <?php $this->load->view(TASK_CONTROL_MODULE . '/_report_body', array_merge(get_defined_vars(), ['print' => false])); ?>
</div></div></div>

<div class="modal fade" id="tc-drill" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title" id="tc-drill-title"></h4></div>
    <div class="modal-body" style="max-height:70vh;overflow:auto;"><div id="tc-drill-body"></div></div>
    <div class="modal-footer"><a href="#" id="tc-drill-csv" class="btn btn-default pull-left"><i class="fa fa-file-csv"></i> <?php echo _l('task_control_export_csv'); ?></a><button type="button" class="btn btn-default" data-dismiss="modal"><?php echo _l('close'); ?></button></div>
</div></div></div>

<?php init_tail(); ?>
<script src="<?php echo base_url('assets/plugins/Chart.js/Chart.min.js'); ?>"></script>
<script>
$(function () {
  var query = <?php echo json_encode($query); ?>;
  var titles = <?php echo json_encode([
      'open' => _l('task_control_t_open'), 'overdue' => _l('task_control_t_overdue'), 'awaiting' => _l('task_control_t_awaiting'), 'completed' => _l('task_control_t_completed'),
      'on_time' => _l('task_control_t_on_time'), 'late' => _l('task_control_t_late'), 'high' => _l('task_control_t_high'), 'due' => _l('task_control_t_due'),
      'due_not_done' => _l('task_control_t_due_not_done'), 'sent_back' => _l('task_control_t_sent_back'), 'redated' => _l('task_control_t_redated')]); ?>;
  var heads = <?php echo json_encode([_l('task'), _l('task_control_assignees'), _l('task_status'), _l('task_add_edit_priority'), _l('task_control_due'), _l('task_control_done_on'), _l('task_control_days_late_short')]); ?>;
  function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
  $(document).on('click', '.tc-num', function (e) {
    e.preventDefault();
    var kind = $(this).data('kind'), staff = $(this).data('staff') || '';
    if (!kind) { return; }
    var url = admin_url + 'task_control/report_tasks?' + query + '&kind=' + kind + '&staff_id=' + staff;
    $('#tc-drill-title').text(titles[kind] || '');
    $('#tc-drill-body').html('<p class="text-muted"><?php echo e(_l('task_control_loading')); ?></p>');
    $('#tc-drill-csv').attr('href', admin_url + 'task_control/reports_csv?what=tasks&' + query + '&kind=' + kind + '&staff_id=' + staff);
    $('#tc-drill').modal('show');
    $.getJSON(url).done(function (d) {
      if (!d.rows.length) { $('#tc-drill-body').html('<p class="text-muted"><?php echo e(_l('task_control_nothing_here')); ?></p>'); return; }
      var h = '<p class="text-muted">' + d.rows.length + ' <?php echo e(_l('task_control_tasks_word')); ?></p><div class="tc-scroll"><table class="tc-table"><thead><tr>';
      $.each(heads, function (i, t) { h += '<th class="l">' + esc(t) + '</th>'; });
      h += '</tr></thead><tbody>';
      $.each(d.rows, function (i, r) {
        h += '<tr><td class="l name"><a href="' + r.url + '" target="_blank">#' + r.id + ' ' + esc(r.name) + '</a></td><td class="l name">' + esc(r.assignees) + '</td><td class="l">' + esc(r.status) + '</td><td class="l">' + esc(r.priority) + '</td><td class="l">' + esc(r.due) + '</td><td class="l">' + esc(r.done) + '</td><td class="l">' + (r.days_over ? r.days_over : '') + '</td></tr>';
      });
      $('#tc-drill-body').html(h + '</tbody></table></div>');
    }).fail(function () { $('#tc-drill-body').html('<p class="text-danger"><?php echo e(_l('task_control_load_failed')); ?></p>'); });
  });
  if ($.fn.DataTable && $('#tc-people tbody tr').length > 1) {
    $('#tc-people').DataTable({paging: false, info: false, searching: true, order: [[0, 'asc']], dom: 'ft', language: {search: '', searchPlaceholder: <?php echo json_encode(_l('task_control_search_people')); ?>}, columnDefs: [{targets: '_all', orderSequence: ['desc', 'asc']}, {targets: [0, 1], orderSequence: ['asc', 'desc']}]});
  }
});
</script>
</body></html>
