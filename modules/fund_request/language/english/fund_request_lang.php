<?php

$lang['fund_requests'] = 'Fund Requests';
$lang['fund_request_all_requests'] = 'All Requests';
$lang['fund_request_no_requests'] = 'No fund requests to show.';
$lang['fund_request_my_requests'] = 'My Requests';
$lang['fund_request_awaiting_my_action'] = 'Awaiting My Action';
$lang['fund_request_new_request'] = 'New Fund Request';
$lang['fund_request_settings'] = 'Fund Request Settings';

// Statuses
$lang['fund_request_status_pending_authorization'] = 'Pending Authorization';
$lang['fund_request_status_pending_approval'] = 'Pending Approval';
$lang['fund_request_status_pending_md_approval'] = 'Pending MD Approval';
$lang['fund_request_status_pending_disbursement'] = 'Pending Disbursement';
$lang['fund_request_status_disbursed'] = 'Disbursed';
$lang['fund_request_status_rejected'] = 'Rejected';
$lang['fund_request_status_cancelled'] = 'Cancelled';

// Roles
$lang['fund_request_role_operations_manager'] = 'Operations Manager';
$lang['fund_request_role_appointed_manager'] = 'Appointed Manager';
$lang['fund_request_role_md'] = 'MD';
$lang['fund_request_role_accountant'] = 'Accountant';

// Stage labels (used in "awaits your ___" notifications)
$lang['fund_request_stage_authorization'] = 'authorization';
$lang['fund_request_stage_approval'] = 'approval';
$lang['fund_request_stage_md_approval'] = 'MD approval';
$lang['fund_request_stage_disbursement'] = 'disbursement';

// Form
$lang['fund_request_title'] = 'Request';
$lang['fund_request_title_placeholder'] = 'A short title for what you\'re requesting funds for';
$lang['fund_request_purpose'] = 'Purpose';
$lang['fund_request_purpose_hint'] = 'Describe the issue this request aims to address.';
$lang['fund_request_solution'] = 'Detailed Solution and Expected Result';
$lang['fund_request_solution_hint'] = 'Explain the comprehensive plan for how this will be used and the anticipated outcome.';
$lang['fund_request_items'] = 'Detailed Cost';
$lang['fund_request_items_hint'] = 'Provide a breakdown of all necessary expenses.';
$lang['fund_request_item_name'] = 'Item/Service';
$lang['fund_request_item_description'] = 'Description';
$lang['fund_request_item_cost'] = 'Cost';
$lang['fund_request_add_item'] = 'Add Item';
$lang['fund_request_remove_item'] = 'Remove';
$lang['fund_request_total'] = 'Total';
$lang['fund_request_account_details'] = 'Account Details for Disbursement';
$lang['fund_request_account_name'] = 'Account Name';
$lang['fund_request_account_number'] = 'Account Number';
$lang['fund_request_bank_name'] = 'Bank Name';
$lang['fund_request_attachments'] = 'Attachments';
$lang['fund_request_attachments_hint'] = 'Attach any supporting documentation, if needed.';
$lang['fund_request_md_threshold_notice'] = 'Ensure you follow up your fund requests until it is approved and disbursed.';
$lang['fund_request_account_locked_notice'] = 'Account details are locked once a request has been authorized, to prevent an unreviewed change to where funds are sent. If these details are wrong, reject and resubmit the request.';

