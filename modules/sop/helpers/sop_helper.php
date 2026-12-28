<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * =============================================================================
 * AUTHORIZATION LAYER
 * =============================================================================
 * Everything that decides "is this staff member allowed to do X" lives in
 * this section. In particular, sop_is_department_approver() is the SOLE
 * authority for approve/reject - it is a direct, live SQL check against
 * tblsop_department_approvers, and it deliberately never calls
 * staff_can()/has_permission()/is_admin(). Those functions unconditionally
 * return true for any Perfex "admin"-flagged staff member regardless of
 * capability, which would let any admin approve/publish SOPs they were
 * never appointed to own - unacceptable for a compliance/procedures
 * system. Ordinary Perfex capabilities (view/view_own/create/edit/delete)
 * are used ONLY for general authoring/visibility, never for approval
 * authority.
 */

/**
 * Active staff rows assigned as approvers for a department (active=1
 * only - an offboarded/deactivated staffer must not retain authority).
 *
 * @return array
 */
function sop_department_approvers($department_id)
{
    $CI = &get_instance();

    return $CI->db->select('tblstaff.staffid, tblstaff.firstname, tblstaff.lastname, tblstaff.email')
        ->from(db_prefix() . 'sop_department_approvers da')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = da.staff_id')
        ->where('da.department_id', (int) $department_id)
        ->where('tblstaff.active', 1)
        ->get()->result_array();
}

/**
 * THE authoritative check: is $staff_id a live, active approver for
 * $department_id. Never routes through staff_can()/is_admin().
 *
 * @return bool
 */
function sop_is_department_approver($department_id, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$staff_id || !$department_id) {
        return false;
    }

    $CI = &get_instance();

    $row = $CI->db->select('da.id')
        ->from(db_prefix() . 'sop_department_approvers da')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = da.staff_id')
        ->where('da.department_id', (int) $department_id)
        ->where('da.staff_id', $staff_id)
        ->where('tblstaff.active', 1)
        ->get()->row();

    return (bool) $row;
}

/**
 * The MD override: whoever holds the 'md' role in the Fund Requests
 * module (tblfund_request_role_staff, checked live via
 * fund_request_is_role_holder() - reused rather than building a parallel
 * "who is the MD" concept in this module) has blanket approve/reject and
 * view-everything authority across EVERY department's SOPs, including
 * ones they authored themselves - unlike an ordinary department
 * approver, who is scoped to specific departments and blocked from
 * approving their own work. Guarded by function_exists() so this module
 * keeps working standalone if fund_request is ever deactivated.
 *
 * @return bool
 */
function sop_is_md($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return function_exists('fund_request_is_role_holder') && fund_request_is_role_holder('md', $staff_id);
}

/**
 * Every staff member can view SOPs relevant to them (their own authored
 * documents, plus anything published for their department or
 * company-wide) with no admin action needed - a baseline right, not a
 * grantable capability. Deliberately a live, unconditional check rather
 * than a tblstaff_permissions row: Staff_model::update_permissions()
 * (application/models/Staff_model.php) deletes and rebuilds a staff
 * member's permission rows from whatever the profile form posts on
 * EVERY save (add and edit both), and that form has no 'sop'/'view_own'
 * checkbox - any row written directly into that table would be silently
 * wiped the next time anyone edits that staff member's profile, for any
 * reason. Same trap already documented and avoided by
 * fund_request_can_view_all() in modules/fund_request/helpers/
 * fund_request_helper.php.
 *
 * @return bool
 */
function sop_can_view_own($staff_id = null)
{
    return true;
}

/**
 * Department ids $staff_id currently holds approver authority for.
 *
 * @return int[]
 */
function sop_approver_department_ids($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$staff_id) {
        return [];
    }

    $CI = &get_instance();

    $rows = $CI->db->select('da.department_id')
        ->from(db_prefix() . 'sop_department_approvers da')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = da.staff_id')
        ->where('da.staff_id', $staff_id)
        ->where('tblstaff.active', 1)
        ->get()->result_array();

    return array_map('intval', array_column($rows, 'department_id'));
}

function sop_is_any_department_approver($staff_id = null)
{
    return count(sop_approver_department_ids($staff_id)) > 0;
}

/**
 * =============================================================================
 * VISIBILITY
 * =============================================================================
 * Deliberately NOT a copy of fund_request's requester-vs-role-holder
 * binary: an SOP belongs to a DEPARTMENT (relevant to everyone there, not
 * just its author), so visibility is scoped by department membership
 * (via Departments_model::get_staff_departments()) rather than by "did I
 * personally submit this".
 */

/**
 * Full visibility into every department's SOPs, any status - granted by
 * the ordinary 'view' capability, OR live to anyone currently holding
 * approver authority for ANY department.
 *
 * @return bool
 */
