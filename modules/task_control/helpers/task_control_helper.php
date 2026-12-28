<?php

defined('BASEPATH') or exit('No direct script access allowed');

/* ======================================================================
 * Small helpers
 * ==================================================================== */

function task_control_opt_on($name)
{
    return (string) get_option('task_control_' . $name) === '1';
}

function task_control_open_statuses()
{
    return [1, 2, 3, 4];
}

function task_control_add_status($statuses)
{
    $statuses[] = [
        'id'             => TASK_CONTROL_STATUS_AWAITING,
        'color'          => '#f59e0b',
        'name'           => _l('task_control_status_awaiting'),
        'order'          => 50,
        'filter_default' => true,
    ];

    return $statuses;
}

function task_control_task($id)
{
    return get_instance()->db->where('id', (int) $id)->get(db_prefix() . 'tasks')->row();
}

function task_control_staff_active($staff_id)
{
    if (!$staff_id) {
        return false;
    }

    return (bool) get_instance()->db->where('staffid', (int) $staff_id)->where('active', 1)->count_all_results(db_prefix() . 'staff');
}

function task_control_staff_name($staff_id)
{
    return $staff_id ? trim((string) get_staff_full_name($staff_id)) : '';
}

function task_control_assignee_ids($task_id)
{
    $rows = get_instance()->db->select('staffid')->where('taskid', (int) $task_id)->order_by('id')->get(db_prefix() . 'task_assigned')->result();

    return array_map(function ($r) {
        return (int) $r->staffid;
    }, $rows);
}

function task_control_meta($task_id)
{
    return get_instance()->db->where('task_id', (int) $task_id)->get(db_prefix() . 'task_control_meta')->row();
}

function task_control_meta_set($task_id, array $data)
{
    $CI = &get_instance();
    $t  = db_prefix() . 'task_control_meta';
    if ($CI->db->where('task_id', (int) $task_id)->count_all_results($t) > 0) {
        $CI->db->where('task_id', (int) $task_id)->update($t, $data);
    } else {
        $data['task_id'] = (int) $task_id;
        $CI->db->insert($t, $data);
    }
}

/** Direct reports of a line manager (active staff whose "Reports To" is this person). */
function task_control_team_ids($manager_id)
{
    $CI   = &get_instance();
    $rows = $CI->db->select('staffid')->where('reports_to', (int) $manager_id)->where('active', 1)->get(db_prefix() . 'staff')->result();
    $ids  = array_map(function ($r) {
        return (int) $r->staffid;
    }, $rows);
    $fallback = (int) get_option('task_control_fallback_manager');
    if ($fallback && $fallback === (int) $manager_id) {
        // staff with no Reports To are looked after by the fallback manager
        $none = $CI->db->select('staffid')->where('active', 1)->group_start()->where('reports_to IS NULL', null, false)->or_where('reports_to', 0)->group_end()->get(db_prefix() . 'staff')->result();
        foreach ($none as $r) {
            if ((int) $r->staffid !== $fallback) {
                $ids[] = (int) $r->staffid;
            }
        }
    }

    return array_values(array_unique($ids));
}

function task_control_can_see_reports($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (is_admin($staff_id) || staff_can('view', TASK_CONTROL_MODULE)) {
        return true;
    }

    return count(task_control_team_ids($staff_id)) > 0;
}

/** The line manager of a staff member: their Reports To when active, otherwise the fallback manager chosen in settings. */
function task_control_line_manager($staff_id)
{
    $CI  = &get_instance();
    $row = $CI->db->select('reports_to')->where('staffid', (int) $staff_id)->get(db_prefix() . 'staff')->row();
    $mgr = $row ? (int) $row->reports_to : 0;
    if ($mgr && $mgr !== (int) $staff_id && task_control_staff_active($mgr)) {
        return $mgr;
    }
    $fallback = (int) get_option('task_control_fallback_manager');
    if ($fallback && $fallback !== (int) $staff_id && task_control_staff_active($fallback)) {
        return $fallback;
    }

    return 0;
}

function task_control_line_managers_of_task($task_id)
{
    $out = [];
    foreach (task_control_assignee_ids($task_id) as $sid) {
        $m = task_control_line_manager($sid);
        if ($m) {
            $out[] = $m;
        }
    }

    return array_values(array_unique($out));
}

/* ======================================================================
 * Who confirms a completed task
 * ==================================================================== */

/**
 * The creator confirms. If the creator is also an assignee (or has left), the line manager of the assignees confirms.
 * After the backup period without confirmation the line manager may confirm as well. If nobody can be found, the
 * administrators can. Nobody ever confirms their own work.
 */
function task_control_confirmer_ids($task)
{
    $CI        = &get_instance();
    $assignees = task_control_assignee_ids($task->id);
    $creator   = empty($task->is_added_from_contact) ? (int) $task->addedfrom : 0;
    $creator_ok = $creator && task_control_staff_active($creator) && !in_array($creator, $assignees, true);
    $ids       = $creator_ok ? [$creator] : [];

    $meta       = task_control_meta($task->id);
    $backup_sec = max(1, (int) get_option('task_control_backup_days')) * 86400;
    $backup_due = $meta && !empty($meta->completed_at) && (time() - strtotime($meta->completed_at)) >= $backup_sec;
    if (!$creator_ok || $backup_due) {
        $ids = array_merge($ids, task_control_line_managers_of_task($task->id));
    }
    $ids = array_values(array_unique(array_diff($ids, $assignees)));

    if (empty($ids)) {
        $admins = $CI->db->select('staffid')->where('admin', 1)->where('active', 1)->get(db_prefix() . 'staff')->result();
        foreach ($admins as $a) {
            if (!in_array((int) $a->staffid, $assignees, true)) {
                $ids[] = (int) $a->staffid;
            }
        }
    }

    return $ids;
}

function task_control_can_confirm($task, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return $staff_id && in_array((int) $staff_id, task_control_confirmer_ids($task), true);
}

function task_control_can_manage($task, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$staff_id) {
        return false;
    }

    return in_array((int) $staff_id, task_control_assignee_ids($task->id), true)
        || (empty($task->is_added_from_contact) && (int) $task->addedfrom === (int) $staff_id)
        || staff_can('edit', 'tasks');
}

/* ======================================================================
 * Dependencies and subtasks
 * ==================================================================== */