// Paystack account auto-verification
$lang['fund_request_account_verify_hint'] = 'Select the bank and enter the account number - the account name is verified automatically and cannot be typed in directly.';
$lang['fund_request_account_name_placeholder'] = 'Verified automatically once the account number is entered';
$lang['fund_request_loading_banks'] = 'Loading banks...';
$lang['fund_request_bank_list_unavailable'] = 'Could not load the bank list right now. Please try again shortly.';
$lang['fund_request_verifying_account'] = 'Verifying account...';
$lang['fund_request_account_verified'] = 'Account verified';
$lang['fund_request_account_verification_failed'] = 'Could not verify this account - check the account number and bank, then try again.';
$lang['fund_request_invalid_account_number'] = 'Enter a valid 10-digit account number and select a bank.';
$lang['fund_request_paystack_not_active'] = 'Account verification is currently unavailable - the Paystack payment gateway is not active. Enable it under Setup > Payment Gateways to turn this on.';
$lang['fund_request_paystack_key_missing'] = 'Account verification is currently unavailable - the Paystack payment gateway has no secret key configured.';

// Buttons / actions
$lang['fund_request_authorize'] = 'Authorize';
$lang['fund_request_approve'] = 'Approve';
$lang['fund_request_md_approve'] = 'MD Approve';
$lang['fund_request_disburse'] = 'Mark as Disbursed';
$lang['fund_request_reject'] = 'Reject';
$lang['fund_request_cancel_request'] = 'Cancel Request';
$lang['fund_request_submit_request'] = 'Submit Request';
$lang['fund_request_save_changes'] = 'Save Changes';
$lang['fund_request_view'] = 'View';
$lang['fund_request_edit'] = 'Edit';
$lang['fund_request_print_pdf'] = 'Print / Download PDF';
$lang['fund_request_comment_optional'] = 'Comment (optional)';
$lang['fund_request_rejection_reason'] = 'Reason for rejection';
$lang['fund_request_disbursement_reference'] = 'Disbursement reference';
$lang['fund_request_disbursement_note'] = 'Note (optional)';
$lang['fund_request_disbursement_receipt'] = 'Payment Receipt (optional)';
$lang['fund_request_disbursement_receipt_hint'] = 'Attach proof of payment (bank alert, receipt, teller confirmation) now if you have it - you can also add it afterward from this page.';
$lang['fund_request_payment_receipts'] = 'Payment Receipt(s)';
$lang['fund_request_upload_receipt'] = 'Upload Receipt';
$lang['fund_request_no_receipt_uploaded_yet'] = 'No payment receipt uploaded yet.';
$lang['fund_request_download'] = 'Download';
$lang['fund_request_receipt_log_suffix'] = 'payment receipt(s) uploaded';
$lang['fund_request_no_file_selected'] = 'Please choose a file to upload.';
$lang['fund_request_receipt_upload_too_large'] = 'The upload failed - the file is likely too large for this server to accept. Try a smaller photo/scan, or ask an administrator to raise the server\'s upload size limit (separate from the "Maximum attachment size" setting on this module\'s own Settings page - that one only applies once a file has already reached the server).';

// Comments
$lang['fund_request_comments'] = 'Comments';
$lang['fund_request_comment_placeholder'] = 'Add a comment...';
$lang['fund_request_add_comment'] = 'Add Comment';
$lang['fund_request_comment_required'] = 'Comment cannot be empty.';
$lang['fund_request_comment_added_success'] = 'Comment added.';
$lang['fund_request_no_comments_yet'] = 'No comments yet.';
$lang['not_fund_request_comment_added'] = 'A new comment was added to a fund request you have a stake in.';

// Alerts
$lang['fund_request_created_success'] = 'Fund request submitted successfully.';
$lang['fund_request_created_failed'] = 'Could not submit this fund request. Please check the form and try again.';
$lang['fund_request_updated_success'] = 'Fund request updated successfully.';
$lang['fund_request_action_success'] = 'Action completed successfully.';
$lang['fund_request_action_failed'] = 'This action could not be completed - the request may have already moved on, or you may no longer be eligible to act on it.';
$lang['fund_request_not_found'] = 'Fund request not found, or you do not have permission to view it.';
$lang['fund_request_rejection_reason_required'] = 'A reason is required to reject a fund request.';
$lang['fund_request_cancelled_success'] = 'Fund request cancelled.';
$lang['fund_request_deleted_success'] = 'Fund request deleted.';
$lang['fund_request_delete_not_allowed'] = 'Only cancelled or rejected requests can be deleted.';

