<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php
$t = $template;
$steps = ($t && !empty($t->steps)) ? $t->steps : [];
$priorities = get_tasks_priorities();
$opts = function ($sel) use ($priorities) {
    $h = '';
    foreach ($priorities as $p) {
        $h .= '<option value="' . (int) $p['id'] . '"' . ((int) $sel === (int) $p['id'] ? ' selected' : '') . '>' . html_escape($p['name']) . '</option>';
    }

    return $h;
};
$mem = function ($sel) use ($members) {
    $h = '<option value="">' . html_escape(_l('task_control_chosen_at_use')) . '</option>';
    foreach ($members as $m) {
        $h .= '<option value="' . (int) $m['staffid'] . '"' . ((int) $sel === (int) $m['staffid'] ? ' selected' : '') . '>' . html_escape($m['firstname'] . ' ' . $m['lastname']) . '</option>';
    }

    return $h;
};
?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-12">
<?php echo form_open(admin_url('task_control/template' . ($t ? '/' . $t->id : ''))); ?>
<div class="panel_s"><div class="panel-body">
    <h4><?php echo $t ? _l('edit') . ' ' . html_escape($t->name) : _l('task_control_new_template'); ?></h4>
    <hr class="hr-panel-heading">
    <?php echo render_input('name', 'task_control_template_name', $t ? $t->name : '', 'text', ['required' => true, 'maxlength' => 191]); ?>
    <?php echo render_textarea('description', 'task_control_template_about', $t ? $t->description : '', ['rows' => 2]); ?>
    <h5 class="tw-mt-4"><?php echo _l('task_control_main_task'); ?></h5>
    <div class="row">
        <div class="col-md-8"><?php echo render_input('main_title', 'task_control_main_title', $t ? $t->main_title : '', 'text', ['required' => true, 'maxlength' => 191]); ?></div>
        <div class="col-md-4"><div class="form-group"><label><?php echo _l('task_add_edit_priority'); ?></label><select name="priority" class="form-control"><?php echo $opts($t ? $t->priority : 2); ?></select></div></div>
    </div>
    <?php echo render_textarea('main_description', 'task_control_main_description', $t ? $t->main_description : '', ['rows' => 2]); ?>
    <h5 class="tw-mt-4"><?php echo _l('task_control_template_steps'); ?></h5>
    <p class="text-muted"><?php echo _l('task_control_steps_hint'); ?></p>
    <table class="table" id="tc-steps"><thead><tr><th><?php echo _l('task_control_step_title'); ?></th><th><?php echo _l('task_control_field_description'); ?></th><th style="width:110px;"><?php echo _l('task_add_edit_priority'); ?></th><th style="width:90px;"><?php echo _l('task_control_offset'); ?></th><th style="width:170px;"><?php echo _l('task_control_field_assignee'); ?></th><th style="width:90px;"><?php echo _l('task_control_waits_prev'); ?></th><th></th></tr></thead>
    <tbody>
    <?php $i = 0; foreach ($steps as $s) { ?>
        <tr class="tc-step">
            <td><input type="text" class="form-control" name="steps[<?php echo $i; ?>][title]" value="<?php echo html_escape($s->title); ?>" maxlength="191"></td>
            <td><textarea class="form-control" rows="2" name="steps[<?php echo $i; ?>][description]"><?php echo html_escape((string) $s->description); ?></textarea></td>
            <td><select class="form-control" name="steps[<?php echo $i; ?>][priority]"><?php echo $opts($s->priority); ?></select></td>
            <td><input type="number" min="0" class="form-control" name="steps[<?php echo $i; ?>][due_offset_days]" value="<?php echo (int) $s->due_offset_days; ?>"></td>
            <td><select class="form-control" name="steps[<?php echo $i; ?>][default_assignee]"><?php echo $mem($s->default_assignee); ?></select></td>
            <td class="text-center"><input type="checkbox" name="steps[<?php echo $i; ?>][waits_for_previous]" value="1" <?php echo $s->waits_for_previous ? 'checked' : ''; ?>></td>
            <td><button type="button" class="btn btn-danger btn-icon tc-del"><i class="fa fa-times"></i></button></td>
        </tr>
    <?php $i++; } ?>
    </tbody></table>
    <button type="button" class="btn btn-default btn-sm" id="tc-add-step"><i class="fa fa-plus"></i> <?php echo _l('task_control_add_step'); ?></button>
</div>
<div class="panel-footer text-right"><button type="submit" class="btn btn-primary"><?php echo _l('save'); ?></button></div></div>
<?php echo form_close(); ?>
</div></div></div></div>
<template id="tc-step-tpl"><tr class="tc-step">
    <td><input type="text" class="form-control" name="steps[__I__][title]" maxlength="191"></td>
    <td><textarea class="form-control" rows="2" name="steps[__I__][description]"></textarea></td>
    <td><select class="form-control" name="steps[__I__][priority]"><?php echo $opts(2); ?></select></td>
    <td><input type="number" min="0" class="form-control" name="steps[__I__][due_offset_days]" value="0"></td>
    <td><select class="form-control" name="steps[__I__][default_assignee]"><?php echo $mem(0); ?></select></td>
    <td class="text-center"><input type="checkbox" name="steps[__I__][waits_for_previous]" value="1"></td>
    <td><button type="button" class="btn btn-danger btn-icon tc-del"><i class="fa fa-times"></i></button></td></tr></template>
<?php init_tail(); ?>
<script>
$(function () {
  var next = <?php echo (int) $i; ?>;
  $('#tc-add-step').on('click', function () {
    var html = $('#tc-step-tpl').html().replace(/__I__/g, next++);
    $('#tc-steps tbody').append(html);
  });
  $('#tc-steps').on('click', '.tc-del', function () { $(this).closest('tr').remove(); });
  if (next === 0) { $('#tc-add-step').click(); }
});
</script>
</body></html>