function sop_can_view_all($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return staff_can('view', SOP_MODULE, $staff_id) || sop_is_any_department_approver($staff_id) || sop_is_md($staff_id);
}

/**
 * Visibility into ONE department's SOPs, any status - the global 'view'
 * capability, OR an approver of THIS specific department.
 *
 * @return bool
 */
function sop_can_view_all_in_department($department_id, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return staff_can('view', SOP_MODULE, $staff_id) || sop_is_department_approver($department_id, $staff_id) || sop_is_md($staff_id);
}

/**
 * Per-document visibility check:
 *   1. the author always sees their own document, any status
 *   2. sop_can_view_all_in_department() sees any status
 *   3. otherwise: only once status === 'published', AND (applies_to_all_staff,
 *      OR the staff belongs to the document's department)
 *
 * @return bool
 */
function sop_can_view($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document) {
        return false;
    }

    if ((int) $document->author_id === (int) $staff_id) {
        return true;
    }

    if (sop_can_view_all_in_department($document->department_id, $staff_id)) {
        return true;
    }

    if ($document->status !== 'published') {
        return false;
    }

    if ((int) $document->applies_to_all_staff === 1) {
        return true;
    }

    return sop_staff_in_department((int) $document->department_id, $staff_id);
}

/**
 * Wraps Departments_model::get_staff_departments() (core Perfex,
 * application/models/Departments_model.php) - the existing staff<->
 * department pivot (tblstaff_departments), reused rather than building a
 * parallel department-membership table.
 *
 * @return bool
 */
function sop_staff_in_department($department_id, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    $CI = &get_instance();
    $CI->load->model('departments_model');

    $department_ids = $CI->departments_model->get_staff_departments($staff_id, true);

    return in_array((int) $department_id, array_map('intval', $department_ids), true);
}

/**
 * Departments $staff_id is allowed to author SOPs for: every department
 * if they have the global 'edit' capability or are an admin (matches
 * fund_request's admin-sees-everything precedent for settings-adjacent
 * views), otherwise only their own department(s).
 *
 * @return int[]
 */
function sop_authorable_department_ids($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    if (is_admin($staff_id) || staff_can('edit', SOP_MODULE, $staff_id) || staff_can('view', SOP_MODULE, $staff_id)) {
        $CI = &get_instance();
        $rows = $CI->db->select('departmentid')->get(db_prefix() . 'departments')->result_array();

        return array_map('intval', array_column($rows, 'departmentid'));
    }

    $CI = &get_instance();
    $CI->load->model('departments_model');

    return array_map('intval', $CI->departments_model->get_staff_departments($staff_id, true));
}

/**
 * Who may edit: the author (needs the Create or Edit capability, as
 * before), an administrator, the MD (see sop_is_md()), or an appointed
 * approver of the document's department - so the SOP never becomes uneditable just because its
 * author moved on. Only while draft/rejected (first edit) or published
 * (this IS "start a revision" - the model's update() handles the in-place
 * transition back to pending_review). A document waiting for review cannot
 * be edited by anyone.
 *
 * Editing is NOT approving: sop_can_approve() still blocks whoever wrote
 * the change (see last_edited_by) from approving it themselves.
 *
 * @return bool
 */
function sop_can_edit($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document || !in_array($document->status, ['draft', 'rejected', 'published'], true)) {
        return false;
    }

    if ((int) $document->author_id === (int) $staff_id) {
        return staff_can('create', SOP_MODULE, $staff_id) || staff_can('edit', SOP_MODULE, $staff_id);
    }

    return is_admin($staff_id) || sop_is_md($staff_id) || sop_is_department_approver($document->department_id, $staff_id);
}

/**
 * True when $staff_id wrote the content now waiting for review - the
 * original author, or whoever made the last edit. Neither may approve or
 * reject it (the MD is the one deliberate exception, see sop_can_approve()).
 *
 * @return bool
 */
function sop_wrote_pending_content($document, $staff_id)
{
    return (int) $document->author_id === (int) $staff_id
        || (!empty($document->last_edited_by) && (int) $document->last_edited_by === (int) $staff_id);
}

/**
 * Deletion is only ever allowed for a draft that has NEVER been
 * published (version_number === 0) - a document with any approval
 * history must never be deleted, only its later revisions rejected.
 *
 * @return bool
 */
function sop_can_delete($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document) {
        return false;
    }

    $is_owner_delete = (int) $document->author_id === (int) $staff_id && staff_can('delete', SOP_MODULE, $staff_id);

    return $is_owner_delete && $document->status === 'draft' && (int) $document->version_number === 0;
}

/**
 * =============================================================================
 * APPROVAL WORKFLOW
 * =============================================================================
 */