// In-app (bell icon) notification descriptions - rendered via _l() at
// display time (application/views/admin/includes/notifications.php), so
// these keys must exist or the raw key string shows up in the dropdown
// verbatim. These 4 were missing entirely until now - a pre-existing bug
// from when the notification system was built, only surfaced while
// adding the 2 new hold/unhold ones below.
$lang['not_fund_request_action_required'] = 'A fund request awaits your action.';
$lang['not_fund_request_rejected'] = 'A fund request was rejected.';
$lang['not_fund_request_disbursed'] = 'A fund request has been disbursed.';
$lang['not_fund_request_status_update'] = 'A fund request status has been updated.';
$lang['not_fund_request_blocked'] = 'A fund request has been placed on hold by the MD.';
$lang['not_fund_request_unblocked'] = 'A fund request hold has been released.';

// Activity log entries for the 3 forward-transition actions (see
// fund_request_action_label()) - what the actor DID, not what status the
// request moved to.
$lang['fund_request_activity_authorized'] = 'Authorized';
$lang['fund_request_activity_approved'] = 'Approved';
$lang['fund_request_activity_md_approved'] = 'MD Approved';

// Status tracker - not-yet-done step labels (current or future). "Awaiting
// Manager Approval", not just "Awaiting Approval", to read distinctly from
// "Awaiting MD Approval" right below it.
$lang['fund_request_awaiting_authorization'] = 'Awaiting Authorization';
$lang['fund_request_awaiting_approval'] = 'Awaiting Manager Approval';
$lang['fund_request_awaiting_md_approval'] = 'Awaiting MD Approval';
$lang['fund_request_awaiting_disbursement'] = 'Awaiting Disbursement';

// Detail page
$lang['fund_request_reference'] = 'Reference';
$lang['fund_request_requested_by'] = 'Requested By';
$lang['fund_request_status'] = 'Status';
$lang['fund_request_date_submitted'] = 'Date Submitted';
$lang['fund_request_activity_log'] = 'Activity Log';
$lang['fund_request_blocked_self_approval'] = 'You submitted this request, so you cannot also act on it - a different %s must act.';
$lang['fund_request_stage_deadlocked'] = 'No active staff member is currently assigned to the %s role. Please contact an administrator to assign one via Fund Request Settings.';
$lang['fund_request_or'] = 'or';
$lang['fund_request_md_not_required_badge'] = 'Not required - below approval threshold';
$lang['fund_request_md_approve_optional'] = 'MD Approve (Optional)';
$lang['fund_request_md_optional_hint'] = 'This request is at or below the approval threshold, so MD approval is optional and disbursement will not wait for it. You may still add your approval if you wish.';
$lang['fund_request_md_optional_approved'] = 'MD approval given (optional - below approval threshold)';

// MD hold (block/unblock)
$lang['fund_request_block'] = 'Place On Hold';
$lang['fund_request_block_hint'] = 'This freezes the request - nobody can act on it, including reject, until you (or another MD) unblock it.';
$lang['fund_request_block_reason_placeholder'] = 'Reason for the hold (required, shown to everyone with a stake in this request)';
$lang['fund_request_block_reason_required'] = 'A reason is required to place a fund request on hold.';
$lang['fund_request_unblock'] = 'Release Hold';
$lang['fund_request_unblock_comment_placeholder'] = 'Comment (optional)';
$lang['fund_request_on_hold_badge'] = 'ON HOLD';
$lang['fund_request_on_hold_banner_intro'] = 'This request is ON HOLD and cannot proceed until an MD releases it.';
$lang['fund_request_activity_blocked'] = 'Placed on hold';
$lang['fund_request_activity_unblocked'] = 'Hold released';

