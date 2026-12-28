<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-8"><div class="panel_s"><div class="panel-body">
    <h4><?php echo _l('task_control_settings'); ?></h4>
    <hr class="hr-panel-heading">
    <?php echo form_open(admin_url('task_control/save_settings')); ?>
    <h5><?php echo _l('task_control_required_title'); ?></h5>
    <p class="text-muted"><?php echo _l('task_control_required_hint'); ?></p>
    <?php foreach (['assignee' => 'task_control_field_assignee', 'due' => 'task_control_field_due', 'description' => 'task_control_field_description', 'priority' => 'task_control_field_priority'] as $k => $l) { ?>
    <div class="checkbox checkbox-primary"><input type="checkbox" id="req_<?php echo $k; ?>" name="require_<?php echo $k; ?>" value="1" <?php echo task_control_opt_on('require_' . $k) ? 'checked' : ''; ?>><label for="req_<?php echo $k; ?>"><?php echo _l($l); ?></label></div>
    <?php } ?>
    <hr>
    <?php echo render_input('backup_days', 'task_control_backup_days', get_option('task_control_backup_days') ?: 3, 'number', ['min' => 1, 'max' => 60]); ?>
    <small class="text-muted"><?php echo _l('task_control_backup_days_hint'); ?></small>
    <div class="form-group tw-mt-4"><label><?php echo _l('task_control_fallback_manager'); ?></label>
        <select name="fallback_manager" class="selectpicker" data-width="100%" data-live-search="true"><option value=""><?php echo _l('task_control_none'); ?></option>
            <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m['staffid']; ?>" <?php echo (int) get_option('task_control_fallback_manager') === (int) $m['staffid'] ? 'selected' : ''; ?>><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?>
        </select><small class="text-muted"><?php echo _l('task_control_fallback_manager_hint'); ?></small></div>
    <?php $ass = array_filter(array_map('intval', explode(',', (string) get_option('task_control_todo_assigners')))); ?>
    <div class="form-group tw-mt-4"><label><?php echo _l('task_control_todo_assigners'); ?></label>
        <select name="todo_assigners[]" class="selectpicker" data-width="100%" data-live-search="true" multiple data-none-selected-text="<?php echo e(_l('task_control_none')); ?>">
            <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m['staffid']; ?>" <?php echo in_array((int) $m['staffid'], $ass, true) ? 'selected' : ''; ?>><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?>
        </select><small class="text-muted"><?php echo _l('task_control_todo_assigners_hint'); ?></small></div>
    <?php $rec = array_filter(array_map('intval', explode(',', (string) get_option('task_control_report_recipients')))); ?>
    <div class="form-group tw-mt-4"><label><?php echo _l('task_control_report_recipients'); ?></label>
        <select name="report_recipients[]" class="selectpicker" data-width="100%" data-live-search="true" multiple data-none-selected-text="<?php echo e(_l('task_control_none')); ?>">
            <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m['staffid']; ?>" <?php echo in_array((int) $m['staffid'], $rec, true) ? 'selected' : ''; ?>><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?>
        </select><small class="text-muted"><?php echo _l('task_control_report_recipients_hint'); ?></small></div>
    <button type="submit" class="btn btn-primary"><?php echo _l('save'); ?></button>
    <?php echo form_close(); ?>
    <hr>
    <h5><?php echo _l('task_control_no_manager_title'); ?> (<?php echo count($no_manager); ?>)</h5>
    <p class="text-muted"><?php echo _l('task_control_no_manager_hint'); ?></p>
    <p><?php echo html_escape(implode(', ', array_map(function ($r) { return trim($r->name); }, $no_manager))); ?></p>
</div></div></div></div></div></div>
<?php init_tail(); ?>
</body></html>
