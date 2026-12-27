<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$statusObj       = get_task_status_by_id($task->status);
$statusColor     = $statusObj['color'] ?? '#64748b';
$priorityColor   = task_priority_color($task->priority);
$priorityName    = task_priority($task->priority);
$isComplete      = (int) $task->status === Tasks_model::STATUS_COMPLETE;
$isOverdue       = !empty($task->duedate) && $task->duedate < date('Y-m-d') && !$isComplete;
$canChangeStatus = ($task->current_user_is_assigned || staff_can('edit', 'tasks') || $task->current_user_is_creator);
$canEdit         = staff_can('edit', 'tasks');
$canManageUsers  = ($canEdit || ($task->current_user_is_creator && staff_can('create', 'tasks')));
$isAssigned      = $task->current_user_is_assigned;
$checklistTotal  = count($task->checklist_items);
$checklistDone   = count(array_filter($task->checklist_items, function ($item) {
    return $item['finished'] == 1;
}));
?>
<div class="modal-header task-single-header cu-modal-header"
    data-task-single-id="<?= e($task->id); ?>"
    data-status="<?= e($task->status); ?>">
    <div class="cu-modal-header-left">
        <?php if ($this->input->get('opened_from_lead_id')) { ?>
        <a href="#"
            onclick="init_lead(<?= (int) $this->input->get('opened_from_lead_id', false); ?>); return false;"
            class="cu-header-icon-btn" data-placement="bottom" data-toggle="tooltip"
            data-title="<?= e(_l('back_to_lead')); ?>">
            <i class="fa fa-tty" aria-hidden="true"></i>
        </a>
        <?php } ?>

        <div class="cu-modal-breadcrumbs">
            <span class="cu-task-id-badge" title="Task ID">
                #<?= e($task->id); ?>
            </span>
            <?php if (!empty($task->rel_id)) {
                $task_rel_data  = get_relation_data($task->rel_type, $task->rel_id);
                $task_rel_value = get_relation_values($task_rel_data, $task->rel_type);
                ?>
            <span class="cu-crumb-sep">/</span>
            <a href="<?= e($task_rel_value['link']); ?>" target="_blank" class="cu-crumb-link">
                <?= e($task_rel_value['name']); ?>
            </a>
            <?php if ($task->rel_type == 'project' && $task->milestone != 0) {
                $milestones = get_project_milestones($task->rel_id);
                ?>
            <span class="cu-crumb-sep">/</span>
            <?php if ($canEdit && count($milestones) > 1) { ?>
            <span class="task-single-menu task-menu-milestones">
                <span class="trigger pointer manual-popover cu-crumb-milestone">
                    <i class="fa-solid fa-flag-checkered tw-mr-1"></i><?= e($task->milestone_name); ?>
                </span>
                <span class="content-menu hide">
                    <ul>
                        <?php foreach ($milestones as $milestone) { ?>
                        <?php if ($task->milestone != $milestone['id']) { ?>
                        <li>
                            <a href="#" onclick="task_change_milestone(<?= e($milestone['id']); ?>,<?= e($task->id); ?>); return false;">
                                <?= e($milestone['name']); ?>
                            </a>
                        </li>
                        <?php } ?>
                        <?php } ?>
                    </ul>
                </span>
            </span>
            <?php } else { ?>
            <span class="cu-crumb-milestone"><?= e($task->milestone_name); ?></span>
            <?php } ?>
            <?php } ?>
            <?php } ?>

            <?php if ($task->is_public == 0) { ?>
            <span class="cu-private-pill">
                <i class="fa-solid fa-lock"></i>
                <span><?= _l('task_is_private'); ?></span>
                <?php if ($canEdit) { ?>
                <a href="#" onclick="make_task_public(<?= e($task->id); ?>); return false;">
                    <?= _l('task_view_make_public'); ?>
                </a>
                <?php } ?>
            </span>
            <?php } ?>
        </div>
    </div>

    <div class="cu-modal-header-right">
        <?php if ($task->billed == 0) {
            if (!$this->tasks_model->is_timer_started($task->id)) { ?>
        <span <?php if (!$isAssigned) { ?> data-toggle="tooltip" data-title="<?= e(_l('task_start_timer_only_assignee')); ?>" <?php } ?>>
            <a href="#"
                class="btn btn-xs <?= !$isAssigned || $isComplete ? 'btn-default disabled' : 'cu-timer-start-btn'; ?>"
                onclick="timer_action(this, <?= e($task->id); ?>); return false;">
                <i class="fa-regular fa-clock"></i>
                <span><?= _l('task_start_timer'); ?></span>
            </a>
        </span>
        <?php } else { ?>
        <a href="#" data-toggle="popover"
            data-placement="bottom"
            data-html="true" data-trigger="manual"
            data-title="<?= e(_l('note')); ?>"
            data-content='<?= render_textarea('timesheet_note'); ?><button type="button" onclick="timer_action(this, <?= e($task->id); ?>, <?= $this->tasks_model->get_last_timer($task->id)->id; ?>);" class="btn btn-primary btn-sm"><?= _l('save'); ?></button>'
            class="btn btn-xs btn-danger cu-timer-stop-btn<?= !$isAssigned ? ' disabled' : ''; ?>"
            onclick="return false;">
            <i class="fa-solid fa-stop"></i>
            <span><?= _l('task_stop_timer'); ?></span>
        </a>
        <?php }
        } ?>

        <div class="task-single-menu task-menu-options cu-header-menu">
            <div class="content-menu hide">
                <ul>
                    <?php if ($canEdit) { ?>
                    <li>
                        <a href="#" onclick="edit_task(<?= e($task->id); ?>); return false;">
                            <?= _l('task_single_edit'); ?>
                        </a>
                    </li>
                    <?php } ?>
                    <?php if (staff_can('create', 'tasks')) {
                        $copy_template = '';
                        if (count($task->assignees) > 0) {
                            $copy_template .= "<div class='checkbox'><input type='checkbox' name='copy_task_assignees' id='copy_task_assignees' checked><label for='copy_task_assignees'>" . _l('task_single_assignees') . '</label></div>';
                        }
                        if (count($task->followers) > 0) {
                            $copy_template .= "<div class='checkbox'><input type='checkbox' name='copy_task_followers' id='copy_task_followers' checked><label for='copy_task_followers'>" . _l('task_single_followers') . '</label></div>';
                        }
                        if (count($task->checklist_items) > 0) {
                            $copy_template .= "<div class='checkbox'><input type='checkbox' name='copy_task_checklist_items' id='copy_task_checklist_items' checked><label for='copy_task_checklist_items'>" . _l('task_checklist_items') . '</label></div>';
                        }
                        if (count($task->attachments) > 0) {
                            $copy_template .= "<div class='checkbox'><input type='checkbox' name='copy_task_attachments' id='copy_task_attachments'><label for='copy_task_attachments'>" . _l('task_view_attachments') . '</label></div>';
                        }
                        $copy_template .= '<p>' . _l('task_status') . '</p>';
                        $task_copy_statuses = hooks()->apply_filters('task_copy_statuses', $task_statuses);
                        foreach ($task_copy_statuses as $copy_status) {
                            $copy_template .= "<div class='radio'><input type='radio' value='" . $copy_status['id'] . "' name='copy_task_status' id='copy_task_status_" . $copy_status['id'] . "'" . ($copy_status['id'] == hooks()->apply_filters('copy_task_default_status', 1) ? ' checked' : '') . "><label for='copy_task_status_" . $copy_status['id'] . "'>" . e($copy_status['name']) . '</label></div>';
                        }
                        $copy_template .= "<div class='text-center'><button type='button' data-task-copy-from='" . $task->id . "' class='btn btn-success copy_task_action'>" . _l('copy_task_confirm') . '</button></div>';
                        ?>
                    <li>
                        <a href="#" onclick="return false;" data-placement="bottom" data-toggle="popover"
                            data-content="<?= htmlspecialchars($copy_template); ?>"
                            data-html="true"><?= _l('task_copy'); ?></a>
                    </li>
                    <?php } ?>
                    <?php if (staff_can('delete', 'tasks')) { ?>
                    <li>
                        <a href="<?= admin_url('tasks/delete_task/' . $task->id); ?>" class="_delete task-delete">
                            <?= _l('task_single_delete'); ?>
                        </a>
                    </li>
                    <?php } ?>
                </ul>
            </div>
            <?php if (staff_can('delete', 'tasks') || $canEdit || staff_can('create', 'tasks')) { ?>
            <a href="#" onclick="return false;" class="trigger manual-popover cu-header-icon-btn" title="<?= e(_l('actions')); ?>">
                <i class="fa-solid fa-ellipsis"></i>
            </a>
            <?php } ?>
        </div>

        <button type="button" class="close cu-modal-close" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
