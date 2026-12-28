<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * =============================================================================
 * AUTHORIZATION LAYER
 * =============================================================================
 * Everything that decides "is this staff member allowed to do X" lives in
 * this section. In particular, fund_request_is_role_holder() is the SOLE
 * authority for stage actions (authorize/approve/md_approve/disburse) - it
 * is a direct, live SQL check against tblfund_request_role_staff, and it
 * deliberately never calls staff_can()/has_permission()/is_admin(). Those
 * functions unconditionally return true for any Perfex "admin"-flagged
 * staff member regardless of capability, which would let any admin
 * disburse money they were never appointed to handle - unacceptable for a
 * money workflow. Ordinary Perfex capabilities (view/view_own/create/
 * edit/delete) are used ONLY for general visibility, never for stage
 * authority.
 */

/**
 * The 4 whitelisted role keys. varchar in the DB (not a MySQL ENUM) so
 * adding a role later is a code change, not a migration.
 *
 * @return string[]
 */
function fund_request_role_keys()
{
    return ['operations_manager', 'appointed_manager', 'md', 'accountant'];
}

function fund_request_role_label($role_key)
{
    return _l('fund_request_role_' . $role_key);
}

/**
 * Human label of every role eligible to act at $status, joined with
 * "or" - "Accountant" everywhere except pending_disbursement, where
 * it's "Accountant or MD". Used in the deadlock warning so it doesn't
 * lie about only one role being eligible.
 *
 * @return string
 */
function fund_request_role_labels_for_status($status)
{
    $labels = array_map('fund_request_role_label', fund_request_role_keys_for_status($status));

    if (count($labels) <= 1) {
        return implode('', $labels);
    }

    $last = array_pop($labels);

    return implode(', ', $labels) . ' ' . _l('fund_request_or') . ' ' . $last;
}

/**
 * Maps a request's current status to the stage/role(s) that must act
 * next, and what the request becomes on success. Single source of truth
 * for the state machine - every other function in this file and the
 * model reads from this map instead of duplicating the literals.
 *
 * 'role_key' is the PRIMARY role for the stage (used for labels and
 * deadlock/blocked messaging). 'role_keys', when present, is the full
 * set of roles allowed to act - pending_disbursement lists both
 * accountant and md, since the MD may disburse as well as (not instead
 * of) the Accountant. Everywhere else 'role_keys' defaults to a
 * single-element array built from 'role_key' - see
 * fund_request_role_keys_for_status().
 *
 * @return array{stage: string, role_key: string, role_keys?: string[], next: string, next_if_md_not_required: string|null}
 */
function fund_request_stage_map()
{
    return [
        'pending_authorization' => ['stage' => 'authorization', 'role_key' => 'operations_manager', 'next' => 'pending_approval'],
        'pending_approval'      => ['stage' => 'approval', 'role_key' => 'appointed_manager', 'next' => 'pending_md_approval', 'next_if_md_not_required' => 'pending_disbursement'],
        'pending_md_approval'   => ['stage' => 'md_approval', 'role_key' => 'md', 'next' => 'pending_disbursement'],
        'pending_disbursement'  => ['stage' => 'disbursement', 'role_key' => 'accountant', 'role_keys' => ['accountant', 'md'], 'next' => 'disbursed'],
    ];
}

function fund_request_pending_statuses()
{
    return array_keys(fund_request_stage_map());
}

function fund_request_stage_for_status($status)
{
    $map = fund_request_stage_map();

    return isset($map[$status]) ? $map[$status]['stage'] : null;
}

function fund_request_role_for_status($status)
{
    $map = fund_request_stage_map();

    return isset($map[$status]) ? $map[$status]['role_key'] : null;
}

/**
 * All role keys eligible to act at $status - almost always just
 * [fund_request_role_for_status($status)], except pending_disbursement
 * where both accountant and md qualify.
 *
 * @return string[]
 */
function fund_request_role_keys_for_status($status)
{
    $map = fund_request_stage_map();
    if (!isset($map[$status])) {
        return [];
    }

    return $map[$status]['role_keys'] ?? [$map[$status]['role_key']];
}

function fund_request_stage_label($status)
{
    $stage = fund_request_stage_for_status($status);

    return $stage ? _l('fund_request_stage_' . $stage) : '';
}

/**
 * Human label for the 3 forward-transition actions (authorize/approve/
 * mandatory md_approve) - used in the activity log so each entry reads as
 * "what this person did" (matching every other logged action: Disbursed,
 * Rejected, Cancelled, etc.), not "what status the request moved to".
 * Logging the resulting status instead of the action was a real bug: it
 * made the appointed manager's own approval entry read "Pending MD
 * Approval" instead of "Approved", which looks like a mismatch against
 * who actually did what.
 *
 * @return string
 */
function fund_request_action_label($action)
{
    $map = [
        'authorized'  => _l('fund_request_activity_authorized'),
        'approved'    => _l('fund_request_activity_approved'),
        'md_approved' => _l('fund_request_activity_md_approved'),
    ];

    return $map[$action] ?? $action;
}

/**
 * Label for one row of the "Status" progress tracker. Same bug as the
 * activity log had: a completed step showing "Pending Authorization" with
 * a checkmark next to it reads as a contradiction (checked = done, but
 * the text says "pending"). A DONE step now reads as the completed
 * milestone ("Authorized"); a not-yet-done step (current or future) reads
 * as the plain stage noun ("Authorization") - no "pending" wording either
 * way, since the icon (check / dot / empty circle) already carries that.
 *
 * @param string $status one of fund_request_pending_statuses()
 * @param bool $done
 * @return string
 */
