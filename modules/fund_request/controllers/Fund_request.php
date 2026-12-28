<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Every action below re-derives its data from the database and re-runs the
 * authorization helpers server-side, even though the views already hide
 * buttons a viewer isn't allowed to use - the UI is not a security
 * boundary. All 7 transition actions require POST (this install does not
 * have CodeIgniter's CSRF token protection enabled globally, so POST-only
 * plus the existing staff session is the real defense here against a
 * GET-triggered state change).
 */
class Fund_request extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('fund_request/fund_requests_model');
        $this->load->model('staff_model');
    }

    protected function _gate_module_access()
    {
        if (!fund_request_can_view_all()
            && !staff_can('view_own', FUND_REQUEST_MODULE)
            && !staff_can('create', FUND_REQUEST_MODULE)
            && !fund_request_is_any_role_holder()
        ) {
            access_denied(FUND_REQUEST_MODULE);
        }
    }

    public function requests()
    {
        $this->_gate_module_access();

        $mine = (bool) $this->input->get('mine');
        $awaiting = (bool) $this->input->get('awaiting');
        $part = (bool) $this->input->get('part');

        $data['title'] = _l('fund_requests');
        $data['mine'] = $mine;
        $data['awaiting'] = $awaiting;
        $data['part'] = $part;
        $data['can_view_all'] = fund_request_can_view_all();
        $data['can_create'] = staff_can('create', FUND_REQUEST_MODULE);

        // search box and filters (GET, so a result page can be bookmarked or shared)
        $search = [
            'find'         => mb_substr(trim((string) $this->input->get('find')), 0, 100),
            'status'       => (string) $this->input->get('status'),
            'requested_by' => (int) $this->input->get('requested_by'),
            'date_from'    => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->input->get('date_from')) ? $this->input->get('date_from') : '',
            'date_to'      => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->input->get('date_to')) ? $this->input->get('date_to') : '',
            'min_amount'   => is_numeric(str_replace(',', '', (string) $this->input->get('min_amount'))) ? str_replace(',', '', $this->input->get('min_amount')) : '',
            'max_amount'   => is_numeric(str_replace(',', '', (string) $this->input->get('max_amount'))) ? str_replace(',', '', $this->input->get('max_amount')) : '',
        ];
        if (!in_array($search['status'], array_merge(fund_request_pending_statuses(), ['disbursed', 'rejected', 'cancelled', 'part_disbursed', 'on_hold']), true)) {
            $search['status'] = '';
        }
        $data['search']       = $search;
        $data['is_searching'] = (bool) array_filter($search, function ($v) { return $v !== '' && $v !== 0; });
        $data['requesters']   = $data['can_view_all'] ? $this->fund_requests_model->get_requesters() : [];
        $data['requests']     = $this->fund_requests_model->get_list(['mine' => $mine, 'awaiting' => $awaiting, 'part' => $part] + $search);

        $this->load->view('requests', $data);
    }

    /**
     * Paystack bank list, for the account-details bank <select> on the
     * request form. See fund_request_paystack_get_banks() in
     * helpers/fund_request_helper.php. AdminController's own constructor
     * already requires a logged-in staff session; _gate_module_access()
     * additionally requires actual involvement with this module.
     */
    public function get_banks()
    {
        $this->_gate_module_access();

        $result = fund_request_paystack_get_banks();

        header('Content-Type: application/json');
        echo json_encode([
            'status' => empty($result['error']),
            'banks' => $result['banks'],
            'message' => $result['error'],
        ]);
        exit;
    }

    /**
     * Resolves an account number + bank code to the verified account name
     * via Paystack. See fund_request_paystack_resolve_account().
     */
    public function resolve_bank_account()
    {
        $this->_gate_module_access();

        $account_number = trim((string) $this->input->post('account_number', true));
        $bank_code = trim((string) $this->input->post('bank_code', true));

        header('Content-Type: application/json');

        if (empty($account_number) || empty($bank_code) || !preg_match('/^\d{10}$/', $account_number)) {
            echo json_encode(['status' => false, 'message' => _l('fund_request_invalid_account_number')]);
            exit;
        }

        $result = fund_request_paystack_resolve_account($account_number, $bank_code);
        echo json_encode($result);
        exit;
    }

    public function request($id = '')
    {
        $editing = $id !== '';
        $request = $editing ? $this->fund_requests_model->get($id) : null;

        if ($editing) {
            if (!$request || !fund_request_can_edit($request)) {
                blank_page(_l('fund_request_not_found'));
            }
        } elseif (!staff_can('create', FUND_REQUEST_MODULE)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        if ($this->input->post()) {
            if ($editing && (!$request || !fund_request_can_edit($request))) {
                access_denied(FUND_REQUEST_MODULE);
            }
            if (!$editing && !staff_can('create', FUND_REQUEST_MODULE)) {
                access_denied(FUND_REQUEST_MODULE);
            }

            $post_data = [
                'title'    => $this->input->post('title'),
                'purpose'  => $this->input->post('purpose'),
                'solution' => $this->input->post('solution'),
            ];
            $account = [
                'account_name'   => $this->input->post('account_name'),
                'account_number' => $this->input->post('account_number'),
                'bank_name'      => $this->input->post('bank_name'),
                'bank_code'      => $this->input->post('bank_code'),
            ];
            $items = (array) $this->input->post('items');
            $post_data['schedule'] = (array) $this->input->post('schedule');
            $typed_total = 0.0;
            foreach ($items as $it) {
                $c = str_replace(',', '', (string) ($it['cost'] ?? ''));
                if (trim((string) ($it['item_name'] ?? '')) !== '' && is_numeric($c) && (float) $c >= 0) {
                    $typed_total += (float) $c;
                }
            }
            if (!$this->fund_requests_model->schedule_matches_total($post_data['schedule'], $typed_total)) {
                set_alert('warning', _l('fund_request_schedule_mismatch'));
                redirect(admin_url('fund_request/request' . ($editing ? '/' . $id : '')));
            }

            if ($editing) {
                $ok = $this->fund_requests_model->update($id, $post_data, $items, $account);
                $ok ? set_alert('success', _l('fund_request_updated_success')) : set_alert('warning', _l('fund_request_created_failed'));
                redirect(admin_url('fund_request/view/' . $id));
            }

            $new_id = $this->fund_requests_model->create($post_data, $items, $account);
            if ($new_id) {
                set_alert('success', _l('fund_request_created_success'));
                redirect(admin_url('fund_request/view/' . $new_id));
            }
            set_alert('warning', _l('fund_request_created_failed'));
            redirect(admin_url('fund_request/request'));
        }

        $data['title'] = $editing ? _l('fund_request_edit') : _l('fund_request_new_request');
        $data['request'] = $request;
        $data['items'] = $editing ? $this->fund_requests_model->get_items($id) : [];
        $data['schedule'] = $editing ? $this->fund_requests_model->get_schedule($id) : [];
        $data['threshold'] = (float) get_option('fund_request_md_threshold');

        $this->load->view('request', $data);
    }

    public function view($id)
    {
        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_view($request)) {
            blank_page(_l('fund_request_not_found'));
        }

        $all_attachments = $this->fund_requests_model->get_attachments($id);
        $attachments = [];
        $receipts = [];
        foreach ($all_attachments as $attachment) {
            if (($attachment->category ?? 'general') === 'receipt') {
                $receipts[] = $attachment;
            } else {
                $attachments[] = $attachment;
            }
        }

        $data['title'] = $request->reference_no;
        $data['request'] = $request;
        $data['items'] = $this->fund_requests_model->get_items($id);
        $data['activity_log'] = $this->fund_requests_model->get_activity_log($id);
        $data['attachments'] = $attachments;
        $data['receipts'] = $receipts;
        $data['can_act'] = fund_request_can_act_on($request);
        $data['can_optionally_md_approve'] = fund_request_can_optionally_md_approve($request);
        $data['blocked_reason'] = fund_request_blocked_reason($request);
        $data['deadlocked'] = fund_request_stage_deadlocked($request);
        $data['can_edit'] = fund_request_can_edit($request);
        $data['can_cancel'] = fund_request_can_cancel($request);
        $data['can_delete'] = fund_request_can_delete($request);
        $data['can_view_all'] = fund_request_can_view_all();
        $data['can_block'] = fund_request_can_block($request);
        $data['can_unblock'] = fund_request_can_unblock($request);
        $data['can_manage_receipt'] = fund_request_can_manage_receipt($request);
        $payments = $this->fund_requests_model->get_payments($id);
        $schedule = $this->fund_requests_model->get_schedule($id);
        $receipts_by_payment = [];
        foreach ($receipts as $rc) {
            $receipts_by_payment[(int) ($rc->payment_id ?? 0)][] = $rc;
        }
        $data['payments'] = $payments;
        $data['receipts_by_payment'] = $receipts_by_payment;
        $data['schedule_progress'] = !empty($schedule) ? fund_request_schedule_progress($schedule, $request->amount_paid) : null;
        $data['balance'] = fund_request_balance($request);
        $data['part_paid'] = fund_request_is_part_paid($request);
        $data['can_close_balance'] = fund_request_can_close_balance($request);
        $data['comments'] = $this->fund_requests_model->get_comments($id);
        $data['can_comment'] = fund_request_can_comment($request);

        $this->load->view('view_request', $data);
    }

    /**
     * Open to anyone who can view the request (requester + all 4 roles),
     * regardless of stage or an MD hold - see fund_request_can_comment().
     */
    public function add_comment($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_comment($request)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $comment = trim((string) $this->input->post('comment'));
        if ($comment === '') {
            set_alert('warning', _l('fund_request_comment_required'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->add_comment($id, $comment);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_comment_added_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    protected function _require_post_and_actionable($id, $expected_status)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_act_on($request) || $request->status !== $expected_status) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        return $request;
    }

    public function authorize_request($id)
    {
        $this->_require_post_and_actionable($id, 'pending_authorization');
        $ok = $this->fund_requests_model->authorize($id, $this->input->post('comment'));
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function approve_request($id)
    {
        $this->_require_post_and_actionable($id, 'pending_approval');
        $ok = $this->fund_requests_model->approve($id, $this->input->post('comment'));
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    /**
     * Handles both the mandatory md_approve (blocks pending_md_approval ->
     * pending_disbursement) and the optional one (a voluntary endorsement
     * while already at pending_disbursement, when md_approval_required is
     * 0) - see fund_request_can_optionally_md_approve().
     */
    public function md_approve_request($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        $mandatory_ok = $request && $request->status === 'pending_md_approval' && fund_request_can_act_on($request);
        $optional_ok = $request && fund_request_can_optionally_md_approve($request);

        if (!$mandatory_ok && !$optional_ok) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->md_approve($id, $this->input->post('comment'));
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function disburse_request($id)
    {
        $this->_require_post_and_actionable($id, 'pending_disbursement');
        $request = $this->fund_requests_model->get($id);
        $amount = $this->input->post('payment_amount');
        if ($amount === null) {
            // an older form without an amount field: pay the whole balance, as before
            $amount = $request ? fund_request_balance($request) : 0;
        }
        $r = $this->fund_requests_model->record_payment($id, $amount, $this->input->post('disbursement_reference'), $this->input->post('disbursement_note'), $this->input->post('paid_on'));
        if (isset($r['error'])) {
            set_alert('warning', $r['error'] === 'blocked' && !empty($r['reason']) ? $r['reason'] : _l('fund_request_pay_err_' . $r['error']));
        } elseif ($r['done']) {
            set_alert('success', _l('fund_request_action_success'));
        } else {
            set_alert('success', _l('fund_request_payment_recorded', [fund_request_format_amount($r['balance'], $request->currency)]));
        }
        redirect(admin_url('fund_request/view/' . $id));
    }

    /** MD only: stops paying a partly paid request and closes the unpaid balance, with a reason. */
    public function close_balance($id)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }
        $r = $this->fund_requests_model->close_balance($id, $this->input->post('reason'));
        if (isset($r['error'])) {
            set_alert('warning', _l('fund_request_close_err_' . $r['error']));
        } else {
            set_alert('success', _l('fund_request_balance_closed'));
        }
        redirect(admin_url('fund_request/view/' . $id));
    }

    /**
     * Adds a payment receipt to an already-disbursed request - separate
     * from disburse_request() because the actual receipt/bank alert often
     * only arrives after the transfer clears. See
     * fund_request_can_manage_receipt().
     */
    public function upload_receipt($id)
    {
        // Checking $this->input->post() for truthiness (rather than the
        // actual request method) used to double as the "only allow POST"
        // guard below - but a genuine upload whose file exceeds this
        // server's post_max_size/upload_max_filesize makes PHP silently
        // discard the ENTIRE request body, $_POST and $_FILES both, before
        // it ever reaches this controller. That made a real, legitimate
        // (just too-large) upload attempt indistinguishable from someone
        // navigating here directly, and land on the same bare 404 - very
        // confusing, since the receipt itself was the thing that was too
        // big to keep. The request method is checked directly instead, and
        // an empty $_POST + empty $_FILES on an actual POST is treated as
        // "too large" and given its own clear message below.
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_manage_receipt($request)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        if (empty($this->input->post()) && empty($_FILES)) {
            set_alert('warning', _l('fund_request_receipt_upload_too_large'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        if (empty($_FILES['disbursement_receipt']['name'][0])) {
            set_alert('warning', _l('fund_request_no_file_selected'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->upload_receipt($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function reject_request($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_act_on($request)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $reason = trim((string) $this->input->post('rejection_reason'));
        if ($reason === '') {
            set_alert('warning', _l('fund_request_rejection_reason_required'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->reject($id, $reason);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function cancel_request($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_cancel($request)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->cancel($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_cancelled_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    /**
     * MD-only: freeze a pending request in place with a mandatory comment.
     * Independent of fund_request_can_act_on() - the MD doesn't need to be
     * the role currently due to place a hold.
     */
    public function block_request($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_block($request)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $reason = trim((string) $this->input->post('block_reason'));
        if ($reason === '') {
            set_alert('warning', _l('fund_request_block_reason_required'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->block($id, $reason);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function unblock_request($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_unblock($request)) {
            set_alert('warning', _l('fund_request_action_failed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->unblock($id, $this->input->post('comment'));
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_action_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/view/' . $id));
    }

    public function delete($id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_delete($request)) {
            set_alert('warning', _l('fund_request_delete_not_allowed'));
            redirect(admin_url('fund_request/view/' . $id));
        }

        $ok = $this->fund_requests_model->delete($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'fund_request_deleted_success' : 'fund_request_action_failed'));
        redirect(admin_url('fund_request/requests'));
    }

    public function pdf($id)
    {
        $request = $this->fund_requests_model->get($id);
        if (!$request || !fund_request_can_view($request)) {
            blank_page(_l('fund_request_not_found'));
        }

        $items = $this->fund_requests_model->get_items($id);
        $signatures = $this->fund_requests_model->get_signature_data($id);

        $pdf = fund_request_pdf($request, $items, $signatures);
        $pdf->Output($request->reference_no . '.pdf', $this->input->get('print') ? 'I' : 'D');
    }

    public function download_attachment($attachment_id)
    {
        $attachment = $this->fund_requests_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $request = $this->fund_requests_model->get($attachment->fund_request_id);
        if (!$request || !fund_request_can_view($request)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $upload_root = realpath(FUND_REQUEST_UPLOAD_FOLDER);
        $path = fund_request_upload_path($attachment->fund_request_id) . basename($attachment->file_name);
        $real_path = realpath($path);

        if (!$real_path || !$upload_root || strpos($real_path, $upload_root) !== 0 || !is_file($real_path)) {
            show_404();
        }

        $this->load->helper('download');
        force_download($real_path, null);
    }

    /**
     * Renders a receipt/attachment inline (browser preview) instead of
     * forcing a download. Same access + path-containment checks as
     * download_attachment() - only the response headers differ.
     *
     * Deliberately only serves inline for a small allow-list of
     * genuinely previewable, safe-to-render types (images + PDF); every
     * other extension still falls back to a forced download here, so a
     * stray .svg/.html/.xml upload can never be rendered inline and
     * executed in the browser (stored-XSS defense-in-depth, independent
     * of whatever the sitewide allowed-upload-extensions list permits).
     */
    public function preview_attachment($attachment_id)
    {
        $attachment = $this->fund_requests_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $request = $this->fund_requests_model->get($attachment->fund_request_id);
        if (!$request || !fund_request_can_view($request)) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $upload_root = realpath(FUND_REQUEST_UPLOAD_FOLDER);
        $path = fund_request_upload_path($attachment->fund_request_id) . basename($attachment->file_name);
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

    public function delete_attachment($attachment_id)
    {
        if (!$this->input->post()) {
            show_404();
        }

        $attachment = $this->fund_requests_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $request = $this->fund_requests_model->get($attachment->fund_request_id);
        $can_manage_attachment = $request && $request->status === 'pending_authorization' && empty($request->blocked)
            && ((int) $attachment->uploaded_by === (int) get_staff_user_id() || (int) $request->requested_by === (int) get_staff_user_id());

        if (!$can_manage_attachment) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $this->fund_requests_model->delete_attachment($attachment_id);
        set_alert('success', _l('fund_request_action_success'));
        redirect(admin_url('fund_request/view/' . $attachment->fund_request_id));
    }

    /* =====================================================================
     * SETTINGS - standalone, admin-only page. Not a Setup > Settings tab:
     * a module settings-tab view is already rendered inside core's own
     * global settings <form> (application/views/admin/settings/all.php),
     * so a second nested <form> for these role multi-selects would be
     * invalid HTML and silently dropped by the browser.
     * =================================================================== */

    public function settings()
    {
        if (!is_admin()) {
            access_denied(FUND_REQUEST_MODULE);
        }

        $data['title'] = _l('fund_request_settings');
        $data['threshold'] = get_option('fund_request_md_threshold');
        $data['max_attachment_mb'] = get_option('fund_request_max_attachment_mb');
        $data['stale_days'] = get_option('fund_request_stale_days') ?: 14;
        $data['staff'] = $this->staff_model->get('', ['active' => 1]);
        $data['assignments'] = $this->fund_requests_model->get_role_assignments();

        $this->load->view('settings', $data);
    }

    public function save_settings()
    {
        if (!is_admin()) {
            access_denied(FUND_REQUEST_MODULE);
        }
        if (!$this->input->post()) {
            show_404();
        }

        $threshold = $this->input->post('fund_request_md_threshold');
        if (is_numeric($threshold) && $threshold >= 0) {
            update_option('fund_request_md_threshold', $threshold);
        }

        $stale = $this->input->post('fund_request_stale_days');
        if (is_numeric($stale) && $stale >= 1 && $stale <= 365) {
            update_option('fund_request_stale_days', (int) $stale);
        }
        $max_mb = $this->input->post('fund_request_max_attachment_mb');
        if (is_numeric($max_mb) && $max_mb > 0) {
            update_option('fund_request_max_attachment_mb', $max_mb);
        }

        $this->fund_requests_model->save_role_assignments((array) $this->input->post('fund_request_roles'));

        set_alert('success', _l('fund_request_settings_saved'));
        redirect(admin_url('fund_request/settings'));
    }
}
