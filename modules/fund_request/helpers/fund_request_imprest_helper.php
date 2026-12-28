<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Imprest: a lump-sum cash advance to the Accountant, bundling one or more
 * existing pending_disbursement fund requests (plus optional miscellaneous/
 * petty-cash items) into a single Operations-Manager-authorize -> MD-disburse
 * flow, so the Accountant isn't chasing individual disbursements one at a
 * time. Deliberately reuses tblfund_request_role_staff (operations_manager +
 * md role keys) rather than a parallel role table/settings page - see
 * fund_request_imprest_can_create()/_can_act_on() below.
 *
 * =============================================================================
 * STATE MACHINE
 * =============================================================================
 * pending_authorization (OPM) -> pending_disbursement (MD only - never the
 * Accountant, since the Accountant is always the requester and the
 * unconditional self-approval block would otherwise silently deadlock every
 * imprest) -> disbursed -> closed, with rejected/cancelled as side terminal
 * states. There is deliberately NO separate "pending retirement" status -
 * disbursed covers the whole retirement window; amount_accounted vs
 * total_amount on the row itself (not the status column) is what actually
 * drives the "amount left" display and the close-out trigger.
 */
function fund_request_imprest_stage_map()
{
    return [
        'pending_authorization' => ['stage' => 'authorization', 'role_key' => 'operations_manager', 'next' => 'pending_disbursement'],
        'pending_disbursement'  => ['stage' => 'disbursement', 'role_key' => 'md', 'next' => 'disbursed'],
    ];
}

function fund_request_imprest_pending_statuses()
{
    return array_keys(fund_request_imprest_stage_map());
}

function fund_request_imprest_stage_for_status($status)
{
    $map = fund_request_imprest_stage_map();

    return isset($map[$status]) ? $map[$status]['stage'] : null;
}

function fund_request_imprest_role_for_status($status)
{
    $map = fund_request_imprest_stage_map();

    return isset($map[$status]) ? $map[$status]['role_key'] : null;
}

function fund_request_imprest_next_status($status)
{
    $map = fund_request_imprest_stage_map();

    return isset($map[$status]) ? $map[$status]['next'] : null;
}

/**
 * Reuses the main fund_request module's own stage-label strings
 * (fund_request_stage_authorization / fund_request_stage_disbursement) -
 * they're the same two English words either way, no need for a parallel
 * set of lang keys.
 */
function fund_request_imprest_stage_label($status)
{
    $stage = fund_request_imprest_stage_for_status($status);

    return $stage ? _l('fund_request_stage_' . $stage) : '';
}

/**
 * Reuses the main module's status labels wherever the status name is
 * identical (pending_authorization/pending_disbursement/disbursed/
 * rejected/cancelled) - only 'closed' is new to the imprest flow.
 */
function fund_request_imprest_status_label($status)
{
    $reused = ['pending_authorization', 'pending_disbursement', 'disbursed', 'rejected', 'cancelled'];
    if (in_array($status, $reused, true)) {
        return _l('fund_request_status_' . $status);
    }
    if ($status === 'closed') {
        return _l('fund_request_imprest_status_closed');
    }

    return $status;
}

function fund_request_imprest_status_css_class($status)
{
    $map = [
        'pending_authorization' => 'warning',
        'pending_disbursement'  => 'info',
        'disbursed'             => 'primary',
        'closed'                => 'success',
        'rejected'              => 'danger',
        'cancelled'             => 'default',
    ];

    return $map[$status] ?? 'default';
}

/**
 * Only one forward-transition action exists on an imprest itself
 * ('authorized' - md's action is 'disbursed', already labelled elsewhere) -
 * reuses the main module's activity-log verb.
 */
function fund_request_imprest_action_label($action)
{
    $map = [
        'authorized' => _l('fund_request_activity_authorized'),
    ];

    return $map[$action] ?? $action;
}

/**
 * =============================================================================
 * AUTHORIZATION LAYER
 * =============================================================================
 * Reuses fund_request_is_role_holder()/fund_request_role_staff() from
 * helpers/fund_request_helper.php directly against the SAME
 * tblfund_request_role_staff table - an imprest's authorizer/disburser is
 * just whoever already holds the operations_manager/md role for normal fund
 * requests. No new settings page, no new authority table.
 */

/**
 * Imprest creation is deliberately gated to the Accountant role specifically
 * - not the module's general 'create' capability - since this is a bulk
 * cash-advance mechanism, not an ordinary spend request any staff member
 * should be able to spin up.
 *
 * @return bool
 */
