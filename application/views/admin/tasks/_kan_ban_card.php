<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$isComplete    = (int) $task['status'] === Tasks_model::STATUS_COMPLETE;
$isOverdue     = !empty($task['duedate']) && $task['duedate'] < date('Y-m-d') && !$isComplete;
$priorityColor = task_priority_color($task['priority']);
$priorityName  = task_priority($task['priority']);
$canChange     = ($task['current_user_is_assigned'] || $task['current_user_is_creator'] == '1' || staff_can('edit', 'tasks'));
$canEdit       = staff_can('edit', 'tasks');
$checklistPct  = ($task['total_checklist_items'] > 0)
    ? round(($task['total_finished_checklist_items'] / $task['total_checklist_items']) * 100)
    : 0;
$tags          = get_tags_in($task['id'], 'task');
?>
<li data-task-id="<?= e($task['id']); ?>" class="task cu-card<?php if ($task['current_user_is_assigned']) {
    echo ' current-user-task';
} if ($isOverdue) {
    echo ' overdue-task';
} ?><?php if (!$task['current_user_is_assigned'] && $task['current_user_is_creator'] == '0' && !is_admin()) {
    echo ' not-sortable';
} ?>">
    <div class="cu-card-inner">
        <?php if (!empty($task['rel_name'])) {
            $relName = task_rel_name($task['rel_name'], $task['rel_id'], $task['rel_type']);
            $link    = task_rel_link($task['rel_id'], $task['rel_type']);
            ?>
        <div class="cu-card-breadcrumb">
            <a href="<?= e($link); ?>" class="cu-card-rel-link" title="<?= e($relName); ?>">
                <?= e($relName); ?>
            </a>
            <span class="cu-card-id">#<?= e($task['id']); ?></span>
        </div>
        <?php } else { ?>
        <div class="cu-card-breadcrumb">
            <span class="cu-card-id">#<?= e($task['id']); ?></span>
        </div>
        <?php } ?>

        <div class="cu-card-title-row">
            <?php if ($canChange) { ?>
            <button type="button"
                    class="cu-check-btn<?= $isComplete ? ' is-complete' : ''; ?>"
                    onclick="<?= $isComplete ? 'unmark_complete' : 'mark_complete'; ?>(<?= e($task['id']); ?>); return false;"
                    data-toggle="tooltip"
                    title="<?= e($isComplete ? _l('task_unmark_as_complete') : _l('task_single_mark_as_complete')); ?>">
                <i class="fa-solid fa-check"></i>
            </button>
            <?php } ?>
            <a href="<?= admin_url('tasks/view/' . $task['id']); ?>"
               class="cu-card-title<?= $isComplete ? ' is-complete' : ''; ?>"
               onclick="init_task_modal(<?= e($task['id']); ?>);return false;">
                <?= e($task['name']); ?>
            </a>
        </div>

        <?php if (count($tags) > 0) { ?>
        <div class="cu-card-tags">
            <?= render_tags($tags); ?>
        </div>
        <?php } ?>

        <?php if ($task['total_checklist_items'] > 0) { ?>
        <div class="cu-card-subtasks" title="<?= e(_l('task_checklist_items')); ?>">
            <div class="cu-subtask-bar-track">
                <div class="cu-subtask-bar-fill" style="width: <?= e($checklistPct); ?>%;"></div>
            </div>
            <span class="cu-subtask-count">
                <i class="fa-regular fa-square-check"></i>
                <?= e($task['total_finished_checklist_items']); ?>/<?= e($task['total_checklist_items']); ?>
            </span>
        </div>
        <?php } ?>

        <div class="cu-card-footer">
            <div class="cu-card-footer-left">
                <div class="cu-card-assignees">
                    <?= format_members_by_ids_and_names($task['assignees_ids'], $task['assignees'], 'sm'); ?>
                </div>

                <?php if ($canEdit && !$isComplete) { ?>
                <div class="dropdown cu-inline-dropdown">
                    <a href="#" class="cu-priority-chip dropdown-toggle" data-toggle="dropdown" style="color:<?= e($priorityColor); ?>;" title="<?= e(_l('tasks_list_priority')); ?>">
                        <i class="fa-solid fa-flag"></i>
                        <span><?= e($priorityName); ?></span>
                    </a>
                    <ul class="dropdown-menu">
                        <?php foreach (get_tasks_priorities() as $p) { ?>
                        <li>
                            <a href="#" onclick="task_change_priority(<?= e($p['id']); ?>, <?= e($task['id']); ?>); setTimeout(function(){ if (typeof tasks_kanban === 'function') tasks_kanban(); }, 250); return false;">
                                <i class="fa-solid fa-flag tw-mr-1.5" style="color:<?= e($p['color']); ?>;"></i>
                                <?= e($p['name']); ?>
                            </a>
                        </li>
                        <?php } ?>
                    </ul>
                </div>
                <?php } else { ?>
                <span class="cu-priority-chip" style="color:<?= e($priorityColor); ?>;">
                    <i class="fa-solid fa-flag"></i>
                    <span><?= e($priorityName); ?></span>
                </span>
                <?php } ?>

                <?php if (!empty($task['duedate'])) { ?>
                <span class="cu-due-chip<?= $isOverdue ? ' is-overdue' : ''; ?>" title="<?= e(_l('task_single_due_date')); ?>">
                    <i class="fa-regular fa-calendar"></i>
                    <?= e(_d($task['duedate'])); ?>
                </span>
                <?php } ?>
            </div>

            <div class="cu-card-meta">
                <?php if ($task['total_comments'] > 0) { ?>
                <span title="<?= e(_l('task_comments')); ?>">
                    <i class="fa-regular fa-comment"></i> <?= e($task['total_comments']); ?>
                </span>
                <?php } ?>
                <?php if ($task['total_files'] > 0) { ?>
                <span title="<?= e(_l('task_view_attachments')); ?>">
                    <i class="fa-solid fa-paperclip"></i> <?= e($task['total_files']); ?>
                </span>
                <?php } ?>
            </div>
        </div>
    </div>
</li>