function fund_request_progress_step_label($status, $done)
{
    $stage = fund_request_stage_for_status($status);
    if (!$stage) {
        return fund_request_status_label($status);
    }

    if ($done) {
        $map = [
            'authorization' => _l('fund_request_activity_authorized'),
            'approval'      => _l('fund_request_activity_approved'),
            'md_approval'   => _l('fund_request_activity_md_approved'),
            'disbursement'  => _l('fund_request_status_disbursed'),
        ];

        return $map[$stage] ?? fund_request_status_label($status);
    }

    $map = [
        'authorization' => _l('fund_request_awaiting_authorization'),
        'approval'      => _l('fund_request_awaiting_approval'),
        'md_approval'   => _l('fund_request_awaiting_md_approval'),
        'disbursement'  => _l('fund_request_awaiting_disbursement'),
    ];

    return $map[$stage] ?? ucwords(fund_request_stage_label($status));
}

/**
 * The status a request moves to after a successful action at $status,
 * given whether MD approval is required for that specific request
 * (the FROZEN per-request flag, never the live threshold option).
 *
 * @return string|null
 */
function fund_request_next_status($status, $md_approval_required)
{
    $map = fund_request_stage_map();
    if (!isset($map[$status])) {
        return null;
    }

    if ($status === 'pending_approval' && !$md_approval_required) {
        return $map[$status]['next_if_md_not_required'];
    }

    // Above the approval threshold the Appointed Manager step is skipped: the Operations Manager's
    // authorization sends the request straight to the MD.
    if ($status === 'pending_authorization' && $md_approval_required) {
        return 'pending_md_approval';
    }

    return $map[$status]['next'];
}

/**
 * True when this request goes (or went) straight from the Operations Manager to the MD because its total is above the
 * approval threshold. Requests that were already waiting for the Appointed Manager before this rule existed keep their step.
 */
function fund_request_appointed_manager_skipped($request)
{
    if (!$request || (int) $request->md_approval_required !== 1 || $request->status === 'pending_approval' || fund_request_is_external($request)) {
        return false;
    }
    $CI = &get_instance();
    $approved = $CI->db->where('fund_request_id', (int) $request->id)->where('action', 'approved')->count_all_results(db_prefix() . 'fund_request_activity_log');

    return $approved === 0;
}

/** True for a request another module raised for money that was already approved (an approved HRM loan): it skips authorization and approval. */
function fund_request_is_external($request)
{
    if (!$request) {
        return false;
    }
    $CI = &get_instance();

    return $CI->db->where('fund_request_id', (int) $request->id)->where('action', 'raised_from')->count_all_results(db_prefix() . 'fund_request_activity_log') > 0;
}

function fund_request_status_label($status)
{
    return _l('fund_request_status_' . $status);
}

function fund_request_status_css_class($status)
{
    $map = [
        'pending_authorization' => 'warning',
        'pending_approval'      => 'warning',
        'pending_md_approval'   => 'warning',
        'pending_disbursement'  => 'info',
        'disbursed'             => 'success',
        'rejected'              => 'danger',
        'cancelled'             => 'default',
    ];

    return $map[$status] ?? 'default';
}

/**
 * Active staff rows assigned to a role (joins tblstaff, active=1 only -
 * an offboarded/deactivated staffer must not retain stage authority).
 *
 * @return array
 */
function fund_request_role_staff($role_key)
{
    $CI = &get_instance();

    return $CI->db->select('tblstaff.staffid, tblstaff.firstname, tblstaff.lastname, tblstaff.email')
        ->from(db_prefix() . 'fund_request_role_staff rs')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = rs.staff_id')
        ->where('rs.role_key', $role_key)
        ->where('tblstaff.active', 1)
        ->get()->result_array();
}

/**
 * THE authoritative check: is $staff_id a live, active holder of $role_key.
 * Never routes through staff_can()/is_admin().
 *
 * @return bool
 */
function fund_request_is_role_holder($role_key, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$staff_id || !in_array($role_key, fund_request_role_keys(), true)) {
        return false;
    }

    $CI = &get_instance();

    $row = $CI->db->select('rs.id')
        ->from(db_prefix() . 'fund_request_role_staff rs')
        ->join(db_prefix() . 'staff tblstaff', 'tblstaff.staffid = rs.staff_id')
        ->where('rs.role_key', $role_key)
        ->where('rs.staff_id', $staff_id)
        ->where('tblstaff.active', 1)
        ->get()->row();

    return (bool) $row;
}

function fund_request_is_any_role_holder($staff_id = null)
{
    foreach (fund_request_role_keys() as $role_key) {
        if (fund_request_is_role_holder($role_key, $staff_id)) {
            return true;
        }
    }

    return false;
}

/**
 * Can $staff_id perform the stage action currently due on $request right
 * now? Requires ALL of: the request is in a pending status, the staff is a
 * live role-holder for ANY role eligible at that status (almost always
 * exactly one role, except pending_disbursement where both accountant and
 * md qualify), and the self-approval block (nobody acts on their own
 * request, unconditional per business decision).
 *
 * @return bool
 */
function fund_request_can_act_on($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || !in_array($request->status, fund_request_pending_statuses(), true)) {
        return false;
    }

    // A request bundled into an active (non-rejected/non-cancelled, not yet
    // retired) Imprest is locked out of every direct stage action -
    // disburse/reject in particular - so it can't be double-processed
    // outside the imprest's own retirement flow. See
    // fund_request_is_linked_to_active_imprest() and
    // Fund_imprest_model::retire_item() in
    // helpers/fund_request_imprest_helper.php and
    // models/Fund_imprest_model.php. The lock is a live query, not a
    // stored flag, so it releases itself automatically the moment the
    // imprest is rejected/cancelled or the item is retired - no cleanup
    // write needed here.
    if (fund_request_is_linked_to_active_imprest($request->id)) {
        return false;
    }

    // An MD hold freezes EVERY stage action (including reject) until an MD
    // lifts it - see fund_request_can_block()/fund_request_can_unblock().
    if (!empty($request->blocked)) {
        return false;
    }

    if ((int) $request->requested_by === (int) $staff_id) {
        return false;
    }

    foreach (fund_request_role_keys_for_status($request->status) as $role_key) {
        if (fund_request_is_role_holder($role_key, $staff_id)) {
            return true;
        }
    }

    return false;
}