function task_control_open_dependencies($task_id)
{
    $p = db_prefix();

    return get_instance()->db->query("SELECT t.id, t.name, t.status FROM {$p}task_control_dependencies d JOIN {$p}tasks t ON t.id = d.depends_on_id
        WHERE d.task_id = " . (int) $task_id . ' AND t.status <> 5 ORDER BY t.id')->result();
}

function task_control_dependencies($task_id)
{
    $p = db_prefix();

    return get_instance()->db->query("SELECT d.id AS dep_id, t.id, t.name, t.status FROM {$p}task_control_dependencies d JOIN {$p}tasks t ON t.id = d.depends_on_id
        WHERE d.task_id = " . (int) $task_id . ' ORDER BY t.id')->result();
}

function task_control_subtasks($task_id)
{
    $p = db_prefix();

    return get_instance()->db->query("SELECT t.id, t.name, t.status, t.duedate FROM {$p}task_control_meta m JOIN {$p}tasks t ON t.id = m.task_id
        WHERE m.parent_id = " . (int) $task_id . ' ORDER BY t.id')->result();
}

/** Why a task cannot be completed yet, or '' when nothing blocks it. */
function task_control_blocked_reason($task_id)
{
    $deps = task_control_open_dependencies($task_id);
    if (!empty($deps)) {
        return _l('task_control_blocked_by_deps', implode(', ', array_map(function ($d) {
            return '#' . $d->id . ' ' . $d->name;
        }, $deps)));
    }
    $open = array_filter(task_control_subtasks($task_id), function ($s) {
        return (int) $s->status !== 5;
    });
    if (!empty($open)) {
        return _l('task_control_blocked_by_subtasks', count($open));
    }

    return '';
}

/** True when making $depends_on a predecessor of $task_id would create a loop. */
function task_control_would_loop($task_id, $depends_on)
{
    $CI    = &get_instance();
    $seen  = [];
    $stack = [(int) $depends_on];
    while ($stack) {
        $cur = array_pop($stack);
        if ($cur === (int) $task_id) {
            return true;
        }
        if (isset($seen[$cur])) {
            continue;
        }
        $seen[$cur] = true;
        foreach ($CI->db->select('depends_on_id')->where('task_id', $cur)->get(db_prefix() . 'task_control_dependencies')->result() as $r) {
            $stack[] = (int) $r->depends_on_id;
        }
    }

    return false;
}

/* ======================================================================
 * Required fields and request guard
 * ==================================================================== */

function task_control_missing_fields($post, $task_id = '')
{
    $missing = [];
    if (task_control_opt_on('require_assignee')) {
        if ($task_id === '') {
            $a = array_filter((array) ($post['assignees'] ?? []));
            if (empty($a)) {
                $missing[] = _l('task_control_field_assignee');
            }
        } elseif (count(task_control_assignee_ids($task_id)) === 0) {
            $missing[] = _l('task_control_field_assignee');
        }
    }
    if (task_control_opt_on('require_due') && trim((string) ($post['duedate'] ?? '')) === '') {
        $missing[] = _l('task_control_field_due');
    }
    if (task_control_opt_on('require_description')) {
        $d = trim(strip_tags(str_replace('&nbsp;', ' ', html_entity_decode((string) ($post['description'] ?? '')))));
        if ($d === '') {
            $missing[] = _l('task_control_field_description');
        }
    }
    if (task_control_opt_on('require_priority') && (int) ($post['priority'] ?? 0) <= 0) {
        $missing[] = _l('task_control_field_priority');
    }

    return $missing;
}

/** Stops the request with a message the CRM's own JavaScript shows (task form: 400 + JSON string). */
function task_control_fail($message)
{
    if (!headers_sent()) {
        header('HTTP/1.0 400 Bad error');
        header('X-Task-Control: 1');
    }
    echo json_encode($message);
    die;
}

function task_control_guard()
{
    if (!is_staff_logged_in()) {
        return;
    }
    $CI = &get_instance();
    // the CRM's own To-Do page gives way to the upgraded one
    if ($CI->router->fetch_class() === 'todo' && $CI->router->fetch_method() === 'index' && !$CI->input->is_ajax_request()) {
        redirect(admin_url('task_control/mytodo'));
    }
    if ($CI->router->fetch_class() !== 'tasks') {
        return;
    }
    task_control_sweep_unconfirmed();
    $CI->load->model('tasks_model');

    $method = $CI->router->fetch_method();
    $rseg   = $CI->uri->rsegments;
    $post   = $CI->input->post();

    if ($method === 'task' && !empty($post)) {
        $task_id = isset($rseg[3]) ? (string) $rseg[3] : '';
        // The CRM writes every posted field into the tasks table, so our extra field must be taken out before it runs.
        $reason_posted = trim((string) ($post['due_change_reason'] ?? ''));
        unset($_POST['due_change_reason']);
        $post['due_change_reason'] = $reason_posted;
        $missing = task_control_missing_fields($post, $task_id);
        if (!empty($missing)) {
            task_control_fail(_l('task_control_required_msg', implode(', ', $missing)));
        }
        if ($task_id !== '') {
            $old = task_control_task($task_id);
            $new = to_sql_date((string) ($post['duedate'] ?? ''));
            if ($old && !empty($old->duedate) && $new && $new !== $old->duedate && !in_array((int) $old->status, [5, TASK_CONTROL_STATUS_AWAITING], true)) {
                $reason = trim((string) ($post['due_change_reason'] ?? ''));
                if (mb_strlen($reason) < 5) {
                    task_control_fail(_l('task_control_due_reason_required'));
                }
                $GLOBALS['task_control_due_pending'][(int) $task_id] = ['old' => $old->duedate, 'new' => $new, 'reason' => mb_substr($reason, 0, 500)];
            }
        }

        return;
    }

    if ($method === 'task_single_inline_update' && !empty($post) && array_key_exists('duedate', $post)) {
        task_control_fail(_l('task_control_due_inline_blocked'));
    }

    if ($method === 'remove_assignee' && isset($rseg[4])) {
        $task = task_control_task($rseg[4]);
        if ($task && (int) $task->status !== 5 && count(task_control_assignee_ids($task->id)) <= 1 && task_control_opt_on('require_assignee')) {
            task_control_fail(_l('task_control_keep_assignee'));
        }
    }

    if (in_array($method, ['remove_assignee', 'remove_follower', 'checkbox_action', 'delete_checklist_item', 'remove_task_attachment', 'upload_file', 'add_reminder', 'make_public'], true)) {
        task_control_log_request($method, $rseg, $post);
    }

    if ($method === 'mark_as' && isset($rseg[3], $rseg[4]) && (int) $rseg[3] === 5) {
        $task = task_control_task($rseg[4]);
        if (!$task || (int) $task->status === 5) {
            return; // 5 -> anything is the core "unmark complete" path
        }
        $blocked = task_control_blocked_reason($task->id);
        if ($blocked !== '') {
            task_control_fail($blocked);
        }
        if (!task_control_can_confirm($task)) {
            // Not the confirmer: the task goes to Awaiting Confirmation instead of Complete. Answered here, in the same
            // JSON shape the CRM's own mark_as returns, so the task window refreshes correctly.
            $allowed = $CI->tasks_model->is_task_assignee(get_staff_user_id(), $task->id)
                || $CI->tasks_model->is_task_creator(get_staff_user_id(), $task->id)
                || staff_can('edit', 'tasks');
            if (!$allowed) {
                echo json_encode(['success' => false, 'message' => '', 'taskHtml' => '']);
                die;
            }
            if ((int) $task->status !== TASK_CONTROL_STATUS_AWAITING) {
                $CI->db->where('end_time IS NULL')->where('task_id', (int) $task->id)->update(db_prefix() . 'taskstimers', ['end_time' => time()]);
                task_control_mark_awaiting($task->id, get_staff_user_id(), date('Y-m-d H:i:s'));
            }
            $html = '';
            if ($CI->input->get('single_task') === 'true') {
                $CI->load->model('projects_model');
                $html = $CI->get_task_data($task->id, true);
            }
            echo json_encode(['success' => true, 'message' => _l('task_control_marked_awaiting'), 'taskHtml' => $html]);
            die;
        }
    }
}

/* ======================================================================
 * Hooks
 * ==================================================================== */

function task_control_refresh_department($task_id)
{
    $CI  = &get_instance();
    $a   = task_control_assignee_ids($task_id);
    $dep = null;
    if (!empty($a)) {
        $row = $CI->db->select('departmentid')->where('staffid', $a[0])->order_by('departmentid')->limit(1)->get(db_prefix() . 'staff_departments')->row();
        $dep = $row ? (int) $row->departmentid : null;
    }
    task_control_meta_set($task_id, ['department_id' => $dep]);
}

function task_control_on_task_added($task_id)
{
    task_control_refresh_department($task_id);
    $names = array_map('task_control_staff_name', task_control_assignee_ids($task_id));
    task_control_log($task_id, 'created', 'created the task' . (!empty($names) ? ' and assigned it to ' . implode(', ', $names) : ''));
}

function task_control_on_assignee_added($data)
{
    if (!empty($data['task_id'])) {
        task_control_refresh_department($data['task_id']);
        // while a task is being created the "created" line already names the assignees
        if (get_instance()->db->where('task_id', (int) $data['task_id'])->count_all_results(db_prefix() . 'task_control_log') === 0) {
            return;
        }
        // the CRM sends the id of the assignment row in "staff_id", so look the person up
        $row = get_instance()->db->select('staffid')->where('id', (int) ($data['staff_id'] ?? 0))->get(db_prefix() . 'task_assigned')->row();
        task_control_log($data['task_id'], 'assignee_added', 'added ' . task_control_staff_name($row ? $row->staffid : 0) . ' as an assignee');
    }
}

function task_control_on_task_updated($task_id)
{
    $pending = $GLOBALS['task_control_due_pending'][(int) $task_id] ?? null;
    foreach (task_control_describe_edit($task_id) as $line) {
        if (strpos($line, 'DUE:') === 0) {
            list($from, $to) = explode('|', substr($line, 4));
            $line = 'changed the due date from ' . $from . ' to ' . $to . ($pending ? '. Reason: ' . $pending['reason'] : '');
        }
        task_control_log($task_id, 'edited', $line);
    }
    if (!$pending) {
        return;
    }
    unset($GLOBALS['task_control_due_pending'][(int) $task_id]);
    $CI = &get_instance();
    $CI->db->insert(db_prefix() . 'task_control_due_log', [
        'task_id' => (int) $task_id, 'old_due' => $pending['old'], 'new_due' => $pending['new'], 'reason' => $pending['reason'],
        'changed_by' => get_staff_user_id() ?: null, 'date_changed' => date('Y-m-d H:i:s'),
    ]);
    // A due date pushed back after it had already passed is the line manager's business
    if ($pending['old'] < date('Y-m-d') && $pending['new'] > $pending['old']) {
        $task = task_control_task($task_id);
        if ($task) {
            task_control_notify(task_control_line_managers_of_task($task_id), 'not_task_control_due_moved', $task, [$task->name, _d($pending['old']), _d($pending['new'])],
                _l('task_control_mail_due_moved_subject'), _l('task_control_mail_due_moved_body', [html_escape(task_control_staff_name(get_staff_user_id())), html_escape($task->name), _d($pending['old']), _d($pending['new']), html_escape($pending['reason'])]));
        }
    }
}

function task_control_on_task_deleted($task_id)
{
    $CI = &get_instance();
    $p  = db_prefix();
    $CI->db->where('parent_id', (int) $task_id)->update($p . 'task_control_meta', ['parent_id' => null]);
    $CI->db->where('task_id', (int) $task_id)->delete($p . 'task_control_meta');
    $CI->db->where('task_id', (int) $task_id)->delete($p . 'task_control_dependencies');
    $CI->db->where('depends_on_id', (int) $task_id)->delete($p . 'task_control_dependencies');
    $CI->db->where('task_id', (int) $task_id)->delete($p . 'task_control_due_log');
    $CI->db->where('task_id', (int) $task_id)->delete($p . 'task_control_log');
}

/** Put a task into Awaiting Confirmation and tell whoever must confirm it. */
function task_control_mark_awaiting($task_id, $completed_by, $completed_at)
{
    $CI = &get_instance();
    $CI->db->where('id', (int) $task_id)->update(db_prefix() . 'tasks', ['status' => TASK_CONTROL_STATUS_AWAITING, 'datefinished' => null]);
    task_control_meta_set($task_id, ['completed_by' => $completed_by ?: null, 'completed_at' => $completed_at, 'confirmed_by' => null, 'confirmed_at' => null, 'confirm_reminder_at' => null]);
    task_control_log($task_id, 'awaiting', $completed_by ? 'marked the task as done. It now waits for confirmation' : 'The task was completed without confirmation, so it was moved to Awaiting Confirmation', $completed_by ?: 0);
    $task = task_control_task($task_id);
    if ($task) {
        $who = task_control_staff_name($completed_by) ?: _l('task_control_someone');
        task_control_notify(task_control_confirmer_ids($task), 'not_task_control_awaiting', $task, [$task->name, $who],
            _l('task_control_mail_awaiting_subject'), _l('task_control_mail_awaiting_body', [html_escape($who), html_escape($task->name)]));
    }
}

function task_control_on_status_changed($data)
{
    $status  = (int) ($data['status'] ?? 0);
    $task_id = (int) ($data['task_id'] ?? 0);
    $task    = $task_id ? task_control_task($task_id) : null;
    if (!$task) {
        return;
    }
    $CI = &get_instance();
    $me = (int) get_staff_user_id();
    $now = date('Y-m-d H:i:s');

    if ($status === 5) {
        // Reached through a route we could not redirect (for example the bulk action): apply the same rules afterwards.
        if (task_control_blocked_reason($task_id) !== '') {
            $CI->db->where('id', $task_id)->update(db_prefix() . 'tasks', ['status' => 4, 'datefinished' => null]);

            return;
        }
        if (!task_control_can_confirm($task, $me)) {
            task_control_mark_awaiting($task_id, $me, $now);

            return;
        }
        $meta = task_control_meta($task_id);
        task_control_log($task_id, 'confirmed', 'confirmed the task as complete');
        task_control_meta_set($task_id, [
            'confirmed_by' => $me ?: null, 'confirmed_at' => $now,
            'completed_by' => ($meta && $meta->completed_by) ? $meta->completed_by : ($me ?: null),
            'completed_at' => ($meta && $meta->completed_at) ? $meta->completed_at : $now,
        ]);

        return;
    }
    if ($status === TASK_CONTROL_STATUS_AWAITING) {
        if (task_control_blocked_reason($task_id) !== '') {
            $CI->db->where('id', $task_id)->update(db_prefix() . 'tasks', ['status' => 4]);

            return;
        }
        task_control_mark_awaiting($task_id, $me, $now);

        return;
    }
    // reopened or any other working status: the old confirmation no longer stands
    task_control_meta_set($task_id, ['confirmed_by' => null, 'confirmed_at' => null]);
    task_control_log($task_id, 'status', 'changed the status to ' . task_control_status_name($status));
}

/**
 * Tasks that reached Complete without going through confirmation (for example by dragging a card on the board)
 * are moved to Awaiting Confirmation. Only completions after the module was installed are touched.
 */
function task_control_sweep_unconfirmed()
{
    $last = (int) get_option('task_control_sweep_last');
    if (time() - $last < 60) {
        return;
    }
    update_option('task_control_sweep_last', time());
    $CI   = &get_instance();
    $p    = db_prefix();
    $rows = $CI->db->query("SELECT t.id, t.datefinished FROM {$p}tasks t LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id
        WHERE t.status = 5 AND t.datefinished IS NOT NULL AND t.datefinished >= ? AND (m.confirmed_at IS NULL) LIMIT 50", [get_option('task_control_installed_at')])->result();
    foreach ($rows as $r) {
        task_control_mark_awaiting($r->id, 0, $r->datefinished);
    }
}

/* ======================================================================
 * Activity log: one line for everything that happens to a task
 * ==================================================================== */

function task_control_log($task_id, $action, $text, $staff_id = null)
{
    if (!$task_id) {
        return;
    }
    $sid = $staff_id === null ? (int) get_staff_user_id() : (int) $staff_id;
    get_instance()->db->insert(db_prefix() . 'task_control_log', [
        'task_id' => (int) $task_id, 'staff_id' => $sid ?: null, 'action' => $action,
        'description' => mb_substr((string) $text, 0, 1000), 'date_added' => date('Y-m-d H:i:s'),
    ]);
}

function task_control_log_rows($task_id)
{
    return get_instance()->db->where('task_id', (int) $task_id)->order_by('date_added', 'DESC')->order_by('id', 'DESC')->limit(300)->get(db_prefix() . 'task_control_log')->result();
}

function task_control_status_name($status)
{
    return (string) format_task_status((int) $status, false, true);
}

/** Remember how the task looked before an edit, so the log can say exactly what changed. */
function task_control_capture_old($data, $id)
{
    $GLOBALS['task_control_edit'][(int) $id] = ['old' => task_control_task($id), 'new' => $data];

    return $data;
}

function task_control_normalise_date($v)
{
    $v = trim((string) $v);
    if ($v === '' || $v === '0000-00-00') {
        return '';
    }

    return preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : (string) to_sql_date($v);
}

function task_control_describe_edit($task_id)
{
    $cap = $GLOBALS['task_control_edit'][(int) $task_id] ?? null;
    unset($GLOBALS['task_control_edit'][(int) $task_id]);
    if (!$cap || !$cap['old']) {
        return [];
    }
    $old = $cap['old'];
    $new = $cap['new'];
    $out = [];
    if (isset($new['name']) && trim((string) $new['name']) !== (string) $old->name) {
        $out[] = 'renamed the task from "' . $old->name . '" to "' . trim((string) $new['name']) . '"';
    }
    if (isset($new['description']) && trim(strip_tags((string) $new['description'])) !== trim(strip_tags((string) $old->description))) {
        $out[] = 'edited the description';
    }
    if (isset($new['priority']) && (int) $new['priority'] !== (int) $old->priority) {
        $out[] = 'changed the priority from ' . task_priority($old->priority) . ' to ' . task_priority($new['priority']);
    }
    if (isset($new['startdate']) && task_control_normalise_date($new['startdate']) !== task_control_normalise_date($old->startdate)) {
        $out[] = 'changed the start date from ' . ($old->startdate ? _d($old->startdate) : 'none') . ' to ' . (task_control_normalise_date($new['startdate']) ? _d(task_control_normalise_date($new['startdate'])) : 'none');
    }
    if (isset($new['duedate']) && task_control_normalise_date($new['duedate']) !== task_control_normalise_date($old->duedate)) {
        $out[] = 'DUE:' . ($old->duedate ? _d($old->duedate) : 'none') . '|' . (task_control_normalise_date($new['duedate']) ? _d(task_control_normalise_date($new['duedate'])) : 'none');
    }
    if (isset($new['billable']) && (int) $new['billable'] !== (int) $old->billable) {
        $out[] = ((int) $new['billable'] ? 'marked the task as billable' : 'marked the task as not billable');
    }
    if (isset($new['hourly_rate']) && (float) $new['hourly_rate'] !== (float) $old->hourly_rate) {
        $out[] = 'changed the hourly rate';
    }

    return $out;
}

function task_control_log_follower($d)
{
    task_control_log($d['task_id'] ?? 0, 'follower_added', 'added ' . task_control_staff_name($d['staff_id'] ?? 0) . ' as a follower');
}

function task_control_log_comment_added($d)
{
    task_control_log($d['task_id'] ?? 0, 'comment', 'added a comment');
}

function task_control_log_comment_updated($d)
{
    task_control_log($d['task_id'] ?? 0, 'comment', 'edited a comment');
}

function task_control_log_comment_deleted($d)
{
    task_control_log($d['task_id'] ?? 0, 'comment', 'deleted a comment');
}

function task_control_log_checklist_added($d)
{
    $row = get_instance()->db->select('description')->where('id', (int) ($d['checklist_id'] ?? 0))->get(db_prefix() . 'task_checklist_items')->row();
    task_control_log($d['task_id'] ?? 0, 'checklist', 'added the checklist item "' . ($row ? mb_substr($row->description, 0, 120) : '') . '"');
}

function task_control_log_timer_started($d)
{
    task_control_log($d['task_id'] ?? 0, 'timer', 'started the timer');
}

/** Actions the CRM does not announce: logged from the request itself, only when the person is allowed to do them. */
function task_control_log_request($method, $rseg, $post)
{
    $CI = &get_instance();
    $p  = db_prefix();
    $id = isset($rseg[3]) ? (int) $rseg[3] : 0;
    switch ($method) {
        case 'remove_assignee':
            $task = isset($rseg[4]) ? task_control_task($rseg[4]) : null;
            $row  = $CI->db->select('staffid')->where('id', $id)->get($p . 'task_assigned')->row();
            if ($task && $row && task_control_can_manage($task)) {
                task_control_log($task->id, 'assignee_removed', 'removed ' . task_control_staff_name($row->staffid) . ' as an assignee');
            }
            break;
        case 'remove_follower':
            $task = isset($rseg[4]) ? task_control_task($rseg[4]) : null;
            $row  = $CI->db->select('staffid')->where('id', $id)->get($p . 'task_followers')->row();
            if ($task && $row && task_control_can_manage($task)) {
                task_control_log($task->id, 'follower_removed', 'removed ' . task_control_staff_name($row->staffid) . ' as a follower');
            }
            break;
        case 'checkbox_action':
            $item = $CI->db->where('id', $id)->get($p . 'task_checklist_items')->row();
            $task = $item ? task_control_task($item->taskid) : null;
            if ($task && task_control_can_manage($task)) {
                task_control_log($task->id, 'checklist', ((int) ($rseg[4] ?? 0) === 1 ? 'ticked' : 'unticked') . ' the checklist item "' . mb_substr($item->description, 0, 120) . '"');
            }
            break;
        case 'delete_checklist_item':
            $item = $CI->db->where('id', $id)->get($p . 'task_checklist_items')->row();
            $task = $item ? task_control_task($item->taskid) : null;
            if ($task && task_control_can_manage($task)) {
                task_control_log($task->id, 'checklist', 'deleted the checklist item "' . mb_substr($item->description, 0, 120) . '"');
            }
            break;
        case 'remove_task_attachment':
            $f    = $CI->db->where('id', $id)->where('rel_type', 'task')->get($p . 'files')->row();
            $task = $f ? task_control_task($f->rel_id) : null;
            if ($task && task_control_can_manage($task)) {
                // logged only if the file is really gone once the request has finished
                $staff = (int) get_staff_user_id();
                register_shutdown_function(function () use ($id, $task, $f, $staff) {
                    if (get_instance()->db->where('id', $id)->count_all_results(db_prefix() . 'files') === 0) {
                        task_control_log($task->id, 'file', 'deleted the file "' . $f->file_name . '"', $staff);
                    }
                });
            }
            break;
        case 'upload_file':
            $task = task_control_task($post['taskid'] ?? 0);
            if ($task && task_control_can_manage($task)) {
                // logged only for files that were really saved
                $staff  = (int) get_staff_user_id();
                $max_id = (int) ($CI->db->select_max('id')->where('rel_type', 'task')->where('rel_id', (int) $task->id)->get($p . 'files')->row()->id ?? 0);
                register_shutdown_function(function () use ($task, $max_id, $staff) {
                    $new = get_instance()->db->select('file_name')->where('rel_type', 'task')->where('rel_id', (int) $task->id)->where('id >', $max_id)->get(db_prefix() . 'files')->result();
                    if (!empty($new)) {
                        task_control_log($task->id, 'file', 'uploaded ' . implode(', ', array_map(function ($r) {
                            return '"' . $r->file_name . '"';
                        }, $new)), $staff);
                    }
                });
            }
            break;
        case 'add_reminder':
            $task = task_control_task($id);
            if ($task && task_control_can_manage($task)) {
                task_control_log($task->id, 'reminder', 'added a reminder');
            }
            break;
        case 'make_public':
            $task = task_control_task($id);
            if ($task && task_control_can_manage($task)) {
                task_control_log($task->id, 'visibility', 'made the task public');
            }
            break;
    }
}

/* ======================================================================
 * Notifications and email
 * ==================================================================== */

function task_control_send_email($staff_id, $subject, $html)
{
    $CI  = &get_instance();
    $row = $CI->db->select('email')->where('staffid', (int) $staff_id)->where('active', 1)->get(db_prefix() . 'staff')->row();
    if (!$row || empty($row->email)) {
        return false;
    }
    $CI->email->clear(true);
    $CI->email->from(get_option('smtp_email'), get_option('companyname'));
    $CI->email->to($row->email);
    $CI->email->subject($subject);
    $CI->email->message('<div style="font-family:Arial,sans-serif;font-size:14px;">' . $html . '<p style="color:#888;font-size:12px;">' . html_escape(get_option('companyname')) . ' - ' . _l('task_control') . '</p></div>');

    return @$CI->email->send();
}

/** Bell notification plus an email, to each staff member once. */
function task_control_notify($staff_ids, $description_key, $task, array $args, $subject, $body)
{
    $sent = [];
    foreach ((array) $staff_ids as $sid) {
        $sid = (int) $sid;
        if (!$sid || isset($sent[$sid]) || $sid === (int) get_staff_user_id()) {
            continue;
        }
        $sent[$sid] = true;
        add_notification(['description' => $description_key, 'touserid' => $sid, 'fromuserid' => (int) get_staff_user_id(), 'link' => '#taskid=' . $task->id, 'additional_data' => serialize($args)]);
        try {
            task_control_send_email($sid, $subject, '<p>' . $body . '</p><p><a href="' . admin_url('tasks/view/' . $task->id) . '">' . _l('task_control_open_task') . '</a></p>');
        } catch (\Throwable $th) {
            log_message('error', 'task_control email: ' . $th->getMessage());
        }
    }
    if (!empty($sent) && function_exists('pusher_trigger_notification')) {
        pusher_trigger_notification(array_keys($sent));
    }
}

/* ======================================================================
 * Cron: escalation, backup reminder, daily digest, Monday manager digest
 * ==================================================================== */

function task_control_task_table($rows, $with_person = false)
{
    $h = '<table cellpadding="6" style="border-collapse:collapse;border:1px solid #ddd;font-size:13px;"><tr style="background:#f2f2f2;"><th align="left">' . _l('task') . '</th>'
        . ($with_person ? '<th align="left">' . _l('task_control_person') . '</th>' : '') . '<th align="left">' . _l('task_control_due') . '</th></tr>';
    foreach ($rows as $r) {
        $h .= '<tr><td style="border-top:1px solid #ddd;"><a href="' . admin_url('tasks/view/' . $r['id']) . '">#' . (int) $r['id'] . ' ' . html_escape($r['name']) . '</a></td>'
            . ($with_person ? '<td style="border-top:1px solid #ddd;">' . html_escape($r['person']) . '</td>' : '')
            . '<td style="border-top:1px solid #ddd;">' . ($r['due'] ? _d($r['due']) : '-') . '</td></tr>';
    }

    return $h . '</table>';
}

function task_control_cron()
{
    task_control_sweep_unconfirmed();
    $today = date('Y-m-d');
    if ((int) date('G') < 7 || get_option('task_control_cron_last_daily') === $today) {
        return;
    }
    update_option('task_control_cron_last_daily', $today);
    try {
        task_control_run_escalations();
        task_control_run_backup_reminders();
        task_control_todo_run_reminders();
        if ((int) date('w') !== 0) { // no digest on Sunday
            task_control_run_staff_digest();
        }
        if ((int) date('w') === 1 && get_option('task_control_cron_last_weekly') !== $today) {
            update_option('task_control_cron_last_weekly', $today);
            task_control_run_manager_digest();
            task_control_run_md_report();
        }
    } catch (\Throwable $th) {
        log_message('error', 'task_control_cron: ' . $th->getMessage());
    }
}

/** Tasks that became overdue after the module was installed: tell the line manager and the creator once. */
function task_control_run_escalations()
{
    $CI = &get_instance();
    $p  = db_prefix();
    $rows = $CI->db->query("SELECT t.* FROM {$p}tasks t LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id
        WHERE t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE() AND t.duedate >= DATE(?) AND m.escalated_at IS NULL", [get_option('task_control_installed_at')])->result();
    $per = [];
    foreach ($rows as $t) {
        $assignees = task_control_assignee_ids($t->id);
        $to        = task_control_line_managers_of_task($t->id);
        if (empty($t->is_added_from_contact) && task_control_staff_active($t->addedfrom) && !in_array((int) $t->addedfrom, $assignees, true)) {
            $to[] = (int) $t->addedfrom;
        }
        $names = implode(', ', array_map('task_control_staff_name', $assignees)) ?: _l('task_control_nobody');
        foreach (array_unique($to) as $sid) {
            $per[$sid][] = ['id' => $t->id, 'name' => $t->name, 'person' => $names, 'due' => $t->duedate];
        }
        task_control_meta_set($t->id, ['escalated_at' => date('Y-m-d H:i:s')]);
        task_control_log($t->id, 'escalated', 'The task became overdue. The line manager and the task creator were told', 0);
    }
    foreach ($per as $sid => $list) {
        add_notification(['description' => 'not_task_control_overdue', 'touserid' => (int) $sid, 'fromuserid' => 0, 'link' => 'task_control/reports', 'additional_data' => serialize([count($list)])]);
        task_control_send_email($sid, _l('task_control_mail_overdue_subject', count($list)), '<p>' . _l('task_control_mail_overdue_intro') . '</p>' . task_control_task_table($list, true));
    }
}

/** A completed task nobody confirmed within the backup days: remind the creator and bring in the line manager. */
function task_control_run_backup_reminders()
{
    $CI   = &get_instance();
    $p    = db_prefix();
    $days = max(1, (int) get_option('task_control_backup_days'));
    $rows = $CI->db->query("SELECT t.* FROM {$p}tasks t JOIN {$p}task_control_meta m ON m.task_id = t.id
        WHERE t.status = " . TASK_CONTROL_STATUS_AWAITING . " AND m.completed_at IS NOT NULL AND m.completed_at <= DATE_SUB(NOW(), INTERVAL {$days} DAY) AND m.confirm_reminder_at IS NULL")->result();
    foreach ($rows as $t) {
        task_control_meta_set($t->id, ['confirm_reminder_at' => date('Y-m-d H:i:s')]);
        task_control_log($t->id, 'reminder', 'Nobody confirmed the task for ' . $days . ' days. The creator was reminded and the line manager may now confirm', 0);
        task_control_notify(task_control_confirmer_ids($t), 'not_task_control_confirm_reminder', $t, [$t->name, $days],
            _l('task_control_mail_reminder_subject'), _l('task_control_mail_reminder_body', [html_escape($t->name), $days]));
    }
}

function task_control_run_staff_digest()
{
    $CI = &get_instance();
    $p  = db_prefix();
    $mine = [];
    $rows = $CI->db->query("SELECT t.id, t.name, t.duedate, a.staffid FROM {$p}tasks t JOIN {$p}task_assigned a ON a.taskid = t.id JOIN {$p}staff s ON s.staffid = a.staffid AND s.active = 1
        WHERE t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate <= CURDATE() ORDER BY t.duedate")->result();
    foreach ($rows as $r) {
        $mine[(int) $r->staffid]['due'][] = ['id' => $r->id, 'name' => $r->name, 'due' => $r->duedate];
    }
    $awaiting = $CI->db->where('status', TASK_CONTROL_STATUS_AWAITING)->get($p . 'tasks')->result();
    foreach ($awaiting as $t) {
        foreach (task_control_confirmer_ids($t) as $sid) {
            $mine[(int) $sid]['confirm'][] = ['id' => $t->id, 'name' => $t->name, 'due' => $t->duedate];
        }
    }
    foreach (task_control_todo_digest_data() as $sid => $tparts) {
        $mine[(int) $sid]['todo'] = $tparts;
    }
    foreach ($mine as $sid => $parts) {
        $html = '';
        if (!empty($parts['due'])) {
            $html .= '<p><strong>' . _l('task_control_digest_due') . '</strong></p>' . task_control_task_table($parts['due']);
        }
        if (!empty($parts['confirm'])) {
            $html .= '<p><strong>' . _l('task_control_digest_confirm') . '</strong></p>' . task_control_task_table($parts['confirm']);
        }
        if (!empty($parts['todo'])) {
            $html .= task_control_todo_digest_html($parts['todo']);
        }
        if ($html !== '') {
            task_control_send_email($sid, _l('task_control_mail_digest_subject'), $html);
        }
    }
}

function task_control_run_manager_digest()
{
    $CI = &get_instance();
    $p  = db_prefix();
    $managers = $CI->db->query("SELECT DISTINCT reports_to AS m FROM {$p}staff WHERE active = 1 AND reports_to IS NOT NULL AND reports_to > 0")->result();
    $ids = array_map(function ($r) {
        return (int) $r->m;
    }, $managers);
    $fb = (int) get_option('task_control_fallback_manager');
    if ($fb) {
        $ids[] = $fb;
    }
    foreach (array_unique($ids) as $mid) {
        $team = task_control_team_ids($mid);
        if (!task_control_staff_active($mid) || empty($team)) {
            continue;
        }
        $in   = implode(',', array_map('intval', $team));
        $rows = $CI->db->query("SELECT t.id, t.name, t.duedate, CONCAT(s.firstname, ' ', s.lastname) AS person FROM {$p}tasks t JOIN {$p}task_assigned a ON a.taskid = t.id
            JOIN {$p}staff s ON s.staffid = a.staffid WHERE a.staffid IN ({$in}) AND t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE() ORDER BY s.firstname, t.duedate")->result();
        $wait = $CI->db->query("SELECT t.id, t.name, t.duedate, CONCAT(s.firstname, ' ', s.lastname) AS person FROM {$p}tasks t JOIN {$p}task_assigned a ON a.taskid = t.id
            JOIN {$p}staff s ON s.staffid = a.staffid WHERE a.staffid IN ({$in}) AND t.status = " . TASK_CONTROL_STATUS_AWAITING . ' ORDER BY s.firstname')->result();
        $html = '';
        foreach ([['rows' => $rows, 'title' => _l('task_control_weekly_overdue')], ['rows' => $wait, 'title' => _l('task_control_weekly_waiting')]] as $blk) {
            if (!empty($blk['rows'])) {
                $list = array_map(function ($r) {
                    return ['id' => $r->id, 'name' => $r->name, 'due' => $r->duedate, 'person' => $r->person];
                }, $blk['rows']);
                $html .= '<p><strong>' . $blk['title'] . ' (' . count($list) . ')</strong></p>' . task_control_task_table($list, true);
            }
        }
        if ($html !== '') {
            task_control_send_email($mid, _l('task_control_mail_weekly_subject'), $html);
        }
    }
}

/* ======================================================================
 * Task panel and footer script
 * ==================================================================== */

function task_control_task_panel($task)
{
    if (!is_object($task) || empty($task->id)) {
        return;
    }
    $CI   = &get_instance();
    $meta = task_control_meta($task->id);
    $data = [
        'task'      => $task,
        'meta'      => $meta,
        'awaiting'  => (int) $task->status === TASK_CONTROL_STATUS_AWAITING,
        'confirmers' => (int) $task->status === TASK_CONTROL_STATUS_AWAITING ? array_map('task_control_staff_name', task_control_confirmer_ids($task)) : [],
        'can_confirm' => task_control_can_confirm($task),
        'can_manage'  => task_control_can_manage($task),
        'deps'        => task_control_dependencies($task->id),
        'open_deps'   => task_control_open_dependencies($task->id),
        'subtasks'    => task_control_subtasks($task->id),
        'parent'      => ($meta && $meta->parent_id) ? task_control_task($meta->parent_id) : null,
        'log'         => task_control_log_rows($task->id),
        'due_log'     => $CI->db->where('task_id', (int) $task->id)->order_by('id', 'DESC')->limit(5)->get(db_prefix() . 'task_control_due_log')->result(),
        'members'     => $CI->db->select('staffid, firstname, lastname')->where('active', 1)->order_by('firstname')->get(db_prefix() . 'staff')->result(),
    ];
    if ($data['can_manage']) {
        $data['candidates'] = $CI->db->select('id, name')->where('status <>', 5)->where('id <>', (int) $task->id)->order_by('id', 'DESC')->limit(300)->get(db_prefix() . 'tasks')->result();
    }
    $CI->load->view(TASK_CONTROL_MODULE . '/panel', $data);
}

function task_control_footer_js()
{
    if (!is_staff_logged_in()) {
        return;
    }
    ?>
<script>
(function () {
  if (window.__tcLoaded) { return; }
  window.__tcLoaded = true;
  // show the module's own messages (the CRM does not show errors for some task actions)
  $(document).ajaxError(function (e, xhr) {
    if (xhr && xhr.getResponseHeader && xhr.getResponseHeader('X-Task-Control')) {
      var msg = xhr.responseText;
      try { msg = JSON.parse(xhr.responseText); } catch (err) {}
      alert_float('danger', msg);
      $('#_task_modal').find('button[type="submit"]').prop('disabled', false);
    }
  });
  // ask for a reason when the due date of an existing task is changed
  $(document).on('shown.bs.modal', '#_task_modal', function () {
    var $m = $(this), $form = $('#task-form'), action = $form.attr('action') || '';
    if (!/tasks\/task\/\d+/.test(action) || $('#tc-due-reason').length) { return; }
    var $due = $form.find('input[name="duedate"]'), original = $due.val();
    if (!$due.length || !original) { return; }
    var $box = $('<div class="form-group" id="tc-due-reason" style="display:none;"><label for="due_change_reason" class="control-label"><small class="req text-danger">* </small><?php echo e(_l('task_control_due_reason_label')); ?></label><textarea id="due_change_reason" name="due_change_reason" class="form-control" rows="2"></textarea></div>');
    $due.closest('.form-group').parent().after($box);
    var toggle = function () { $box.toggle($due.val() !== original); };
    $due.on('change input blur dp.change', toggle);
    setInterval(toggle, 600);
  });
  window.tcAction = function (url, data, taskId, done) {
    $.post(admin_url + url, data || {}).done(function (r) {
      try { r = JSON.parse(r); } catch (e) {}
      if (r && r.message) { alert_float(r.success ? 'success' : 'warning', r.message); }
      if (done) { done(r); }
      if (typeof init_task_modal === 'function') { init_task_modal(taskId); }
    }).fail(function (x) {
      var msg = x.responseText; try { msg = JSON.parse(x.responseText); } catch (e) {}
      alert_float('danger', msg);
    });
  };
})();
</script>
    <?php
}


/** A short sentence describing the filters of a report, for the printed header. */
function task_control_filter_text($f)
{
    $bits = [];
    if (!empty($f['department'])) {
        $d = get_instance()->db->where('departmentid', (int) $f['department'])->get(db_prefix() . 'departments')->row();
        $bits[] = _l('department') . ': ' . ($d ? $d->name : '');
    }
    if (!empty($f['staff'])) {
        $bits[] = _l('task_control_person') . ': ' . task_control_staff_name($f['staff']);
    }
    if (!empty($f['priority'])) {
        $bits[] = _l('task_add_edit_priority') . ': ' . task_priority($f['priority']);
    }
    if (!empty($f['status'])) {
        $bits[] = _l('task_status') . ': ' . _l('task_control_s_' . $f['status']);
    }
    if (!empty($f['creator'])) {
        $bits[] = _l('task_control_creator') . ': ' . task_control_staff_name($f['creator']);
    }

    return empty($bits) ? _l('task_control_no_filters') : implode(' | ', $bits);
}


/** Monday: last week's company-wide summary to the people chosen in settings. */
function task_control_run_md_report()
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string) get_option('task_control_report_recipients')))));
    if (empty($ids)) {
        return;
    }
    $CI = &get_instance();
    $CI->load->model('task_control/task_control_report_model');
    $m    = $CI->task_control_report_model;
    $from = date('Y-m-d', strtotime('monday last week'));
    $to   = date('Y-m-d', strtotime('sunday last week'));
    $f    = ['from' => $from, 'to' => $to, 'department' => 0, 'staff' => 0, 'priority' => 0, 'status' => '', 'creator' => 0, 'scope' => null];
    list($pf, $pt) = $m->previous_period($from, $to);
    $t  = $m->totals($f);
    $pv = $m->totals(array_merge($f, ['from' => $pf, 'to' => $pt]));
    $chg = function ($now, $before, $suffix = '') {
        if ($now === null || $before === null) {
            return '';
        }
        $d = round($now - $before, 1);

        return $d == 0 ? ' (=)' : ' (' . ($d > 0 ? '+' : '') . $d . $suffix . ')';
    };
    $pc = function ($v) {
        return $v === null ? '-' : $v . '%';
    };
    $th = 'style="background:#f2f2f2;padding:6px;text-align:right;border-bottom:1px solid #ddd;"';
    $td = 'style="padding:6px;text-align:right;border-bottom:1px solid #eee;"';
    $html = '<p>' . _l('task_control_mail_md_intro') . '</p><table cellpadding="0" style="border-collapse:collapse;font-size:13px;">'
        . '<tr><td ' . $td . '>' . _l('task_control_k_completed') . '</td><td ' . $td . '><strong>' . $t->completed . '</strong>' . $chg($t->completed, $pv->completed) . '</td></tr>'
        . '<tr><td ' . $td . '>' . _l('task_control_k_on_time') . '</td><td ' . $td . '><strong>' . $pc($t->on_time_pct) . '</strong>' . $chg($t->on_time_pct, $pv->on_time_pct, ' pts') . '</td></tr>'
        . '<tr><td ' . $td . '>' . _l('task_control_k_delivery') . '</td><td ' . $td . '><strong>' . $pc($t->delivery_pct) . '</strong> (' . $t->due_on_time . '/' . $t->due_total . ')</td></tr>'
        . '<tr><td ' . $td . '>' . _l('task_control_k_overdue') . '</td><td ' . $td . '><strong>' . $t->overdue_now . '</strong> / ' . $t->open_now . '</td></tr>'
        . '<tr><td ' . $td . '>' . _l('task_control_k_awaiting') . '</td><td ' . $td . '><strong>' . $t->awaiting_now . '</strong></td></tr>'
        . '<tr><td ' . $td . '>' . _l('task_control_k_first_time') . '</td><td ' . $td . '><strong>' . $pc($t->first_time_pct) . '</strong></td></tr></table>';
    $rows = $m->departments($f);
    if (!empty($rows)) {
        $html .= '<p><strong>' . _l('task_control_by_department') . '</strong></p><table cellpadding="0" style="border-collapse:collapse;font-size:13px;"><tr><th ' . $th . '>' . _l('department') . '</th><th ' . $th . '>' . _l('task_control_open_now') . '</th><th ' . $th . '>' . _l('task_control_overdue_now') . '</th><th ' . $th . '>' . _l('task_control_completed') . '</th><th ' . $th . '>' . _l('task_control_on_time_pct') . '</th></tr>';
        foreach ($rows as $r) {
            $html .= '<tr><td ' . $td . '>' . html_escape($r->name) . '</td><td ' . $td . '>' . $r->open_now . '</td><td ' . $td . '>' . $r->overdue_now . '</td><td ' . $td . '>' . $r->completed . '</td><td ' . $td . '>' . $pc($r->on_time_pct) . '</td></tr>';
        }
        $html .= '</table>';
    }
    $people = $m->people($f);
    usort($people, function ($a, $b) {
        return $b->overdue_now <=> $a->overdue_now;
    });
    if (!empty($people)) {
        $html .= '<p><strong>' . _l('task_control_by_staff') . '</strong></p><table cellpadding="0" style="border-collapse:collapse;font-size:13px;"><tr><th ' . $th . '>' . _l('task_control_person') . '</th><th ' . $th . '>' . _l('task_control_open_now') . '</th><th ' . $th . '>' . _l('task_control_overdue_now') . '</th><th ' . $th . '>' . _l('task_control_completed') . '</th><th ' . $th . '>' . _l('task_control_on_time_pct') . '</th></tr>';
        foreach (array_slice($people, 0, 40) as $r) {
            $html .= '<tr><td ' . $td . '>' . html_escape($r->name) . '</td><td ' . $td . '>' . $r->open_now . '</td><td ' . $td . '>' . $r->overdue_now . '</td><td ' . $td . '>' . $r->completed . '</td><td ' . $td . '>' . $pc($r->on_time_pct) . '</td></tr>';
        }
        $html .= '</table>';
    }
    $html .= '<p><a href="' . admin_url('task_control/reports?period=last_week') . '">' . _l('task_control_mail_md_open') . '</a></p>';
    foreach ($ids as $sid) {
        task_control_send_email($sid, _l('task_control_mail_md_subject', [_d($from), _d($to)]), $html);
    }
}