/**
 * THE authoritative approve/reject gate. Never routes through
 * staff_can()/is_admin(). Self-approval is blocked unconditionally -
 * nobody approves their own SOP even if they hold approver authority for
 * its department, same philosophy as fund_request.
 *
 * @return bool
 */
function sop_can_approve($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document || $document->status !== 'pending_review') {
        return false;
    }

    // MD override - see sop_is_md()'s own docblock. Checked BEFORE the
    // self-approval block and the department-approver check: the MD is
    // deliberately exempt from both.
    if (sop_is_md($staff_id)) {
        return true;
    }

    if (sop_wrote_pending_content($document, $staff_id)) {
        return false;
    }

    return sop_is_department_approver($document->department_id, $staff_id);
}

function sop_can_reject($document, $staff_id = null)
{
    return sop_can_approve($document, $staff_id);
}

/**
 * True when this document has a prior approved version to fall back to
 * if the current revision gets rejected - drives the restore-vs-terminal
 * branch in Sop_documents_model::reject().
 *
 * @return bool
 */
function sop_has_prior_published_version($document)
{
    return $document && (int) $document->version_number > 0;
}

/**
 * Human explanation for when the viewer IS a department approver but
 * sop_can_approve() is false anyway - almost always the self-approval
 * block. Without this the blocked state looks like a bug.
 *
 * @return string|null
 */
function sop_blocked_reason($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document || $document->status !== 'pending_review') {
        return null;
    }

    if (!sop_is_department_approver($document->department_id, $staff_id)) {
        return null;
    }

    if (sop_wrote_pending_content($document, $staff_id)) {
        return _l('sop_blocked_self_approval');
    }

    return null;
}

/**
 * True when a document is stuck pending review with no eligible
 * approver at all (no active approvers assigned to its department, or
 * the only one assigned is the author themselves).
 *
 * @return bool
 */
function sop_deadlocked($document)
{
    if (!$document || $document->status !== 'pending_review') {
        return false;
    }

    $approvers = sop_department_approvers($document->department_id);
    if (count($approvers) === 0) {
        return true;
    }

    foreach ($approvers as $approver) {
        if (!sop_wrote_pending_content($document, $approver['staffid'])) {
            return false;
        }
    }

    return true;
}

/**
 * =============================================================================
 * ACKNOWLEDGMENT
 * =============================================================================
 */

/**
 * @return bool
 */
function sop_has_acknowledged($sop_document_id, $version_number, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    $CI = &get_instance();

    $row = $CI->db->where('sop_document_id', (int) $sop_document_id)
        ->where('version_number', (int) $version_number)
        ->where('staff_id', $staff_id)
        ->limit(1)
        ->get(db_prefix() . 'sop_acknowledgments')->row();

    return (bool) $row;
}

/**
 * @return bool
 */
function sop_can_acknowledge($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document || $document->status !== 'published' || !(int) $document->requires_acknowledgment) {
        return false;
    }

    if (!sop_can_view($document, $staff_id)) {
        return false;
    }

    return !sop_has_acknowledged($document->id, $document->version_number, $staff_id);
}

/**
 * The compliance audience for a document: every active staff member if
 * applies_to_all_staff, else active staff assigned to the document's
 * department via tblstaff_departments.
 *
 * @return array
 */
function sop_acknowledgment_audience($document)
{
    $CI = &get_instance();

    if ((int) $document->applies_to_all_staff === 1) {
        return $CI->db->select('staffid, firstname, lastname, email')
            ->where('active', 1)
            ->get(db_prefix() . 'staff')->result_array();
    }

    return $CI->db->select('tblstaff.staffid, tblstaff.firstname, tblstaff.lastname, tblstaff.email')
        ->from(db_prefix() . 'staff_departments sd')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = sd.staffid')
        ->where('sd.departmentid', (int) $document->department_id)
        ->where('tblstaff.active', 1)
        ->group_by('tblstaff.staffid')
        ->get()->result_array();
}

/**
 * @return array{required:int, acknowledged:int, pct:float}
 */
function sop_acknowledgment_completion_rate($document)
{
    $audience = sop_acknowledgment_audience($document);
    $required = count($audience);

    if ($required === 0) {
        return ['required' => 0, 'acknowledged' => 0, 'pct' => 0.0];
    }

    $CI = &get_instance();
    $acknowledged = (int) $CI->db->where('sop_document_id', $document->id)
        ->where('version_number', $document->version_number)
        ->where_in('staff_id', array_column($audience, 'staffid'))
        ->count_all_results(db_prefix() . 'sop_acknowledgments');

    return [
        'required'     => $required,
        'acknowledged' => $acknowledged,
        'pct'          => round(($acknowledged / $required) * 100, 1),
    ];
}

