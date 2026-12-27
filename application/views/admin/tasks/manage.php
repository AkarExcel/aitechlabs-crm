<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php
$projectId    = $this->input->get('project_id') ? (int) $this->input->get('project_id') : null;
$viewMode     = $view_mode ?? 'list';
$summaryData  = tasks_summary_data($projectId, $projectId ? 'project' : null);
$totalAll     = array_sum(array_column($summaryData, 'total_tasks'));
$staffForJs   = array_map(function ($m) {
    return [
        'id'        => (int) $m['staffid'],
        'full_name' => $m['firstname'] . ' ' . $m['lastname'],
        'avatar'    => staff_profile_image_url($m['staffid'], 'small'),
    ];
}, $staff_members ?? []);
?>
<div id="wrapper">
    <div class="content cu-tasks-workspace" id="vueApp">
        <!-- ClickUp-style Top Header & View Switcher -->
        <div class="cu-topbar">
            <div class="cu-topbar-left">
                <div class="cu-title-row">
                    <h1 class="cu-page-title"><?= _l('tasks'); ?></h1>
                    <span class="cu-total-pill" id="cu-total-count"><?= e($totalAll); ?></span>
                    <a href="<?= admin_url('tasks/detailed_overview'); ?>" class="cu-overview-link">
                        <i class="fa-solid fa-chart-simple tw-mr-1"></i>
                        <?= _l('detailed_overview'); ?>
                    </a>
                </div>

                <!-- View Switcher Tabs -->
                <div class="cu-view-tabs" role="tablist" aria-label="Task Views">
                    <a href="<?= admin_url('tasks/switch_view/list'); ?>"
                       class="cu-view-tab<?= $viewMode === 'list' ? ' is-active' : ''; ?>"
                       data-cu-view="list">
                        <i class="fa-solid fa-list-check"></i>
                        <span>List</span>
                    </a>
                    <a href="<?= admin_url('tasks/switch_view/board'); ?>"
                       class="cu-view-tab<?= $viewMode === 'board' ? ' is-active' : ''; ?>"
                       data-cu-view="board">
                        <i class="fa-solid fa-table-columns"></i>
                        <span>Board</span>
                    </a>
                    <a href="<?= admin_url('tasks/switch_view/calendar'); ?>"
                       class="cu-view-tab<?= $viewMode === 'calendar' ? ' is-active' : ''; ?>"
                       data-cu-view="calendar">
                        <i class="fa-regular fa-calendar"></i>
                        <span>Calendar</span>
                    </a>
                    <a href="<?= admin_url('tasks/switch_view/table'); ?>"
                       class="cu-view-tab<?= $viewMode === 'table' ? ' is-active' : ''; ?>"
                       data-cu-view="table">
                        <i class="fa-solid fa-table"></i>
                        <span>Table</span>
                    </a>
                </div>
            </div>

            <div class="cu-topbar-right">
                <?php if (staff_can('create', 'tasks')) { ?>
                <button type="button"
                        onclick="new_task(<?php if ($projectId) {
                            echo "'" . admin_url('tasks/task?rel_id=' . $projectId . '&rel_type=project') . "'";
                        } ?>); return false;"
                        class="btn btn-primary cu-new-task-btn">
                    <i class="fa-solid fa-plus tw-mr-1.5"></i>
                    <?= _l('new_task'); ?>
                </button>
                <?php } ?>
            </div>
        </div>

        <?php if ($viewMode !== 'table') { ?>
        <!-- ClickUp-style Status Strip & Filter Toolbar -->
        <div class="cu-toolbar">
            <div class="cu-toolbar-row">
                <div class="cu-search-wrap">
                    <i class="fa-solid fa-magnifying-glass cu-search-icon"></i>
                    <input type="search"
                           id="cu-task-search"
                           class="cu-search-input"
                           placeholder="<?= e(_l('search_tasks')); ?> (name, ID, or #tag)..."
                           autocomplete="off" />
                </div>

                <?php if ($viewMode === 'list') { ?>
                <div class="cu-control-group">
                    <label class="cu-control-label" for="cu-group-by">Group by</label>
                    <select id="cu-group-by" class="cu-select">
                        <option value="status">Status</option>
                        <option value="priority">Priority</option>
                        <option value="assignee">Assignee</option>
                        <option value="none">None</option>
                    </select>
                </div>

                <div class="cu-control-group">
                    <label class="cu-control-label" for="cu-sort-by">Sort</label>
                    <select id="cu-sort-by" class="cu-select">
                        <option value="duedate">Due Date</option>
                        <option value="priority">Priority</option>
                        <option value="startdate">Start Date</option>
                        <option value="name">Task Name</option>
                        <option value="dateadded">Created</option>
                    </select>
                </div>
                <?php } ?>

                <button type="button" id="cu-filter-my-tasks" class="cu-pill-toggle" aria-pressed="false">
                    <i class="fa-regular fa-user"></i>
                    <span><?= _l('home_my_tasks'); ?></span>
                </button>

                <?php if ($viewMode === 'list' || $viewMode === 'calendar') { ?>
                <button type="button" id="cu-filter-hide-completed" class="cu-pill-toggle" aria-pressed="false">
                    <i class="fa-regular fa-eye-slash"></i>
                    <span>Hide Completed</span>
                </button>
                <?php } ?>

                <div class="cu-control-group">
                    <select id="cu-filter-priority" class="cu-select" aria-label="Filter by Priority">
                        <option value="">All Priorities</option>
                        <?php foreach ($task_priorities as $p) { ?>
                        <option value="<?= e($p['id']); ?>"><?= e($p['name']); ?></option>
                        <?php } ?>
                    </select>
                </div>

                <div class="cu-control-group">
                    <select id="cu-filter-assignee" class="cu-select" aria-label="Filter by Assignee">
                        <option value="">All Assignees</option>
                        <option value="unassigned"><?= e(_l('task_no_assignees')); ?></option>
                        <?php foreach ($staffForJs as $st) { ?>
                        <option value="<?= e($st['id']); ?>"><?= e($st['full_name']); ?></option>
                        <?php } ?>
                    </select>
                </div>

                <button type="button" id="cu-clear-filters" class="cu-clear-btn hide">
                    <i class="fa-solid fa-xmark"></i> Clear
                </button>
            </div>

            <!-- Clickable Status Chips -->
            <div class="cu-status-strip" id="cu-status-strip">
                <button type="button" class="cu-status-chip is-active" data-status-filter="">
                    <span>All</span>
                    <span class="cu-chip-count"><?= e($totalAll); ?></span>
                </button>
                <?php foreach ($summaryData as $summary) { ?>
                <button type="button"
                        class="cu-status-chip"
                        data-status-filter="<?= e($summary['status_id']); ?>">
                    <span class="cu-status-dot" style="background:<?= e($summary['color']); ?>;"></span>
                    <span><?= e($summary['name']); ?></span>
                    <span class="cu-chip-count"><?= e($summary['total_tasks']); ?></span>
                </button>
                <?php } ?>
            </div>
        </div>
        <?php } ?>

        <!-- Main Workspace Content -->
        <?php if ($viewMode === 'board') { ?>
        <div class="cu-board-wrap">
            <div class="kan-ban-tab" id="kan-ban-tab" style="overflow:auto;">
                <div id="kanban-params">
                    <?= form_hidden('project_id', $projectId ?? ''); ?>
                </div>
                <div class="cu-board-scroll">
                    <div id="kan-ban" class="cu-board-columns"></div>
                </div>
            </div>
        </div>
        <?php } elseif ($viewMode === 'calendar') { ?>
        <div class="cu-calendar-panel">
            <div id="clickup-calendar"></div>
        </div>
        <?php } elseif ($viewMode === 'table') { ?>
        <div class="cu-table-toolbar tw-mb-3 tw-flex tw-justify-end">
            <?php $this->load->view('admin/tasks/filters', ['filters_wrapper_id' => 'vueApp', 'detached' => true]); ?>
        </div>
        <div class="panel_s">
            <div class="panel-body">
                <a href="#" data-toggle="modal" data-target="#tasks_bulk_actions"
                    class="hide bulk-actions-btn table-btn"
                    data-table=".table-tasks"><?= _l('bulk_actions'); ?></a>
                <div class="panel-table-full">
                    <?php $this->load->view('admin/tasks/_table', ['bulk_actions' => true]); ?>
                </div>
                <?php $this->load->view('admin/tasks/_bulk_actions'); ?>
            </div>
        </div>
        <?php } else { ?>
        <!-- ClickUp Grouped List View -->
        <div id="clickup-list-root" class="cu-list-root">
            <div class="cu-loading-state">
                <i class="fa-solid fa-circle-notch fa-spin tw-mr-2"></i> Loading tasks...
            </div>
        </div>

        <!-- Floating ClickUp Bulk Action Bar -->
        <div id="cu-bulk-bar" class="cu-bulk-bar hide" aria-live="polite">
            <div class="cu-bulk-count">
                <span id="cu-bulk-selected-num">0</span> selected
            </div>
            <div class="cu-bulk-actions">
                <select id="cu-bulk-status" class="cu-bulk-select" aria-label="Change Status">
                    <option value="">Set Status...</option>
                    <?php foreach ($task_statuses as $st) { ?>
                    <option value="<?= e($st['id']); ?>"><?= e($st['name']); ?></option>
                    <?php } ?>
                </select>
                <?php if (staff_can('edit', 'tasks')) { ?>
                <select id="cu-bulk-priority" class="cu-bulk-select" aria-label="Change Priority">
                    <option value="">Set Priority...</option>
                    <?php foreach ($task_priorities as $pr) { ?>
                    <option value="<?= e($pr['id']); ?>"><?= e($pr['name']); ?></option>
                    <?php } ?>
                </select>
                <?php } ?>
                <?php if (staff_can('delete', 'tasks')) { ?>
                <button type="button" id="cu-bulk-delete" class="cu-bulk-delete-btn">
                    <i class="fa-regular fa-trash-can"></i> Delete
                </button>
                <?php } ?>
                <button type="button" id="cu-bulk-clear" class="cu-bulk-clear-btn" title="Clear selection">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <?php } ?>
    </div>