/**
 * Human explanation for when the viewer IS a stage role-holder but
 * fund_request_can_act_on() is false anyway - almost always the
 * self-approval block. Without this the blocked state looks like a bug.
 *
 * @return string|null
 */
function fund_request_blocked_reason($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || !in_array($request->status, fund_request_pending_statuses(), true)) {
        return null;
    }

    $matched_role_key = null;
    foreach (fund_request_role_keys_for_status($request->status) as $role_key) {
        if (fund_request_is_role_holder($role_key, $staff_id)) {
            $matched_role_key = $role_key;
            break;
        }
    }

    if (!$matched_role_key) {
        return null;
    }

    if ((int) $request->requested_by === (int) $staff_id) {
        return _l('fund_request_blocked_self_approval', fund_request_role_label($matched_role_key));
    }

    return null;
}

/**
 * True if an MD has already logged an 'md_approved' entry for this
 * request - used to hide the optional-approval button once it's been
 * given, so it can't be submitted twice.
 *
 * @return bool
 */
function fund_request_already_md_approved($request_id)
{
    $CI = &get_instance();

    $row = $CI->db->where('fund_request_id', (int) $request_id)
        ->where('action', 'md_approved')
        ->limit(1)
        ->get(db_prefix() . 'fund_request_activity_log')->row();

    return (bool) $row;
}

/**
 * Below the threshold, MD approval is OPTIONAL rather than skipped
 * outright: the request still moves straight to pending_disbursement and
 * the Accountant can disburse without waiting, but an MD may still choose
 * to add their approval any time before it's disbursed. This is a
 * separate check from fund_request_can_act_on() because the role due at
 * pending_disbursement is the accountant, not the md - this lets an MD
 * act on a status that isn't "theirs" without changing what happens next.
 *
 * @return bool
 */
function fund_request_can_optionally_md_approve($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    if (!$request || $request->status !== 'pending_disbursement' || (int) $request->md_approval_required !== 0 || !empty($request->blocked)) {
        return false;
    }

    if ((int) $request->requested_by === (int) $staff_id) {
        return false;
    }

    if (!fund_request_is_role_holder('md', $staff_id)) {
        return false;
    }

    return !fund_request_already_md_approved($request->id);
}

function fund_request_stage_deadlocked($request)
{
    if (!$request || !in_array($request->status, fund_request_pending_statuses(), true)) {
        return false;
    }

    $holder_ids = [];
    foreach (fund_request_role_keys_for_status($request->status) as $role_key) {
        foreach (fund_request_role_staff($role_key) as $holder) {
            $holder_ids[(int) $holder['staffid']] = true;
        }
    }

    if (count($holder_ids) === 0) {
        return true;
    }

    foreach (array_keys($holder_ids) as $staff_id) {
        if ($staff_id !== (int) $request->requested_by) {
            return false;
        }
    }

    // every eligible holder (across all roles for this stage) IS the requester
    return true;
}

/**
 * Full visibility into every fund request - not just your own. Granted by
 * the ordinary 'view' capability, OR live to anyone currently holding any
 * of the 4 stage roles (they reasonably need whole-queue context, not just
 * requests currently awaiting their own action). This is a derived, live
 * check on purpose - never synced/auto-granted into tblstaff_permissions,
 * since Staff_model::update_permissions() deletes and rebuilds that table
 * on every staff-profile save and would silently wipe an auto-grant.
 *
 * @return bool
 */
function fund_request_can_view_all($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return staff_can('view', FUND_REQUEST_MODULE, $staff_id) || fund_request_is_any_role_holder($staff_id);
}

function fund_request_can_view($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request) {
        return false;
    }

    return fund_request_can_view_all($staff_id) || (int) $request->requested_by === (int) $staff_id;
}

/**
 * Who can comment = who can view: the requester plus anyone holding any
 * of the 4 stage roles. Deliberately NOT frozen by an MD hold - the hold
 * freezes money-moving actions, not people talking to each other about
 * why it's on hold.
 *
 * @return bool
 */
function fund_request_can_comment($request, $staff_id = null)
{
    return fund_request_can_view($request, $staff_id);
}

/**
 * Editing is narrow on purpose: only your own request, only before anyone
 * has acted on it.
 *
 * @return bool
 */
function fund_request_can_edit($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request) {
        return false;
    }

    return (staff_can('create', FUND_REQUEST_MODULE, $staff_id) || staff_can('edit', FUND_REQUEST_MODULE, $staff_id))
        && (int) $request->requested_by === (int) $staff_id
        && $request->status === 'pending_authorization'
        && empty($request->blocked);
}

function fund_request_can_cancel($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request) {
        return false;
    }

    return (int) $request->requested_by === (int) $staff_id
        && in_array($request->status, fund_request_pending_statuses(), true)
        && empty($request->blocked)
        && (float) ($request->amount_paid ?? 0) <= 0;
}

/**
 * =============================================================================
 * MD HOLD (block/unblock)
 * =============================================================================
 * A special MD-only override, independent of whose turn it currently is:
 * the MD can freeze ANY pending request with a mandatory comment (visible
 * boldly on the request), and later lift it. While blocked,
 * fund_request_can_act_on() refuses every stage action including reject,
 * so the request genuinely just sits still until an MD releases it.
 */

