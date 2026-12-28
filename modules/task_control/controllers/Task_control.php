<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Task_control extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('task_control/task_control_model');
        $this->load->model('tasks_model');
    }

    protected function _json($success, $message = '', array $extra = [])
    {
        echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
        die;
    }

    protected function _post_only()
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }
    }

    protected function _can_manage_templates()
    {
        return is_admin() || staff_can('create', TASK_CONTROL_MODULE);
    }

    public function index()
    {
        redirect(admin_url('task_control/awaiting'));
    }

    /* ---------------- awaiting confirmation ---------------- */

    public function awaiting()
    {
        $data = $this->task_control_model->awaiting_for(get_staff_user_id());
        $data['title'] = _l('task_control_awaiting_menu');
        $this->load->view('awaiting', $data);
    }

    /* ---------------- reports ---------------- */

    protected function _report_scope()
    {
        if (is_admin() || staff_can('view', TASK_CONTROL_MODULE)) {
            return null;
        }
        $team = task_control_team_ids(get_staff_user_id());
        if (empty($team)) {
            access_denied('task_control');
        }
        $team[] = (int) get_staff_user_id();

        return $team;
    }

    protected function _can_view_staff($staff_id)
    {
        $me = (int) get_staff_user_id();

        return (int) $staff_id === $me || is_admin() || staff_can('view', TASK_CONTROL_MODULE) || in_array((int) $staff_id, task_control_team_ids($me), true);
    }

    /** Reads the filters from the address, checks them against what this person may see. */
    protected function _filters($force_staff = 0)
    {
        $period = (string) $this->input->get('period') ?: 'this_month';
        $today  = date('Y-m-d');
        switch ($period) {
            case 'this_week':
                $from = date('Y-m-d', strtotime('monday this week'));
                $to   = $today;
                break;
            case 'last_week':
                $from = date('Y-m-d', strtotime('monday last week'));
                $to   = date('Y-m-d', strtotime('sunday last week'));
                break;
            case 'last_month':
                $from = date('Y-m-01', strtotime('first day of last month'));
                $to   = date('Y-m-t', strtotime('first day of last month'));
                break;
            case 'this_quarter':
                $q    = (int) ceil((int) date('n') / 3);
                $from = date('Y-' . str_pad(($q - 1) * 3 + 1, 2, '0', STR_PAD_LEFT) . '-01');
                $to   = $today;
                break;
            case 'last_30':
                $from = date('Y-m-d', strtotime('-29 days'));
                $to   = $today;
                break;
            case 'this_year':
                $from = date('Y-01-01');
                $to   = $today;
                break;
            case 'custom':
                $f = $this->input->get('from');
                $t = $this->input->get('to');
                $f = $f ? to_sql_date($f) : null;
                $t = $t ? to_sql_date($t) : null;
                $from = ($f && $t && $f <= $t) ? $f : date('Y-m-01');
                $to   = ($f && $t && $f <= $t) ? $t : $today;
                break;
            default:
                $period = 'this_month';
                $from   = date('Y-m-01');
                $to     = $today;
        }
        $scope = $force_staff ? null : $this->_report_scope();
        $staff = $force_staff ?: (int) $this->input->get('staff');
        if ($staff && $scope !== null && !in_array($staff, $scope, true)) {
            $staff = 0;
        }
        $status = (string) $this->input->get('status');
        $f = [
            'period' => $period, 'from' => $from, 'to' => $to,
            'department' => (int) $this->input->get('department'), 'staff' => $staff,
            'priority' => (int) $this->input->get('priority'), 'status' => in_array($status, ['open', 'awaiting', 'complete'], true) ? $status : '',
            'creator' => (int) $this->input->get('creator'), 'scope' => $scope,
        ];
        $f['custom_from'] = $this->input->get('from');
        $f['custom_to']   = $this->input->get('to');

        return $f;
    }

    /** The query string that repeats the current filters (for links, print, CSV). */
    protected function _query($f, array $extra = [])
    {
        $q = ['period' => $f['period'], 'department' => $f['department'] ?: '', 'staff' => $f['staff'] ?: '', 'priority' => $f['priority'] ?: '',
            'status' => $f['status'], 'creator' => $f['creator'] ?: '', 'from' => $f['custom_from'], 'to' => $f['custom_to']];

        return http_build_query(array_merge($q, $extra));
    }

    protected function _delta($now, $before)
    {
        if ($now === null || $before === null) {
            return null;
        }

        return round($now - $before, 1);
    }

    protected function _report_data($f)
    {
        $m = $this->task_control_report_model;
        list($pf, $pt) = $m->previous_period($f['from'], $f['to']);
        $prev_f = array_merge($f, ['from' => $pf, 'to' => $pt]);
        $people = $m->people($f);
        $work   = $people;
        usort($work, function ($a, $b) {
            return ($b->open_now + $b->awaiting_now) <=> ($a->open_now + $a->awaiting_now);
        });
        $work = array_slice($work, 0, 12);

        return [
            'f' => $f, 'prev_from' => $pf, 'prev_to' => $pt,
            'totals' => $m->totals($f), 'prev' => $m->totals($prev_f),
            'people' => $people, 'departments' => $m->departments($f),
            'trend' => $m->trend($f), 'ageing' => $m->ageing($f), 'priorities' => $m->open_by_priority($f),
            'workload' => ['labels' => array_map(function ($r) { return $r->name; }, $work),
                'on_track' => array_map(function ($r) { return max(0, $r->open_now - $r->overdue_now); }, $work),
                'overdue' => array_map(function ($r) { return $r->overdue_now; }, $work),
                'awaiting' => array_map(function ($r) { return $r->awaiting_now; }, $work)],
            'attention' => ['overdue' => $m->tasks('overdue', $f, 0, 10), 'awaiting' => $m->tasks('awaiting', $f, 0, 10), 'redated' => $m->tasks('redated', $f, 0, 10)],
            'query' => $this->_query($f),
        ];
    }

    protected function _lists()
    {
        $this->load->model('departments_model');

        return ['departments_list' => $this->departments_model->get(), 'staff_list' => $this->staff_model->get('', ['active' => 1]), 'priorities_list' => get_tasks_priorities()];
    }

    public function reports()
    {
        $this->load->model('task_control/task_control_report_model');
        $f    = $this->_filters();
        $data = array_merge($this->_report_data($f), $this->_lists());
        $data['title']     = _l('task_control_reports');
        $data['team_only'] = $f['scope'] !== null;
        $data['print']     = false;
        $this->load->view('reports', $data);
    }

    public function reports_print()
    {
        $this->load->model('task_control/task_control_report_model');
        $f    = $this->_filters();
        $data = array_merge($this->_report_data($f), $this->_lists());
        $data['title']     = _l('task_control_reports');
        $data['team_only'] = $f['scope'] !== null;
        $data['print']     = true;
        $data['auto']      = (bool) $this->input->get('auto');
        $this->load->view('print_report', $data);
    }

    /** JSON: the tasks behind a number. */
    public function report_tasks()
    {
        $this->load->model('task_control/task_control_report_model');
        $f     = $this->_filters();
        $kind  = (string) $this->input->get('kind');
        $staff = (int) $this->input->get('staff_id');
        $rows = ($staff && $f['scope'] !== null && !in_array($staff, $f['scope'], true)) ? [] : $this->task_control_report_model->tasks($kind, $f, $staff, 500);
        $out  = [];
        foreach ($rows as $r) {
            $out[] = ['id' => (int) $r->id, 'name' => $r->name, 'assignees' => (string) $r->assignees, 'creator' => $r->creator, 'status' => $r->status_name, 'priority' => $r->priority_name,
                'due' => $r->duedate ? _d($r->duedate) : '', 'done' => ((int) $r->status === 5 && $r->comp) ? _d(substr($r->comp, 0, 10)) : '', 'days_over' => $r->days_over, 'moves' => (int) $r->moves,
                'url' => admin_url('tasks/view/' . $r->id)];
        }
        header('Content-Type: application/json');
        echo json_encode(['rows' => $out, 'kind' => $kind]);
        die;
    }

    public function reports_csv()
    {
        $this->load->model('task_control/task_control_report_model');
        $what = (string) $this->input->get('what') ?: 'people';
        $sid  = (int) $this->input->get('staff_id');
        if ($what === 'tasks' && $sid && $this->_can_view_staff($sid)) {
            $f = $this->_filters($sid); // one person's list: allowed for that person, their manager and the report viewers
        } else {
            $f = $this->_filters();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="task-report-' . $what . '-' . $f['from'] . '-to-' . $f['to'] . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $row = function ($r, $label) {
            return [$label, (int) $r->open_now, (int) $r->overdue_now, (int) $r->awaiting_now, (int) $r->completed, (int) $r->on_time, (int) $r->late, $r->on_time_pct === null ? '' : $r->on_time_pct,
                $r->avg_days_late === null ? '' : $r->avg_days_late, $r->avg_days_to_finish === null ? '' : $r->avg_days_to_finish, (int) $r->due_total, (int) $r->due_on_time, $r->delivery_pct === null ? '' : $r->delivery_pct,
                $r->first_time_pct === null ? '' : $r->first_time_pct, (int) $r->completed_sent_back, (int) $r->redated];
        };
        $head = ['Open now', 'Overdue now', 'Awaiting confirmation', 'Completed in period', 'On time', 'Late', 'On time %', 'Avg days late', 'Avg days to finish', 'Due in period', 'Due and delivered on time', 'Delivered on time % (of due)', 'Done right first time %', 'Sent back', 'Due date moved'];
        if ($what === 'tasks') {
            $kind = (string) $this->input->get('kind') ?: 'completed';
            fputcsv($out, ['Task', 'Assignees', 'Created by', 'Status', 'Priority', 'Due', 'Completed', 'Days late / overdue', 'Due date moved (times)']);
            foreach ($this->task_control_report_model->tasks($kind, $f, (int) $this->input->get('staff_id'), 5000) as $r) {
                fputcsv($out, ['#' . $r->id . ' ' . $r->name, $r->assignees, $r->creator, $r->status_name, $r->priority_name, $r->duedate ?: '', ((int) $r->status === 5 && $r->comp) ? substr($r->comp, 0, 10) : '', $r->days_over, (int) $r->moves]);
            }
        } elseif ($what === 'departments') {
            fputcsv($out, array_merge(['Department'], $head));
            foreach ($this->task_control_report_model->departments($f) as $r) {
                fputcsv($out, $row($r, $r->name));
            }
        } else {
            fputcsv($out, array_merge(['Staff', 'Department'], $head, ['Tasks confirmed (as confirmer)', 'Avg days to confirm']));
            foreach ($this->task_control_report_model->people($f) as $r) {
                $x = $row($r, $r->name);
                array_splice($x, 1, 0, [$r->department]);
                $x[] = $r->confirmed_n;
                $x[] = $r->confirm_days === null ? '' : $r->confirm_days;
                fputcsv($out, $x);
            }
        }
        fclose($out);
        die;
    }

    /* ---------------- one person's task performance (for appraisals) ---------------- */

    protected function _staff_data($id, $f)
    {
        $m   = $this->task_control_report_model;
        $row = $this->db->select('staffid, firstname, lastname, job_position, reports_to, date_joined, active')->where('staffid', (int) $id)->get(db_prefix() . 'staff')->row();
        if (!$row) {
            show_404();
        }
        $f['staff']      = (int) $id;
        $f['department'] = 0;
        $f['priority']   = 0;
        $f['status']     = '';
        $f['creator']    = 0;
        $f['scope']      = null;
        list($pf, $pt)   = $m->previous_period($f['from'], $f['to']);
        $prev_f          = array_merge($f, ['from' => $pf, 'to' => $pt]);
        $me              = $m->totals($f);
        $prev_me         = $m->totals($prev_f);
        $pos = ($row->job_position && $this->db->table_exists(db_prefix() . 'job_position')) ? $this->db->where('position_id', (int) $row->job_position)->get(db_prefix() . 'job_position')->row() : null;
        $dep = $this->db->query('SELECT d.name FROM ' . db_prefix() . 'staff_departments sd JOIN ' . db_prefix() . 'departments d ON d.departmentid = sd.departmentid WHERE sd.staffid = ' . (int) $id . ' ORDER BY d.departmentid LIMIT 1')->row();

        return [
            'f' => $f, 'staff' => $row, 'position_name' => $pos ? $pos->position_name : '', 'department_name' => $dep ? $dep->name : '', 'manager_name' => $row->reports_to ? task_control_staff_name($row->reports_to) : '',
            'me' => $me, 'prev' => $prev_me, 'confirm' => $m->confirm_stats($id, $f), 'prev_from' => $pf, 'prev_to' => $pt,
            'trend' => $m->trend($f), 'ageing' => $m->ageing($f), 'priorities' => $m->open_by_priority($f),
            'lists' => ['completed' => $m->tasks('completed', $f, 0, 200), 'overdue' => $m->tasks('overdue', $f, 0, 100), 'awaiting' => $m->tasks('awaiting', $f, 0, 50), 'open' => $m->tasks('open', $f, 0, 200),
                'sent_back' => $m->tasks('sent_back', $f, 0, 100), 'redated' => $m->tasks('redated', $f, 0, 100)],
            'query' => $this->_query($f),
        ];
    }

    public function staff_summary($id = 0)
    {
        $id = (int) $id ?: (int) get_staff_user_id();
        if (!$this->_can_view_staff($id)) {
            access_denied('task_control');
        }
        $this->load->model('task_control/task_control_report_model');
        $f = $this->_filters($id);
        $f['scope'] = null; // the person check above already decided
        $data = $this->_staff_data($id, $f);
        $data['title'] = _l('task_control_staff_summary');
        $data['print'] = false;
        $this->load->view('staff_summary', $data);
    }

    public function staff_print($id = 0)
    {
        $id = (int) $id ?: (int) get_staff_user_id();
        if (!$this->_can_view_staff($id)) {
            access_denied('task_control');
        }
        $this->load->model('task_control/task_control_report_model');
        $f = $this->_filters($id);
        $f['scope'] = null;
        $data = $this->_staff_data($id, $f);
        $data['title'] = _l('task_control_staff_summary');
        $data['print'] = true;
        $data['auto']  = (bool) $this->input->get('auto');
        $this->load->view('print_staff', $data);
    }

    /* ---------------- templates ---------------- */

    public function templates()
    {
        $data = ['title' => _l('task_control_templates'), 'templates' => $this->task_control_model->get_templates(), 'can_manage' => $this->_can_manage_templates()];
        $this->load->view('templates', $data);
    }

    public function template($id = '')
    {
        if (!$this->_can_manage_templates()) {
            access_denied('task_control');
        }
        if ($this->input->post()) {
            $saved = $this->task_control_model->save_template($id ? (int) $id : 0, $this->input->post());
            set_alert($saved ? 'success' : 'warning', _l($saved ? 'task_control_template_saved' : 'task_control_template_not_saved'));
            redirect(admin_url('task_control/templates'));
        }
        $data = ['title' => _l('task_control_template'), 'template' => $id ? $this->task_control_model->get_template($id) : null,
            'members' => $this->staff_model->get('', ['active' => 1])];
        if ($id && !$data['template']) {
            show_404();
        }
        $this->load->view('template_form', $data);
    }

    public function delete_template($id)
    {
        $this->_post_only();
        if (!$this->_can_manage_templates()) {
            access_denied('task_control');
        }
        $this->task_control_model->delete_template($id);
        set_alert('success', _l('task_control_template_deleted'));
        redirect(admin_url('task_control/templates'));
    }

    public function use_template($id)
    {
        if (staff_cant('create', 'tasks')) {
            access_denied('tasks');
        }
        $tpl = $this->task_control_model->get_template($id);
        if (!$tpl) {
            show_404();
        }
        if ($this->input->post()) {
            $start    = to_sql_date((string) $this->input->post('start_date')) ?: date('Y-m-d');
            $main     = (int) $this->input->post('main_assignee');
            $fallback = (int) $this->input->post('step_assignee') ?: $main;
            if (!$main || !task_control_staff_active($main)) {
                set_alert('warning', _l('task_control_pick_assignee'));
                redirect(admin_url('task_control/use_template/' . $id));
            }
            $new = $this->task_control_model->create_from_template($id, $start, $main, mb_substr(trim((string) $this->input->post('suffix')), 0, 80), $fallback);
            if ($new) {
                set_alert('success', _l('task_control_template_used', count($tpl->steps)));
                redirect(admin_url('tasks/view/' . $new));
            }
            set_alert('warning', _l('task_control_template_failed'));
            redirect(admin_url('task_control/use_template/' . $id));
        }
        $data = ['title' => $tpl->name, 'template' => $tpl, 'members' => $this->staff_model->get('', ['active' => 1])];
        $this->load->view('use_template', $data);
    }

    /* ---------------- settings ---------------- */

    public function settings()
    {
        if (!is_admin()) {
            access_denied('task_control');
        }
        $p = db_prefix();
        $data = [
            'title'   => _l('task_control_settings'),
            'members' => $this->staff_model->get('', ['active' => 1]),
            'no_manager' => $this->db->query("SELECT CONCAT(firstname, ' ', lastname) AS name FROM {$p}staff WHERE active = 1 AND (reports_to IS NULL OR reports_to = 0) ORDER BY firstname")->result(),
        ];
        $this->load->view('settings', $data);
    }

    public function save_settings()
    {
        $this->_post_only();
        if (!is_admin()) {
            access_denied('task_control');
        }
        foreach (['assignee', 'due', 'description', 'priority'] as $f) {
            update_option('task_control_require_' . $f, $this->input->post('require_' . $f) ? '1' : '0');
        }
        $days = (int) $this->input->post('backup_days');
        update_option('task_control_backup_days', ($days >= 1 && $days <= 60) ? $days : 3);
        $fb = (int) $this->input->post('fallback_manager');
        update_option('task_control_fallback_manager', $fb && task_control_staff_active($fb) ? $fb : '');
        $ass = array_values(array_unique(array_filter(array_map('intval', (array) $this->input->post('todo_assigners')))));
        update_option('task_control_todo_assigners', implode(',', $ass));
        $rec = array_values(array_unique(array_filter(array_map('intval', (array) $this->input->post('report_recipients')))));
        update_option('task_control_report_recipients', implode(',', $rec));
        set_alert('success', _l('task_control_settings_saved'));
        redirect(admin_url('task_control/settings'));
    }

    /* ---------------- actions from the task panel ---------------- */

    protected function _task_or_fail($task_id)
    {
        $task = task_control_task($task_id);
        if (!$task) {
            $this->_json(false, _l('task_control_not_found'));
        }

        return $task;
    }

    public function send_back($task_id)
    {
        $this->_post_only();
        $task   = $this->_task_or_fail($task_id);
        $reason = mb_substr(trim((string) $this->input->post('reason')), 0, 500);
        if ((int) $task->status !== TASK_CONTROL_STATUS_AWAITING || !task_control_can_confirm($task)) {
            $this->_json(false, _l('task_control_cannot_confirm'));
        }
        if (mb_strlen($reason) < 5) {
            $this->_json(false, _l('task_control_send_back_reason_required'));
        }
        $this->db->where('id', (int) $task_id)->update(db_prefix() . 'tasks', ['status' => 4, 'datefinished' => null]);
        task_control_meta_set($task_id, ['confirmed_by' => null, 'confirmed_at' => null, 'send_back_reason' => $reason, 'sent_back_by' => get_staff_user_id(), 'sent_back_at' => date('Y-m-d H:i:s')]);
        $by = task_control_staff_name(get_staff_user_id());
        task_control_log($task_id, 'sent_back', 'sent the task back. Reason: ' . $reason);
        task_control_notify(task_control_assignee_ids($task_id), 'not_task_control_sent_back', $task, [$task->name, $by],
            _l('task_control_mail_sent_back_subject'), _l('task_control_mail_sent_back_body', [html_escape($by), html_escape($task->name), html_escape($reason)]));
        $this->_json(true, _l('task_control_sent_back_done'));
    }

    public function add_subtask($task_id)
    {
        $this->_post_only();
        $task = $this->_task_or_fail($task_id);
        if (!task_control_can_manage($task)) {
            $this->_json(false, _l('access_denied'));
        }
        if (in_array((int) $task->status, [5, TASK_CONTROL_STATUS_AWAITING], true)) {
            $this->_json(false, _l('task_control_parent_closed'));
        }
        $post = $this->input->post();
        $post['assignees'] = !empty($post['assignee']) ? [(int) $post['assignee']] : [];
        $post['priority']  = $post['priority'] ?? $task->priority;
        $name = mb_substr(trim((string) ($post['name'] ?? '')), 0, 191);
        $missing = task_control_missing_fields($post);
        if ($name === '') {
            array_unshift($missing, _l('task_control_field_name'));
        }
        if (!empty($missing)) {
            $this->_json(false, _l('task_control_required_msg', implode(', ', $missing)));
        }
        $due = to_sql_date((string) ($post['duedate'] ?? ''));
        $id  = $this->task_control_model->create_task($name, (string) ($post['description'] ?? ''), (int) $post['priority'], date('Y-m-d'), $due ?: date('Y-m-d'), $post['assignees'], (string) ($task->rel_type ?? ''), (string) ($task->rel_id ?? ''));
        if (!$id) {
            $this->_json(false, _l('task_control_template_failed'));
        }
        task_control_meta_set($id, ['parent_id' => (int) $task_id]);
        task_control_log($task_id, 'subtask', 'added the subtask #' . $id . ' "' . $name . '"');
        task_control_log($id, 'subtask', 'was created as a subtask of #' . $task_id);
        $this->_json(true, _l('task_control_subtask_added'));
    }

    public function unlink_subtask($task_id)
    {
        $this->_post_only();
        $task = $this->_task_or_fail($task_id);
        $meta = task_control_meta($task_id);
        $parent = $meta && $meta->parent_id ? task_control_task($meta->parent_id) : null;
        if (!$parent || !task_control_can_manage($parent)) {
            $this->_json(false, _l('access_denied'));
        }
        task_control_meta_set($task_id, ['parent_id' => null]);
        task_control_log($parent->id, 'subtask', 'unlinked the subtask #' . $task_id);
        task_control_log($task_id, 'subtask', 'was unlinked from #' . $parent->id);
        $this->_json(true, _l('task_control_subtask_unlinked'));
    }

    public function add_dependency($task_id)
    {
        $this->_post_only();
        $task = $this->_task_or_fail($task_id);
        $dep  = (int) $this->input->post('depends_on');
        if (!task_control_can_manage($task)) {
            $this->_json(false, _l('access_denied'));
        }
        if (!$dep || $dep === (int) $task_id || !task_control_task($dep)) {
            $this->_json(false, _l('task_control_pick_task'));
        }
        if (task_control_would_loop($task_id, $dep)) {
            $this->_json(false, _l('task_control_dependency_loop'));
        }
        $this->db->query('INSERT IGNORE INTO ' . db_prefix() . 'task_control_dependencies (task_id, depends_on_id, added_by, date_added) VALUES (?, ?, ?, ?)',
            [(int) $task_id, $dep, get_staff_user_id(), date('Y-m-d H:i:s')]);
        task_control_log($task_id, 'dependency', 'made the task wait for #' . $dep);
        $this->_json(true, _l('task_control_dependency_added'));
    }

    public function remove_dependency($dep_id)
    {
        $this->_post_only();
        $row = $this->db->where('id', (int) $dep_id)->get(db_prefix() . 'task_control_dependencies')->row();
        $task = $row ? task_control_task($row->task_id) : null;
        if (!$task || !task_control_can_manage($task)) {
            $this->_json(false, _l('access_denied'));
        }
        $this->db->where('id', (int) $dep_id)->delete(db_prefix() . 'task_control_dependencies');
        task_control_log($task->id, 'dependency', 'removed the wait for #' . $row->depends_on_id);
        $this->_json(true, _l('task_control_dependency_removed'));
    }
}