// Settings page
$lang['fund_request_settings_intro'] = 'Staff assigned below are the only people who can authorize, approve, MD-approve or disburse funds. This is independent of Setup &gt; Roles - an administrator who is not assigned here cannot approve or disburse funds through this module.';
$lang['fund_request_md_threshold'] = 'MD Approval Threshold';
$lang['fund_request_md_threshold_hint'] = 'Requests at or below this amount are approved by the Appointed Manager and can then be disbursed by the Accountant without MD approval. Requests above it skip the Appointed Manager and go from the Operations Manager straight to the MD. Changing this only affects requests submitted after the change.';
$lang['fund_request_md_can_disburse_hint'] = 'The MD may also disburse funds directly, as an optional alternative to the Accountant, on any request at the disbursement stage.';
$lang['fund_request_max_attachment_mb'] = 'Maximum attachment size (MB)';
$lang['fund_request_current_assignments'] = 'Current Role Assignments';
$lang['fund_request_assigned_staff'] = 'Assigned Staff';
$lang['fund_request_no_staff_assigned'] = 'No active staff assigned';
$lang['fund_request_role_no_staff_warning'] = 'No active staff assigned to %s - requests will stall at this stage until someone is assigned.';
$lang['fund_request_settings_saved'] = 'Fund request settings saved.';
$lang['fund_request_inactive_staff'] = 'inactive';

// PDF
$lang['fund_request_form_title'] = 'FUNDS REQUISITION FORM';
$lang['fund_request_signature_requested_by'] = 'REQUESTED BY';
$lang['fund_request_signature_authorized_by'] = 'AUTHORIZED BY';
$lang['fund_request_signature_approved_by'] = 'APPROVED BY';
$lang['fund_request_signature_md_approval'] = 'MD/CEO APPROVAL';
$lang['fund_request_signature_disbursed_by'] = 'DISBURSED BY ACCOUNTANT';
$lang['fund_request_signature_name'] = 'NAME';
$lang['fund_request_signature_designation'] = 'DESIGNATION';
$lang['fund_request_signature_signature'] = 'SIGNATURE';
$lang['fund_request_signature_date'] = 'DATE';
$lang['fund_request_electronically_approved_by'] = 'Approved electronically by %s on %s';
$lang['fund_request_rejected_stamp'] = 'REJECTED at %s stage: %s';
$lang['fund_request_cancelled_stamp'] = 'CANCELLED by the requester';