/**
 * Audience minus who has already acknowledged the CURRENT version -
 * drives the compliance drill-down list.
 *
 * @return array
 */
function sop_acknowledgment_gaps($document)
{
    $audience = sop_acknowledgment_audience($document);
    if (empty($audience)) {
        return [];
    }

    $CI = &get_instance();
    $acknowledged_ids = array_column(
        $CI->db->select('staff_id')
            ->where('sop_document_id', $document->id)
            ->where('version_number', $document->version_number)
            ->where_in('staff_id', array_column($audience, 'staffid'))
            ->get(db_prefix() . 'sop_acknowledgments')->result_array(),
        'staff_id'
    );

    return array_values(array_filter($audience, function ($staff) use ($acknowledged_ids) {
        return !in_array((int) $staff['staffid'], array_map('intval', $acknowledged_ids), true);
    }));
}

/**
 * =============================================================================
 * STATUS LABELS
 * =============================================================================
 */

function sop_status_label($status)
{
    return _l('sop_status_' . $status);
}

function sop_status_css_class($status)
{
    $map = [
        'draft'         => 'default',
        'pending_review' => 'warning',
        'published'     => 'success',
        'rejected'      => 'danger',
    ];

    return $map[$status] ?? 'default';
}

/**
 * =============================================================================
 * UPLOADS
 * =============================================================================
 */

function sop_upload_path($sop_document_id)
{
    // SOP_UPLOAD_FOLDER does NOT include a trailing slash - matches the
    // exact fund_request_upload_path() convention (a real bug was caught
    // there from getting this wrong: without the '/', attachments landed
    // as siblings of uploads/ instead of inside it, leaving the real
    // uploads/ directory's .htaccess guard covering nothing).
    return SOP_UPLOAD_FOLDER . '/' . $sop_document_id . '/';
}

/**
 * Adapted from fund_request_handle_attachments() (itself adapted from
 * modules/hrm/helpers/hrm_helper.php's handle_hrm_attachments_array()):
 * an explicit size-cap check (core has none beyond php.ini), storing into
 * this module's own per-document folder rather than the shared core
 * uploads/ root.
 *
 * @return array|false
 */
function sop_handle_attachments($sop_document_id, $index_name = 'attachments')
{
    $uploaded_files = [];
    $path = sop_upload_path($sop_document_id);
    $max_bytes = (float) get_option('sop_max_attachment_mb') * 1024 * 1024;

    if (!isset($_FILES[$index_name]['name'])
        || ($_FILES[$index_name]['name'] === '' && !is_array($_FILES[$index_name]['name']))) {
        return false;
    }

    if (!is_array($_FILES[$index_name]['name'])) {
        $_FILES[$index_name]['name']     = [$_FILES[$index_name]['name']];
        $_FILES[$index_name]['type']     = [$_FILES[$index_name]['type']];
        $_FILES[$index_name]['tmp_name'] = [$_FILES[$index_name]['tmp_name']];
        $_FILES[$index_name]['error']    = [$_FILES[$index_name]['error']];
        $_FILES[$index_name]['size']     = [$_FILES[$index_name]['size']];
    }

    _file_attachments_index_fix($index_name);

    for ($i = 0; $i < count($_FILES[$index_name]['name']); $i++) {
        $tmpFilePath = $_FILES[$index_name]['tmp_name'][$i];

        if (empty($tmpFilePath)) {
            continue;
        }

        if (_perfex_upload_error($_FILES[$index_name]['error'][$i])
            || !_upload_extension_allowed($_FILES[$index_name]['name'][$i])) {
            continue;
        }

        if ($max_bytes > 0 && (int) $_FILES[$index_name]['size'][$i] > $max_bytes) {
            continue;
        }

        _maybe_create_upload_path($path);
        $filename    = unique_filename($path, $_FILES[$index_name]['name'][$i]);
        $newFilePath = $path . $filename;

        if (move_uploaded_file($tmpFilePath, $newFilePath)) {
            $uploaded_files[] = [
                'file_name' => $filename,
                'filetype'  => $_FILES[$index_name]['type'][$i],
                'filesize'  => (int) $_FILES[$index_name]['size'][$i],
            ];
        }
    }

    return count($uploaded_files) > 0 ? $uploaded_files : false;
}

/**
 * =============================================================================
 * CONTENT SANITIZATION
 * =============================================================================
 * CRITICAL: this install has $config['global_xss_filtering'] = true, so
 * CI3's blunt xss_clean() runs on all POST data by default and mangles
 * rich HTML. Every controller/model write path for the `content` field
 * MUST fetch it with $this->input->post('content', false) (the `false`
 * disables xss_clean for that one field) and then pass it through this
 * function - exactly the pairing application/controllers/admin/
 * Knowledge_base.php uses for its own rich-text field. Skipping the
 * `false` mangles saved content; skipping html_purify() afterward leaves
 * it unsanitized. This is the single detail most likely to regress
 * silently - keep every save path routed through this one wrapper so
 * there's exactly one place sanitization could ever drift.
 *
 * @return string
 */
