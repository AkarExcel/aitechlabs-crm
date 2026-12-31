<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Setup > Muse Connector: settings, tokens and the audit log. Administrators only. */
class Muse_connector extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->app_modules->is_active('muse_connector')) {
            show_404();
        }
        if (!is_admin()) {
            access_denied('muse_connector');
        }
        $this->load->model('muse_connector/muse_tokens_model');
    }

    public function index()
    {
        $this->page(null);
    }

    private function page($new_token)
    {
        $page   = max(1, (int) $this->input->get('page'));
        $fields = $this->db->query('SELECT id, fieldto, name FROM ' . db_prefix() . "customfields WHERE fieldto IN ('contacts', 'customers') AND active = 1 ORDER BY fieldto, name")->result();

        $this->load->view('muse_connector/settings', [
            'title'     => _l('muse_connector'),
            'new_token' => $new_token,
            'tokens'    => $this->muse_tokens_model->all(),
            'fields'    => $fields,
            'audit'     => $this->muse_tokens_model->audit_page($page),
            'page'      => $page,
            'api_base'  => site_url('muse_connector/api/v1'),
        ]);
    }

    private function require_post()
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }
    }

    public function save_settings()
    {
        $this->require_post();
        update_option('muse_connector_crm_name', mb_substr(trim((string) $this->input->post('crm_name')), 0, 100));
        update_option('muse_connector_due_days', (string) max(1, min(3650, (int) $this->input->post('due_days'))));
        $groups = array_intersect(muse_connector_groups(), (array) $this->input->post('groups'));
        update_option('muse_connector_groups', implode(',', $groups));
        foreach (['dob_field', 'whatsapp_field'] as $name) {
            $value = (string) $this->input->post($name);
            update_option('muse_connector_' . $name, $value === 'none' || ctype_digit($value) ? $value : '');
        }
        update_option('muse_connector_crm_notes', $this->input->post('crm_notes') ? '1' : '0');
        set_alert('success', _l('settings_updated'));
        redirect(admin_url('muse_connector'));
    }

    // The new token is shown on the page that answers this request and nowhere else: not stored in the session, not redirected.
    public function create_token()
    {
        $this->require_post();
        $scopes = (array) $this->input->post('scopes');
        if (!array_intersect(array_keys(muse_connector_scopes()), $scopes)) {
            set_alert('warning', _l('muse_pick_scope'));
            redirect(admin_url('muse_connector'));
        }
        $token = $this->muse_tokens_model->create((string) $this->input->post('name'), $scopes, get_staff_user_id());
        log_activity('Muse Connector: API token issued');
        $this->page($token);
    }

    public function regenerate_token($id)
    {
        $this->require_post();
        $token = $this->muse_tokens_model->regenerate((int) $id, get_staff_user_id());
        if ($token === null) {
            set_alert('warning', _l('muse_token_gone'));
            redirect(admin_url('muse_connector'));
        }
        log_activity('Muse Connector: API token regenerated');
        $this->page($token);
    }

    public function revoke_token($id)
    {
        $this->require_post();
        if ($this->muse_tokens_model->revoke((int) $id)) {
            log_activity('Muse Connector: API token revoked');
            set_alert('success', _l('muse_token_revoked'));
        }
        redirect(admin_url('muse_connector'));
    }
}