</div>
<?php init_tail(); ?>
<script>
    taskid = '<?= e($taskid); ?>';
    window.CLICKUP_TASKS_CONFIG = <?= app\services\utilities\Js::from([
        'viewMode'   => $viewMode,
        'projectId'  => $projectId,
        'statuses'   => array_values($task_statuses ?? []),
        'priorities' => array_values($task_priorities ?? []),
        'staff'      => array_values($staffForJs),
        'canCreate'  => staff_can('create', 'tasks'),
        'canEdit'    => staff_can('edit', 'tasks'),
        'canDelete'  => staff_can('delete', 'tasks'),
        'completeStatusId' => Tasks_model::STATUS_COMPLETE,
        'lang' => [
            'addTask'      => _l('new_task'),
            'noTasks'      => _l('no_tasks_found'),
            'subtasks'     => _l('task_checklist_items'),
            'comments'     => _l('task_comments'),
            'attachments'  => _l('task_view_attachments'),
            'startTimer'   => _l('task_start_timer'),
            'stopTimer'    => _l('task_stop_timer'),
            'edit'         => _l('edit'),
            'delete'       => _l('delete'),
            'unassigned'   => _l('task_no_assignees'),
            'noDueDate'    => 'Set date',
            'confirmDelete'=> _l('confirm_action_prompt'),
        ],
    ]); ?>;
</script>
<script src="<?= base_url('assets/js/clickup-tasks.js'); ?>?v=<?= time(); ?>"></script>
</body>

</html>
