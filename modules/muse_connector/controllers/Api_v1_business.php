<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/../core/Muse_api_controller.php';

/** /muse_connector/api/v1: tasks, leads, staff, company records and pending approvals. */
class Api_v1_business extends Muse_api_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('muse_connector/muse_business_model');
    }

    protected function rules()
    {
        $read = ['group' => 'business', 'verbs' => ['GET' => 'business:read']];
        // POST is accepted as well as PATCH for hosts that block PATCH
        $change = ['group' => 'business', 'verbs' => ['PATCH' => 'business:write', 'POST' => 'business:write']];

        return [
            'summary'       => $read,
            'tasks'         => ['group' => 'business', 'verbs' => ['GET' => 'business:read', 'POST' => 'business:write']],
            'task'          => $change,
            'leads'         => $read,
            'lead'          => $change,
            'staff'         => $read,
            'properties'    => $read,
            'sales'         => $read,
            'projects'      => $read,
            'subscriptions' => $read,
            'courses'       => $read,
            'enrolments'    => $read,
            'approvals'     => $read,
        ];
    }

    private function is_write()
    {
        return strtoupper($this->input->method()) !== 'GET';
    }

    private function approvals_list()
    {
        $this->load->model('muse_connector/muse_approvals_model');

        return $this->muse_approvals_model->pending($this->token->staff_id, $this->can('finance:read'));
    }

    protected function summary()
    {
        $this->load->model('muse_connector/muse_clients_model');
        $days    = muse_connector_due_days();
        $summary = [
            'clients' => [
                'total'               => $this->muse_clients_model->count(null),
                'active'              => $this->muse_clients_model->count('active'),
                'due_for_contact'     => $this->muse_clients_model->due_for_contact($days, 'active', 1, 1)['total'],
                'follow_ups_due'      => $this->muse_clients_model->follow_ups(0, 'active', 1, 1)['total'],
                'birthdays_this_week' => muse_connector_custom_field('dob') ? count($this->muse_clients_model->birthdays(6, 'active')) : null,
            ],
        ] + $this->muse_business_model->summary($this->token->staff_id);
        $summary['approvals_pending_on_me'] = count($this->approvals_list()['items']);
        $this->respond(200, ['data' => $summary]);
    }

    protected function approvals()
    {
        $result = $this->approvals_list();
        $this->paginate_array($result['items'], $result['skipped'] ? ['could_not_read' => $result['skipped']] : []);
    }

    /* ---------------- tasks ---------------- */

    private function task_status($name)
    {
        $id = array_search($name, muse_connector_task_statuses(), true);

        return $id === false ? null : (int) $id;
    }

    protected function tasks()
    {
        if ($this->is_write()) {
            $this->create_task();
        }
        list($page, $per_page) = $this->paging();
        $status = $this->choice_param('status', array_merge(['open'], array_values(muse_connector_task_statuses())), null);
        $due    = $this->date_param('due_before');
        $result = $this->muse_business_model->tasks([
            'status'               => $status === null || $status === 'open' ? $status : $this->task_status($status),
            'assignee_id'          => $this->int_param('assignee_id', null, 1, PHP_INT_MAX),
            'due_before'           => $due ? substr($due, 0, 10) : null,
            'overdue'              => $this->query('overdue') === '1',
            'waiting_confirmation' => $this->query('waiting_confirmation') === '1',
            'search'               => $this->search_param(),
            'id'                   => 0,
        ], $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    private function create_task()
    {
        $in     = $this->body();
        $errors = [];
        $this->reject_unknown($in, ['title', 'description', 'assignee_ids', 'due_date', 'start_date', 'priority', 'related_client_id'], $errors);
        $title       = $this->text_field($in, 'title', 255, $errors, true);
        $description = $this->text_field($in, 'description', 5000, $errors);

        $assignees = $in['assignee_ids'] ?? [];
        $names     = muse_connector_staff_names();
        if (!is_array($assignees) || count($assignees) > 20) {
            $errors['assignee_ids'] = 'a list of staff ids';
            $assignees              = [];
        }
        foreach ($assignees as $staff_id) {
            if (!is_int($staff_id) || !isset($names[$staff_id]) || !$this->db->query('SELECT 1 FROM ' . db_prefix() . 'staff WHERE staffid = ? AND active = 1', [$staff_id])->row()) {
                $errors['assignee_ids'] = 'every id must be an active staff member';
            }
        }
        $assignees = array_values(array_unique(array_filter($assignees, 'is_int')));

        $dates = ['due_date' => '', 'start_date' => date('Y-m-d')];
        foreach ($dates as $field => $default) {
            if (!empty($in[$field])) {
                $time = is_string($in[$field]) ? $this->parse_time($in[$field]) : false;
                if ($time === false) {
                    $errors[$field] = 'a date (YYYY-MM-DD)';
                } else {
                    $dates[$field] = substr($time, 0, 10);
                }
            }
        }
        if (!isset($errors['due_date']) && $dates['due_date'] !== '' && $dates['due_date'] < $dates['start_date']) {
            $errors['due_date'] = 'cannot be before the start date';
        }

        $priority = 0;
        if (!empty($in['priority'])) {
            $priority = (int) array_search($in['priority'], muse_connector_priorities(), true);
            if (!$priority) {
                $errors['priority'] = 'one of: ' . implode(', ', muse_connector_priorities());
            }
        }

        $client = $in['related_client_id'] ?? 0;
        if ($client !== 0 && $client !== null) {
            if (!is_int($client) || !$this->db->query('SELECT 1 FROM ' . db_prefix() . 'clients WHERE userid = ?', [$client])->row()) {
                $errors['related_client_id'] = 'no such client';
            }
        }

        // the same required fields the task form asks for
        if ($this->app_modules->is_active('task_control')) {
            $labels = ['require_assignee' => ['assignee_ids', !$assignees], 'require_due' => ['due_date', $dates['due_date'] === ''],
                'require_description' => ['description', $description === ''], 'require_priority' => ['priority', !$priority]];
            foreach ($labels as $setting => $check) {
                if (task_control_opt_on($setting) && $check[1] && !isset($errors[$check[0]])) {
                    $errors[$check[0]] = 'required by Task Control';
                }
            }
        }
        $this->check($errors);

        $this->act_as_token_staff();
        $this->load->model('muse_connector/muse_writes_model');
        $id = $this->muse_writes_model->create_task([
            'title' => $title, 'description' => $description, 'start_date' => $dates['start_date'], 'due_date' => $dates['due_date'],
            'priority' => $priority ?: (int) get_option('default_task_priority'), 'assignees' => $assignees, 'client_id' => (int) $client,
        ]);
        if (!$id) {
            $this->error(500, 'server_error', 'The task could not be saved.');
        }
        $this->respond(201, ['data' => $this->muse_business_model->task($id)]);
    }

    protected function task($id)
    {
        $in   = $this->body();
        $task = $this->db->query('SELECT * FROM ' . db_prefix() . 'tasks WHERE id = ?', [(int) $id])->row();
        if (!$task) {
            $this->error(404, 'not_found', 'No such task.');
        }
        $errors = [];
        $hint   = 'reassigning is done in the CRM';
        $this->reject_unknown($in, ['status', 'comment'], $errors, ['assignee_id' => $hint, 'assignee_ids' => $hint, 'assignees' => $hint, 'assignee' => $hint]);
        $comment = $this->text_field($in, 'comment', 5000, $errors);
        $status  = null;
        if (isset($in['status']) && $in['status'] !== '') {
            $allowed = array_diff(muse_connector_task_statuses(), ['awaiting_confirmation']);
            $status  = in_array($in['status'], $allowed, true) ? $this->task_status($in['status']) : null;
            if ($status === null) {
                $errors['status'] = 'one of: ' . implode(', ', $allowed);
            }
        }
        if (!$errors && $status === null && $comment === '') {
            $errors['status'] = 'give a status, a comment or both';
        }
        $this->check($errors);

        if ($status !== null && (int) $task->status === 6) {
            $this->error(403, 'human_only', 'This task is waiting for confirmation. Confirm it or send it back in the CRM.');
        }
        if (in_array($status, [5], true) && $this->app_modules->is_active('task_control')) {
            $blocked = task_control_blocked_reason($task->id);
            if ($blocked !== '') {
                $this->error(422, 'blocked', strip_tags($blocked));
            }
        }

        $this->act_as_token_staff();
        $this->load->model('muse_connector/muse_writes_model');
        if ($status !== null) {
            $this->muse_writes_model->set_task_status($task, $status);
        }
        if ($comment !== '' && !$this->muse_writes_model->add_task_comment($task->id, $comment)) {
            $this->error(500, 'server_error', 'The comment could not be saved.');
        }
        $this->respond(200, ['data' => $this->muse_business_model->task($task->id)]);
    }

    /* ---------------- leads ---------------- */

    /** A status or source given as its id or its name. */
    private function match_row($value, array $rows)
    {
        foreach ($rows as $row) {
            if ((string) $row->id === (string) $value || mb_strtolower($row->name) === mb_strtolower((string) $value)) {
                return $row;
            }
        }

        return null;
    }

    private function lead_filter($name, array $rows, array $also = [])
    {
        $value = $this->query($name);
        if ($value === '') {
            return null;
        }
        if (in_array(mb_strtolower($value), $also, true)) {
            return mb_strtolower($value);
        }
        $row = $this->match_row($value, $rows);
        if (!$row) {
            $names = array_merge(array_column($rows, 'name'), $also);
            $this->error(422, 'validation_failed', "$name must be one of: " . implode(', ', $names) . '.', [$name => 'not allowed']);
        }

        return (int) $row->id;
    }

    protected function leads()
    {
        list($page, $per_page) = $this->paging();
        $since  = $this->date_param('created_since');
        $result = $this->muse_business_model->leads([
            'status'        => $this->lead_filter('status', $this->muse_business_model->lead_statuses(), ['lost', 'junk']),
            'source'        => $this->lead_filter('source', $this->muse_business_model->lead_sources()),
            'created_since' => $since,
            'search'        => $this->search_param(),
            'id'            => 0,
        ], $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function lead($id)
    {
        $in   = $this->body();
        $lead = $this->db->query('SELECT id, status, lost, junk, date_converted FROM ' . db_prefix() . 'leads WHERE id = ?', [(int) $id])->row();
        if (!$lead) {
            $this->error(404, 'not_found', 'No such lead.');
        }
        $errors = [];
        $this->reject_unknown($in, ['status', 'note'], $errors);
        $note   = $this->text_field($in, 'note', 5000, $errors);
        $status = null;
        $row    = null;
        if (isset($in['status']) && $in['status'] !== '') {
            $value = is_string($in['status']) || is_int($in['status']) ? mb_strtolower((string) $in['status']) : '';
            if ($value === 'lost' || $value === 'junk') {
                $status = $value;
            } elseif ($row = $this->match_row($value, $this->muse_business_model->lead_statuses())) {
                $status = (int) $row->id;
            } else {
                $errors['status'] = 'one of: ' . implode(', ', array_merge(array_column($this->muse_business_model->lead_statuses(), 'name'), ['lost', 'junk']));
            }
        }
        if (!$errors && $status === null && $note === '') {
            $errors['status'] = 'give a status, a note or both';
        }
        $this->check($errors);
        if ($status !== null && (($row && (int) $row->isdefault === 1) || $lead->date_converted)) {
            $this->error(403, 'human_only', 'Converting a lead into a client, or changing a converted lead, is done in the CRM.');
        }

        $this->act_as_token_staff();
        $this->load->model('muse_connector/muse_writes_model');
        if (!$this->muse_writes_model->update_lead($lead, $status, $note)) {
            $this->error(500, 'server_error', 'The note could not be saved.');
        }
        $this->respond(200, ['data' => $this->muse_business_model->lead($lead->id)]);
    }

    /* ---------------- directory and company records ---------------- */

    protected function staff()
    {
        $this->paginate_array($this->muse_business_model->staff());
    }

    protected function properties()
    {
        $this->need_module('project_register', 'project_register_units', 'property register');
        $this->paginate_array($this->muse_business_model->properties());
    }

    protected function sales()
    {
        $this->need_module('project_register', 'project_register_unit_sales', 'property sales register');
        $this->paginate_array($this->muse_business_model->sales($this->int_param('client_id', 0, 1, PHP_INT_MAX), $this->query('with_balance') === '1', $this->can('finance:read')));
    }

    protected function projects()
    {
        $this->paginate_array($this->muse_business_model->projects());
    }

    protected function subscriptions()
    {
        $this->paginate_array($this->muse_business_model->subscriptions());
    }

    protected function courses()
    {
        $this->need_module('hrm', 'hrm_training_course', 'courses');
        $this->paginate_array($this->muse_business_model->courses($this->can('finance:read')));
    }

    protected function enrolments()
    {
        $this->need_module('hrm', 'hrm_training_enrolment', 'enrolments');
        $this->paginate_array($this->muse_business_model->enrolments());
    }
}