function fund_request_imprest_can_create($staff_id = null)
{
    return fund_request_is_role_holder('accountant', $staff_id);
}

function fund_request_imprest_is_any_role_holder($staff_id = null)
{
    return fund_request_is_role_holder('operations_manager', $staff_id) || fund_request_is_role_holder('md', $staff_id);
}

/**
 * @return bool
 */
function fund_request_imprest_can_act_on($imprest, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$imprest || !in_array($imprest->status, fund_request_imprest_pending_statuses(), true)) {
        return false;
    }

    // Unconditional self-approval block, same business rule as the main
    // module's fund_request_can_act_on() - the requesting Accountant can
    // never act on their own imprest even if they also happen to hold the
    // operations_manager/md role.
    if ((int) $imprest->requested_by === (int) $staff_id) {
        return false;
    }

    return fund_request_is_role_holder(fund_request_imprest_role_for_status($imprest->status), $staff_id);
}

function fund_request_imprest_can_view_all($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return staff_can('view', FUND_REQUEST_MODULE, $staff_id) || fund_request_imprest_is_any_role_holder($staff_id);
}

function fund_request_imprest_can_view($imprest, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$imprest) {
        return false;
    }

    return fund_request_imprest_can_view_all($staff_id) || (int) $imprest->requested_by === (int) $staff_id;
}

function fund_request_imprest_can_cancel($imprest, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$imprest) {
        return false;
    }

    return (int) $imprest->requested_by === (int) $staff_id && $imprest->status === 'pending_authorization';
}

/**
 * v1 scope: only the Accountant who requested the imprest retires its own
 * items - not any admin/view_all viewer - since retiring is literally that
 * Accountant accounting for money physically in their hands.
 *
 * @return bool
 */
function fund_request_imprest_can_retire_item($imprest, $item, $staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();
    if (!$imprest || !$item) {
        return false;
    }

    return $imprest->status === 'disbursed'
        && empty($item->retired)
        && (int) $imprest->requested_by === (int) $staff_id;
}

/**
 * =============================================================================
 * FUND REQUEST LOCKING - bundling a fund request into an imprest must
 * prevent it from ALSO being disbursed/rejected directly, and must prevent
 * it from being bundled into a second, simultaneous imprest. This is a live
 * query, not a stored flag, mirroring the module's own "authority is always
 * a live check" philosophy - self-healing: once the imprest is
 * rejected/cancelled (or the item is retired), the lock query simply stops
 * matching, no cleanup write needed anywhere.
 * =============================================================================
 */

/**
 * @return bool
 */
function fund_request_is_linked_to_active_imprest($fund_request_id)
{
    $CI = &get_instance();

    $row = $CI->db->select('i.id')
        ->from(db_prefix() . 'fund_imprest_items ii')
        ->join(db_prefix() . 'fund_imprests i', 'i.id = ii.imprest_id')
        ->where('ii.fund_request_id', (int) $fund_request_id)
        ->where('ii.retired', 0)
        ->where_not_in('i.status', ['rejected', 'cancelled'])
        ->limit(1)
        ->get()->row();

    return (bool) $row;
}

/**
 * The imprest create form's picker data source: fund requests sitting at
 * pending_disbursement that aren't already locked into another active
 * imprest. Re-validated server-side again in Fund_imprest_model::create() -
 * this list is only ever a UI convenience, never trusted as-is.
 *
 * @return array
 */
function fund_request_imprest_eligible_fund_requests()
{
    $CI = &get_instance();

    $rows = $CI->db->select('fr.id, fr.reference_no, fr.title, fr.total_amount, fr.currency, fr.requested_by, s.firstname, s.lastname')
        ->from(db_prefix() . 'fund_requests fr')
        ->join(db_prefix() . 'staff s', 's.staffid = fr.requested_by', 'left')
        ->where('fr.status', 'pending_disbursement')
        ->where('fr.amount_paid', 0)
        ->order_by('fr.date_created', 'ASC')
        ->get()->result();

    $eligible = [];
    foreach ($rows as $row) {
        if (!fund_request_is_linked_to_active_imprest($row->id)) {
            $eligible[] = $row;
        }
    }

    return $eligible;
}

/**
 * =============================================================================
 * ATTACHMENTS
 * =============================================================================
 * A DISTINCT 'imprest' subfolder under the same FUND_REQUEST_UPLOAD_FOLDER
 * root - imprests and fund requests have separate, independently-incrementing
 * id sequences, so reusing fund_request_upload_path($imprest_id) directly
 * would risk imprest #5's attachments landing in the SAME folder as fund
 * request #5's. No separate .htaccess/index.html hardening is needed here:
 * Apache's Deny-from-all at the upload root already applies to every
 * subfolder beneath it.
 */

