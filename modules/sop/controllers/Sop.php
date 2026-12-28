<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Every action below re-derives its data from the database and re-runs
 * the authorization helpers server-side, even though the views already
 * hide buttons a viewer isn't allowed to use - the UI is not a security
 * boundary. All mutating actions require POST (this install does not
 * have CodeIgniter's CSRF token protection enabled globally for every
 * route, so POST-only plus the existing staff session is the real
 * defense here against a GET-triggered state change - same convention as
 * modules/fund_request).
 */
class Sop extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('sop/sop_documents_model');
        $this->load->model('staff_model');
        $this->load->model('departments_model');
    }

    protected function _gate_module_access()
    {
        if (!sop_can_view_all()
            && !sop_can_view_own()
            && !staff_can('create', SOP_MODULE)
            && !sop_is_any_department_approver()
        ) {
            access_denied(SOP_MODULE);
        }
    }

    public function documents()
    {
        $this->_gate_module_access();

        sop_assign_missing_numbers();
        $mine = (bool) $this->input->get('mine');
        $pending = (bool) $this->input->get('pending');
        $review_due = $this->input->get('review') === 'due';
        $guide_ids = sop_guide_category_ids();
        $guides = (bool) $this->input->get('guides') && !empty($guide_ids);

        $data['title'] = _l('sops');
        $data['mine'] = $mine;
        $data['pending'] = $pending;
        $data['guides'] = $guides;
        $data['review_due'] = $review_due;
        $data['can_see_reviews'] = sop_can_view_all() || sop_is_any_department_approver();
        $data['review_due_count'] = $data['can_see_reviews'] ? count($this->sop_documents_model->get_list(['review_due' => true])) : 0;
        $data['has_guides'] = !empty($guide_ids);
        $data['guide_count'] = !empty($guide_ids) ? count($this->sop_documents_model->get_list(['guides' => 'only'])) : 0;
        $data['can_view_all'] = sop_can_view_all();
        $data['can_create'] = staff_can('create', SOP_MODULE);
        $data['departments'] = $this->departments_model->get();
        $data['search'] = trim((string) $this->input->get('search'));
        $data['documents'] = $this->sop_documents_model->get_list([
            'mine'          => $mine,
            'pending'       => $pending,
            // The main list shows the company's real SOPs; the how-to guides have their own tab.
            'guides'        => $guides ? 'only' : (($mine || $pending || $review_due) ? '' : 'exclude'),
            'review_due'    => $review_due,
            'department_id' => $this->input->get('department_id'),
            'category_id'   => $this->input->get('category_id'),
            'status'        => $this->input->get('status'),
            'search'        => $data['search'],
        ]);

        $this->load->view('documents', $data);
    }

    /**
     * AJAX JSON endpoint for the create/edit form's department -> category
     * cascading select. AdminController's own constructor already
     * requires a logged-in staff session; _gate_module_access()
     * additionally requires actual involvement with this module.
     */
    public function get_categories_for_department()
    {
        $this->_gate_module_access();

        $department_id = (int) $this->input->get('department_id');
        $categories = $department_id ? $this->sop_documents_model->get_categories($department_id) : [];

        header('Content-Type: application/json');
        echo json_encode(array_map(function ($category) {
            return ['id' => $category['id'], 'name' => $category['name']];
        }, $categories));
        exit;
    }

    public function document($id = '')
    {
        $editing = $id !== '';
        $document = $editing ? $this->sop_documents_model->get($id) : null;

        if ($editing) {
            if (!$document || !sop_can_edit($document)) {
                blank_page(_l('sop_not_found'));
            }
        } elseif (!staff_can('create', SOP_MODULE)) {
            access_denied(SOP_MODULE);
        }

        if ($this->input->post()) {
            if ($editing && (!$document || !sop_can_edit($document))) {
                access_denied(SOP_MODULE);
            }
            if (!$editing && !staff_can('create', SOP_MODULE)) {
                access_denied(SOP_MODULE);
            }

            $post_data = [
                'department_id'           => $this->input->post('department_id'),
                'category_id'             => $this->input->post('category_id'),
                'title'                   => $this->input->post('title'),
                // `false` disables CI's global xss_clean() for this field
                // ONLY - it would otherwise mangle the rich HTML. The
                // model's create()/update() both route this through
                // sop_purify_content() (HTMLPurifier) before it ever
                // touches the database - see helpers/sop_helper.php.
                'content'                 => $this->input->post('content', false),
                'requires_acknowledgment' => $this->input->post('requires_acknowledgment'),
                'applies_to_all_staff'    => $this->input->post('applies_to_all_staff'),
                'proposed_review_date'    => $this->input->post('proposed_review_date'),
                'sop_number'              => $this->input->post('sop_number'),
            ];

            // Captured BEFORE update() runs - a published document is
            // already unconditionally moved to pending_review by update()
            // itself (see the model's own docblock for why), so the
            // separate "submit for review" step below only ever applies
            // to a draft/rejected document - whether that's a brand new
            // one or an existing draft being revisited and submitted now.
            $was_draft_or_rejected = !$editing || in_array($document->status, ['draft', 'rejected'], true);

            if ($editing) {
                $ok = $this->sop_documents_model->update($id, $post_data);
                $new_id = $id;
            } else {
                $new_id = $this->sop_documents_model->create($post_data);
                $ok = (bool) $new_id;
            }

            if ($ok && $was_draft_or_rejected && $this->input->post('intent') === 'submit') {
                $this->sop_documents_model->submit_for_review($new_id);
            }

            if ($ok) {
                set_alert('success', _l($editing ? 'sop_updated_success' : 'sop_created_success'));
                redirect(admin_url('sop/view/' . $new_id));
            }

            set_alert('warning', _l('sop_action_failed'));
            redirect(admin_url($editing ? 'sop/document/' . $id : 'sop/document'));
        }

        $data['title'] = $editing ? _l('sop_edit') : _l('sop_new');
        $data['document'] = $document;
        $data['department_ids'] = sop_authorable_department_ids();
        // An approver editing a document in a department they do not belong
        // to must still see that department as selectable, or saving would
        // silently move the document to another department.
        if ($editing && !in_array((int) $document->department_id, $data['department_ids'], true)) {
            $data['department_ids'][] = (int) $document->department_id;
        }
        $data['departments'] = $this->departments_model->get();
        $data['categories'] = $editing ? $this->sop_documents_model->get_categories($document->department_id) : [];
        $data['attachments'] = $editing ? $this->sop_documents_model->get_attachments($id) : [];
        $data['was_published'] = $editing && $document->status === 'published';
        $data['review_default'] = ($editing && !empty($document->proposed_review_date)) ? $document->proposed_review_date : (($editing && !empty($document->next_review_date)) ? $document->next_review_date : date('Y-m-d', strtotime('+12 months')));

        $this->load->view('document', $data);
    }

    public function view($id)
    {
        $document = $this->sop_documents_model->get($id);
        if (!$document || !sop_can_view($document)) {
            blank_page(_l('sop_not_found'));
        }

        $data['title'] = $document->title;
        $data['document'] = $document;
        $data['department'] = $this->departments_model->get($document->department_id);
        // Category is optional - a document may not have one.
        $data['category'] = $document->category_id ? $this->sop_documents_model->get_category($document->category_id) : null;
        $data['versions'] = $this->sop_documents_model->get_versions($id);
        $data['activity_log'] = $this->sop_documents_model->get_activity_log($id);
        $data['attachments'] = $this->sop_documents_model->get_attachments($id);
        $data['can_edit'] = sop_can_edit($document);
        $data['can_delete'] = sop_can_delete($document);
        $data['can_approve'] = sop_can_approve($document);
        $data['can_reject'] = sop_can_reject($document);
        $data['can_acknowledge'] = sop_can_acknowledge($document);
        $data['is_guide'] = sop_is_guide_doc($document);
        $data['can_record_review'] = sop_can_record_review($document);
        $data['review_log'] = $this->sop_documents_model->get_review_log($id);
        $data['review_days'] = sop_review_days($document);
        $data['blocked_reason'] = sop_blocked_reason($document);
        $data['deadlocked'] = sop_deadlocked($document);
        $data['can_view_all'] = sop_can_view_all();
        $data['completion'] = (int) $document->requires_acknowledgment === 1 && $document->status === 'published'
            ? sop_acknowledgment_completion_rate($document)
            : null;

        $this->load->view('view_document', $data);
    }

    /**
     * Checks the actual request method rather than $this->input->post()'s
     * truthiness - several of these action forms (submit_for_review/
     * approve/acknowledge/delete) carry no named field besides the submit
     * button, so a genuine POST can still produce an empty $_POST array,
     * which is falsy and would otherwise be indistinguishable from a
     * plain GET. Same lesson as Fund_request::upload_receipt() and
     * Imprest's action guards.
     */
    protected function _require_post($id)
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        return $this->sop_documents_model->get($id);
    }

    public function submit_for_review($id)
    {
        $this->_require_post($id);
        $ok = $this->sop_documents_model->submit_for_review($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_action_success' : 'sop_action_failed'));
        redirect(admin_url('sop/view/' . $id));
    }

    public function approve($id)
    {
        $this->_require_post($id);
        $ok = $this->sop_documents_model->approve($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_action_success' : 'sop_action_failed'));
        redirect(admin_url('sop/view/' . $id));
    }

    public function reject($id)
    {
        $this->_require_post($id);

        $reason = trim((string) $this->input->post('reason'));
        if ($reason === '') {
            set_alert('warning', _l('sop_rejection_reason_required'));
            redirect(admin_url('sop/view/' . $id));
        }

        $ok = $this->sop_documents_model->reject($id, $reason);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_action_success' : 'sop_action_failed'));
        redirect(admin_url('sop/view/' . $id));
    }

    public function acknowledge($id)
    {
        $this->_require_post($id);
        $ok = $this->sop_documents_model->acknowledge($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_acknowledged_success' : 'sop_action_failed'));
        redirect(admin_url('sop/view/' . $id));
    }

    /** Records that a published SOP was reviewed and needs no change; moves the review date on. */
    public function record_review($id)
    {
        $document = $this->_require_post($id);
        if (!$document || !sop_can_view($document)) {
            access_denied(SOP_MODULE);
        }
        $r = $this->sop_documents_model->record_review($id, $this->input->post('note'), $this->input->post('next_review_date'));
        if (isset($r['error'])) {
            set_alert('warning', _l('sop_review_failed_' . $r['error']));
        } else {
            set_alert('success', _l('sop_review_recorded', [_d($r['next'])]));
        }
        redirect(admin_url('sop/view/' . (int) $id));
    }

    public function delete($id)
    {
        $this->_require_post($id);
        $ok = $this->sop_documents_model->delete($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_deleted_success' : 'sop_action_failed'));
        redirect(admin_url('sop/documents'));
    }

    public function download_attachment($attachment_id)
    {
        $attachment = $this->sop_documents_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $document = $this->sop_documents_model->get($attachment->sop_document_id);
        if (!$document || !sop_can_view($document)) {
            access_denied(SOP_MODULE);
        }

        $upload_root = realpath(SOP_UPLOAD_FOLDER);
        $path = sop_upload_path($attachment->sop_document_id) . basename($attachment->file_name);
        $real_path = realpath($path);

        if (!$real_path || !$upload_root || strpos($real_path, $upload_root) !== 0 || !is_file($real_path)) {
            show_404();
        }

        $this->load->helper('download');
        force_download($real_path, null);
    }

    /**
     * Renders an attachment inline (browser preview) instead of forcing a
     * download. Same access + path-containment checks as
     * download_attachment() - only the response headers differ. Only a
     * small allow-list of genuinely previewable, safe-to-render types
     * (images + PDF) are ever served inline; everything else still falls
     * back to a forced download, so a stray .svg/.html upload can never
     * be rendered inline and executed in the browser.
     */
    public function preview_attachment($attachment_id)
    {
        $attachment = $this->sop_documents_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $document = $this->sop_documents_model->get($attachment->sop_document_id);
        if (!$document || !sop_can_view($document)) {
            access_denied(SOP_MODULE);
        }

        $upload_root = realpath(SOP_UPLOAD_FOLDER);
        $path = sop_upload_path($attachment->sop_document_id) . basename($attachment->file_name);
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
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }

        $attachment = $this->sop_documents_model->get_attachment($attachment_id);
        if (!$attachment) {
            show_404();
        }

        $document = $this->sop_documents_model->get($attachment->sop_document_id);
        $can_manage_attachment = $document && in_array($document->status, ['draft', 'rejected'], true)
            && ((int) $attachment->uploaded_by === (int) get_staff_user_id() || sop_can_edit($document));

        if (!$can_manage_attachment) {
            access_denied(SOP_MODULE);
        }

        $this->sop_documents_model->delete_attachment($attachment_id);
        set_alert('success', _l('sop_action_success'));
        redirect(admin_url('sop/view/' . $attachment->sop_document_id));
    }

    public function compliance()
    {
        if (!sop_can_view_all() && !sop_is_any_department_approver()) {
            access_denied(SOP_MODULE);
        }

        $department_ids = sop_can_view_all() ? null : sop_approver_department_ids();

        $documents = $this->sop_documents_model->get_list(['status' => 'published']);
        $documents = array_values(array_filter($documents, function ($document) use ($department_ids) {
            if ((int) $document->requires_acknowledgment !== 1) {
                return false;
            }

            return $department_ids === null || in_array((int) $document->department_id, $department_ids, true);
        }));

        $rows = [];
        foreach ($documents as $document) {
            $rows[] = [
                'document'   => $document,
                'completion' => sop_acknowledgment_completion_rate($document),
            ];
        }

        $data['title'] = _l('sop_compliance_dashboard');
        $data['rows'] = $rows;

        $this->load->view('compliance', $data);
    }

    public function compliance_document($id)
    {
        $document = $this->sop_documents_model->get($id);
        if (!$document || !sop_can_view_all_in_department($document->department_id)) {
            access_denied(SOP_MODULE);
        }

        $data['title'] = $document->title;
        $data['document'] = $document;
        $data['completion'] = sop_acknowledgment_completion_rate($document);
        $data['gaps'] = sop_acknowledgment_gaps($document);

        $this->load->view('compliance_document', $data);
    }

    /* =====================================================================
     * SETTINGS - standalone, admin-only page. Not a Setup > Settings tab:
     * a module settings-tab view is already rendered inside core's own
     * global settings <form> (application/views/admin/settings/all.php),
     * so a second nested <form> for the approver multi-selects and
     * category management would be invalid HTML and silently dropped by
     * the browser - same reasoning as modules/fund_request/settings.
     * =================================================================== */

    public function settings()
    {
        if (!is_admin()) {
            access_denied(SOP_MODULE);
        }

        $data['title'] = _l('sop_settings');
        $data['departments'] = $this->departments_model->get();
        $data['staff'] = $this->staff_model->get('', ['active' => 1]);
        $data['assignments'] = $this->sop_documents_model->get_department_approvers_grouped();
        $data['max_attachment_mb'] = get_option('sop_max_attachment_mb');
        $data['prefix_sop'] = get_option('sop_number_prefix_sop') ?: 'TCRE-SOP';
        $data['prefix_guide'] = get_option('sop_number_prefix_guide') ?: 'TCRE-UG';

        $categories = [];
        foreach ($data['departments'] as $department) {
            $categories[$department['departmentid']] = $this->sop_documents_model->get_categories($department['departmentid'], false);
        }
        $data['categories'] = $categories;

        $this->load->view('settings', $data);
    }

    public function create_category()
    {
        if (!is_admin() || !$this->input->post()) {
            access_denied(SOP_MODULE);
        }

        $this->sop_documents_model->create_category([
            'department_id' => $this->input->post('department_id'),
            'name'          => $this->input->post('name'),
            'description'   => $this->input->post('description'),
        ]);

        set_alert('success', _l('sop_action_success'));
        redirect(admin_url('sop/settings'));
    }

    public function update_category($id)
    {
        if (!is_admin() || !$this->input->post()) {
            access_denied(SOP_MODULE);
        }

        $this->sop_documents_model->update_category($id, [
            'name'        => $this->input->post('name'),
            'description' => $this->input->post('description'),
            'is_active'   => $this->input->post('is_active'),
        ]);

        set_alert('success', _l('sop_action_success'));
        redirect(admin_url('sop/settings'));
    }

    public function delete_category($id)
    {
        if (!is_admin() || $this->input->server('REQUEST_METHOD') !== 'POST') {
            access_denied(SOP_MODULE);
        }

        $ok = $this->sop_documents_model->delete_category($id);
        set_alert($ok ? 'success' : 'warning', _l($ok ? 'sop_action_success' : 'sop_category_in_use'));
        redirect(admin_url('sop/settings'));
    }

    /**
     * One combined submit for every department's approver list, plus the
     * attachment-size option - same "one settings form, one save" shape
     * as fund_request/save_settings(). $posted_approvers is
     * [department_id => [staff_id, ...]]; every KNOWN department is
     * looped (not just ones present in POST) so unchecking every box for
     * a department correctly clears its approvers instead of being
     * silently ignored because that department's key never made it into
     * $_POST at all.
     */
    public function save_settings()
    {
        if (!is_admin()) {
            access_denied(SOP_MODULE);
        }
        if (!$this->input->post()) {
            show_404();
        }

        foreach (['sop_number_prefix_sop', 'sop_number_prefix_guide'] as $prefix_option) {
            $prefix = strtoupper(trim((string) $this->input->post($prefix_option)));
            if (preg_match('/^[A-Z0-9][A-Z0-9\-]{1,19}$/', $prefix)) {
                update_option($prefix_option, $prefix);
            }
        }
        $max_mb = $this->input->post('sop_max_attachment_mb');
        if (is_numeric($max_mb) && $max_mb > 0) {
            update_option('sop_max_attachment_mb', $max_mb);
        }

        $posted_approvers = (array) $this->input->post('sop_approvers');
        foreach ($this->departments_model->get() as $department) {
            $department_id = (int) $department['departmentid'];
            $this->sop_documents_model->save_department_approvers($department_id, $posted_approvers[$department_id] ?? []);
        }

        set_alert('success', _l('sop_settings_saved'));
        redirect(admin_url('sop/settings'));
    }
}
