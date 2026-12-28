<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$tid       = (int) $task->id;
$is_closed = in_array((int) $task->status, [5, TASK_CONTROL_STATUS_AWAITING], true);
?>
<div class="tw-mb-4" id="task-control-panel" style="border:1px solid #e5e7eb;border-radius:6px;padding:12px;background:#fafafa;">
    <?php if ($awaiting) { ?>
    <div class="alert alert-warning tw-mb-3" style="margin-bottom:10px;">
        <strong><i class="fa fa-hourglass-half"></i> <?php echo _l('task_control_status_awaiting'); ?></strong><br>
        <?php echo _l('task_control_awaiting_by', [html_escape($meta && $meta->completed_by ? task_control_staff_name($meta->completed_by) : _l('task_control_someone')), $meta && $meta->completed_at ? _dt($meta->completed_at) : '']); ?><br>
        <?php echo _l('task_control_to_confirm_by', html_escape(implode(', ', $confirmers))); ?>
        <?php if ($can_confirm) { ?>
        <div class="tw-mt-2">
            <button type="button" class="btn btn-success btn-sm" onclick="task_mark_as(5, <?php echo $tid; ?>)"><i class="fa fa-check"></i> <?php echo _l('task_control_confirm_button'); ?></button>
            <button type="button" class="btn btn-default btn-sm" onclick="$('#tc-sendback-box').toggle();"><?php echo _l('task_control_send_back_button'); ?></button>
            <div id="tc-sendback-box" style="display:none;margin-top:8px;">
                <textarea id="tc-sendback-reason" class="form-control" rows="2" placeholder="<?php echo e(_l('task_control_send_back_placeholder')); ?>"></textarea>
                <button type="button" class="btn btn-danger btn-sm tw-mt-2" onclick="tcAction('task_control/send_back/<?php echo $tid; ?>', {reason: $('#tc-sendback-reason').val()}, <?php echo $tid; ?>)"><?php echo _l('task_control_send_back_confirm'); ?></button>
            </div>
        </div>
        <?php } ?>
    </div>
    <?php } elseif ($meta && !empty($meta->send_back_reason) && (int) $task->status !== 5) { ?>
    <div class="alert alert-danger" style="margin-bottom:10px;">
        <strong><?php echo _l('task_control_sent_back_title'); ?></strong>
        <?php echo html_escape(task_control_staff_name($meta->sent_back_by)); ?>, <?php echo _dt($meta->sent_back_at); ?>:
        <?php echo html_escape($meta->send_back_reason); ?>
    </div>
    <?php } elseif ((int) $task->status === 5 && $meta && !empty($meta->confirmed_by)) { ?>
    <p class="text-success" style="margin-bottom:8px;"><i class="fa fa-check-circle"></i>
        <?php echo _l('task_control_confirmed_line', [html_escape(task_control_staff_name($meta->confirmed_by)), _dt($meta->confirmed_at)]); ?></p>
    <?php } ?>

    <?php if (!empty($open_deps)) { ?>
    <div class="alert alert-info" style="margin-bottom:10px;"><i class="fa fa-lock"></i>
        <?php echo _l('task_control_blocked_by_deps', html_escape(implode(', ', array_map(function ($d) { return '#' . $d->id . ' ' . $d->name; }, $open_deps)))); ?>
    </div>
    <?php } ?>

    <?php if ($parent) { ?>
    <p style="margin-bottom:8px;"><i class="fa fa-level-up"></i> <?php echo _l('task_control_subtask_of'); ?>
        <a href="<?php echo admin_url('tasks/view/' . $parent->id); ?>">#<?php echo (int) $parent->id; ?> <?php echo html_escape($parent->name); ?></a>
        <?php if ($can_manage) { ?><a href="#" class="text-muted" onclick="tcAction('task_control/unlink_subtask/<?php echo $tid; ?>', {}, <?php echo $tid; ?>); return false;">(<?php echo _l('task_control_unlink'); ?>)</a><?php } ?></p>
    <?php } ?>

    <h5 style="margin:0 0 6px;"><?php echo _l('task_control_subtasks'); ?></h5>
    <?php if (empty($subtasks)) { ?>
    <p class="text-muted" style="margin-bottom:6px;"><?php echo _l('task_control_no_subtasks'); ?></p>
    <?php } else { ?>
    <table class="table table-condensed" style="margin-bottom:6px;">
        <?php foreach ($subtasks as $st) { ?>
        <tr>
            <td><a href="<?php echo admin_url('tasks/view/' . $st->id); ?>">#<?php echo (int) $st->id; ?> <?php echo html_escape($st->name); ?></a></td>
            <td><?php echo format_task_status($st->status, true); ?></td>
            <td><?php echo $st->duedate ? _d($st->duedate) : ''; ?></td>
        </tr>
        <?php } ?>
    </table>
    <?php } ?>
    <?php if ($can_manage && !$is_closed) { ?>
    <a href="#" onclick="$('#tc-sub-form').toggle(); return false;"><i class="fa fa-plus"></i> <?php echo _l('task_control_add_subtask'); ?></a>
    <div id="tc-sub-form" style="display:none;margin-top:8px;">
        <div class="row">
            <div class="col-md-6"><input type="text" id="tc-sub-name" class="form-control tw-mb-2" placeholder="<?php echo e(_l('task_control_field_name')); ?>"></div>
            <div class="col-md-3">
                <select id="tc-sub-assignee" class="form-control tw-mb-2">
                    <option value=""><?php echo _l('task_control_field_assignee'); ?></option>
                    <?php foreach ($members as $m) { ?><option value="<?php echo (int) $m->staffid; ?>"><?php echo html_escape($m->firstname . ' ' . $m->lastname); ?></option><?php } ?>
                </select>
            </div>
            <div class="col-md-3"><input type="text" id="tc-sub-due" class="form-control datepicker tw-mb-2" placeholder="<?php echo e(_l('task_control_field_due')); ?>" autocomplete="off"></div>
        </div>
        <input type="text" id="tc-sub-desc" class="form-control tw-mb-2" placeholder="<?php echo e(_l('task_control_field_description')); ?>">
        <button type="button" class="btn btn-primary btn-sm" onclick="tcAction('task_control/add_subtask/<?php echo $tid; ?>', {name: $('#tc-sub-name').val(), assignee: $('#tc-sub-assignee').val(), duedate: $('#tc-sub-due').val(), description: $('#tc-sub-desc').val()}, <?php echo $tid; ?>)"><?php echo _l('task_control_add_subtask_button'); ?></button>
    </div>
    <?php } ?>

    <h5 style="margin:12px 0 6px;"><?php echo _l('task_control_waits_for'); ?></h5>
    <?php if (empty($deps)) { ?>
    <p class="text-muted" style="margin-bottom:6px;"><?php echo _l('task_control_no_deps'); ?></p>
    <?php } else { ?>
    <ul class="list-unstyled" style="margin-bottom:6px;">
        <?php foreach ($deps as $d) { ?>
        <li><a href="<?php echo admin_url('tasks/view/' . $d->id); ?>">#<?php echo (int) $d->id; ?> <?php echo html_escape($d->name); ?></a>
            <?php echo format_task_status($d->status, true); ?>
            <?php if ($can_manage) { ?><a href="#" class="text-danger" onclick="tcAction('task_control/remove_dependency/<?php echo (int) $d->dep_id; ?>', {}, <?php echo $tid; ?>); return false;"><i class="fa fa-times"></i></a><?php } ?></li>
        <?php } ?>
    </ul>
    <?php } ?>
    <?php if ($can_manage && !empty($candidates)) { ?>
    <div class="form-inline">
        <select id="tc-dep-select" class="form-control" style="max-width:70%;">
            <option value=""><?php echo _l('task_control_pick_task'); ?></option>
            <?php foreach ($candidates as $c) { ?><option value="<?php echo (int) $c->id; ?>">#<?php echo (int) $c->id; ?> <?php echo html_escape(mb_substr($c->name, 0, 70)); ?></option><?php } ?>
        </select>
        <button type="button" class="btn btn-default btn-sm" onclick="tcAction('task_control/add_dependency/<?php echo $tid; ?>', {depends_on: $('#tc-dep-select').val()}, <?php echo $tid; ?>)"><?php echo _l('task_control_add_dependency'); ?></button>
    </div>
    <?php } ?>

    <h5 style="margin:12px 0 6px;"><?php echo _l('task_control_activity'); ?> <small class="text-muted">(<?php echo count($log); ?>)</small></h5>
    <?php if (empty($log)) { ?>
    <p class="text-muted" style="margin-bottom:0;"><?php echo _l('task_control_no_activity'); ?></p>
    <?php } else { ?>
    <ul class="list-unstyled" id="tc-log" style="margin-bottom:0;font-size:12px;max-height:300px;overflow-y:auto;">
        <?php foreach ($log as $l) { ?>
        <li style="padding:3px 0;border-bottom:1px solid #eee;">
            <span class="text-muted"><?php echo _dt($l->date_added); ?></span> -
            <strong><?php echo html_escape($l->staff_id ? task_control_staff_name($l->staff_id) : _l('task_control_system')); ?></strong>
            <?php echo html_escape($l->description); ?>
        </li>
        <?php } ?>
    </ul>
    <?php } ?>

    <?php if (!empty($due_log)) { ?>
    <h5 style="margin:12px 0 6px;"><?php echo _l('task_control_due_history'); ?></h5>
    <ul class="list-unstyled text-muted" style="margin-bottom:0;font-size:12px;">
        <?php foreach ($due_log as $l) { ?>
        <li><?php echo _d($l->old_due); ?> &rarr; <?php echo _d($l->new_due); ?> - <?php echo html_escape($l->reason); ?> (<?php echo html_escape(task_control_staff_name($l->changed_by)); ?>, <?php echo _dt($l->date_changed); ?>)</li>
        <?php } ?>
    </ul>
    <?php } ?>
</div>