function fund_request_imprest_upload_path($imprest_id)
{
    return FUND_REQUEST_UPLOAD_FOLDER . '/imprest/' . $imprest_id . '/';
}

/**
 * Identical logic to fund_request_handle_attachments(), just writing into
 * the imprest-specific path above instead.
 *
 * @return array|false
 */
function fund_request_imprest_handle_attachments($imprest_id, $index_name = 'attachments')
{
    $uploaded_files = [];
    $path = fund_request_imprest_upload_path($imprest_id);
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
 * =============================================================================
 * MERGE FIELDS
 * =============================================================================
 */
function fund_request_imprest_load_merge_fields_library()
{
    $CI = &get_instance();
    if (!isset($CI->fund_imprest_merge_fields)) {
        require_once(__DIR__ . '/../libraries/merge_fields/Fund_imprest_merge_fields.php');
        $CI->fund_imprest_merge_fields = new Fund_imprest_merge_fields();
    }
}

/**
 * =============================================================================
 * EMAIL TEMPLATE DEFINITIONS - shared by install.php (fresh installs) and
 * migrations/106_version_106.php (already-active installs), so the wording
 * only lives in one place. Same convention as
 * fund_request_status_update_email_template() etc. in fund_request_helper.php.
 * =============================================================================
 */

function fund_request_imprest_action_required_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_imprest_action_required',
        'name' => 'Fund Request Imprest - Action Required',
        'subject' => 'Imprest {imprest_number} awaits your {imprest_stage_label}',
        'message' => 'Hello,<br/><br/>
        An imprest request now awaits your <strong>{imprest_stage_label}</strong>:
        <br/><br/>
        <strong>Reference:</strong> {imprest_number}<br/>
        <strong>Title:</strong> {imprest_title}<br/>
        <strong>Requested by:</strong> {imprest_requester}<br/>
        <strong>Amount:</strong> {imprest_total_amount}
        <br/><br/>
        <a href="{imprest_link}">Review this imprest request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_imprest_rejected_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_imprest_rejected',
        'name' => 'Fund Request Imprest - Rejected',
        'subject' => 'Your imprest request {imprest_number} was rejected',
        'message' => 'Hello,<br/><br/>
        Your imprest request was rejected.
        <br/><br/>
        <strong>Reference:</strong> {imprest_number}<br/>
        <strong>Title:</strong> {imprest_title}<br/>
        <strong>Reason:</strong> {imprest_rejection_reason}
        <br/><br/>
        <a href="{imprest_link}">View this imprest request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_imprest_disbursed_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_imprest_disbursed',
        'name' => 'Fund Request Imprest - Disbursed',
        'subject' => 'Your imprest request {imprest_number} has been disbursed',
        'message' => 'Hello,<br/><br/>
        Your imprest request has been disbursed. Please retire it by accounting for each bundled item as you pay it out.
        <br/><br/>
        <strong>Reference:</strong> {imprest_number}<br/>
        <strong>Title:</strong> {imprest_title}<br/>
        <strong>Amount:</strong> {imprest_total_amount}
        <br/><br/>
        <a href="{imprest_link}">View this imprest request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

function fund_request_imprest_closed_email_template()
{
    return [
        'type' => 'staff',
        'slug' => 'fund_request_imprest_closed',
        'name' => 'Fund Request Imprest - Closed',
        'subject' => 'Imprest {imprest_number} has been fully accounted for and closed',
        'message' => 'Hello,<br/><br/>
        An imprest request has been fully accounted for and is now closed.
        <br/><br/>
        <strong>Reference:</strong> {imprest_number}<br/>
        <strong>Title:</strong> {imprest_title}<br/>
        <strong>Requested by:</strong> {imprest_requester}<br/>
        <strong>Amount:</strong> {imprest_total_amount}
        <br/><br/>
        <a href="{imprest_link}">View this imprest request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ];
}

/**
 * =============================================================================
 * NOTIFICATIONS - two-tier (simpler than the main module's three-tier
 * broadcast, since only 2 roles - operations_manager and md - are involved
 * here): Tier 1 goes to the live role-holder(s) of whichever role the
 * imprest's NEW status just landed on (skipped for terminal statuses);
 * Tier 2 goes to the requesting Accountant on the terminal events they
 * actually need to know about (rejected/disbursed). A separate function,
 * fund_request_imprest_notify_closed(), handles the close-out notification
 * to everyone who touched it (requester + both roles), since closing isn't
 * a $imprest->status transition fund_request_imprest_notify_transition()
 * already covers via the pending-statuses map.
 * =============================================================================
 */

/**
 * Every active staff member across BOTH imprest roles (operations_manager,
 * md), deduplicated by staffid - reuses fund_request_role_staff() from the
 * main helper against the shared role table.
 *
 * @return array
 */
function fund_request_imprest_all_role_staff()
{
    $staff_by_id = [];
    foreach (['operations_manager', 'md'] as $role_key) {
        foreach (fund_request_role_staff($role_key) as $staff) {
            $staff_by_id[(int) $staff['staffid']] = $staff;
        }
    }

    return array_values($staff_by_id);
}

/**
 * Mirrors fund_request_send_notification() exactly, except the in-app
 * notification link points at the imprest's OWN view page
 * (fund_request/imprest/view/{id}), not fund_request/view/{id}.
 */
function fund_request_imprest_send_notification($staff_id, $email, $imprest, $description, $mail_slug, $mail_extra_args = [])
{
    add_notification([
        'description' => $description,
        'touserid'    => $staff_id,
        'link'        => 'fund_request/imprest/view/' . $imprest->id,
    ]);
    pusher_trigger_notification([$staff_id]);

    if (!empty($email)) {
        try {
            send_mail_template($mail_slug, FUND_REQUEST_MODULE, $email, ...$mail_extra_args);
        } catch (\Throwable $th) {
            log_message('error', 'fund_request_imprest_send_notification (' . $mail_slug . '): ' . $th->getMessage());
        }
    }
}

/**
 * Called after every imprest transition - create/authorize/disburse/reject/
 * cancel.
 *
 * @param object $imprest
 * @return void
 */
function fund_request_imprest_notify_transition($imprest)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $already_notified = [];

    if (in_array($imprest->status, fund_request_imprest_pending_statuses(), true)) {
        $role_key = fund_request_imprest_role_for_status($imprest->status);
        $stage_label = fund_request_imprest_stage_label($imprest->status);

        foreach (fund_request_role_staff($role_key) as $staff) {
            $staff_id = (int) $staff['staffid'];
            if (isset($already_notified[$staff_id]) || $staff_id === (int) $imprest->requested_by) {
                continue;
            }
            $already_notified[$staff_id] = true;

            fund_request_imprest_send_notification(
                $staff_id,
                $staff['email'],
                $imprest,
                'not_fund_request_imprest_action_required',
                'fund_request_imprest_action_required',
                [$staff_id, $imprest->id, $stage_label]
            );
        }
    }

    $requester = $CI->staff_model->get($imprest->requested_by);
    $requester_id = (int) $imprest->requested_by;

    if ($requester && !empty($requester->email) && !isset($already_notified[$requester_id])) {
        if ($imprest->status === 'rejected') {
            fund_request_imprest_send_notification($requester_id, $requester->email, $imprest, 'not_fund_request_imprest_rejected', 'fund_request_imprest_rejected', [$imprest->id]);
        } elseif ($imprest->status === 'disbursed') {
            fund_request_imprest_send_notification($requester_id, $requester->email, $imprest, 'not_fund_request_imprest_disbursed', 'fund_request_imprest_disbursed', [$imprest->id]);
        }
    }
}

/**
 * Closing isn't a status this map's pending-statuses loop covers (it's the
 * terminal state AFTER disbursed) - a dedicated notification to everyone
 * who touched this imprest: the requesting Accountant plus both roles.
 *
 * @param object $imprest
 * @return void
 */
function fund_request_imprest_notify_closed($imprest)
{
    $CI = &get_instance();
    $CI->load->model('staff_model');

    $already_notified = [];

    $requester = $CI->staff_model->get($imprest->requested_by);
    $requester_id = (int) $imprest->requested_by;
    if ($requester && !empty($requester->email)) {
        $already_notified[$requester_id] = true;
        fund_request_imprest_send_notification($requester_id, $requester->email, $imprest, 'not_fund_request_imprest_closed', 'fund_request_imprest_closed', [$imprest->id]);
    }

    foreach (fund_request_imprest_all_role_staff() as $staff) {
        $staff_id = (int) $staff['staffid'];
        if (isset($already_notified[$staff_id])) {
            continue;
        }
        $already_notified[$staff_id] = true;

        fund_request_imprest_send_notification($staff_id, $staff['email'], $imprest, 'not_fund_request_imprest_closed', 'fund_request_imprest_closed', [$imprest->id]);
    }
}
