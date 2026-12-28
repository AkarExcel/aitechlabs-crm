<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-12">
<div class="panel_s"><div class="panel-body">
    <h4><?php echo _l('task_control_awaiting_menu'); ?></h4>
    <p class="text-muted"><?php echo _l('task_control_awaiting_intro'); ?></p>
    <hr class="hr-panel-heading">
    <h5><?php echo _l('task_control_to_confirm_title'); ?> (<?php echo count($to_confirm); ?>)</h5>
    <?php if (empty($to_confirm)) { ?><p class="text-muted"><?php echo _l('task_control_nothing_to_confirm'); ?></p><?php } else { ?>
    <table class="table"><thead><tr><th><?php echo _l('task'); ?></th><th><?php echo _l('task_control_completed_by'); ?></th><th><?php echo _l('task_control_completed_on'); ?></th><th><?php echo _l('task_control_due'); ?></th></tr></thead><tbody>
    <?php foreach ($to_confirm as $t) { ?>
        <tr><td><a href="<?php echo admin_url('tasks/view/' . $t->id); ?>">#<?php echo (int) $t->id; ?> <?php echo html_escape($t->name); ?></a></td>
            <td><?php echo html_escape($t->completed_by ? task_control_staff_name($t->completed_by) : '-'); ?></td>
            <td><?php echo $t->completed_at ? _dt($t->completed_at) : '-'; ?></td><td><?php echo $t->duedate ? _d($t->duedate) : '-'; ?></td></tr>
    <?php } ?></tbody></table><?php } ?>
    <h5 class="tw-mt-4"><?php echo _l('task_control_waiting_title'); ?> (<?php echo count($waiting); ?>)</h5>
    <?php if (empty($waiting)) { ?><p class="text-muted"><?php echo _l('task_control_nothing_waiting'); ?></p><?php } else { ?>
    <table class="table"><thead><tr><th><?php echo _l('task'); ?></th><th><?php echo _l('task_control_to_confirm_by_label'); ?></th><th><?php echo _l('task_control_completed_on'); ?></th></tr></thead><tbody>
    <?php foreach ($waiting as $t) { ?>
        <tr><td><a href="<?php echo admin_url('tasks/view/' . $t->id); ?>">#<?php echo (int) $t->id; ?> <?php echo html_escape($t->name); ?></a></td>
            <td><?php echo html_escape(implode(', ', array_map('task_control_staff_name', task_control_confirmer_ids($t)))); ?></td>
            <td><?php echo $t->completed_at ? _dt($t->completed_at) : '-'; ?></td></tr>
    <?php } ?></tbody></table><?php } ?>
</div></div>
</div></div></div></div>
<?php init_tail(); ?>
</body></html>
