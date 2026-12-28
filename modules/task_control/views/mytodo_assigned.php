<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_css'); $this->load->view(TASK_CONTROL_MODULE . '/_todo_css'); ?>
<?php $pri = task_control_todo_priorities(); ?>
<div id="wrapper"><div class="content"><div class="tc-wrap td-wrap">
    <div class="tc-head"><div><h4><?php echo _l('task_control_todo_assigned_menu'); ?></h4><div class="tc-sub"><?php echo _l('task_control_todo_assigned_sub'); ?></div></div>
        <a href="<?php echo admin_url('task_control/mytodo'); ?>" class="btn btn-default"><i class="fa fa-list-check"></i> <?php echo _l('task_control_todo_menu'); ?></a></div>

    <div class="td-add">
        <strong><?php echo _l('task_control_todo_give'); ?></strong>
        <div class="row-fields" style="grid-template-columns:1.2fr 150px 140px 1fr auto;margin-top:8px;">
            <div><label><?php echo _l('task_control_todo_give_to'); ?></label>
                <select id="td-a-person" class="form-control"><option value=""><?php echo _l('task_control_todo_pick_person'); ?></option>
                <?php foreach ($members as $m) { if ((int) $m['staffid'] === (int) get_staff_user_id()) { continue; } ?><option value="<?php echo (int) $m['staffid']; ?>"><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_control_due'); ?></label><input type="date" id="td-a-due" class="form-control"></div>
            <div><label><?php echo _l('task_control_todo_priority'); ?></label><select id="td-a-pri" class="form-control"><?php foreach ($pri as $k => $l) { ?><option value="<?php echo $k; ?>" <?php echo $k === 2 ? 'selected' : ''; ?>><?php echo $l; ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_control_todo_labels'); ?></label><input type="text" id="td-a-labels" class="form-control" maxlength="120"></div>
            <div><button type="button" class="btn btn-primary" id="td-a-btn"><i class="fa fa-paper-plane"></i> <?php echo _l('task_control_todo_send'); ?></button></div>
        </div>
        <div style="margin-top:8px;"><label style="font-size:11px;text-transform:uppercase;color:#64748b;"><?php echo _l('task_control_todo_give_items'); ?></label>
            <textarea id="td-a-items" class="form-control" rows="4" placeholder="<?php echo str_replace(' | ', '&#10;', e(_l('task_control_todo_give_hint'))); ?>"></textarea></div>
    </div>

    <?php if (!empty($summary)) { ?>
    <div class="tc-panel" style="margin-bottom:12px;"><h5><?php echo _l('task_control_todo_summary'); ?></h5>
        <div class="tc-scroll"><table class="tc-table"><thead><tr><th><?php echo _l('task_control_person'); ?></th><th><?php echo _l('task_control_open_now'); ?></th><th><?php echo _l('task_control_overdue_now'); ?></th><th><?php echo _l('task_control_todo_done_n'); ?></th><th><?php echo _l('task_control_todo_on_time'); ?></th></tr></thead><tbody>
        <?php foreach ($summary as $s) { ?>
            <tr><td class="l"><a href="<?php echo admin_url('task_control/mytodo/assigned?person=' . $s->staffid); ?>"><?php echo html_escape($s->name); ?></a></td><td><?php echo (int) $s->open_n; ?></td>
                <td><?php echo (int) $s->overdue_n > 0 ? '<span class="text-danger"><strong>' . (int) $s->overdue_n . '</strong></span>' : 0; ?></td><td><?php echo (int) $s->done_n; ?></td>
                <td><?php echo (int) $s->done_n > 0 ? round(100 * $s->on_time_n / $s->done_n) . '%' : '-'; ?></td></tr>
        <?php } ?></tbody></table></div></div>
    <?php } ?>

    <form method="get" class="td-toolbar">
        <select name="person" class="form-control"><option value=""><?php echo _l('task_control_everyone'); ?></option>
            <?php foreach ($summary as $s) { ?><option value="<?php echo (int) $s->staffid; ?>" <?php echo (int) $person === (int) $s->staffid ? 'selected' : ''; ?>><?php echo html_escape($s->name); ?></option><?php } ?></select>
        <select name="status" class="form-control"><option value=""><?php echo _l('task_control_any'); ?></option>
            <?php foreach (['open' => 'task_control_todo_f_open', 'overdue' => 'task_control_todo_f_overdue', 'done' => 'task_control_todo_f_done'] as $k => $l) { ?><option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo _l($l); ?></option><?php } ?></select>
        <button class="btn btn-default btn-sm"><?php echo _l('task_control_apply'); ?></button>
    </form>
    <div class="td-list"><?php echo $html; ?></div>
</div></div></div>
<?php init_tail(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_todo_js', ['mode' => 'assigned', 'filter' => 'open']); ?>
<script>
$(function () {
  $('#td-a-btn').on('click', function () {
    var $b = $(this);
    $b.prop('disabled', true);
    $.post(admin_url + 'task_control/mytodo/assign', {staff_id: $('#td-a-person').val(), items: $('#td-a-items').val(), due_date: $('#td-a-due').val(), priority: $('#td-a-pri').val(), labels: $('#td-a-labels').val()}, null, 'json').done(function (r) {
      alert_float(r.success ? 'success' : 'warning', r.message);
      if (r.success) { location.reload(); } else { $b.prop('disabled', false); }
    }).fail(function () { $b.prop('disabled', false); alert_float('danger', 'Error'); });
  });
});
</script>
</body></html>