function sop_purify_content($raw_html)
{
    return html_purify((string) $raw_html);
}

/**
 * =============================================================================
 * NOTIFICATIONS
 * =============================================================================
 */

/**
 * Loads and instantiates Sop_merge_fields directly, bypassing MX's
 * load->library() module-subdirectory search - mirrors
 * fund_request_load_merge_fields_library() exactly.
 */
function sop_load_merge_fields_library()
{
    $CI = &get_instance();
    if (!isset($CI->sop_merge_fields)) {
        require_once(__DIR__ . '/../libraries/merge_fields/Sop_merge_fields.php');
        $CI->sop_merge_fields = new Sop_merge_fields();
    }
}

/**
 * The one in-app-notification + pusher-push + email send, reused by
 * every notification trigger below.
 */
function sop_send_notification($staff_id, $email, $document, $description, $mail_slug, $mail_extra_args = [])
{
    add_notification([
        'description' => $description,
        'touserid'    => $staff_id,
        'link'        => 'sop/view/' . $document->id,
    ]);
    pusher_trigger_notification([$staff_id]);

    if (!empty($email)) {
        try {
            send_mail_template($mail_slug, SOP_MODULE, $email, ...$mail_extra_args);
        } catch (\Throwable $th) {
            log_message('error', 'sop_send_notification (' . $mail_slug . '): ' . $th->getMessage());
        }
    }
}

/**
 * Called after a successful submit-for-review: notifies every active
 * approver of the document's department.
 */
function sop_notify_submitted($document)
{
    foreach (sop_department_approvers($document->department_id) as $staff) {
        $staff_id = (int) $staff['staffid'];
        if (sop_wrote_pending_content($document, $staff_id)) {
            continue;
        }

        sop_send_notification(
            $staff_id,
            $staff['email'],
            $document,
            'not_sop_action_required',
            'sop_submitted_for_review',
            [$document->id]
        );
    }
}

/**
 * Called after a successful approve. Notifies the author, and - if
 * requires_acknowledgment - the full acknowledgment audience with a
 * separate "please acknowledge" template.
 */
function sop_notify_published($document)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $already_notified = [];

    $author = $CI->staff_model->get($document->author_id);
    if ($author && !empty($author->email)) {
        $already_notified[(int) $document->author_id] = true;
        sop_send_notification((int) $document->author_id, $author->email, $document, 'not_sop_published', 'sop_published', [$document->id]);
    }

    if ((int) $document->requires_acknowledgment === 1) {
        foreach (sop_acknowledgment_audience($document) as $staff) {
            $staff_id = (int) $staff['staffid'];
            if (isset($already_notified[$staff_id])) {
                continue;
            }
            $already_notified[$staff_id] = true;

            sop_send_notification($staff_id, $staff['email'], $document, 'not_sop_acknowledgment_required', 'sop_acknowledgment_required', [$document->id]);
        }
    }
}

/**
 * Called after a successful reject, with $document freshly re-fetched so
 * its rejection_reason column already holds the reason - the mail merge
 * fields read it straight from there, no need to pass it separately.
 */
function sop_notify_rejected($document)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $author = $CI->staff_model->get($document->author_id);
    if (!$author || empty($author->email)) {
        return;
    }

    sop_send_notification((int) $document->author_id, $author->email, $document, 'not_sop_rejected', 'sop_rejected', [$document->id]);
}

/**
 * =============================================================================
 * EMAIL TEMPLATE DEFINITIONS
 * =============================================================================
 * Shared definition functions called by both install.php (fresh installs)
 * and any future migration that needs to (re-)register a template on an
 * already-active install - same convention as fund_request's
 * fund_request_status_update_email_template().
 */

