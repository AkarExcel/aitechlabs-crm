<?php defined('BASEPATH') or exit('No direct script access allowed');

$filterPriority = $this->input->get('priority');
$filterAssignee = $this->input->get('assignee');
$filterMyTasks  = $this->input->get('my_tasks') == '1';
$filterStatus   = $this->input->get('status_filter');

foreach ($task_statuses as $status) {
    if ($filterStatus !== null && $filterStatus !== '' && (string) $status['id'] !== (string) $filterStatus) {
        continue;
    }

    $kanBan = new app\services\tasks\TasksKanban($status['id']);
    $kanBan->search($this->input->get('search'))
        ->sortBy($this->input->get('sort_by'), $this->input->get('sort'))
        ->forProject($this->input->get('project_id'))
        ->withFilters($filterPriority, $filterAssignee, $filterMyTasks);

    if ($this->input->get('refresh')) {
        $kanBan->refresh($this->input->get('refresh')[$status['id']] ?? null);
    }

    $tasks       = $kanBan->get();
    $total_tasks = count($tasks);
    $total_pages = $kanBan->totalPages();
    $all_count   = $kanBan->countAll();
    ?>
<ul class="kan-ban-col tasks-kanban cu-board-col"
    data-col-status-id="<?= e($status['id']); ?>"
    data-total-pages="<?= e($total_pages); ?>"
    data-total="<?= e($total_tasks); ?>">
    <li class="kan-ban-col-wrapper">
        <div class="cu-col-shell">
            <div class="cu-col-header" data-status-id="<?= e($status['id']); ?>">
                <div class="cu-col-header-left">
                    <span class="cu-col-status-pill" style="background:<?= e($status['color']); ?>;">
                        <?= format_task_status($status['id'], false, true); ?>
                    </span>
                    <span class="cu-col-count" title="<?= e($all_count . ' ' . _l('tasks')); ?>">
                        <?= e($all_count); ?>
                    </span>
                </div>
                <?php if (staff_can('create', 'tasks')) { ?>
                <button type="button"
                        class="cu-col-add-icon"
                        data-cu-board-add-trigger="<?= e($status['id']); ?>"
                        title="<?= e(_l('new_task')); ?>">
                    <i class="fa-solid fa-plus"></i>
                </button>
                <?php } ?>
            </div>

            <div class="kan-ban-content-wrapper cu-col-body">
                <div class="kan-ban-content">
                    <ul class="status tasks-status sortable relative cu-card-list"
                        data-task-status-id="<?= e($status['id']); ?>">
                        <?php
                        foreach ($tasks as $task) {
                            if ($task['status'] == $status['id']) {
                                $this->load->view('admin/tasks/_kan_ban_card', ['task' => $task, 'status' => $status['id']]);
                            }
                        } ?>
                        <?php if ($total_tasks > 0) { ?>
                        <li class="text-center not-sortable kanban-load-more"
                            data-load-status="<?= e($status['id']); ?>">
                            <a href="#" class="btn btn-default btn-sm btn-block cu-load-more-btn<?php if ($total_pages <= 1 || $kanBan->getPage() == $total_pages) {
                                echo ' disabled';
                            } ?>"
                                data-page="<?= $kanBan->getPage(); ?>"
                                onclick="kanban_load_more(<?= e($status['id']); ?>,this,'tasks/tasks_kanban_load_more',265,360); return false;"><?= _l('load_more'); ?></a>
                        </li>
                        <?php } ?>
                        <li class="text-center not-sortable mtop30 kanban-empty cu-col-empty<?php if ($total_tasks > 0) {
                            echo ' hide';
                        } ?>">
                            <div class="cu-col-empty-inner">
                                <i class="fa-regular fa-circle-check"></i>
                                <span><?= _l('no_tasks_found'); ?></span>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <?php if (staff_can('create', 'tasks')) { ?>
            <div class="cu-col-footer">
                <button type="button"
                        class="cu-board-add-btn"
                        data-cu-board-add-trigger="<?= e($status['id']); ?>">
                    <i class="fa-solid fa-plus"></i>
                    <span>Add Task</span>
                </button>
                <form class="cu-board-quick-form hide" data-cu-board-quick-form="<?= e($status['id']); ?>">
                    <input type="text"
                           class="cu-board-quick-input"
                           name="name"
                           placeholder="Task title... (Enter to save)"
                           autocomplete="off" />
                    <div class="cu-board-quick-actions">
                        <button type="submit" class="btn btn-primary btn-xs">Add</button>
                        <button type="button" class="btn btn-default btn-xs cu-board-quick-cancel">Cancel</button>
                    </div>
                </form>
            </div>
            <?php } ?>
        </div>
    </li>
</ul>
<?php } ?>