/**
 * @return bool
 */
function fund_request_can_block($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || !in_array($request->status, fund_request_pending_statuses(), true) || !empty($request->blocked)) {
        return false;
    }

    if ((int) $request->requested_by === (int) $staff_id) {
        return false;
    }

    return fund_request_is_role_holder('md', $staff_id);
}

/**
 * @return bool
 */
function fund_request_can_unblock($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || empty($request->blocked)) {
        return false;
    }

    if ((int) $request->requested_by === (int) $staff_id) {
        return false;
    }

    return fund_request_is_role_holder('md', $staff_id);
}

function fund_request_can_delete($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request) {
        return false;
    }

    return staff_can('delete', FUND_REQUEST_MODULE, $staff_id)
        && in_array($request->status, ['cancelled', 'rejected'], true);
}

/**
 * Whether $staff_id can upload/add a payment receipt on an ALREADY
 * disbursed request - separate from fund_request_can_act_on() (which
 * refuses everything once a request is terminal) because the physical
 * receipt/bank alert often only arrives after the transfer clears, not
 * at the moment "Mark as Disbursed" is clicked. Scoped to accountant/md
 * (whoever could have disbursed this request) - not a self-approval
 * check, since attaching proof of a payment that already happened isn't
 * an approval action.
 *
 * @return bool
 */
function fund_request_can_manage_receipt($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || ($request->status !== 'disbursed' && !fund_request_is_part_paid($request))) {
        return false;
    }

    foreach (fund_request_role_keys_for_status('pending_disbursement') as $role_key) {
        if (fund_request_is_role_holder($role_key, $staff_id)) {
            return true;
        }
    }

    return false;
}

/**
 * =============================================================================
 * ATTACHMENTS
 * =============================================================================
 */

