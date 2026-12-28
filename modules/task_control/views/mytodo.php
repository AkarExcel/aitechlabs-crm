<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_css'); $this->load->view(TASK_CONTROL_MODULE . '/_todo_css'); ?>
<?php
$chips = ['open' => ['task_control_todo_f_open', $counts->open_n, ''], 'today' => ['task_control_todo_f_today', $counts->today_n, ''], 'overdue' => ['task_control_todo_f_overdue', $counts->overdue_n, 'warn'],
    'week' => ['task_control_todo_f_week', $counts->week_n, ''], 'nodate' => ['task_control_todo_f_nodate', $counts->nodate_n, ''], 'managers' => ['task_control_todo_f_managers', $counts->managers_n, ''], 'done' => ['task_control_todo_f_done', $counts->done_n, '']];
$pri = task_control_todo_priorities();
?>
<div id="wrapper"><div class="content"><div class="tc-wrap td-wrap">
    <div class="tc-head">
        <div><h4><?php echo _l('task_control_todo_menu'); ?></h4><div class="tc-sub"><?php echo _l('task_control_todo_sub'); ?></div></div>
        <?php if ($can_assign) { ?><a href="<?php echo admin_url('task_control/mytodo/assigned'); ?>" class="btn btn-default"><i class="fa fa-people-arrows"></i> <?php echo _l('task_control_todo_give'); ?></a><?php } ?>
    </div>

    <div class="td-add">
        <div class="row-fields">
            <div><label><?php echo _l('task_control_todo_item'); ?></label><input type="text" id="td-new-text" class="form-control" maxlength="2000" placeholder="<?php echo e(_l('task_control_todo_placeholder')); ?>"></div>
            <div><label><?php echo _l('task_control_due'); ?></label><input type="date" id="td-new-due" class="form-control"></div>
            <div><label><?php echo _l('task_control_todo_priority'); ?></label><select id="td-new-pri" class="form-control"><?php foreach ($pri as $k => $l) { ?><option value="<?php echo $k; ?>" <?php echo $k === 2 ? 'selected' : ''; ?>><?php echo $l; ?></option><?php } ?></select></div>
            <div><label><?php echo _l('task_control_todo_labels'); ?></label><input type="text" id="td-new-labels" class="form-control" maxlength="120" placeholder="<?php echo e(_l('task_control_todo_labels_hint')); ?>"></div>
            <div><button type="button" class="btn btn-primary" id="td-add-btn"><i class="fa fa-plus"></i> <?php echo _l('task_control_todo_add'); ?></button></div>
        </div>
        <div style="margin-top:6px;"><a href="#" id="td-steps-toggle"><?php echo _l('task_control_todo_with_steps'); ?></a>
            <textarea id="td-new-steps" class="form-control" rows="3" style="display:none;margin-top:6px;" placeholder="<?php echo e(_l('task_control_todo_steps_hint')); ?>"></textarea></div>
    </div>

    <div class="td-chips" id="td-chips">
        <?php foreach ($chips as $k => $c) { ?><a href="#" data-filter="<?php echo $k; ?>" class="<?php echo $filter === $k ? 'on' : ''; ?> <?php echo $c[2]; ?>"><?php echo _l($c[0]); ?> <span class="n" data-count="<?php echo $k; ?>"><?php echo (int) $c[1]; ?></span></a><?php } ?>
    </div>
    <div class="td-toolbar">
        <input type="text" id="td-q" class="form-control" placeholder="<?php echo e(_l('task_control_todo_search')); ?>" style="min-width:220px;">
        <select id="td-from" class="form-control" title="<?php echo e(_l('task_control_todo_added_by')); ?>"><option value=""><?php echo _l('task_control_todo_from_everyone'); ?></option>
            <option value="self" <?php echo $from === 'self' ? 'selected' : ''; ?>><?php echo _l('task_control_todo_from_myself'); ?> (<?php echo (int) $givers['self']['open']; ?>)</option>
            <?php foreach ($givers['givers'] as $g) { ?><option value="<?php echo (int) $g['id']; ?>" <?php echo $from === (string) $g['id'] ? 'selected' : ''; ?>><?php echo html_escape($g['name']); ?> (<?php echo (int) $g['open']; ?>)</option><?php } ?></select>
        <select id="td-label" class="form-control"><option value=""><?php echo _l('task_control_todo_all_labels'); ?></option><?php foreach ($labels as $l) { ?><option value="<?php echo html_escape($l); ?>">#<?php echo html_escape($l); ?></option><?php } ?></select>
    </div>
    <div class="td-list" id="td-list"></div>
    <div class="text-center" style="margin:12px;"><button type="button" class="btn btn-default" id="td-more" style="display:none;"><?php echo _l('load_more'); ?></button></div>
</div></div></div>

<div class="modal fade" id="td-edit" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><?php echo _l('task_control_todo_edit'); ?></h4></div>
    <div class="modal-body">
        <input type="hidden" id="td-e-id">
        <div class="alert alert-info" id="td-e-given" style="display:none;"><?php echo _l('task_control_todo_given_locked'); ?></div>
        <div class="form-group"><label><?php echo _l('task_control_todo_item'); ?></label><textarea id="td-e-text" class="form-control" rows="3" maxlength="2000"></textarea></div>
        <div class="row"><div class="col-sm-6"><div class="form-group"><label><?php echo _l('task_control_due'); ?></label><input type="date" id="td-e-due" class="form-control"></div></div>
            <div class="col-sm-6"><div class="form-group"><label><?php echo _l('task_control_todo_priority'); ?></label><select id="td-e-pri" class="form-control"><?php foreach ($pri as $k => $l) { ?><option value="<?php echo $k; ?>"><?php echo $l; ?></option><?php } ?></select></div></div></div>
        <div class="form-group"><label><?php echo _l('task_control_todo_labels'); ?></label><input type="text" id="td-e-labels" class="form-control" maxlength="120"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal"><?php echo _l('close'); ?></button><button type="button" class="btn btn-primary" id="td-e-save"><?php echo _l('save'); ?></button></div>
</div></div></div>

<?php init_tail(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_todo_js', ['mode' => 'mine', 'filter' => $filter]); ?>
</body></html>
