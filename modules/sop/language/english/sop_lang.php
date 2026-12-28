<?php

defined('BASEPATH') or exit('No direct script access allowed');

// Module / menu
$lang['sops'] = 'SOPs';
$lang['sop_browse'] = 'All SOPs';
$lang['sop_my_documents'] = 'My SOPs';
$lang['sop_pending_my_approval'] = 'Pending My Approval';
$lang['sop_new'] = 'New SOP';
$lang['sop_edit'] = 'Edit SOP';
$lang['sop_compliance_dashboard'] = 'Compliance Dashboard';
$lang['sop_settings'] = 'SOP Settings';
$lang['sop_not_found'] = 'SOP not found, or you do not have permission to view it.';

// Generic actions/results
$lang['sop_action_success'] = 'Done.';
$lang['sop_action_failed'] = 'This action could not be completed - the SOP may have already moved on, or you may no longer be eligible to act on it.';
$lang['sop_created_success'] = 'SOP created successfully.';
$lang['sop_updated_success'] = 'SOP updated successfully.';
$lang['sop_deleted_success'] = 'SOP deleted successfully.';
$lang['sop_acknowledged_success'] = 'Thank you - your acknowledgment has been recorded.';
$lang['sop_category_in_use'] = 'This category is still used by one or more SOPs and cannot be deleted.';
$lang['sop_settings_saved'] = 'Settings saved successfully.';

// Statuses
$lang['sop_status_draft'] = 'Draft';
$lang['sop_status_pending_review'] = 'Pending Review';
$lang['sop_status_published'] = 'Published';
$lang['sop_status_rejected'] = 'Rejected';

// Activity log entries - what the actor DID (matches fund_request's own
// fix: log the action taken, not the resulting status)
$lang['sop_submitted_for_review_log'] = 'Submitted for review';
$lang['sop_revision_started_log'] = 'Revision started - back to Pending Review';
$lang['sop_reverted_to_published_log'] = 'Revision rejected - reverted to the last published version';

// Self-approval block
$lang['sop_blocked_self_approval'] = 'You authored this SOP, so you cannot also approve or reject it - a different department approver must act.';
$lang['sop_deadlocked'] = 'No active approver is currently assigned to this SOP\'s department. Please contact an administrator to assign one via SOP Settings.';

// Form fields
$lang['sop_title_field'] = 'Title';
$lang['sop_department'] = 'Department';
$lang['sop_category'] = 'Category';
$lang['sop_content'] = 'Content';
$lang['sop_version'] = 'Version';
$lang['sop_author'] = 'Author';
$lang['sop_status'] = 'Status';
$lang['sop_date_created'] = 'Created';
$lang['sop_date_updated'] = 'Last Updated';
$lang['sop_requires_acknowledgment'] = 'Requires acknowledgment';
$lang['sop_requires_acknowledgment_hint'] = 'Staff in scope must explicitly click "I have read and understood this" before it counts as done.';
$lang['sop_applies_to_all_staff'] = 'Applies to all staff (company-wide policy)';
$lang['sop_applies_to_all_staff_hint'] = 'By default an SOP is only relevant to its own department\'s staff. Check this for policies that apply company-wide.';
$lang['sop_select_department_first'] = 'Select a department first';

// Buttons
$lang['sop_save_draft'] = 'Save Draft';
$lang['sop_submit_for_review'] = 'Submit for Review';
$lang['sop_submit_revision'] = 'Submit Revision for Review';
$lang['sop_start_revision'] = 'Edit (Start Revision)';
$lang['sop_edit_button'] = 'Edit';
$lang['sop_delete'] = 'Delete';
$lang['sop_approve'] = 'Approve';
$lang['sop_reject'] = 'Reject';
$lang['sop_rejection_reason'] = 'Reason for rejection';
$lang['sop_rejection_reason_required'] = 'A rejection reason is required.';
$lang['sop_comment_optional'] = 'Comment (optional)';
$lang['sop_acknowledge_button'] = 'I have read and understood this';
$lang['sop_already_acknowledged'] = 'You have acknowledged this version.';

// List / filters
$lang['sop_all_departments'] = 'All Departments';
$lang['sop_all_categories'] = 'All Categories';
$lang['sop_all_statuses'] = 'All Statuses';
$lang['sop_filter'] = 'Filter';
$lang['sop_no_documents_found'] = 'No SOPs found.';
$lang['sop_search_placeholder'] = 'Search title or content...';
$lang['sop_search_button'] = 'Search';
$lang['sop_search_clear'] = 'Clear';
$lang['sop_requires_ack_badge'] = 'Ack. Required';

// Detail page
$lang['sop_version_history'] = 'Version History';
$lang['sop_no_versions'] = 'No published versions yet.';
$lang['sop_activity_log'] = 'Activity Log';
$lang['sop_no_activity_yet'] = 'No activity yet.';
$lang['sop_attachments'] = 'Attachments';
$lang['sop_no_attachments'] = 'No attachments.';
$lang['sop_upload_attachments'] = 'Add Attachments';
$lang['sop_download'] = 'Download';
$lang['sop_rejected_banner'] = 'This SOP was rejected';
$lang['sop_published_by'] = 'Published by %s on %s';