/** Images and PDFs can be opened in the browser; other files (Word, Excel...) can only be downloaded. */
function fund_request_attachment_previewable($file_name)
{
    return in_array(strtolower(pathinfo((string) $file_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'], true);
}

function fund_request_upload_path($fund_request_id)
{
    // module_dir_path() (the FUND_REQUEST_UPLOAD_FOLDER constant) does NOT
    // include a trailing slash - confirmed against the real value during
    // testing, matching modules/hrm's own convention of adding '/' itself.
    // Missing this produced a real bug caught in testing: attachments and
    // the uploads/.htaccess guard were written as siblings of uploads/
    // (e.g. "uploads14/", "uploads.htaccess") instead of inside it,
    // leaving the actual uploads/ directory completely unprotected.
    return FUND_REQUEST_UPLOAD_FOLDER . '/' . $fund_request_id . '/';
}

/**
 * Adapted from modules/hrm/helpers/hrm_helper.php's
 * handle_hrm_attachments_array(), with two additions: an explicit
 * size-cap check (core has none beyond php.ini) and storing into this
 * module's own per-request folder rather than a per-staff one.
 *
 * @return array|false
 */
function fund_request_handle_attachments($fund_request_id, $index_name = 'attachments')
{
    $uploaded_files = [];
    $path = fund_request_upload_path($fund_request_id);
    $max_bytes = (float) get_option('fund_request_max_attachment_mb') * 1024 * 1024;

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
 * The "status update" email template definition, shared by install.php
 * (fresh installs) and migrations/102_version_102.php (already-active
 * installs upgrading), so the wording only lives in one place.
 *
 * @return array
 */
function fund_request_status_update_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_status_update',
        'name' => 'Fund Request - Status Update',
        'subject' => 'Fund request {fund_request_number} status update: {fund_request_status}',
        'message' => 'Hello,<br/><br/>
        A fund request you have a stake in has a status update.
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Requested by:</strong> {fund_request_requester}<br/>
        <strong>Amount:</strong> {fund_request_amount}<br/>
        <strong>Status:</strong> {fund_request_status}
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_blocked_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_blocked',
        'name' => 'Fund Request - On Hold',
        'subject' => 'Fund request {fund_request_number} has been placed on hold',
        'message' => 'Hello,<br/><br/>
        A fund request you have a stake in has been placed <strong>on hold</strong> by the MD. No further action can be taken on it until the hold is lifted.
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Requested by:</strong> {fund_request_requester}<br/>
        <strong>Amount:</strong> {fund_request_amount}<br/>
        <strong style="color:#dc3545;">Reason: {fund_request_hold_comment}</strong>
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_unblocked_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_unblocked',
        'name' => 'Fund Request - Hold Released',
        'subject' => 'Fund request {fund_request_number} hold has been released',
        'message' => 'Hello,<br/><br/>
        The hold on a fund request you have a stake in has been released by the MD. It may now continue through the approval process.
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Requested by:</strong> {fund_request_requester}<br/>
        <strong>Amount:</strong> {fund_request_amount}
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_comment_added_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_comment_added',
        'name' => 'Fund Request - New Comment',
        'subject' => 'New comment on fund request {fund_request_number}',
        'message' => 'Hello,<br/><br/>
        <strong>{fund_request_commenter}</strong> commented on a fund request you have a stake in:
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Comment:</strong> {fund_request_comment}
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

/**
 * Loads and instantiates Fund_request_merge_fields directly, bypassing
 * MX's load->library() module-subdirectory search - that search only
 * resolves a nested path like 'merge_fields/fund_request_merge_fields'
 * when the CI Loader's current "module context" happens to already be
 * 'fund_request' (true inside a real request routed through this
 * module's own controller, but not guaranteed in every calling context,
 * e.g. a cron task or CLI script). A direct require + manual instantiate
 * is unambiguous either way and mirrors exactly what the loader itself
 * would have assigned.
 */
function fund_request_load_merge_fields_library()
{
    $CI = &get_instance();
    if (!isset($CI->fund_request_merge_fields)) {
        require_once(__DIR__ . '/../libraries/merge_fields/Fund_request_merge_fields.php');
        $CI->fund_request_merge_fields = new Fund_request_merge_fields();
    }
}

/**
 * =============================================================================
 * MONEY FORMATTING
 * =============================================================================
 */

function fund_request_format_amount($amount, $currency_id = null)
{
    $currency = $currency_id ? get_currency($currency_id) : get_base_currency();

    return app_format_money($amount, $currency);
}

/**
 * =============================================================================
 * PAYSTACK ACCOUNT VERIFICATION
 * =============================================================================
 * Auto-fills "Account Name" by resolving the account number + bank against
 * Paystack, instead of trusting a hand-typed name (which is exactly the
 * kind of thing that should be verified before money gets sent to it).
 * Reuses the CRM's already-configured Paystack payment gateway (Setup >
 * Payment Gateways) rather than asking for a second, separate API key -
 * mirrors modules/wallet/helpers/wallet_helper.php's identical
 * wallet_get_active_gateway()/wallet_paystack_get_banks()/
 * wallet_paystack_resolve_account() functions, which already proved this
 * exact pattern out in this codebase. Deliberately NOT a hard requirement:
 * every call site checks fund_request_paystack_usable() first and falls
 * back to plain manual entry when Paystack isn't configured, so the
 * module keeps working even if the integration is off or briefly down.
 */

/**
 * The active Paystack gateway instance, or null if it's not
 * installed/active. Public method on it (getActiveSecretKey()) is
 * explicitly documented as safe for other modules to reuse.
 *
 * @return \Paystack_gateway|null
 */
function fund_request_paystack_gateway()
{
    $CI = &get_instance();
    $CI->load->model('payment_modes_model');
    $gateway = $CI->payment_modes_model->get('paystack');

    if (!$gateway || empty($gateway->active) || empty($gateway->instance)) {
        return null;
    }

    return $gateway->instance;
}

/**
 * Whether account auto-verification can actually be attempted right now.
 *
 * @return bool
 */
function fund_request_paystack_usable()
{
    $gateway = fund_request_paystack_gateway();

    return $gateway && method_exists($gateway, 'getActiveSecretKey') && !empty($gateway->getActiveSecretKey());
}

/**
 * Fetches Paystack's Nigerian bank list, cached 24h (own cache, separate
 * from the wallet module's, so the two integrations stay independent).
 *
 * @return array{banks: array, error: string|null}
 */
function fund_request_paystack_get_banks()
{
    $cached = get_option('fund_request_paystack_banks_cache');
    $cached_at = (int) get_option('fund_request_paystack_banks_cache_time');

    if (!empty($cached) && (time() - $cached_at) < 86400) {
        $banks = json_decode($cached, true);
        if (!empty($banks)) return ['banks' => $banks, 'error' => null];
    }

    $gateway = fund_request_paystack_gateway();
    if (!$gateway) {
        return ['banks' => [], 'error' => _l('fund_request_paystack_not_active')];
    }

    $secret_key = $gateway->getActiveSecretKey();
    if (empty($secret_key)) {
        return ['banks' => [], 'error' => _l('fund_request_paystack_key_missing')];
    }

    try {
        $paystack = new \Yabacon\Paystack($secret_key);
        $resp = $paystack->bank->getList(['country' => 'nigeria', 'perPage' => 100]);

        $banks = [];
        foreach ($resp->data as $bank) {
            $banks[] = ['name' => $bank->name, 'code' => $bank->code];
        }

        update_option('fund_request_paystack_banks_cache', json_encode($banks));
        update_option('fund_request_paystack_banks_cache_time', time());

        return ['banks' => $banks, 'error' => null];
    } catch (\Throwable $th) {
        log_message('error', 'fund_request_paystack_get_banks: ' . $th->getMessage());
        $stale = !empty($cached) ? (json_decode($cached, true) ?: []) : [];

        return ['banks' => $stale, 'error' => empty($stale) ? $th->getMessage() : null];
    }
}

/**
 * Resolves an account number + bank code to the verified account name.
 *
 * @return array{status: bool, account_name?: string, message?: string}
 */
function fund_request_paystack_resolve_account($account_number, $bank_code)
{
    $gateway = fund_request_paystack_gateway();
    if (!$gateway) {
        return ['status' => false, 'message' => _l('fund_request_paystack_not_active')];
    }

    try {
        $paystack = new \Yabacon\Paystack($gateway->getActiveSecretKey());
        $resp = $paystack->bank->resolve(['account_number' => $account_number, 'bank_code' => $bank_code]);

        return ['status' => true, 'account_name' => $resp->data->account_name];
    } catch (\Throwable $th) {
        return ['status' => false, 'message' => $th->getMessage()];
    }
}

/**
 * =============================================================================
 * PDF
 * =============================================================================
 */

function fund_request_pdf($request, $items, $signatures)
{
    return app_pdf('fund_request', APP_MODULES_PATH . 'fund_request/libraries/Fund_request_pdf', $request, $items, $signatures);
}

/**
 * =============================================================================
 * NOTIFICATIONS
 * =============================================================================
 * By design, every status change is broadcast to everyone with a stake in
 * the request - the requester AND every active staff member across all 4
 * approval roles (operations manager, appointed manager, MD, accountant) -
 * not just whoever needs to act next. Two tiers of email, so the person
 * whose turn it actually is still gets a clearly actionable message:
 *
 *   1. "Action required" - to the live role-holder(s) of whichever role
 *      the request's NEW status just landed on (skipped for terminal
 *      statuses - disbursed/rejected/cancelled - there's no one left to
 *      act). Reuses Fund_request_action_required, personalized with
 *      which stage is now awaiting them.
 *   2. "Status update" - a plainer FYI, to everyone ELSE with a stake:
 *      the requester (unless they just did the acting themselves) and
 *      every other role's staff. Terminal events additionally send the
 *      requester a more specific template instead of the generic one
 *      (Fund_request_rejected with the reason, Fund_request_disbursed
 *      with the disbursement reference).
 *
 * Every recipient gets exactly one email for a given transition - never
 * both tiers - and the in-app bell notification + pusher push follows the
 * same idiom as Tasks_model::add_task_assignees() throughout. Every mail
 * send is wrapped so an SMTP failure can never look like a workflow error
 * to the caller (the model additionally wraps the whole notify step in
 * its own try/catch, since this must never roll back a completed
 * money-state change).
 */

/**
 * Every active staff member across ALL 4 roles, deduplicated by staffid -
 * the "everyone with a stake in the workflow" list used for broadcast
 * notifications, as opposed to fund_request_role_staff() which is scoped
 * to a single role (used for "whose turn is it").
 *
 * @return array<int, array{staffid:int, firstname:string, lastname:string, email:string}>
 */
function fund_request_all_role_staff()
{
    $staff_by_id = [];
    foreach (fund_request_role_keys() as $role_key) {
        foreach (fund_request_role_staff($role_key) as $staff) {
            $staff_by_id[(int) $staff['staffid']] = $staff;
        }
    }

    return array_values($staff_by_id);
}

/**
 * The one in-app-notification + pusher-push + email send, reused by both
 * notification tiers below - just varies the mail template slug and the
 * in-app notification description.
 */
function fund_request_send_notification($staff_id, $email, $request, $description, $mail_slug, $mail_extra_args = [])
{
    add_notification([
        'description' => $description,
        'touserid'    => $staff_id,
        'link'        => 'fund_request/view/' . $request->id,
    ]);
    pusher_trigger_notification([$staff_id]);

    if (!empty($email)) {
        try {
            send_mail_template($mail_slug, FUND_REQUEST_MODULE, $email, ...$mail_extra_args);
        } catch (\Throwable $th) {
            log_message('error', 'fund_request_send_notification (' . $mail_slug . '): ' . $th->getMessage());
        }
    }
}

/**
 * Broadcasts a status-change notification for $request to everyone with a
 * stake in it: the current stage's role-holder(s) get the actionable
 * "action required" email, the requester gets a specific detailed email
 * on the two terminal events that warrant one (rejected/disbursed), and
 * everyone else who holds ANY of the 4 roles gets a general status-update
 * FYI. Called after every transition - create/authorize/approve/
 * md_approve/disburse/reject/cancel.
 *
 * @param object $request
 * @return void
 */
function fund_request_notify_transition($request)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $already_notified = [];

    // Tier 1: whoever's turn it is now, if the request is still in a
    // pending (non-terminal) status - every role eligible to act at this
    // status (almost always one, except pending_disbursement where both
    // accountant and md qualify).
    if (in_array($request->status, fund_request_pending_statuses(), true)) {
        $stage_label = fund_request_stage_label($request->status);

        foreach (fund_request_role_keys_for_status($request->status) as $role_key) {
            foreach (fund_request_role_staff($role_key) as $staff) {
                $staff_id = (int) $staff['staffid'];
                if (isset($already_notified[$staff_id])) {
                    continue;
                }
                $already_notified[$staff_id] = true;

                // The self-approval block already prevents the requester from
                // acting on their own request - sending them the "action
                // required" wording would be misleading, they'll get the
                // plainer status-update below instead.
                if ($staff_id === (int) $request->requested_by) {
                    continue;
                }

                fund_request_send_notification(
                    $staff_id,
                    $staff['email'],
                    $request,
                    'not_fund_request_action_required',
                    'fund_request_action_required',
                    [$staff_id, $request->id, $stage_label]
                );
            }
        }
    }

    // Tier 2a: the requester, with a specific template for the 2 terminal
    // events that warrant more detail than the generic one.
    $requester = $CI->staff_model->get($request->requested_by);
    $requester_id = (int) $request->requested_by;

    if ($requester && !empty($requester->email) && !isset($already_notified[$requester_id])) {
        $already_notified[$requester_id] = true;

        if ($request->status === 'rejected') {
            fund_request_send_notification($requester_id, $requester->email, $request, 'not_fund_request_rejected', 'fund_request_rejected', [$request->id]);
        } elseif ($request->status === 'disbursed') {
            fund_request_send_notification($requester_id, $requester->email, $request, 'not_fund_request_disbursed', 'fund_request_disbursed', [$request->id]);
        } else {
            fund_request_send_notification($requester_id, $requester->email, $request, 'not_fund_request_status_update', 'fund_request_status_update', [$request->id]);
        }
    }

    // Tier 2b: everyone else who holds any of the 4 roles.
    foreach (fund_request_all_role_staff() as $staff) {
        $staff_id = (int) $staff['staffid'];
        if (isset($already_notified[$staff_id])) {
            continue;
        }
        $already_notified[$staff_id] = true;

        fund_request_send_notification($staff_id, $staff['email'], $request, 'not_fund_request_status_update', 'fund_request_status_update', [$request->id]);
    }
}

/**
 * Block/unblock don't change $request->status, so fund_request_notify_transition()
 * doesn't fit them (it would misleadingly re-send "action required" to the
 * current stage's role while the request is actually frozen). This sends
 * the requester + everyone across the 4 roles a dedicated blocked/unblocked
 * notice instead. Called after Fund_requests_model::block()/unblock().
 *
 * @param object $request
 * @param bool $blocked
 * @return void
 */
function fund_request_notify_block_change($request, $blocked)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $slug = $blocked ? 'fund_request_blocked' : 'fund_request_unblocked';
    $already_notified = [];

    $requester = $CI->staff_model->get($request->requested_by);
    $requester_id = (int) $request->requested_by;
    if ($requester && !empty($requester->email)) {
        $already_notified[$requester_id] = true;
        fund_request_send_notification($requester_id, $requester->email, $request, 'not_' . $slug, $slug, [$request->id]);
    }

    foreach (fund_request_all_role_staff() as $staff) {
        $staff_id = (int) $staff['staffid'];
        if (isset($already_notified[$staff_id])) {
            continue;
        }
        $already_notified[$staff_id] = true;

        fund_request_send_notification($staff_id, $staff['email'], $request, 'not_' . $slug, $slug, [$request->id]);
    }
}

/**
 * Notifies everyone else with a stake (requester + all 4 roles) that a
 * comment was added - the commenter themselves is excluded. Called after
 * Fund_requests_model::add_comment().
 *
 * @param object $request
 * @param string $comment_text
 * @param int $commenter_id
 * @param string $commenter_name
 * @return void
 */
function fund_request_notify_comment($request, $comment_text, $commenter_id, $commenter_name)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $already_notified = [(int) $commenter_id => true];

    $requester = $CI->staff_model->get($request->requested_by);
    $requester_id = (int) $request->requested_by;
    if ($requester && !empty($requester->email) && !isset($already_notified[$requester_id])) {
        $already_notified[$requester_id] = true;
        fund_request_send_notification($requester_id, $requester->email, $request, 'not_fund_request_comment_added', 'fund_request_comment_added', [$request->id, $comment_text, $commenter_name]);
    }

    foreach (fund_request_all_role_staff() as $staff) {
        $staff_id = (int) $staff['staffid'];
        if (isset($already_notified[$staff_id])) {
            continue;
        }
        $already_notified[$staff_id] = true;

        fund_request_send_notification($staff_id, $staff['email'], $request, 'not_fund_request_comment_added', 'fund_request_comment_added', [$request->id, $comment_text, $commenter_name]);
    }
}

/**
 * =============================================================================
 * PART PAYMENTS (1.0.8)
 * =============================================================================
 * A request is approved for a fixed total. The Accountant (or MD) records payments against it; the request stays at the
 * disbursement stage ("Part Disbursed") until the balance is zero, or the MD closes the unpaid balance with a reason.
 */

/** What is still unpaid on an approved request. */
function fund_request_balance($request)
{
    return max(0.0, round((float) $request->total_amount - (float) ($request->amount_paid ?? 0), 2));
}

/** True while the request has had at least one payment and still has a balance to pay. */
function fund_request_is_part_paid($request)
{
    return $request->status === 'pending_disbursement' && (float) ($request->amount_paid ?? 0) > 0 && fund_request_balance($request) > 0;
}

/** The label to show for a request: "Part Disbursed" while it is partly paid, otherwise the plain status. */
function fund_request_display_status($request)
{
    if (fund_request_is_part_paid($request)) {
        return _l('fund_request_status_part_disbursed');
    }

    return fund_request_status_label($request->status);
}

function fund_request_display_status_css($request)
{
    return fund_request_is_part_paid($request) ? 'warning' : fund_request_status_css_class($request->status);
}

/** Only the MD, only on a partly paid request that still has a balance, never on their own request or while it is on hold. */
function fund_request_can_close_balance($request, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$request || !fund_request_is_part_paid($request) || !empty($request->blocked) || (int) $request->requested_by === (int) $staff_id) {
        return false;
    }

    return fund_request_is_role_holder('md', $staff_id);
}

