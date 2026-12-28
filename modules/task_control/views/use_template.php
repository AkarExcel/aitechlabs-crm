<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-8"><div class="panel_s"><div class="panel-body">
    <h4><?php echo _l('task_control_use_template'); ?>: <?php echo html_escape($template->name); ?></h4>
    <p class="text-muted"><?php echo html_escape((string) $template->description); ?></p>
    <hr class="hr-panel-heading">
    <p><strong><?php echo html_escape($template->main_title); ?></strong> - <?php echo _l('task_control_will_create', count($template->steps)); ?></p>
    <ol>
    <?php foreach ($template->steps as $s) { ?>
        <li><?php echo html_escape($s->title); ?> <small class="text-muted">(<?php echo _l('task_control_day_n', (int) $s->due_offset_days); ?><?php echo $s->waits_for_previous ? ', ' . _l('task_control_waits_prev_short') : ''; ?>)</small></li>
    <?php } ?>
    </ol>
    <?php echo form_open(admin_url('task_control/use_template/' . $template->id)); ?>
    <?php echo render_date_input('start_date', 'task_control_start_date', _d(date('Y-m-d'))); ?>
    <?php echo render_input('suffix', 'task_control_name_suffix', '', 'text', ['maxlength' => 80, 'placeholder' => 'e.g. October 2026']); ?>
    <div class="form-group"><label><?php echo _l('task_control_main_assignee'); ?> <span class="text-danger">*</span></label>
        <select name="main_assignee" class="selectpicker" data-width="100%" data-live-search="true" required><option value=""></option>
            <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m['staffid']; ?>"><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?>
        </select></div>
    <div class="form-group"><label><?php echo _l('task_control_step_assignee'); ?></label>
        <select name="step_assignee" class="selectpicker" data-width="100%" data-live-search="true"><option value=""><?php echo _l('task_control_same_as_main'); ?></option>
            <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m['staffid']; ?>"><?php echo html_escape($m['firstname'] . ' ' . $m['lastname']); ?></option><?php } ?>
        </select><small class="text-muted"><?php echo _l('task_control_step_assignee_hint'); ?></small></div>
    <button type="submit" class="btn btn-primary"><?php echo _l('task_control_create_tasks'); ?></button>
    <?php echo form_close(); ?>
</div></div></div></div></div></div>
<?php init_tail(); ?>
</body></html>
