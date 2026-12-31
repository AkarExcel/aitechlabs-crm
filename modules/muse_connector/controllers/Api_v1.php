<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/../core/Muse_api_controller.php';

/** /muse_connector/api/v1 */
class Api_v1 extends Muse_api_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('muse_connector/muse_clients_model');
    }

    protected function rules()
    {
        $read = ['group' => 'clients', 'verbs' => ['GET' => 'clients:read']];

        return [
            'health'          => ['group' => null, 'verbs' => ['GET' => null]],
            'clients'         => ['group' => 'clients', 'verbs' => ['GET' => 'clients:read', 'POST' => 'business:write']],
            'follow_ups'      => $read,
            'client'          => $read,
            'due_for_contact' => $read,
            'birthdays'       => $read,
            'activity'        => ['group' => 'clients', 'verbs' => ['GET' => 'clients:read', 'POST' => 'clients:write-activity']],
            'not_found'       => ['group' => null, 'verbs' => ['GET' => null, 'POST' => null]],
        ];
    }

    protected function health()
    {
        $this->respond(200, ['status' => 'ok', 'app' => muse_connector_crm_name(), 'version' => MUSE_CONNECTOR_API_VERSION]);
    }

    protected function not_found()
    {
        $this->error(404, 'not_found', 'No such endpoint.');
    }

    protected function clients()
    {
        if (strtoupper($this->input->method()) === 'POST') {
            $this->create_client();
        }
        list($page, $per_page) = $this->paging();
        $since = null;
        if ($this->query('updated_since') !== '') {
            $since = $this->parse_time($this->query('updated_since'));
            if ($since === false) {
                $this->error(422, 'validation_failed', 'updated_since must be a date (YYYY-MM-DD) or an ISO 8601 date and time.', ['updated_since' => 'invalid']);
            }
        }
        $search = $this->query('search');
        if (mb_strlen($search) > 100) {
            $this->error(422, 'validation_failed', 'search is limited to 100 characters.', ['search' => 'too long']);
        }
        $result = $this->muse_clients_model->listing([
            'search' => $search, 'status' => $this->choice_param('status', ['active', 'inactive', 'all'], 'all'),
            'updated_since' => $since, 'page' => $page, 'per_page' => $per_page,
        ]);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function client($id)
    {
        $profile = $this->muse_clients_model->profile((int) $id, $this->can('finance:read'));
        if (!$profile) {
            $this->error(404, 'not_found', 'No such client.');
        }
        $this->respond(200, ['data' => $profile]);
    }

    protected function due_for_contact()
    {
        list($page, $per_page) = $this->paging();
        $days   = $this->int_param('days', muse_connector_due_days(), 0, 3650);
        $result = $this->muse_clients_model->due_for_contact($days, $this->choice_param('status', ['active', 'inactive', 'all'], 'active'), $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function follow_ups()
    {
        list($page, $per_page) = $this->paging();
        $result = $this->muse_clients_model->follow_ups($this->int_param('within_days', 0, 0, 366), $this->choice_param('status', ['active', 'inactive', 'all'], 'active'), $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    /** Adds a client, unless one that looks the same is already there. */
    private function create_client()
    {
        $in     = $this->body();
        $errors = [];
        $data   = [];
        foreach (['name' => 191, 'company' => 191, 'phone' => 30, 'email' => 100, 'address' => 500, 'city' => 100, 'state' => 50] as $field => $max) {
            $data[$field] = $this->text_field($in, $field, $max, $errors, $field === 'name');
        }
        $this->reject_unknown($in, array_keys($data), $errors);
        if ($data['phone'] !== '' && (!preg_match('/^\+?[0-9 ()\-]+$/', $data['phone']) || strlen(preg_replace('/\D/', '', $data['phone'])) < 7)) {
            $errors['phone'] = 'not a phone number';
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'not an email address';
        }
        if ($data['phone'] === '' && $data['email'] === '' && !isset($errors['phone']) && !isset($errors['email'])) {
            $errors['phone'] = 'give a phone number or an email address';
        }
        $this->check($errors);

        $existing = $this->muse_clients_model->duplicates($data);
        if ($existing) {
            $this->respond(409, ['error' => ['code' => 'duplicate', 'message' => 'A client like this already exists.'], 'existing' => $existing]);
        }
        $this->act_as_token_staff();
        $client = $this->muse_clients_model->create($data);
        if (!$client) {
            $this->error(500, 'server_error', 'The client could not be saved.');
        }
        $this->respond(201, ['data' => $client]);
    }

    protected function birthdays()
    {
        if (!muse_connector_custom_field('dob')) {
            $this->error(501, 'not_available', 'This CRM has no date of birth field. Add a customer or contact custom field named "Birthday", or choose one in the Muse Connector settings.');
        }
        list($page, $per_page) = $this->paging();
        $all = $this->muse_clients_model->birthdays($this->int_param('within_days', 14, 0, 366), $this->choice_param('status', ['active', 'inactive', 'all'], 'active'));
        $this->paginated(array_slice($all, ($page - 1) * $per_page, $per_page), count($all), $page, $per_page);
    }

    protected function activity($id)
    {
        $id = (int) $id;
        if (strtoupper($this->input->method()) === 'POST') {
            $this->log_activity($id);
        }
        if (!$this->muse_clients_model->exists($id)) {
            $this->error(404, 'not_found', 'No such client.');
        }
        list($page, $per_page) = $this->paging();
        $result = $this->muse_clients_model->activity($id, $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    private function log_activity($id)
    {
        $in = $this->body();
        if (!$this->muse_clients_model->exists($id)) {
            $this->error(404, 'not_found', 'No such client.');
        }

        $errors = [];
        $type   = isset($in['type']) && is_string($in['type']) ? $in['type'] : '';
        if (!in_array($type, Muse_clients_model::ACTIVITY_TYPES, true)) {
            $errors['type'] = 'required, one of: ' . implode(', ', Muse_clients_model::ACTIVITY_TYPES);
        }
        $summary = isset($in['summary']) && is_string($in['summary']) ? trim($in['summary']) : '';
        if ($summary === '' || mb_strlen($summary) > 5000) {
            $errors['summary'] = 'required, up to 5000 characters';
        }
        $outcome = null;
        if (isset($in['outcome']) && $in['outcome'] !== '') {
            if (!is_string($in['outcome']) || mb_strlen($in['outcome']) > 191) {
                $errors['outcome'] = 'text of up to 191 characters';
            } else {
                $outcome = trim($in['outcome']);
            }
        }
        $follow = null;
        if (isset($in['next_follow_up_at']) && $in['next_follow_up_at'] !== '') {
            $follow = is_string($in['next_follow_up_at']) ? $this->parse_time($in['next_follow_up_at']) : false;
            if ($follow === false) {
                $errors['next_follow_up_at'] = 'a date (YYYY-MM-DD) or an ISO 8601 date and time';
            }
        }
        $unknown = array_diff(array_keys($in), ['type', 'summary', 'outcome', 'next_follow_up_at']);
        foreach ($unknown as $name) {
            $errors[$name] = 'not a recognised field';
        }
        if ($errors) {
            $this->error(422, 'validation_failed', 'Some fields are missing or not valid.', $errors);
        }

        $saved = $this->muse_clients_model->log_activity($id, ['type' => $type, 'summary' => $summary, 'outcome' => $outcome, 'next_follow_up_at' => $follow], $this->token);
        if (!$saved) {
            $this->error(500, 'server_error', 'The activity could not be saved.');
        }
        $this->respond(201, ['data' => $saved]);
    }
}