/**
 * Walks the payment schedule against what has been paid so far, in order.
 * @return array ['rows' => [... + paid, state (paid|part|due)], 'next_index' => index of the first stage not fully paid or null, 'next_remaining' => its unpaid amount]
 */
function fund_request_schedule_progress($schedule, $amount_paid)
{
    $left = round((float) $amount_paid, 2);
    $rows = [];
    $next = null;
    $next_remaining = null;
    foreach ($schedule as $i => $row) {
        $amt = round((float) $row->amount, 2);
        $paid = min($amt, max(0, $left));
        $left = round($left - $paid, 2);
        $state = $paid >= $amt ? 'paid' : ($paid > 0 ? 'part' : 'due');
        if ($state !== 'paid' && $next === null) {
            $next = $i;
            $next_remaining = round($amt - $paid, 2);
        }
        $rows[] = ['row' => $row, 'paid' => $paid, 'state' => $state];
    }

    return ['rows' => $rows, 'next_index' => $next, 'next_remaining' => $next_remaining];
}

/** Plain email through the CRM mail settings (part-payment and stale-balance notices). */
function fund_request_send_simple_email($to, $subject, $html)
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

/** Tells the requester that a payment was made against their request, and how much is still to come. */
function fund_request_notify_payment($request, $amount, $reference, $balance)
{
    $CI = &get_instance();
    $s = $CI->db->select('staffid, firstname, email')->where(['staffid' => (int) $request->requested_by, 'active' => 1])->get(db_prefix() . 'staff')->row();
    if (!$s || (int) $s->staffid === (int) get_staff_user_id()) {
        return;
    }
    add_notification(['description' => 'not_fund_request_part_paid', 'touserid' => (int) $s->staffid, 'link' => 'fund_request/view/' . $request->id, 'additional_data' => serialize([])]);
    pusher_trigger_notification([(int) $s->staffid]);
    if (!empty($s->email)) {
        $link = admin_url('fund_request/view/' . $request->id);
        fund_request_send_simple_email($s->email, 'Payment made on ' . $request->reference_no, '<p>Hello ' . html_escape($s->firstname) . ',</p><p>A payment of <strong>' . fund_request_format_amount($amount, $request->currency)
            . '</strong> (reference ' . html_escape((string) $reference) . ') was made on your fund request <strong>' . html_escape($request->reference_no . ' - ' . $request->title) . '</strong>.</p><p>Paid so far: '
            . fund_request_format_amount($request->total_amount - $balance, $request->currency) . '. Balance still to be paid: <strong>' . fund_request_format_amount($balance, $request->currency) . '</strong>.</p><p><a href="' . $link . '">' . $link . '</a></p>');
    }
}