function sop_submitted_for_review_email_template()
{
    return [
        'type'    => 'staff',
        'slug'    => 'sop_submitted_for_review',
        'name'    => 'SOP - Submitted For Review',
        'subject' => 'An SOP awaits your review: {sop_title}',
        'message' => 'Hello,<br/><br/>
        An SOP in the <strong>{sop_department}</strong> department awaits your review:
        <br/><br/>
        <strong>Title:</strong> {sop_title}<br/>
        <strong>Category:</strong> {sop_category}<br/>
        <strong>Author:</strong> {sop_author}
        <br/><br/>
        <a href="{sop_link}">Review this SOP</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function sop_published_email_template()
{
    return [
        'type'    => 'staff',
        'slug'    => 'sop_published',
        'name'    => 'SOP - Published',
        'subject' => 'Your SOP has been published: {sop_title}',
        'message' => 'Hello,<br/><br/>
        Your SOP has been approved and published.
        <br/><br/>
        <strong>Title:</strong> {sop_title}<br/>
        <strong>Department:</strong> {sop_department}<br/>
        <strong>Version:</strong> {sop_version}
        <br/><br/>
        <a href="{sop_link}">View this SOP</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function sop_acknowledgment_required_email_template()
{
    return [
        'type'    => 'staff',
        'slug'    => 'sop_acknowledgment_required',
        'name'    => 'SOP - Acknowledgment Required',
        'subject' => 'Please read and acknowledge: {sop_title}',
        'message' => 'Hello,<br/><br/>
        A new or updated SOP requires your acknowledgment:
        <br/><br/>
        <strong>Title:</strong> {sop_title}<br/>
        <strong>Department:</strong> {sop_department}<br/>
        <strong>Version:</strong> {sop_version}
        <br/><br/>
        Please open it and click "I have read and understood this" once you have reviewed it.
        <br/><br/>
        <a href="{sop_link}">Read this SOP</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function sop_rejected_email_template()
{
    return [
        'type'    => 'staff',
        'slug'    => 'sop_rejected',
        'name'    => 'SOP - Rejected',
        'subject' => 'Your SOP submission was rejected: {sop_title}',
        'message' => 'Hello,<br/><br/>
        Your SOP submission was rejected.
        <br/><br/>
        <strong>Title:</strong> {sop_title}<br/>
        <strong>Reason:</strong> {sop_rejection_reason}
        <br/><br/>
        <a href="{sop_link}">View this SOP</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

/**
 * =============================================================================
 * NEW-DOCUMENT TEMPLATE
 * =============================================================================
 */

/**
 * The starting text of a NEW SOP in the editor: the company's simple SOP layout: six short sections. The SOP number and the review
 * dates are system fields, so they are not in the text: Purpose, Who this applies to, Who does what, Steps, Documents and forms needed, and Rules
 * to follow. Square brackets mark what the author replaces. Never applied to an existing document.
 */
function sop_default_template()
{
    $tbl  = '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse: collapse; width: 100%;"><tbody>';
    $head = function ($cells) {
        return '<tr style="background-color: #e8eef4;">' . implode('', array_map(function ($c) { return '<th style="text-align: left;">' . $c . '</th>'; }, $cells)) . '</tr>';
    };
    $row  = function ($cells) {
        return '<tr>' . implode('', array_map(function ($c) { return '<td>' . $c . '</td>'; }, $cells)) . '</tr>';
    };

    return '<h3>1. Purpose</h3>'
        . '<p>[One or two sentences: why this SOP exists and what it achieves.]</p>'
        . '<h3>2. Who this applies to</h3>'
        . '<p>[Which staff, and in which situation. For example: all sales staff, when a client has finished paying for land.]</p>'
        . '<h3>3. Who does what</h3>'
        . $tbl . $head(['Role', 'What they do'])
        . $row(['[Role]', '[Their part in this process]'])
        . $row(['[Role]', '[Their part in this process]'])
        . '</tbody></table>'
        . '<h3>4. Steps</h3>'
        . $tbl . $head(['Step', 'What to do', 'Who', 'By when'])
        . $row(['1', '[One action, starting with a verb]', '[Role]', '[For example: same day]'])
        . $row(['2', '[One action, starting with a verb]', '[Role]', '[When]'])
        . $row(['3', '[One action, starting with a verb]', '[Role]', '[When]'])
        . '</tbody></table>'
        . '<h3>5. Documents and forms needed</h3>'
        . '<ul><li>[Document or form]</li></ul>'
        . '<h3>6. Rules to follow</h3>'
        . '<ul><li>[A rule that must always be followed, including any company policy or legal requirement]</li></ul>';
}

/**
 * =============================================================================
 * CRM USER GUIDES (kept separate from the company's real SOPs)
 * =============================================================================
 */

/**
 * Ids of the categories that hold step-by-step "how to use the CRM" guides: every category whose name starts with
 * "CRM User Guide". Those SOPs are listed on their own tab and left out of the main "All SOPs" list.
 *
 * @return int[]
 */
function sop_guide_category_ids()
{
    static $ids = null;
    if ($ids === null) {
        $CI = &get_instance();
        $ids = [];
        if ($CI->db->table_exists(db_prefix() . 'sop_categories')) {
            $rows = $CI->db->select('id')->like('name', 'CRM User Guide', 'after')->get(db_prefix() . 'sop_categories')->result_array();
            $ids = array_map('intval', array_column($rows, 'id'));
        }
    }

    return $ids;
}


/**
 * =============================================================================
 * SOP NUMBERS AND REVIEW DATES (1.0.5)
 * =============================================================================
 * Every document gets a unique number from the system when it is created: TCRE-SOP-001, 002... for the company's SOPs and
 * TCRE-UG-001, 002... for CRM user guides (the prefixes are set in SOP Settings). Numbers are never reused. Real SOPs
 * (not the user guides) also carry a last-reviewed and a next-review date, with reminders.
 */

/**
 * True for a CRM user guide. Once a document has a number, the number decides (TCRE-UG-... is a guide, TCRE-SOP-... is an SOP);
 * before that, a guide is one that sits in a "CRM User Guide..." category or - only when $by_title is true, for documents loaded
 * before they were categorised - has no category and a title starting with "How to".
 */
function sop_is_guide_doc($document, $by_title = true)
{
    $get = function ($key) use ($document) { return is_object($document) ? ($document->$key ?? null) : ($document[$key] ?? null); };
    $number = (string) $get('sop_number');
    if ($number !== '') {
        $g = trim((string) get_option('sop_number_prefix_guide')) ?: 'TCRE-UG';
        $s = trim((string) get_option('sop_number_prefix_sop')) ?: 'TCRE-SOP';
        if (stripos($number, $g . '-') === 0) {
            return true;
        }
        if (stripos($number, $s . '-') === 0) {
            return false;
        }
    }
    $cat = $get('category_id');
    if (!empty($cat)) {
        return in_array((int) $cat, sop_guide_category_ids(), true);
    }

    return $by_title && stripos((string) $get('title'), 'How to ') === 0;
}

/** The next free number in a series ('sop' or 'guide'). The counter is bumped atomically and a number is never handed out twice. */
function sop_next_number($type)
{
    $CI = &get_instance();
    $p = db_prefix();
    $type = $type === 'guide' ? 'guide' : 'sop';
    $opt = 'sop_number_seq_' . $type;
    $prefix = trim((string) get_option('sop_number_prefix_' . $type)) ?: ($type === 'guide' ? 'TCRE-UG' : 'TCRE-SOP');
    $digits = max(1, (int) get_option('sop_number_digits') ?: 3);
    if (!$CI->db->where('name', $opt)->count_all_results($p . 'options')) {
        add_option($opt, '0');
    }
    for ($i = 0; $i < 200; $i++) {
        $CI->db->query("UPDATE `{$p}options` SET value = LAST_INSERT_ID(CAST(value AS UNSIGNED) + 1) WHERE name = ?", [$opt]);
        $n = (int) $CI->db->insert_id();
        if ($n < 1) {
            continue;
        }
        $number = $prefix . '-' . str_pad((string) $n, $digits, '0', STR_PAD_LEFT);
        if (!$CI->db->where('sop_number', $number)->count_all_results($p . 'sop_documents')) {
            return $number;
        }
    }

    return null;
}

/** Gives a number to every document that has none, oldest first (documents loaded by a data file, or created before 1.0.5). */
function sop_assign_missing_numbers()
{
    static $done = false;
    $CI = &get_instance();
    $p = db_prefix();
    if ($done || !$CI->db->field_exists('sop_number', $p . 'sop_documents')) {
        return 0;
    }
    $done = true;
    $n = 0;
    foreach ($CI->db->select('id, category_id, title')->where('sop_number IS NULL', null, false)->order_by('id')->get($p . 'sop_documents')->result() as $d) {
        $num = sop_next_number(sop_is_guide_doc($d) ? 'guide' : 'sop');
        if ($num) {
            $CI->db->where('id', $d->id)->where('sop_number IS NULL', null, false)->update($p . 'sop_documents', ['sop_number' => $num]);
            $n++;
        }
    }

    return $n;
}

/** One-off for existing published SOPs: last reviewed = the day they were published; next review a year on, but never sooner than 90 days from now. */
function sop_backfill_review_dates()
{
    $CI = &get_instance();
    $p = db_prefix();
    $rows = $CI->db->select('id, category_id, title, last_published_at')->where(['status' => 'published'])->where('next_review_date IS NULL', null, false)->get($p . 'sop_documents')->result();
    foreach ($rows as $d) {
        if (sop_is_guide_doc($d) || empty($d->last_published_at)) {
            continue;
        }
        $next = max(strtotime($d->last_published_at . ' +12 months'), strtotime('+90 days'));
        $CI->db->where('id', $d->id)->update($p . 'sop_documents', ['last_reviewed_at' => substr($d->last_published_at, 0, 10), 'next_review_date' => date('Y-m-d', $next)]);
    }
}

/** Whole days until the review date (negative = overdue), or null when there is none. */
function sop_review_days($document)
{
    if (empty($document->next_review_date)) {
        return null;
    }

    return (int) floor((strtotime($document->next_review_date) - strtotime(date('Y-m-d'))) / 86400);
}

/** Who may record "reviewed, no change": the author, an approver of the department, an administrator or the MD; only on a published SOP. */
function sop_can_record_review($document, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$document || $document->status !== 'published' || sop_is_guide_doc($document)) {
        return false;
    }

    return (int) $document->author_id === (int) $staff_id || is_admin($staff_id) || sop_is_md($staff_id) || sop_is_department_approver($document->department_id, $staff_id);
}

/** Plain email through the CRM's mail settings (used for review reminders). */
function sop_send_simple_email($to, $subject, $html)
{
    $CI = &get_instance();
    if (empty($to)) {
        return false;
    }
    $CI->email->clear(true);
    $CI->email->from(get_option('smtp_email'), get_option('companyname'));
    $CI->email->to($to);
    $CI->email->subject($subject);
    $CI->email->message($html);

    return @$CI->email->send();
}

/**
 * Daily: reminds the department's approvers (and the author, or the administrators when a department has no approver) that a
 * published SOP is due for review. One email per person, listing everything that needs them. Sent 30 days before the review date,
 * on the day, and every 90 days while it stays overdue. User guides are not reviewed this way.
 */
function sop_review_reminders()
{
    $CI = &get_instance();
    $p = db_prefix();
    if (!$CI->db->field_exists('next_review_date', $p . 'sop_documents')) {
        return;
    }
    $today = date('Y-m-d');
    $row = $CI->db->where('name', 'sop_cron_last_reviews')->get($p . 'options')->row();
    if ($row && $row->value === $today) {
        return;
    }
    if ($row) {
        $CI->db->where('name', 'sop_cron_last_reviews')->update($p . 'options', ['value' => $today]);
    } else {
        add_option('sop_cron_last_reviews', $today);
    }
    $due = $CI->db->select('d.*, dept.name as department_name')->from($p . 'sop_documents d')->join($p . 'departments dept', 'dept.departmentid = d.department_id', 'left')
        ->where('d.status', 'published')->where('d.next_review_date IS NOT NULL', null, false)->where('d.next_review_date <=', date('Y-m-d', strtotime('+30 days')))->get()->result();
    $per_person = [];
    foreach ($due as $d) {
        if (sop_is_guide_doc($d)) {
            continue;
        }
        $days = sop_review_days($d);
        $stage = (int) $d->review_reminder_stage;
        $new = null;
        if ($days > 0 && $stage < 1) {
            $new = 1;
        } elseif ($days <= 0 && $stage < 2) {
            $new = 2;
        } elseif ($days < 0 && $stage >= 2 && !empty($d->last_review_reminder) && (strtotime($today) - strtotime($d->last_review_reminder)) / 86400 >= 90) {
            $new = 3;
        }
        if ($new === null) {
            continue;
        }
        $CI->db->where('id', $d->id)->update($p . 'sop_documents', ['review_reminder_stage' => max($stage, $new), 'last_review_reminder' => $today]);
        $people = sop_department_approvers($d->department_id);
        $author = $CI->db->select('staffid, firstname, email')->where(['staffid' => (int) $d->author_id, 'active' => 1])->get($p . 'staff')->row_array();
        if ($author) {
            $people[] = $author;
        }
        if (empty($people)) {
            $people = $CI->db->select('staffid, firstname, email')->where(['admin' => 1, 'active' => 1])->get($p . 'staff')->result_array();
        }
        foreach ($people as $s) {
            $per_person[(int) $s['staffid']]['p'] = $s;
            $per_person[(int) $s['staffid']]['lines'][] = '<li><strong>' . html_escape($d->sop_number . ' ' . $d->title) . '</strong>: '
                . ($days > 0 ? 'review due in ' . $days . ' day(s) (' . _d($d->next_review_date) . ')' : ($days === 0 ? 'review due today' : 'review overdue by ' . abs($days) . ' day(s)')) . '</li>';
        }
    }
    foreach ($per_person as $x) {
        $s = $x['p'];
        add_notification(['description' => 'not_sop_review_due', 'touserid' => (int) $s['staffid'], 'link' => 'sop/documents?review=due', 'additional_data' => serialize([])]);
        if (!empty($s['email'])) {
            sop_send_simple_email($s['email'], 'SOP review due', '<p>Hello ' . html_escape($s['firstname']) . ',</p><p>These SOPs need their review:</p><ul>' . implode('', array_unique($x['lines']))
                . '</ul><p>Open each one and either record "reviewed, no change" or edit it to start a revision.</p><p><a href="' . admin_url('sop/documents?review=due') . '">' . admin_url('sop/documents?review=due') . '</a></p>');
        }
    }
}
