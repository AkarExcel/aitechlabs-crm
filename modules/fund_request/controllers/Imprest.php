<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A distinct page from Fund_request.php (fund_request/imprest/... routes),
 * living in the same module so it can reuse fund_request_helper.php,
 * tblfund_request_role_staff, FUND_REQUEST_UPLOAD_FOLDER and - critically -
 * Fund_requests_model directly (retiring a linked item disburses the real
 * underlying fund request via that model's own CAS disburse()).
 *
 * Same POST-only + server-side re-derive-everything discipline as
 * Fund_request.php - this install has no CSRF token protection enabled
 * globally, so POST-only plus the existing staff session is the actual
 * defense against a GET-triggered state change.
 */
class Imprest extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('fund_request/fund_imprest_model');
        $this->load->model('fund_request/fund_requests_model');
    }

    protected function _gate_module_access()
    {
        if (!fund_request_imprest_can_view_all()
            && !fund_request_imprest_can_create()
            && !fund_request_imprest_is_any_role_holder()
        ) {
            access_denied(FUND_REQUEST_MODULE);
        }
    }

    public function requests()
    {
        $this->_gate_module_access();

        $mine = (bool) $this->input->get('mine');
        $awaiting = (bool) $this->input->get('awaiting');

        $data['title'] = _l('fund_request_imprest_requests');
        $data['mine'] = $mine;
        $data['awaiting'] = $awaiting;
        $data['can_view_all'] = fund_request_imprest_can_view_all();
        $data['can_create'] = fund_request_imprest_can_create();

        // search box and filters (GET, so a result page can be bookmarked or shared)
        $date  = function ($k) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->input->get($k)) ? $this->input->get($k) : ''; };
        $money = function ($k) { $v = str_replace(',', '', (string) $this->input->get($k)); return is_numeric($v) ? $v : ''; };
        $search = [
            'find'         => mb_substr(trim((string) $this->input->get('find')), 0, 100),
            'status'       => (string) $this->input->get('status'),
            'requested_by' => (int) $this->input->get('requested_by'),
            'date_from'    => $date('date_from'),
            'date_to'      => $date('date_to'),
            'min_amount'   => $money('min_amount'),
            'max_amount'   => $money('max_amount'),
        ];
        if (!in_array($search['status'], array_merge(fund_request_imprest_pending_statuses(), ['disbursed', 'part_accounted', 'closed', 'rejected', 'cancelled']), true)) {
            $search['status'] = '';
        }
        $data['search']       = $search;
        $data['is_searching'] = (bool) array_filter($search, function ($v) { return $v !== '' && $v !== 0; });
        $data['requesters']   = $data['can_view_all'] ? $this->fund_imprest_model->get_requesters() : [];
        $data['imprests']     = $this->fund_imprest_model->get_list(['mine' => $mine, 'awaiting' => $awaiting] + $search);

        $this->load->view('imprest/requests', $data);
    }

    public function request()
    {
        if (!fund_request_imprest_can_create()) {
            access_denied(FUND_REQUEST_MODULE);
        }

        if ($this->input->post()) {
            $post_data = [
                'title' => $this->input->post('title'),
                'note'  => $this->input->post('note'),
            ];
            $linked_ids = (array) $this->input->post('linked_fund_requests');
            $misc_items = (array) $this->input->post('misc_items');
            $account = [
                'account_name'   => $this->input->post('account_name'),
                'account_number' => $this->input->post('account_number'),
                'bank_name'      => $this->input->post('bank_name'),
                'bank_code'      => $this->input->post('bank_code'),
            ];

            $new_id = $this->fund_imprest_model->create($post_data, $linked_ids, $misc_items, $account);
            if ($new_id) {
                set_alert('success', _l('fund_request_imprest_created_success'));
                redirect(admin_url('fund_request/imprest/view/' . $new_id));
            }
            set_alert('warning', _l('fund_request_imprest_created_failed'));
            redirect(admin_url('fund_request/imprest/request'));
        }

        $data['title'] = _l('fund_request_imprest_new_request');
        $data['eligible_requests'] = fund_request_imprest_eligible_fund_requests();

        $this->load->view('imprest/request', $data);
    }

    public function view($id)
    {
        $imprest = $this->fund_imprest_model->get($id);
        if (!$imprest || !fund_request_imprest_can_view($imprest)) {
            blank_page(_l('fund_request_imprest_not_found'));
        }

        $data['title'] = $imprest->reference_no;
        $data['imprest'] = $imprest;
        $data['items'] = $this->fund_imprest_model->get_items($id);
        $data['activity_log'] = $this->fund_imprest_model->get_activity_log($id);
        $data['attachments'] = $this->fund_imprest_model->get_attachments($id);
        $data['can_act'] = fund_request_imprest_can_act_on($imprest);
        $data['can_cancel'] = fund_request_imprest_can_cancel($imprest);
        $data['can_view_all'] = fund_request_imprest_can_view_all();

        $this->load->view('imprest/view_request', $data);
    }

    /**
     * Checks the actual request method rather than $this->input->post()'s
     * truthiness - several of these action forms (authorize/cancel in
     * particular) carry no named field besides the submit button, so a
     * genuine POST can still produce an empty $_POST array, which is
     * falsy and would otherwise be indistinguishable from a plain GET.
     * Same lesson as Fund_request::upload_receipt()'s identical fix.
     */
    protected function _require_post_and_actionable($id, $expected_status)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $imprest = $this->fund_imprest_model->get($id);
        if (!$imprest || !fund_request_imprest_can_act_on($imprest) || $imprest->status !== $expected_status) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/imprest/view/' . $id));
        }

        return $imprest;
    }

    public function authorize_request($id)
    {
        $this->_require_post_and_actionable($id, 'pending_authorization');
        $ok = $this->fund_imprest_model->authorize($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/imprest/view/' . $id));
    }

    public function disburse_request($id)
    {
        $this->_require_post_and_actionable($id, 'pending_disbursement');
        $ok = $this->fund_imprest_model->disburse($id, $this->input->post('disbursement_reference'), $this->input->post('disbursement_note'));
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/imprest/view/' . $id));
    }

    public function reject_request($id)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $imprest = $this->fund_imprest_model->get($id);
        if (!$imprest || !fund_request_imprest_can_act_on($imprest)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/imprest/view/' . $id));
        }

        $reason = trim((string) $this->input->post('rejection_reason'));
        if ($reason === '') {
            set_alert('warning', _l('fund_request_rejection_reason_required'));
            redirect(admin_url('fund_request/imprest/view/' . $id));
        }

        $ok = $this->fund_imprest_model->reject($id, $reason);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/imprest/view/' . $id));
    }

    public function cancel_request($id)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $imprest = $this->fund_imprest_model->get($id);
        if (!$imprest || !fund_request_imprest_can_cancel($imprest)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/imprest/view/' . $id));
        }

        $ok = $this->fund_imprest_model->cancel($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_cancelled_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/imprest/view/' . $id));
    }

    /**
     * Retires one bundled item, identified by the hidden item_id field the
     * retirement panel's JS fills in when the accountant picks an item from
     * the <select> (see views/imprest/view_request.php) - simpler and more
     * robust than encoding the item id into the form's action URL. For a
     * 'linked' item this also disburses the underlying fund request itself
     * (see Fund_imprest_model::retire_item()). Full form-post + redirect,
     * not AJAX - consistent with the rest of this module's non-SPA design;
     * the item picker's "fill up immediately" behaviour is satisfied
     * client-side instead (the item data is already fully known once the
     * page has loaded, no round trip needed to look it up).
     */
    public function retire_item($imprest_id)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $item_id = (int) $this->input->post('item_id');

        $imprest = $this->fund_imprest_model->get($imprest_id);
        $item = $item_id ? $this->fund_imprest_model->get_item($item_id) : null;

        if (!$imprest || !$item || (int) $item->imprest_id !== (int) $imprest->id || !fund_request_imprest_can_retire_item($imprest, $item)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/imprest/view/' . $imprest_id));
        }

        if ($item->item_type === 'misc' && trim((string) $this->input->post('note')) === '') {
            set_alert('warning', _l('fund_request_imprest_retirement_note_required'));
            redirect(admin_url('fund_request/imprest/view/' . $imprest_id));
        }

        $ok = $this->fund_imprest_model->retire_item($imprest_id, $item_id, [
            'note'                    => $this->input->post('note'),
            'disbursement_reference'  => $this->input->post('disbursement_reference'),
        ]);

        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_imprest_item_retired_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/imprest/view/' . $imprest_id));
    }

    public function download_attachment($attachment_id)
    {
        $attachment = $this->fund_imprest_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $imprest = $this->fund_imprest_model->get($attachment->imprest_id);
        if (!$imprest || !fund_request_imprest_can_view($imprest)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $upload_root = realpath(FUND_REQUEST_UPLOAD_FOLDER);
        $path = fund_request_imprest_upload_path($attachment->imprest_id) . basename($attachment->file_name);
        $real_path = realpath($path);

        if (!$real_path || !$upload_root || strpos($real_path, $upload_root) !== 0 || !is_file($real_path)) {
            show_404();
        }

        $this->load->helper('download');
        force_download($real_path, null);
    }

    /**
     * Same inline-preview-for-safe-types-only pattern as
     * Fund_request::preview_attachment() - only image/PDF types render
     * inline, everything else still forces a download.
     */
    public function preview_attachment($attachment_id)
    {
        $attachment = $this->fund_imprest_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $imprest = $this->fund_imprest_model->get($attachment->imprest_id);
        if (!$imprest || !fund_request_imprest_can_view($imprest)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $upload_root = realpath(FUND_REQUEST_UPLOAD_FOLDER);
        $path = fund_request_imprest_upload_path($attachment->imprest_id) . basename($attachment->file_name);
        $real_path = realpath($path);

        if (!$real_path || !$upload_root || strpos($real_path, $upload_root) !== 0 || !is_file($real_path)) {
            show_404();
        }

        $inline_mime_types = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'pdf'  => 'application/pdf',
        ];
        $ext = strtolower(pathinfo($real_path, PATHINFO_EXTENSION));

        if (!isset($inline_mime_types[$ext])) {
            $this->load->helper('download');
            force_download($real_path, null);

            return;
        }

        $filename = basename($attachment->file_name);

        header('Content-Type: ' . $inline_mime_types[$ext]);
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . filesize($real_path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($real_path);
        exit;
    }
}