/** Tells everyone with a stake that the MD closed the unpaid balance of a request. */
function fund_request_notify_balance_closed($request, $reason)
{
    $CI = &get_instance();
    $people = fund_request_all_role_staff();
    $req = $CI->db->select('staffid, firstname, email')->where(['staffid' => (int) $request->requested_by, 'active' => 1])->get(db_prefix() . 'staff')->row_array();
    if ($req) {
        $people[(int) $req['staffid']] = $req;
    }
    $link = admin_url('fund_request/view/' . $request->id);
    foreach ($people as $s) {
        if ((int) $s['staffid'] === (int) get_staff_user_id()) {
            continue;
        }
        add_notification(['description' => 'not_fund_request_balance_closed', 'touserid' => (int) $s['staffid'], 'link' => 'fund_request/view/' . $request->id, 'additional_data' => serialize([])]);
        if (!empty($s['email'])) {
            fund_request_send_simple_email($s['email'], 'Unpaid balance closed on ' . $request->reference_no, '<p>Hello ' . html_escape($s['firstname']) . ',</p><p>The MD closed the unpaid balance of <strong>'
                . fund_request_format_amount(fund_request_balance($request), $request->currency) . '</strong> on <strong>' . html_escape($request->reference_no . ' - ' . $request->title) . '</strong>. Reason: <em>' . html_escape($reason) . '</em></p><p><a href="' . $link . '">' . $link . '</a></p>');
        }
    }
}