// Compliance dashboard
$lang['sop_compliance_completion'] = 'Completion';
$lang['sop_compliance_view_gaps'] = 'View who hasn\'t acknowledged';
$lang['sop_compliance_no_documents'] = 'No SOPs currently require acknowledgment in your scope.';
$lang['sop_compliance_gaps_title'] = 'Staff who have not yet acknowledged';
$lang['sop_compliance_all_acknowledged'] = 'Everyone in scope has acknowledged this version.';
$lang['sop_compliance_back'] = 'Back to Compliance Dashboard';

// Settings page
$lang['sop_settings_intro'] = 'Categories are organized by department. Department approvers are the only staff who can approve or reject SOPs submitted for that department - this is independent of Setup &gt; Roles.';
$lang['sop_categories'] = 'Categories';
$lang['sop_category_name'] = 'Category name';
$lang['sop_category_description'] = 'Description (optional)';
$lang['sop_add_category'] = 'Add Category';
$lang['sop_no_categories_yet'] = 'No categories yet for this department.';
$lang['sop_department_approvers'] = 'Department Approvers';
$lang['sop_no_staff_assigned'] = 'No active staff assigned';
$lang['sop_no_approvers_warning'] = 'No approver assigned - SOPs submitted for this department can never leave Pending Review until one is assigned.';
$lang['sop_max_attachment_mb'] = 'Maximum attachment size (MB)';
$lang['sop_save_changes'] = 'Save Changes';
$lang['sop_inactive_staff'] = 'inactive';
$lang['sop_inactive_category'] = 'inactive';

// In-app notification descriptions (bell dropdown)
$lang['not_sop_action_required'] = 'An SOP awaits your review.';
$lang['not_sop_published'] = 'Your SOP has been published.';
$lang['not_sop_acknowledgment_required'] = 'An SOP requires your acknowledgment.';
$lang['not_sop_rejected'] = 'Your SOP submission was rejected.';

$lang['sop_user_guides'] = 'CRM User Guides';
$lang['sop_user_guides_hint'] = 'Step-by-step guides to using the CRM and its modules. The company\'s own procedures (SOPs) are under All SOPs.';

// 1.0.5 - SOP numbers and review dates
$lang['sop_number_label'] = 'SOP No.';
$lang['sop_number_auto'] = 'Given by the system when you save';
$lang['sop_number_admin_hint'] = 'Given by the system. Only an administrator can change it, for example to keep a number the SOP already had on paper. It must be unique.';
$lang['sop_number_prefix_sop'] = 'Number prefix for SOPs';
$lang['sop_number_prefix_guide'] = 'Number prefix for CRM user guides';
$lang['sop_number_prefix_hint'] = 'Numbers look like TCRE-SOP-001. Changing a prefix affects new documents only; numbers already given stay as they are.';
$lang['sop_last_reviewed'] = 'Last reviewed';
$lang['sop_next_review'] = 'Next review';
$lang['sop_next_review_hint'] = 'The date by which this SOP must be reviewed again. It starts at 12 months. When an approver approves the SOP it also counts as a review.';
$lang['sop_review_due_tag'] = 'Due soon';
$lang['sop_review_overdue_tag'] = 'Overdue';
$lang['sop_reviews_due'] = 'Reviews due';
$lang['sop_reviews_due_hint'] = 'Published SOPs whose review is due within 30 days or already overdue. Open each one and record that it was reviewed, or edit it to start a revision.';
$lang['sop_record_review'] = 'Record a review';
$lang['sop_record_review_hint'] = 'If the SOP was read and is still correct, record it here and the next review date moves on. If it needs changes, edit it instead.';
$lang['sop_review_note_ph'] = 'What was checked, for example: read with the Secretary, no change';
$lang['sop_review_confirm'] = 'Record that this SOP was reviewed with no changes?';
$lang['sop_review_btn'] = 'Reviewed, no change';
$lang['sop_review_log'] = 'Approvals and reviews';
$lang['sop_review_outcome_approved'] = 'Approved';
$lang['sop_review_outcome_no_change'] = 'Reviewed, no change';
$lang['sop_review_logged'] = 'Reviewed, no change';
$lang['sop_review_recorded'] = 'Review recorded. The next review is due on %s.';
$lang['sop_review_failed_not_allowed'] = 'You cannot record a review for this SOP.';
$lang['sop_review_failed_note_required'] = 'Say what was checked (at least 5 characters).';
$lang['sop_review_failed_date_past'] = 'The next review date must be in the future.';
$lang['not_sop_review_due'] = 'An SOP review is due.';
$lang['sop_published_col'] = 'Published';
