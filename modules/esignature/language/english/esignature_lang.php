<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['esignature']                          = 'E-Signature';
$lang['esignature_documents']                = 'Documents';
$lang['esignature_new_document']             = 'New Document';
$lang['esignature_templates']                = 'Templates';
$lang['esignature_new_template']             = 'New Template';
$lang['esignature_edit_template']            = 'Edit Template';
$lang['esignature_permission_templates']     = 'Manage Templates';

// Document fields & options
$lang['esignature_title']                    = 'Document Title';
$lang['esignature_subject']                  = 'Email Subject';
$lang['esignature_message']                  = 'Message to Signers';
$lang['esignature_source']                   = 'Document Source';
$lang['esignature_source_upload']            = 'Upload PDF';
$lang['esignature_source_html_template']     = 'From HTML Contract Template';
$lang['esignature_source_pdf_template']      = 'From PDF Template';
$lang['esignature_pdf_file']                 = 'PDF File';
$lang['esignature_select_template']          = 'Select Template';
$lang['esignature_related_to']               = 'Link to CRM Record (Optional)';
$lang['esignature_rel_none']                 = 'None';
$lang['esignature_rel_customer']             = 'Customer';
$lang['esignature_rel_project']              = 'Project';
$lang['esignature_rel_lead']                 = 'Lead';
$lang['esignature_signers']                  = 'Signers (up to 10)';
$lang['esignature_add_signer']               = 'Add Signer';
$lang['esignature_signer_name']              = 'Signer Name';
$lang['esignature_signer_email']             = 'Signer Email';
$lang['esignature_signer_source']            = 'Pick From';
$lang['esignature_source_custom']            = 'Custom Name & Email';
$lang['esignature_source_contact']           = 'Customer Contact';
$lang['esignature_source_staff']             = 'Staff Member';
$lang['esignature_signing_order']            = 'Enable Signing Order (Signer 2 waits for Signer 1)';
$lang['esignature_require_access_code']      = 'Require Email Access Code (locks after 5 wrong attempts)';
$lang['esignature_require_consent']          = 'Require "I agree to sign electronically" checkbox';
$lang['esignature_expires_at']               = 'Expiry Date';
$lang['esignature_reminder_days']            = 'Automatic Reminder Every (Days)';
$lang['esignature_reminder_days_help']       = 'Leave blank or 0 to disable automatic cron reminders.';

// Statuses
$lang['esignature_status_draft']             = 'Draft';
$lang['esignature_status_sent']              = 'Sent';
$lang['esignature_status_in_progress']       = 'In Progress';
$lang['esignature_status_completed']         = 'Completed';
$lang['esignature_status_declined']          = 'Declined';
$lang['esignature_status_expired']           = 'Expired';
$lang['esignature_status_cancelled']         = 'Cancelled';
$lang['esignature_signer_waiting']           = 'Waiting Turn';
$lang['esignature_signer_pending']           = 'Pending';
$lang['esignature_signer_opened']            = 'Opened';
$lang['esignature_signer_signed']            = 'Signed';
$lang['esignature_signer_declined']          = 'Declined';
$lang['esignature_signer_locked']            = 'Locked (5 failed codes)';

// Designer & Field types
$lang['esignature_design_fields']            = 'Place Signature Fields';
$lang['esignature_field_signature']          = 'Signature';
$lang['esignature_field_initials']           = 'Initials';
$lang['esignature_field_date']               = 'Date (Auto)';
$lang['esignature_field_name']               = 'Full Name';
$lang['esignature_field_text']               = 'Text';
$lang['esignature_field_checkbox']           = 'Checkbox';
$lang['esignature_field_required']           = 'Required';
$lang['esignature_field_optional']           = 'Optional';
$lang['esignature_save_draft']               = 'Save Draft';
$lang['esignature_send_document']            = 'Save & Send Document';
$lang['esignature_raster_notice']            = 'This PDF uses modern compression (PDF 1.5+) and will be shown and signed using high-resolution page images.';

// Status page & actions
$lang['esignature_status_page']              = 'Document Status & Audit';
$lang['esignature_activity_log']             = 'Activity Log';
$lang['esignature_remind_signer']            = 'Remind';
$lang['esignature_resend_new_link']          = 'Resend New Link';
$lang['esignature_copy_link']                = 'Copy Link';
$lang['esignature_link_copied']              = 'Signing link copied to clipboard.';
$lang['esignature_cancel_document']          = 'Cancel Document';
$lang['esignature_cancel_confirm']           = 'Cancelling stops every signing link immediately. Continue?';
$lang['esignature_download_original']        = 'Download Original PDF';
$lang['esignature_download_signed']          = 'Download Signed PDF + Certificate';
$lang['esignature_integrity_ok']             = 'File Integrity Verified (SHA-256 matches stored record)';
$lang['esignature_integrity_tampered']       = 'WARNING: Stored file has changed or is missing since it was saved!';
$lang['esignature_copied_to_rel']            = 'Signed PDF saved to %s files.';

// Public signing
$lang['esignature_public_title']             = 'Review & Sign Document';
$lang['esignature_agree_electronic']         = 'I agree to sign this document electronically and understand my electronic signature carries the same weight as a handwritten signature in this workflow.';
$lang['esignature_finish_signing']           = 'Finish';
$lang['esignature_decline_signing']          = 'Decline';
$lang['esignature_decline_reason']           = 'Reason for declining';
$lang['esignature_access_code_prompt']       = 'Enter the 6-digit access code sent to your email';
$lang['esignature_send_access_code']         = 'Send Access Code';
$lang['esignature_verify_access_code']       = 'Verify Code';
$lang['esignature_draw_signature']           = 'Draw';
$lang['esignature_type_signature']           = 'Type';
$lang['esignature_upload_signature']         = 'Upload';
$lang['esignature_next_field']               = 'Next Required Field';

// Errors & messages
$lang['esignature_err_encrypted_pdf']        = 'Password-protected or encrypted PDFs cannot be used. Please remove password protection and upload again.';
$lang['esignature_err_invalid_pdf']          = 'Please upload a valid PDF file.';
$lang['esignature_err_max_signers']          = 'A document can have at most 10 signers.';
$lang['esignature_err_min_signers']          = 'Please add at least one signer with a valid name and email.';
$lang['esignature_err_no_fields']            = 'Please place at least one field on the document before sending.';
$lang['esignature_err_link_invalid']         = 'This signing link is invalid, expired, cancelled, or no longer active.';
$lang['esignature_err_locked']               = 'Too many incorrect access codes. This link has been locked. Please ask the sender for a new link.';
$lang['esignature_err_wait_turn']            = 'It is not your turn to sign yet. You will receive an email once previous signers complete.';
$lang['esignature_msg_signed_done']          = 'Thank you! Your signature has been recorded.';
$lang['esignature_msg_declined_done']        = 'You have declined to sign this document.';