/**
 * Daily: for requests that were part paid and whose balance has stood unpaid for the set number of days (default 14) since the last
 * payment, reminds the Accountant and the MD. Repeats every same number of days until the balance is paid or closed.
 */
function fund_request_stale_balance_reminders()
{
    $CI = &get_instance();
    $p = db_prefix();
    if (!$CI->db->field_exists('amount_paid', $p . 'fund_requests')) {
        return;
    }
    $today = date('Y-m-d');
    $row = $CI->db->where('name', 'fund_request_cron_last_stale')->get($p . 'options')->row();
    if ($row && $row->value === $today) {
        return;
    }
    if ($row) {
        $CI->db->where('name', 'fund_request_cron_last_stale')->update($p . 'options', ['value' => $today]);
    } else {
        add_option('fund_request_cron_last_stale', $today);
    }
    $days = max(1, (int) get_option('fund_request_stale_days') ?: 14);
    $rows = $CI->db->query("SELECT r.*, (SELECT MAX(pp.paid_on) FROM {$p}fund_request_payments pp WHERE pp.fund_request_id = r.id) AS last_paid
        FROM {$p}fund_requests r WHERE r.status = 'pending_disbursement' AND r.amount_paid > 0 AND r.amount_paid < r.total_amount AND r.blocked = 0")->result();
    $lines = [];
    foreach ($rows as $r) {
        if (empty($r->last_paid) || (strtotime($today) - strtotime($r->last_paid)) / 86400 < $days) {
            continue;
        }
        if (!empty($r->stale_reminder_date) && (strtotime($today) - strtotime($r->stale_reminder_date)) / 86400 < $days) {
            continue;
        }
        $CI->db->where('id', $r->id)->update($p . 'fund_requests', ['stale_reminder_date' => $today]);
        $lines[] = '<li><strong>' . html_escape($r->reference_no . ' - ' . $r->title) . '</strong>: balance ' . fund_request_format_amount(fund_request_balance($r), $r->currency)
            . ' unpaid, last payment on ' . _d($r->last_paid) . ' (' . (int) floor((strtotime($today) - strtotime($r->last_paid)) / 86400) . ' days ago)</li>';
    }
    if (empty($lines)) {
        return;
    }
    $link = admin_url('fund_request/requests?part=1');
    $people = [];
    foreach (['accountant', 'md'] as $role) {
        foreach (fund_request_role_staff($role) as $s) {
            $people[(int) $s['staffid']] = $s;
        }
    }
    foreach ($people as $s) {
        add_notification(['description' => 'not_fund_request_balance_stale', 'touserid' => (int) $s['staffid'], 'link' => 'fund_request/requests?part=1', 'additional_data' => serialize([])]);
        if (!empty($s['email'])) {
            fund_request_send_simple_email($s['email'], 'Part-paid fund requests with an unpaid balance', '<p>Hello ' . html_escape($s['firstname']) . ',</p><p>These fund requests were part paid and the balance has not moved for '
                . $days . ' days or more:</p><ul>' . implode('', $lines) . '</ul><p>Pay the balance, or ask the MD to close it with a reason.</p><p><a href="' . $link . '">' . $link . '</a></p>');
        }
    }
}

/**
 * Another module may hold a payment back until something it needs is in place (the HRM rent loans need the signed agreement first).
 * Returns the reason in plain words, or '' when payment may go ahead.
 */
function fund_request_disbursement_block($request)
{
    $reason = hooks()->apply_filters('fund_request_disbursement_block', '', $request);

    return is_string($reason) ? $reason : '';
}