</div>

<div class="modal-body cu-modal-body">
    <input id="taskid" type="hidden" value="<?= e($task->id); ?>">
    <div class="cu-split-pane">
        <!-- LEFT PRIMARY WORKSPACE -->
        <div class="task-single-col-left cu-pane-left">
            <?php if (total_rows(db_prefix() . 'taskstimers', ['end_time' => null, 'staff_id !=' => get_staff_user_id(), 'task_id' => $task->id]) > 0) {
                $startedTimers = $this->tasks_model->get_timers($task->id, ['staff_id !=' => get_staff_user_id(), 'end_time' => null]);
                $usersWorking  = '';
                foreach ($startedTimers as $t) {
                    $usersWorking .= '<b>' . e(get_staff_full_name($t['staff_id'])) . '</b>, ';
                }
                $usersWorking = rtrim($usersWorking, ', '); ?>
            <div class="alert alert-info tw-mb-3">
                <?= _l((count($startedTimers) == 1 ? 'task_users_working_on_tasks_single' : 'task_users_working_on_tasks_multiple'), $usersWorking); ?>
            </div>
            <?php } ?>

            <?php if ($task->billed == 1) { ?>
            <div class="alert alert-success tw-mb-3">
                <?= _l('task_is_billed', '<a href="' . admin_url('invoices/list_invoices/' . $task->invoice_id) . '" class="alert-link" target="_blank">' . e(format_invoice_number($task->invoice_id))) . '</a>'; ?>
            </div>
            <?php } ?>

            <!-- Status Pill + Complete Toggle + Priority Flag -->
            <div class="cu-task-status-bar">
                <div class="cu-status-pill-group">
                    <?php if ($canChangeStatus) { ?>
                    <span class="task-single-menu task-menu-status">
                        <button type="button" class="trigger manual-popover cu-status-pill-btn" style="background:<?= e($statusColor); ?>;">
                            <span class="cu-status-pill-label"><?= e(format_task_status($task->status, true, true)); ?></span>
                            <i class="fa-solid fa-chevron-down"></i>
                        </button>
                        <span class="content-menu hide">
                            <ul>
                                <?php
                                $task_single_mark_as_statuses = hooks()->apply_filters('task_single_mark_as_statuses', $task_statuses);
                                foreach ($task_single_mark_as_statuses as $status) {
                                    if ($task->status != $status['id']) { ?>
                                <li>
                                    <a href="#" onclick="task_mark_as(<?= e($status['id']); ?>,<?= e($task->id); ?>); return false;" class="tw-block">
                                        <span class="cu-status-dot tw-mr-1.5" style="background:<?= e($status['color']); ?>;"></span>
                                        <?= e(_l('task_mark_as', $status['name'])); ?>
                                    </a>
                                </li>
                                <?php }
                                } ?>
                            </ul>
                        </span>
                    </span>
                    <?php } else { ?>
                    <span class="cu-status-pill-btn" style="background:<?= e($statusColor); ?>;">
                        <?= e(format_task_status($task->status, true, true)); ?>
                    </span>
                    <?php } ?>

                    <?php if (!$isComplete && $canChangeStatus) { ?>
                    <a href="#" class="cu-complete-chip" id="task-single-mark-complete-btn" autocomplete="off"
                        data-loading-text="<?= e(_l('wait_text')); ?>"
                        onclick="mark_complete(<?= e($task->id); ?>); return false;"
                        data-toggle="tooltip" title="<?= e(_l('task_single_mark_as_complete')); ?>">
                        <i class="fa-solid fa-check"></i>
                    </a>
                    <?php } elseif ($isComplete && $canChangeStatus) { ?>
                    <a href="#" class="cu-complete-chip is-done" id="task-single-unmark-complete-btn" autocomplete="off"
                        data-loading-text="<?= e(_l('wait_text')); ?>"
                        onclick="unmark_complete(<?= e($task->id); ?>); return false;"
                        data-toggle="tooltip" title="<?= e(_l('task_unmark_as_complete')); ?>">
                        <i class="fa-solid fa-check"></i>
                    </a>
                    <?php } ?>
                </div>

                <!-- Priority Flag -->
                <?php if ($canEdit && !$isComplete) { ?>
                <span class="task-single-menu task-menu-priority">
                    <button type="button" class="trigger manual-popover cu-priority-pill" style="color:<?= e($priorityColor); ?>;">
                        <i class="fa-solid fa-flag"></i>
                        <span><?= e($priorityName); ?></span>
                    </button>
                    <span class="content-menu hide">
                        <ul>
                            <?php foreach (get_tasks_priorities() as $priority) { ?>
                            <?php if ($task->priority != $priority['id']) { ?>
                            <li>
                                <a href="#" onclick="task_change_priority(<?= e($priority['id']); ?>,<?= e($task->id); ?>); return false;" class="tw-block">
                                    <i class="fa-solid fa-flag tw-mr-1.5" style="color:<?= e($priority['color']); ?>;"></i>
                                    <?= e($priority['name']); ?>
                                </a>
                            </li>
                            <?php } ?>
                            <?php } ?>
                        </ul>
                    </span>
                </span>
                <?php } else { ?>
                <span class="cu-priority-pill" style="color:<?= e($priorityColor); ?>;">
                    <i class="fa-solid fa-flag"></i>
                    <span><?= e($priorityName); ?></span>
                </span>
                <?php } ?>

                <?php if ($task->recurring == 1) { ?>
                <span class="label label-info"><?= _l('recurring_task'); ?></span>
                <?php } ?>
            </div>

            <!-- Inline Editable Task Title -->
            <div class="cu-modal-title-wrap">
                <h2 class="cu-modal-title<?= $isComplete ? ' is-complete' : ''; ?><?= $canEdit ? ' is-editable' : ''; ?>"
                    id="cu-modal-task-title"
                    <?php if ($canEdit) { ?>title="Click to rename task"<?php } ?>>
                    <?= e($task->name); ?>
                </h2>
                <?php if ($canEdit) { ?>
                <input type="text"
                       id="cu-modal-task-title-input"
                       class="cu-modal-title-input hide"
                       value="<?= e($task->name); ?>"
                       data-task-id="<?= e($task->id); ?>" />
                <?php } ?>
            </div>

            <!-- ClickUp 2-Column Properties Grid -->
            <div class="cu-props-grid">
                <!-- Assignees -->
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-regular fa-user"></i>
                        <span><?= _l('task_single_assignees'); ?></span>
                    </div>
                    <div class="cu-prop-value">
                        <div class="task_users_wrapper cu-inline-users">
                            <?php if (count($task->assignees) === 0) { ?>
                            <span class="tw-text-neutral-400 tw-text-sm"><?= _l('task_no_assignees'); ?></span>
                            <?php } else {
                                foreach ($task->assignees as $assignee) {
                                    $_remove_assigne = '';
                                    if ($canManageUsers) {
                                        $_remove_assigne = '<a href="#" class="remove-task-user text-danger" onclick="remove_assignee(' . $assignee['id'] . ',' . $task->id . '); return false;"><i class="fa fa-times"></i></a>';
                                    }
                                    echo '<div class="task-user cu-avatar-chip" data-toggle="tooltip" data-title="' . e($assignee['full_name']) . '">
                                            <a href="' . admin_url('profile/' . $assignee['assigneeid']) . '" target="_blank">'
                                            . staff_profile_image($assignee['assigneeid'], ['staff-profile-image-small'])
                                            . '</a>' . $_remove_assigne . '</div>';
                                }
                            } ?>
                        </div>
                        <?php if ($canManageUsers) { ?>
                        <div class="simple-bootstrap-select cu-inline-select-add">
                            <select data-width="150px"
                                <?php if ($task->rel_type == 'project') { ?>
                                data-live-search-placeholder="<?= e(_l('search_project_members')); ?>"
                                <?php } ?>
                                data-task-id="<?= e($task->id); ?>"
                                id="add_task_assignees"
                                class="text-muted task-action-select selectpicker" name="select-assignees" data-live-search="true"
                                title="+ Add"
                                data-none-selected-text="+ Add">
                                <?php
                                foreach ($staff as $assignee) {
                                    if (!in_array($assignee['staffid'], $task->assignees_ids)) {
                                        if ($task->rel_type == 'project'
                                            && total_rows(db_prefix() . 'project_members', ['project_id' => $task->rel_id, 'staff_id' => $assignee['staffid']]) == 0) {
                                            continue;
                                        }
                                        echo '<option value="' . e($assignee['staffid']) . '">' . e($assignee['full_name']) . '</option>';
                                    }
                                } ?>
                            </select>
                        </div>
                        <?php } ?>
                    </div>
                </div>

                <!-- Dates -->
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-regular fa-calendar"></i>
                        <span>Dates</span>
                    </div>
                    <div class="cu-prop-value cu-dates-pair">
                        <span class="task-single-inline-wrap cu-date-chip">
                            <span class="cu-date-prefix">Start</span>
                            <?php if ($canEdit && $task->status != 5) { ?>
                            <input name="startdate" tabindex="-1"
                                value="<?= e(_d($task->startdate)); ?>"
                                id="task-single-startdate"
                                class="task-info-inline-input-edit datepicker pointer task-single-inline-field">
                            <?php } else { ?>
                            <span><?= e(_d($task->startdate)); ?></span>
                            <?php } ?>
                        </span>
                        <span class="tw-text-neutral-400">&rarr;</span>
                        <span class="task-single-inline-wrap cu-date-chip<?= $isOverdue ? ' is-overdue' : ''; ?><?= !$task->duedate && staff_cant('edit', 'tasks') ? ' hide' : ''; ?>"
                            <?= !$task->duedate ? ' style="opacity:0.65"' : ''; ?>>
                            <span class="cu-date-prefix">Due</span>
                            <?php if ($canEdit && $task->status != 5) { ?>
                            <input name="duedate" tabindex="-1"
                                value="<?= e(_d($task->duedate)); ?>"
                                placeholder="Set date"
                                id="task-single-duedate"
                                class="task-info-inline-input-edit datepicker pointer task-single-inline-field"
                                autocomplete="off"
                                <?= $project_deadline ? ' data-date-end-date="' . e($project_deadline) . '"' : ''; ?>>
                            <?php } else { ?>
                            <span><?= e($task->duedate ? _d($task->duedate) : '—'); ?></span>
                            <?php } ?>
                        </span>
                    </div>
                </div>

                <!-- Time Tracked -->
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-regular fa-clock"></i>
                        <span>Time Tracked</span>
                    </div>
                    <div class="cu-prop-value">
                        <span class="cu-time-total">
                            <?= e(seconds_to_time_format($this->tasks_model->calc_task_total_time($task->id))); ?>
                        </span>
                        <?php if ($isAssigned || total_rows(db_prefix() . 'taskstimers', ['task_id' => $task->id, 'staff_id' => get_staff_user_id()]) > 0) { ?>
                        <span class="cu-time-mine" title="<?= e(_l('task_user_logged_time')); ?>">
                            (You: <?= e(seconds_to_time_format($this->tasks_model->calc_task_total_time($task->id, ' AND staff_id=' . get_staff_user_id()))); ?>)
                        </span>
                        <?php } ?>
                        <button type="button" class="cu-mini-link-btn" onclick="slideToggle('#task_single_timesheets'); return false;">
                            <i class="fa-solid fa-list-ul"></i> Timesheets
                        </button>
                        <?php if (staff_can('create', 'tasks') && count($task->timesheets) > 0) { ?>
                        <button type="button" class="cu-mini-link-btn" onclick="task_tracking_stats(<?= e($task->id); ?>); return false;">
                            <i class="fa-solid fa-chart-bar"></i> Stats
                        </button>
                        <?php } ?>
                    </div>
                </div>

                <!-- Followers -->
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-regular fa-eye"></i>
                        <span><?= _l('task_single_followers'); ?></span>
                    </div>
                    <div class="cu-prop-value">
                        <div class="task_users_wrapper cu-inline-users">
                            <?php if (count($task->followers) === 0) { ?>
                            <span class="tw-text-neutral-400 tw-text-sm"><?= _l('task_no_followers'); ?></span>
                            <?php } else {
                                foreach ($task->followers as $follower) {
                                    $_remove_follower = '';
                                    if ($canManageUsers) {
                                        $_remove_follower = '<a href="#" class="remove-task-user text-danger" onclick="remove_follower(' . $follower['id'] . ',' . $task->id . '); return false;"><i class="fa fa-times"></i></a>';
                                    }
                                    echo '<span class="task-user cu-avatar-chip" data-toggle="tooltip" data-title="' . e($follower['full_name']) . '">
                                            <a href="' . admin_url('profile/' . $follower['followerid']) . '" target="_blank">'
                                            . staff_profile_image($follower['followerid'], ['staff-profile-image-small'])
                                            . '</a>' . $_remove_follower . '</span>';
                                }
                            } ?>
                        </div>
                        <?php if ($canManageUsers) { ?>
                        <div class="simple-bootstrap-select cu-inline-select-add">
                            <select data-width="140px"
                                data-task-id="<?= e($task->id); ?>"
                                class="text-muted selectpicker task-action-select" name="select-followers" data-live-search="true"
                                title="+ Follow"
                                data-none-selected-text="+ Follow">
                                <?php foreach ($staff as $follower) {
                                    if (!in_array($follower['staffid'], $task->followers_ids)) {
                                        echo '<option value="' . e($follower['staffid']) . '">' . e($follower['full_name']) . '</option>';
                                    }
                                } ?>
                            </select>
                        </div>
                        <?php } ?>
                    </div>
                </div>

                <!-- Tags -->
                <div class="cu-prop-row cu-prop-row-full">
                    <div class="cu-prop-label">
                        <i class="fa-solid fa-tag"></i>
                        <span><?= _l('tags'); ?></span>
                    </div>
                    <div class="cu-prop-value">
                        <?php if (staff_can('create', 'tasks') || $canEdit) { ?>
                        <div id="inputTagsWrapper" class="taskSingleTasks task-info-tags-edit cu-tags-inline">
                            <input type="text" class="tagsinput" id="taskTags"
                                data-taskid="<?= e($task->id); ?>"
                                value="<?= prep_tags_input(get_tags_in($task->id, 'task')); ?>"
                                data-role="tagsinput">
                        </div>
                        <?php } else { ?>
                        <?= render_tags(get_tags_in($task->id, 'task')); ?>
                        <?php } ?>
                    </div>
                </div>

                <?php if ($task->current_user_is_creator || $canEdit) { ?>
                <!-- Billing & Rate -->
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-solid fa-dollar-sign"></i>
                        <span><?= _l('task_billable'); ?></span>
                    </div>
                    <div class="cu-prop-value tw-text-sm">
                        <span><?= $task->billable == 1 ? _l('task_billable_yes') : _l('task_billable_no'); ?></span>
                        <?php if ($task->billable == 1) { ?>
                        <span class="tw-text-neutral-500">(<?= $task->billed == 1 ? _l('task_billed_yes') : _l('task_billed_no'); ?>)</span>
                        <?php } ?>
                        <span class="tw-text-neutral-400 tw-mx-1">&middot;</span>
                        <span class="tw-text-neutral-600">
                            <?= _l('task_hourly_rate'); ?>:
                            <?php if ($task->rel_type == 'project' && $task->project_data->billing_type == 2) {
                                echo e(app_format_number($task->project_data->project_rate_per_hour));
                            } else {
                                echo e(app_format_number($task->hourly_rate));
                            } ?>
                        </span>
                    </div>
                </div>
                <?php } ?>

                <?php if ($task->status == Tasks_model::STATUS_COMPLETE) { ?>
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-solid fa-circle-check"></i>
                        <span><?= _l('task_single_finished'); ?></span>
                    </div>
                    <div class="cu-prop-value tw-text-sm">
                        <span data-toggle="tooltip" data-title="<?= e(_dt($task->datefinished)); ?>">
                            <?= e(time_ago($task->datefinished)); ?>
                        </span>
                    </div>
                </div>
                <?php } ?>

                <?php foreach (get_custom_fields('tasks') as $field) {
                    $value = get_custom_field_value($task->id, $field['id'], 'tasks');
                    if ($value == '') {
                        continue;
                    } ?>
                <div class="cu-prop-row">
                    <div class="cu-prop-label">
                        <i class="fa-regular fa-circle"></i>
                        <span><?= e($field['name']); ?></span>
                    </div>
                    <div class="cu-prop-value tw-text-sm"><?= $value; ?></div>
                </div>
                <?php } ?>
            </div>

            <!-- Collapsible Timesheets Table -->
            <div id="task_single_timesheets"
                class="cu-timesheets-drawer<?= !$this->session->flashdata('task_single_timesheets_open') ? ' hide' : ''; ?>">
                <div class="table-responsive">
                    <table class="table table-bordered tw-mb-0">
                        <thead>
                            <tr>
                                <th class="tw-text-sm tw-bg-neutral-50"><?= _l('timesheet_user'); ?></th>
                                <th class="tw-text-sm tw-bg-neutral-50"><?= _l('timesheet_start_time'); ?></th>
                                <th class="tw-text-sm tw-bg-neutral-50"><?= _l('timesheet_end_time'); ?></th>
                                <th class="tw-text-sm tw-bg-neutral-50"><?= _l('timesheet_time_spend'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $timers_found = false;
                            foreach ($task->timesheets as $timesheet) {
                                if (staff_can('edit', 'tasks') || staff_can('create', 'tasks') || staff_can('delete', 'tasks') || $timesheet['staff_id'] == get_staff_user_id()) {
                                    $timers_found = true; ?>
                            <tr>
                                <td class="tw-text-sm">
                                    <?php if ($timesheet['note']) {
                                        echo '<i class="fa fa-comment tw-mr-1" data-html="true" data-placement="right" data-toggle="tooltip" data-title="' . e($timesheet['note']) . '"></i>';
                                    } ?>
                                    <a href="<?= admin_url('staff/profile/' . $timesheet['staff_id']); ?>" target="_blank">
                                        <?= e($timesheet['full_name']); ?>
                                    </a>
                                </td>
                                <td class="tw-text-sm"><?= e(_dt($timesheet['start_time'], true)); ?></td>
                                <td class="tw-text-sm">
                                    <?php if ($timesheet['end_time'] !== null) {
                                        echo e(_dt($timesheet['end_time'], true));
                                    } elseif (!$task->billed && is_admin()) { ?>
                                    <a href="#" data-toggle="popover" data-placement="bottom" data-html="true"
                                        data-trigger="manual" data-title="<?= e(_l('note')); ?>"
                                        data-content='<?= render_textarea('timesheet_note'); ?><button type="button" onclick="timer_action(this, <?= e($task->id); ?>, <?= e($timesheet['id']); ?>, 1);" class="btn btn-primary btn-sm"><?= _l('save'); ?></button>'
                                        class="text-danger" onclick="return false;">
                                        <i class="fa-regular fa-clock"></i> <?= _l('task_stop_timer'); ?>
                                    </a>
                                    <?php } ?>
                                </td>
                                <td class="tw-text-sm">
                                    <div class="tw-flex">
                                        <div class="tw-grow">
                                            <?php
                                            if ($timesheet['time_spent'] == null) {
                                                echo _l('time_h') . ': ' . e(seconds_to_time_format(time() - $timesheet['start_time'])) . '<br />';
                                                echo _l('time_decimal') . ': ' . e(sec2qty(time() - $timesheet['start_time']));
                                            } else {
                                                echo _l('time_h') . ': ' . e(seconds_to_time_format($timesheet['time_spent'])) . '<br />';
                                                echo _l('time_decimal') . ': ' . e(sec2qty($timesheet['time_spent']));
                                            } ?>
                                        </div>
                                        <?php if (!$task->billed) { ?>
                                        <div class="tw-flex tw-items-center tw-shrink-0 tw-self-start tw-space-x-1.5 tw-ml-2">
                                            <?php
                                            if (staff_can('delete_timesheet', 'tasks') || (staff_can('delete_own_timesheet', 'tasks') && $timesheet['staff_id'] == get_staff_user_id())) {
                                                echo '<a href="' . admin_url('tasks/delete_timesheet/' . $timesheet['id']) . '" class="task-single-delete-timesheet text-danger" data-task-id="' . $task->id . '"><i class="fa fa-remove"></i></a>';
                                            }
                                            if (staff_can('edit_timesheet', 'tasks') || (staff_can('edit_own_timesheet', 'tasks') && $timesheet['staff_id'] == get_staff_user_id())) {
                                                echo '<a href="#" class="task-single-edit-timesheet text-info" data-toggle="tooltip" data-title="' . e(_l('edit')) . '" data-timesheet-id="' . $timesheet['id'] . '"><i class="fa fa-edit"></i></a>';
                                            } ?>
                                        </div>
                                        <?php } ?>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td class="timesheet-edit task-modal-edit-timesheet-<?= $timesheet['id'] ?> hide" colspan="5">
                                    <form class="task-modal-edit-timesheet-form">
                                        <input type="hidden" name="timer_id" value="<?= $timesheet['id'] ?>">
                                        <input type="hidden" name="task_id" value="<?= $task->id ?>">
                                        <div class="timesheet-start-end-time">
                                            <div class="col-md-6">
                                                <?= render_datetime_input('start_time', 'task_log_time_start', _dt($timesheet['start_time'], true)); ?>
                                            </div>
                                            <div class="col-md-6">
                                                <?= render_datetime_input('end_time', 'task_log_time_end', _dt($timesheet['end_time'], true)); ?>
                                            </div>
                                        </div>
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label class="control-label"><?= _l('task_single_log_user'); ?></label>
                                                <select name="staff_id" class="selectpicker" data-width="100%">
                                                    <?php foreach ($task->assignees as $assignee) {
                                                        if ((staff_cant('create', 'task') && staff_cant('edit', 'task') && $assignee['assigneeid'] != get_staff_user_id()) || ($task->rel_type == 'project' && staff_cant('edit', 'projects') && $assignee['assigneeid'] != get_staff_user_id())) {
                                                            continue;
                                                        }
                                                        $selected = $assignee['assigneeid'] == $timesheet['staff_id'] ? ' selected' : ''; ?>
                                                    <option<?= e($selected); ?> value="<?= e($assignee['assigneeid']); ?>">
                                                        <?= e($assignee['full_name']); ?>
                                                    </option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                            <?= render_textarea('note', 'note', $timesheet['note'], ['id' => 'note' . $timesheet['id']]); ?>
                                        </div>
                                        <div class="col-md-12 text-right">
                                            <button type="button" class="btn btn-default edit-timesheet-cancel"><?= _l('cancel'); ?></button>
                                            <button class="btn btn-success edit-timesheet-submit"><?= _l('submit'); ?></button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            <?php }
                            } ?>
                            <?php if ($timers_found == false) { ?>
                            <tr>
                                <td colspan="5" class="text-center bold"><?= _l('no_timers_found'); ?></td>
                            </tr>
                            <?php } ?>
                            <?php if ($task->billed == 0 && ($isAssigned || (count($task->assignees) > 0 && is_admin())) && !$isComplete) { ?>
                            <tr class="odd">
                                <td colspan="5" class="add-timesheet">
                                    <div class="col-md-12">
                                        <p class="font-medium bold mtop5"><?= _l('add_timesheet'); ?></p>
                                        <hr class="mtop10 mbot10" />
                                    </div>
                                    <div class="timesheet-start-end-time">
                                        <div class="col-md-6"><?= render_datetime_input('timesheet_start_time', 'task_log_time_start'); ?></div>
                                        <div class="col-md-6"><?= render_datetime_input('timesheet_end_time', 'task_log_time_end'); ?></div>
                                    </div>
                                    <div class="timesheet-duration hide">
                                        <div class="col-md-12">
                                            <i class="fa-regular fa-circle-question pointer pull-left mtop2" data-toggle="popover"
                                                data-html="true" data-content=":15 - 15 <?= _l('minutes'); ?><br />2 - 2 <?= _l('hours'); ?><br />5:5 - 5 <?= _l('hours'); ?> & 5 <?= _l('minutes'); ?><br />2:50 - 2 <?= _l('hours'); ?> & 50 <?= _l('minutes'); ?><br />"></i>
                                            <?= render_input('timesheet_duration', 'project_timesheet_time_spend', '', 'text', ['placeholder' => 'HH:MM']); ?>
                                        </div>
                                    </div>
                                    <div class="col-md-12 mbot15 mntop15">
                                        <a href="#" class="timesheet-toggle-enter-type">
                                            <span class="timesheet-duration-toggler-text switch-to"><?= _l('timesheet_duration_instead'); ?></span>
                                            <span class="timesheet-date-toggler-text hide"><?= _l('timesheet_date_instead'); ?></span>
                                        </a>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label class="control-label"><?= _l('task_single_log_user'); ?></label>
                                            <select name="single_timesheet_staff_id" class="selectpicker" data-width="100%">
                                                <?php foreach ($task->assignees as $assignee) {
                                                    if ((staff_cant('create', 'tasks') && staff_cant('edit', 'tasks') && $assignee['assigneeid'] != get_staff_user_id()) || ($task->rel_type == 'project' && staff_cant('edit', 'projects') && $assignee['assigneeid'] != get_staff_user_id())) {
                                                        continue;
                                                    }
                                                    $selected = $assignee['assigneeid'] == get_staff_user_id() ? ' selected' : ''; ?>
                                                <option<?= e($selected); ?> value="<?= e($assignee['assigneeid']); ?>">
                                                    <?= e($assignee['full_name']); ?>
                                                </option>
                                                <?php } ?>
                                            </select>
                                        </div>
                                        <?= render_textarea('task_single_timesheet_note', 'note'); ?>
                                    </div>
                                    <div class="col-md-12 text-right">
                                        <?php
                                        $disable_button = '';
                                        if ($this->tasks_model->is_timer_started_for_task($task->id, ['staff_id' => get_staff_user_id()])) {
                                            $disable_button = 'disabled ';
                                            echo '<div class="text-right mbot15 text-danger">' . _l('add_task_timer_started_warning') . '</div>';
                                        } ?>
                                        <button <?= e($disable_button); ?>data-task-id="<?= e($task->id); ?>" class="btn btn-success task-single-add-timesheet">
                                            <i class="fa fa-plus"></i> <?= _l('submit'); ?>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Description -->
            <?php hooks()->do_action('before_task_description_section', $task); ?>
            <div class="cu-section-card">
                <div class="cu-section-header">
                    <h4 class="cu-section-title">
                        <i class="fa-solid fa-align-left"></i>
                        <span><?= _l('task_view_description'); ?></span>
                    </h4>
                    <?php if ($canEdit) { ?>
                    <a href="#" onclick="edit_task_inline_description(this,<?= e($task->id); ?>); return false;"
                        class="cu-section-action">
                        <i class="fa-regular fa-pen-to-square"></i> <?= _l('edit'); ?>
                    </a>
                    <?php } ?>
                </div>
                <div class="cu-description-box">
                    <?php if (!empty($task->description)) {
                        echo '<div class="tc-content"><div id="task_view_description">' . check_for_links($task->description) . '</div></div>';
                    } else {
                        echo '<div class="no-margin tc-content task-no-description" id="task_view_description"><span class="text-muted">' . _l('task_no_description') . '</span></div>';
                    } ?>
                </div>
            </div>

            <!-- Subtasks / Checklist Items -->
            <div class="cu-section-card">
                <div class="cu-section-header">
                    <div class="tw-flex tw-items-center tw-gap-2">
                        <h4 class="chk-heading cu-section-title">
                            <i class="fa-regular fa-square-check"></i>
                            <span><?= _l('task_checklist_items'); ?></span>
                        </h4>
                        <?php if ($checklistTotal > 0) { ?>
                        <span class="cu-count-pill"><?= e($checklistDone); ?> / <?= e($checklistTotal); ?></span>
                        <?php } ?>
                    </div>
                    <div class="tw-flex tw-items-center tw-gap-2">
                        <div class="chk-toggle-buttons">
                            <?php if ($checklistTotal > 0) { ?>
                            <button
                                class="tw-bg-transparent tw-border-0 tw-text-sm tw-text-neutral-500 hover:tw-text-neutral-700 tw-px-0<?= $hide_completed_items == 1 ? ' hide' : '' ?>"
                                data-hide="1" onclick="toggle_completed_checklist_items_visibility(this)">
                                <?= _l('hide_task_checklist_items_completed'); ?>
                            </button>
                            <button
                                class="tw-bg-transparent tw-border-0 tw-text-sm tw-text-neutral-500 hover:tw-text-neutral-700 tw-px-0<?= $hide_completed_items == 1 ? '' : ' hide' ?>"
                                data-hide="0" onclick="toggle_completed_checklist_items_visibility(this)">
                                <?= _l('show_task_checklist_items_completed', '(<span class="task-total-checklist-completed">' . $checklistDone . '</span>)'); ?>
                            </button>
                            <?php } ?>
                        </div>
                        <button type="button" class="cu-section-action"
                            onclick="add_task_checklist_item('<?= e($task->id); ?>', undefined, this); return false">
                            <i class="fa-solid fa-plus"></i> Add Item
                        </button>
                    </div>
                </div>

                <div class="form-group !tw-mt-0 tw-mb-2 checklist-templates-wrapper simple-bootstrap-select task-single-checklist-templates<?= count($checklistTemplates) == 0 ? ' hide' : ''; ?>">
                    <select id="checklist_items_templates" class="selectpicker checklist-items-template-select"
                        data-none-selected-text="<?= e(_l('insert_checklist_templates')); ?>"
                        data-width="100%" data-live-search="true">
                        <option value=""></option>
                        <?php foreach ($checklistTemplates as $chkTemplate) { ?>
                        <option value="<?= e($chkTemplate['id']); ?>"><?= e($chkTemplate['description']); ?></option>
                        <?php } ?>
                    </select>
                </div>

                <p class="hide text-muted no-margin" id="task-no-checklist-items">
                    <?= _l('task_no_checklist_items_found'); ?>
                </p>

                <div class="checklist-items-wrapper">
                    <div id="checklist-items">
                        <?php $this->load->view('admin/tasks/checklist_items_template', [
                            'task_id'                 => $task->id,
                            'current_user_is_creator' => $task->current_user_is_creator,
                            'checklists'              => $task->checklist_items,
                        ]); ?>
                    </div>
                </div>
            </div>

            <!-- Attachments -->
            <div class="cu-section-card">
                <div class="cu-section-header">
                    <h4 class="cu-section-title">
                        <i class="fa-solid fa-paperclip"></i>
                        <span><?= _l('task_view_attachments'); ?></span>
                    </h4>
                    <?php if (count($task->attachments) > 0) { ?>
                    <a href="<?= admin_url('tasks/download_files/' . $task->id); ?>" class="cu-section-action">
                        <i class="fa-solid fa-download"></i> <?= _l('download_all'); ?> (.zip)
                    </a>
                    <?php } ?>
                </div>

                <?php
                $comments_attachments = [];
                $attachments_data     = [];
                if (count($task->attachments) > 0) { ?>
                <div class="row task_attachments_wrapper" id="attachments">
                    <?php
                    $i = 1;
                    $show_more_link_task_attachments = hooks()->apply_filters('show_more_link_task_attachments', 4);
                    foreach ($task->attachments as $attachment) {
                        ob_start(); ?>
                    <div data-num="<?= e($i); ?>"
                        data-commentid="<?= e($attachment['comment_file_id']); ?>"
                        data-comment-attachment="<?= e($attachment['task_comment_id']); ?>"
                        data-task-attachment-id="<?= e($attachment['id']); ?>"
                        class="task-attachment-col col-md-6<?= $i > $show_more_link_task_attachments ? ' hide task-attachment-col-more' : ''; ?>">
                        <ul class="list-unstyled task-attachment-wrapper" data-placement="right" data-toggle="tooltip"
                            data-title="<?= e($attachment['file_name']); ?>">
                            <li class="mbot10 task-attachment<?= strtotime($attachment['dateadded']) >= strtotime('-16 hours') ? ' highlight-bg' : ''; ?>">
                                <div class="mbot10 pull-right task-attachment-user">
                                    <?php if ($attachment['staffid'] == get_staff_user_id() || is_admin()) { ?>
                                    <a href="#" class="pull-right"
                                        onclick="remove_task_attachment(this,<?= e($attachment['id']); ?>); return false;">
                                        <i class="fa fa-times"></i>
                                    </a>
                                    <?php }
                                    $externalPreview = false;
                                    $is_image        = false;
                                    $path            = get_upload_path_by_type('task') . $task->id . '/' . $attachment['file_name'];
                                    $href_url        = site_url('download/file/taskattachment/' . $attachment['attachment_key']);
                                    $isHtml5Video    = is_html5_video($path);
                                    if (empty($attachment['external'])) {
                                        $is_image = is_image($path);
                                        $img_url  = site_url('download/preview_image?path=' . protected_file_url_by_path($path, true) . '&type=' . $attachment['filetype']);
                                    } elseif (!empty($attachment['thumbnail_link'])) {
                                        $is_image        = true;
                                        $img_url         = optimize_dropbox_thumbnail($attachment['thumbnail_link']);
                                        $externalPreview = $img_url;
                                        $href_url        = $attachment['external_link'];
                                    } elseif (!empty($attachment['external'])) {
                                        $href_url = $attachment['external_link'];
                                    }
                                    if (!empty($attachment['external']) && $attachment['external'] == 'dropbox' && $is_image) { ?>
                                    <a href="<?= e($href_url); ?>" target="_blank" data-toggle="tooltip" data-title="<?= e(_l('open_in_dropbox')); ?>">
                                        <i class="fa fa-dropbox" aria-hidden="true"></i>
                                    </a>
                                    <?php } elseif (!empty($attachment['external']) && $attachment['external'] == 'gdrive') { ?>
                                    <a href="<?= e($href_url); ?>" target="_blank" data-toggle="tooltip" data-title="<?= e(_l('open_in_google')); ?>">
                                        <i class="fa-brands fa-google" aria-hidden="true"></i>
                                    </a>
                                    <?php }
                                    if ($attachment['staffid'] != 0) {
                                        echo '<a href="' . admin_url('profile/' . $attachment['staffid']) . '" target="_blank">' . e(get_staff_full_name($attachment['staffid'])) . '</a> - ';
                                    } elseif ($attachment['contact_id'] != 0) {
                                        echo '<a href="' . admin_url('clients/client/' . get_user_id_by_contact_id($attachment['contact_id']) . '?contactid=' . $attachment['contact_id']) . '" target="_blank">' . e(get_contact_full_name($attachment['contact_id'])) . '</a> - ';
                                    }
                                    echo '<span class="text-has-action tw-text-sm" data-toggle="tooltip" data-title="' . e(_dt($attachment['dateadded'])) . '">' . e(time_ago($attachment['dateadded'])) . '</span>'; ?>
                                </div>
                                <div class="clearfix"></div>
                                <div class="<?php if ($is_image) {
                                    echo 'preview-image';
                                } elseif (!$isHtml5Video) {
                                    echo 'task-attachment-no-preview';
                                } ?>">
                                    <?php if (!$isHtml5Video) { ?>
                                    <a href="<?= !$externalPreview ? $href_url : $externalPreview; ?>" target="_blank"
                                        <?php if ($is_image) { ?> data-lightbox="task-attachment" <?php } ?>>
                                    <?php } ?>
                                        <?php if ($is_image) { ?>
                                        <img src="<?= e($img_url); ?>" class="img img-responsive">
                                        <?php } elseif ($isHtml5Video) { ?>
                                        <video width="100%" height="100%"
                                            src="<?= site_url('download/preview_video?path=' . protected_file_url_by_path($path) . '&type=' . $attachment['filetype']); ?>"
                                            controls>
                                            Your browser does not support the video tag.
                                        </video>
                                        <?php } else { ?>
                                        <i class="<?= get_mime_class($attachment['filetype']); ?>"></i>
                                        <?= e($attachment['file_name']); ?>
                                        <?php } ?>
                                    <?php if (!$isHtml5Video) { ?>
                                    </a>
                                    <?php } ?>
                                </div>
                                <div class="clearfix"></div>
                            </li>
                        </ul>
                    </div>
                    <?php
                        $attachments_data[$attachment['id']] = ob_get_contents();
                        if ($attachment['task_comment_id'] != 0) {
                            $comments_attachments[$attachment['task_comment_id']][$attachment['id']] = $attachments_data[$attachment['id']];
                        }
                        ob_end_clean();
                        echo $attachments_data[$attachment['id']];
                        $i++;
                    } ?>
                    <?php if (($i - 1) > $show_more_link_task_attachments) { ?>
                    <div class="col-md-12" id="show-more-less-task-attachments-col">
                        <a href="#" class="task-attachments-more"
                            onclick="slideToggle('.task_attachments_wrapper .task-attachment-col-more', task_attachments_toggle); return false;">
                            <?= _l('show_more'); ?>
                        </a>
                        <a href="#" class="task-attachments-less hide"
                            onclick="slideToggle('.task_attachments_wrapper .task-attachment-col-more', task_attachments_toggle); return false;">
                            <?= _l('show_less'); ?>
                        </a>
                    </div>
                    <?php } ?>
                </div>
                <?php } ?>

                <?= form_open_multipart('admin/tasks/upload_file', ['id' => 'task-attachment', 'class' => 'dropzone cu-dropzone']); ?>
                <?= form_close(); ?>
                <div class="tw-mt-2 tw-flex tw-items-center tw-gap-2 tw-justify-end">
                    <button class="gpicker">
                        <i class="fa-brands fa-google" aria-hidden="true"></i>
                        <?= _l('choose_from_google_drive'); ?>
                    </button>
                    <div id="dropbox-chooser-task"></div>
                </div>
            </div>
        </div>

        <!-- RIGHT ACTIVITY & COMMENTS SIDEBAR -->
        <div class="task-single-col-right cu-pane-right">
            <div class="cu-activity-header">
                <div class="tw-flex tw-items-center tw-gap-2">
                    <h4 class="cu-activity-title"><?= _l('task_comments'); ?></h4>
                    <span class="cu-count-pill"><?= count($task->comments); ?></span>
                </div>
                <button type="button" class="cu-reminder-toggle-btn" onclick="new_task_reminder(<?= e($task->id); ?>); return false;">
                    <i class="fa-regular fa-bell"></i>
                    <span><?= _l('reminders'); ?> (<?= count($reminders); ?>)</span>
                </button>
            </div>

            <!-- Collapsible Reminders Panel -->
            <div class="cu-reminders-box">
                <?php if (count($reminders) > 0) { ?>
                <ul class="cu-reminders-list">
                    <?php foreach ($reminders as $reminder) { ?>
                    <li class="tw-group<?= $reminder['isnotified'] == '1' ? ' tw-line-through' : ''; ?>"
                        data-id="<?= e($reminder['id']); ?>">
                        <div class="tw-flex tw-justify-between tw-gap-2">
                            <span class="tw-text-xs tw-font-medium tw-text-neutral-600">
                                <?= e(_l('reminder_for', [
                                    get_staff_full_name($reminder['staff']),
                                    _dt($reminder['date']),
                                ])); ?>
                            </span>
                            <?php if ($reminder['creator'] == get_staff_user_id() || is_admin()) { ?>
                            <span class="tw-flex tw-gap-1.5 tw-opacity-0 group-hover:tw-opacity-100">
                                <?php if ($reminder['isnotified'] == 0) { ?>
                                <a href="#" class="text-muted" onclick="edit_reminder(<?= e($reminder['id']); ?>, this); return false;"><i class="fa fa-edit"></i></a>
                                <?php } ?>
                                <a href="<?= admin_url('tasks/delete_reminder/' . $task->id . '/' . $reminder['id']); ?>" class="text-muted delete-reminder"><i class="fa-regular fa-trash-can"></i></a>
                            </span>
                            <?php } ?>
                        </div>
                        <?php if (!empty($reminder['description'])) { ?>
                        <div class="tw-text-xs tw-text-neutral-700 tw-mt-0.5"><?= process_text_content_for_display($reminder['description']); ?></div>
                        <?php } ?>
                    </li>
                    <?php } ?>
                </ul>
                <?php } ?>
                <div id="newTaskReminderToggle" class="mtop10" style="display:none;">
                    <?= form_open('', ['id' => 'form-reminder-task']); ?>
                    <?php $this->load->view('admin/includes/reminder_fields', ['members' => $staff_reminders, 'id' => $task->id, 'name' => 'task']); ?>
                    <button class="btn btn-primary btn-xs pull-right" type="submit" id="taskReminderFormSubmit">
                        <?= _l('create_reminder'); ?>
                    </button>
                    <div class="clearfix"></div>
                    <?= form_close(); ?>
                </div>
            </div>

            <!-- Scrollable Activity / Comments Stream -->
            <div class="cu-comments-scroll">
                <div id="task-comments">
                    <?php
                    if (count($task->comments) === 0) {
                        echo '<div class="cu-empty-comments"><i class="fa-regular fa-comments"></i><span>No comments yet. Start the discussion below.</span></div>';
                    } else {
                        $comments = '';
                        $len      = count($task->comments);
                        $i        = 0;
                        foreach ($task->comments as $comment) {
                            $comments .= '<div id="comment_' . $comment['id'] . '" data-commentid="' . $comment['id'] . '" data-task-attachment-id="' . $comment['file_id'] . '" class="tc-content tw-group/comment task-comment cu-comment-card' . (strtotime($comment['dateadded']) >= strtotime('-16 hours') ? ' highlight-bg' : '') . '">';
                            $comments .= '<div class="cu-comment-head">';
                            $comments .= '<div class="cu-comment-author">';
                            if ($comment['staffid'] != 0) {
                                $comments .= '<a href="' . admin_url('profile/' . $comment['staffid']) . '" target="_blank">' . staff_profile_image($comment['staffid'], ['staff-profile-image-small', 'img-circle']) . '</a>';
                                $comments .= '<a href="' . admin_url('profile/' . $comment['staffid']) . '" target="_blank" class="cu-comment-author-name">' . e($comment['staff_full_name']) . '</a>';
                            } elseif ($comment['contact_id'] != 0) {
                                $comments .= '<img src="' . e(contact_profile_image_url($comment['contact_id'])) . '" class="client-profile-image-small img-circle">';
                                $comments .= '<span class="cu-comment-author-name">' . e(get_contact_full_name($comment['contact_id'])) . '</span> <span class="label label-info">' . _l('is_customer_indicator') . '</span>';
                            }
                            $comments .= '</div>';
                            $comments .= '<div class="cu-comment-actions">';
                            $comments .= '<a data-task-comment-href-id="' . $comment['id'] . '" href="' . admin_url('tasks/view/' . $task->id) . '#comment_' . $comment['id'] . '" class="cu-comment-time" data-toggle="tooltip" data-title="' . e(_dt($comment['dateadded'])) . '">' . e(time_ago($comment['dateadded'])) . '</a>';
                            if ($comment['staffid'] == get_staff_user_id() || is_admin()) {
                                $comment_added = strtotime($comment['dateadded']);
                                $minus_1_hour  = strtotime('-1 hours');
                                if (get_option('client_staff_add_edit_delete_task_comments_first_hour') == 0 || (get_option('client_staff_add_edit_delete_task_comments_first_hour') == 1 && $comment_added >= $minus_1_hour) || is_admin()) {
                                    $comments .= '<span class="tw-opacity-0 group-hover/comment:tw-opacity-100 cu-comment-btns">';
                                    $comments .= '<a href="#" onclick="edit_task_comment(' . $comment['id'] . '); return false;" class="tw-text-neutral-500 hover:tw-text-neutral-700"><i class="fa-regular fa-pen-to-square"></i></a>';
                                    $comments .= '<a href="#" onclick="remove_task_comment(' . $comment['id'] . '); return false;" class="tw-text-neutral-500 hover:tw-text-danger-600"><i class="fa fa-trash-can"></i></a>';
                                    $comments .= '</span>';
                                }
                            }
                            $comments .= '</div>';
                            $comments .= '</div>';

                            $comments .= '<div class="comment-wrapper">';
                            $comments .= '<div data-edit-comment="' . $comment['id'] . '" class="hide edit-task-comment"><textarea rows="4" id="task_comment_' . $comment['id'] . '" class="ays-ignore form-control">' . str_replace('[task_attachment]', '', $comment['content']) . '</textarea>
                                          <div class="clearfix mtop10"></div>
                                          <button type="button" class="btn btn-primary btn-xs pull-right" onclick="save_edited_comment(' . $comment['id'] . ',' . $task->id . ')">' . _l('submit') . '</button>
                                          <button type="button" class="btn btn-default btn-xs pull-right mright5" onclick="cancel_edit_comment(' . $comment['id'] . ')">' . _l('cancel') . '</button>
                                          <div class="clearfix"></div>
                                          </div>';

                            if ($comment['file_id'] != 0) {
                                $comment['content'] = str_replace('[task_attachment]', '<div class="clearfix"></div>' . $attachments_data[$comment['file_id']], $comment['content']);
                                $comment['content'] = str_replace('data-lightbox="task-attachment"', 'data-lightbox="task-attachment-comment-' . $comment['id'] . '"', $comment['content']);
                            } elseif (count($comment['attachments']) > 0 && isset($comments_attachments[$comment['id']])) {
                                $comment_attachments_html = '';
                                foreach ($comments_attachments[$comment['id']] as $comment_attachment) {
                                    $comment_attachments_html .= trim($comment_attachment);
                                }
                                $comment['content'] = str_replace('[task_attachment]', '<div class="clearfix"></div>' . $comment_attachments_html, $comment['content']);
                                $comment['content'] = str_replace('data-lightbox="task-attachment"', 'data-lightbox="task-comment-files-' . $comment['id'] . '"', $comment['content']);
                                $comment['content'] .= '<div class="clearfix"></div><div class="text-center download-all"><hr class="hr-10" /><a href="' . admin_url('tasks/download_files/' . $task->id . '/' . $comment['id']) . '" class="bold">' . _l('download_all') . ' (.zip)</a></div>';
                            }

                            $comments .= '<div class="comment-content">' . app_happy_text(check_for_links($comment['content'])) . '</div>';
                            $comments .= '</div></div>';
                            $i++;
                        }
                        echo $comments;
                    } ?>
                </div>
            </div>

            <!-- Sticky Comment Composer -->
            <div class="tasks-comments cu-comment-composer simple-editor">
                <?= form_open_multipart(admin_url('tasks/add_task_comment'), ['id' => 'task-comment-form', 'class' => 'dropzone dropzone-manual', 'style' => 'min-height:auto;background-color:#fff;']); ?>
                <textarea name="comment"
                    placeholder="<?= e(_l('task_single_add_new_comment')); ?>"
                    id="task_comment" rows="2" class="form-control ays-ignore"></textarea>
                <div id="dropzoneTaskComment" class="dropzoneDragArea dz-default dz-message hide task-comment-dropzone">
                    <span><?= _l('drop_files_here_to_upload'); ?></span>
                </div>
                <div class="dropzone-task-comment-previews dropzone-previews"></div>
                <button type="button" class="btn btn-primary btn-sm mtop10 pull-right hide" id="addTaskCommentBtn"
                    autocomplete="off"
                    data-loading-text="<?= e(_l('wait_text')); ?>"
                    onclick="add_task_comment('<?= e($task->id); ?>');"
                    data-comment-task-id="<?= e($task->id); ?>">
                    <?= _l('task_single_add_new_comment'); ?>
                </button>
                <div class="clearfix"></div>
                <?= form_close(); ?>
            </div>
        </div>
    </div>
</div>
<script>
    if (typeof(commonTaskPopoverMenuOptions) == 'undefined') {
        var commonTaskPopoverMenuOptions = {
            html: true,
            placement: 'bottom',
            trigger: 'click',
            template: '<div class="popover"><div class="arrow"></div><div class="popover-inner"><h3 class="popover-title"></h3><div class="popover-content"></div></div></div>',
        };
    }

    if (typeof(taskPopoverMenus) == 'undefined') {
        var taskPopoverMenus = [{
                selector: '.task-menu-options',
                title: "<?= _l('actions'); ?>",
            },
            {
                selector: '.task-menu-status',
                title: "<?= _l('ticket_single_change_status'); ?>",
            },
            {
                selector: '.task-menu-priority',
                title: "<?= _l('task_single_priority'); ?>",
            },
            {
                selector: '.task-menu-milestones',
                title: "<?= _l('task_milestone'); ?>",
            },
        ];
    }

    for (var i = 0; i < taskPopoverMenus.length; i++) {
        $(taskPopoverMenus[i].selector + ' .trigger').popover($.extend({}, commonTaskPopoverMenuOptions, {
            title: taskPopoverMenus[i].title,
            content: $('body').find(taskPopoverMenus[i].selector + ' .content-menu').html()
        }));
    }

    if (typeof(Dropbox) != 'undefined') {
        document.getElementById("dropbox-chooser-task").appendChild(Dropbox.createChooseButton({
            success: function(files) {
                taskExternalFileUpload(files, 'dropbox', <?= e($task->id); ?>);
            },
            linkType: "preview",
            extensions: app.options.allowed_files.split(','),
        }));
    }

    init_selectpicker();
    init_datepicker();
    init_lightbox();

    tinyMCE.remove('#task_view_description');

    if (typeof(taskAttachmentDropzone) != 'undefined') {
        taskAttachmentDropzone.destroy();
        taskAttachmentDropzone = null;
    }

    taskAttachmentDropzone = new Dropzone("#task-attachment", appCreateDropzoneOptions({
        uploadMultiple: true,
        parallelUploads: 20,
        maxFiles: 20,
        paramName: 'file',
        sending: function(file, xhr, formData) {
            formData.append("taskid", '<?= e($task->id); ?>');
        },
        success: function(files, response) {
            response = JSON.parse(response);
            if (this.getUploadingFiles().length === 0 && this.getQueuedFiles().length === 0) {
                _task_append_html(response.taskHtml);
            }
        }
    }));

    $('#task-modal').find('.gpicker').googleDrivePicker({
        onPick: function(pickData) {
            taskExternalFileUpload(pickData, 'gdrive', <?= e($task->id); ?>);
        }
    });

    $('.edit-timesheet-cancel').click(function() {
        $('.timesheet-edit').addClass('hide');
        $('.add-timesheet').removeClass('hide');
    });

    $('.task-single-edit-timesheet').click(function() {
        var edit_timesheet_id = $(this).data('timesheet-id');
        $('.timesheet-edit, .add-timesheet').addClass('hide');
        $('.task-modal-edit-timesheet-' + edit_timesheet_id).removeClass('hide');
    });

    $('.task-modal-edit-timesheet-form').submit(function(event) {
        event.preventDefault();
        $('.edit-timesheet-submit').prop('disabled', true);

        var form = new FormData(event.target);
        var data = {};

        data.timer_id = form.get('timer_id');
        data.start_time = form.get('start_time');
        data.end_time = form.get('end_time');
        data.timesheet_staff_id = form.get('staff_id');
        data.timesheet_task_id = form.get('task_id');
        data.note = form.get('note');

        $.post(admin_url + 'tasks/update_timesheet', data).done(function(response) {
            response = JSON.parse(response);
            if (response.success === true || response.success == 'true') {
                init_task_modal(data.timesheet_task_id);
                alert_float('success', response.message);
            } else {
                alert_float('warning', response.message);
            }
            $('.edit-timesheet-submit').prop('disabled', false);
        });
    });

    // ClickUp inline title editing in modal
    (function() {
        var $title = $('#cu-modal-task-title');
        var $input = $('#cu-modal-task-title-input');
        if (!$title.length || !$input.length) return;

        $title.off('click.cuTitle').on('click.cuTitle', function() {
            $title.addClass('hide');
            $input.removeClass('hide').focus().select();
        });

        var saveTitle = function() {
            var newVal = $.trim($input.val());
            var oldVal = $.trim($title.text());
            $input.addClass('hide');
            $title.removeClass('hide');
            if (!newVal || newVal === oldVal) {
                $input.val(oldVal);
                return;
            }
            $title.text(newVal);
            var payload = { name: newVal };
            if (typeof csrfData !== 'undefined') {
                payload[csrfData.token_name] = csrfData.hash;
            }
            $.post(admin_url + 'tasks/quick_update/' + $input.data('task-id'), payload)
                .done(function() {
                    if (typeof window.clickupRefreshTasks === 'function') {
                        window.clickupRefreshTasks();
                    }
                    if (typeof reload_tasks_tables === 'function') {
                        reload_tasks_tables();
                    }
                });
        };

        $input.off('blur.cuTitle keydown.cuTitle')
            .on('blur.cuTitle', saveTitle)
            .on('keydown.cuTitle', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $input.blur();
                } else if (e.key === 'Escape') {
                    $input.val($.trim($title.text())).addClass('hide');
                    $title.removeClass('hide');
                }
            });
    })();
</script>