// Part payments (v1.0.8)
$lang['fund_request_status_part_disbursed'] = 'Part Disbursed';
$lang['fund_request_part_disbursed_filter'] = 'Part Disbursed';
$lang['fund_request_paid_of'] = '%s paid of %s';
$lang['fund_request_optional'] = 'optional';
$lang['fund_request_schedule_title'] = 'Payment Schedule';
$lang['fund_request_schedule_hint'] = 'Optional. If the money will be paid in stages, list the stages here. The stages must add up to the total of the request. Approvers approve the schedule together with the request.';
$lang['fund_request_schedule_stage'] = 'Stage';
$lang['fund_request_schedule_when'] = 'When';
$lang['fund_request_schedule_add'] = 'Add stage';
$lang['fund_request_schedule_mismatch'] = 'The payment schedule must add up to the total of the request. Please correct the stages or remove them.';
$lang['fund_request_schedule_state_paid'] = 'Paid';
$lang['fund_request_schedule_state_part'] = 'Part paid';
$lang['fund_request_schedule_state_due'] = 'Not yet paid';
$lang['fund_request_next_stage'] = 'Next stage: %s, %s still to pay.';
$lang['fund_request_payments_title'] = 'Payments';
$lang['fund_request_payments_total'] = 'Total paid';
$lang['fund_request_payment_date'] = 'Date paid';
$lang['fund_request_payment_reference'] = 'Reference';
$lang['fund_request_payment_paid_by'] = 'Paid by';
$lang['fund_request_payment_amount'] = 'Amount';
$lang['fund_request_payment_amount_hint'] = 'Leave as it is to pay the whole balance, or type a smaller amount to pay part of it.';
$lang['fund_request_balance_left'] = 'Balance left';
$lang['fund_request_record_payment'] = 'Record Payment';
$lang['fund_request_payment_recorded'] = 'Payment recorded. Balance left: %s.';
$lang['fund_request_cannot_reject_after_payment'] = 'This request can no longer be rejected because a payment has been made. Only the MD can close the unpaid balance.';
$lang['fund_request_pay_err_not_allowed'] = 'You cannot record a payment on this request.';
$lang['fund_request_pay_err_blocked'] = 'This payment cannot be recorded yet.';
$lang['fund_request_pay_err_amount_required'] = 'Enter an amount greater than zero.';
$lang['fund_request_pay_err_amount_too_high'] = 'The amount is more than the balance still to be paid.';
$lang['fund_request_pay_err_reference_required'] = 'Enter a payment reference.';
$lang['fund_request_pay_err_schedule_note_required'] = 'This is more than the next scheduled stage. Please write a note to say why.';
$lang['fund_request_pay_err_failed'] = 'The payment could not be saved. Refresh the page and try again.';
$lang['fund_request_close_balance'] = 'Close Unpaid Balance';
$lang['fund_request_close_balance_hint'] = 'Only the MD can do this. The unpaid balance of %s will be closed and the request will count as Disbursed. This cannot be undone.';
$lang['fund_request_close_balance_reason'] = 'Reason for closing the balance';
$lang['fund_request_balance_closed'] = 'The unpaid balance has been closed.';
$lang['fund_request_balance_closed_label'] = 'Unpaid balance closed';
$lang['fund_request_close_err_not_allowed'] = 'You cannot close the balance of this request.';
$lang['fund_request_close_err_reason_required'] = 'Write a reason for closing the balance.';
$lang['fund_request_close_err_failed'] = 'The balance could not be closed. Refresh the page and try again.';
$lang['fund_request_activity_part_payment'] = 'Part payment recorded';
$lang['fund_request_activity_balance_closed'] = 'Unpaid balance closed';
$lang['not_fund_request_part_paid'] = 'A payment was made on a fund request.';
$lang['not_fund_request_balance_closed'] = 'The unpaid balance of a fund request was closed.';
$lang['not_fund_request_balance_stale'] = 'A part-paid fund request has had no payment for some time.';
$lang['fund_request_stale_days'] = 'Remind about unpaid balances after (days)';
$lang['fund_request_stale_days_hint'] = 'If a part-paid request gets no new payment for this many days, the Accountant and the MD are reminded.';

// Approval route above the threshold (v1.0.9)
$lang['fund_request_external_badge'] = 'Not required - approved before this request';
$lang['fund_request_raised_from_md_note'] = 'Raised automatically from an active loan that has not been paid yet; the MD/CEO approves it here, then it goes to payment';
$lang['fund_request_raised_from_note'] = 'Raised automatically for money that is already approved, so it goes straight to payment';
$lang['fund_request_am_skipped_badge'] = 'Not required - above approval limit, MD approves';

// Search on the requests list (1.1.1)
$lang['fund_request_search_placeholder'] = 'Search by reference, title, purpose, name, account, item or amount';
$lang['fund_request_search_any'] = 'Any status';
$lang['fund_request_search_anyone'] = 'Anyone';
$lang['fund_request_search_from'] = 'Submitted from';
$lang['fund_request_search_to'] = 'Submitted to';
$lang['fund_request_search_min'] = 'Min amount';
$lang['fund_request_search_max'] = 'Max amount';
$lang['fund_request_search_button'] = 'Search';
$lang['fund_request_search_clear'] = 'Clear search';
$lang['fund_request_search_count'] = '%s found';
$lang['fund_request_search_none'] = 'No fund requests match your search.';
