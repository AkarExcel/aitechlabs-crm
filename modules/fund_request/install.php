<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once(__DIR__ . '/helpers/fund_request_helper.php');
require_once(__DIR__ . '/helpers/fund_request_imprest_helper.php');

$CI = &get_instance();
$db_prefix = db_prefix();
$char_set  = $CI->db->char_set;

/**
 * tblfund_requests - the main record. requested_by is ON DELETE RESTRICT
 * deliberately: a money ledger must survive a staff deletion (deactivate
 * the staff member instead of deleting them if they have requests).
 */
$table = $db_prefix . 'fund_requests';
if (!$CI->db->table_exists($table)) {
    $staff_table = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `reference_no` varchar(32) NOT NULL,
            `title` varchar(255) NOT NULL,
            `purpose` text NULL,
            `solution` text NULL,
            `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
            `currency` int NOT NULL DEFAULT 1,
            `md_threshold_snapshot` decimal(15,2) NOT NULL DEFAULT 0.00,
            `md_approval_required` tinyint(1) NOT NULL DEFAULT 1,
            `status` varchar(30) NOT NULL DEFAULT 'pending_authorization',
            `requested_by` int NOT NULL,
            `account_name` varchar(191) NULL,
            `account_number` varchar(50) NULL,
            `bank_name` varchar(150) NULL,
            `bank_code` varchar(20) NULL,
            `disbursement_reference` varchar(100) NULL,
            `disbursement_note` text NULL,
            `rejection_reason` text NULL,
            `rejected_stage` varchar(30) NULL,
            `blocked` tinyint(1) NOT NULL DEFAULT 0,
            `blocked_reason` text NULL,
            `blocked_by` int NULL,
            `blocked_at` datetime NULL,
            `date_created` datetime NOT NULL,
            `date_updated` datetime NULL,
            `disbursed_at` datetime NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "fund_requests_reference_no` (`reference_no`),
            KEY `idx_" . $db_prefix . "fund_requests_status` (`status`),
            KEY `idx_" . $db_prefix . "fund_requests_requested_by` (`requested_by`),
            CONSTRAINT `fk_" . $db_prefix . "fund_requests_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `$staff_table` (`staffid`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblfund_request_items - the cost breakdown line items (paper form's
 * "Detailed cost" table). total_amount on the parent row is always
 * recomputed server-side from these, never trusted from posted input.
 */
$table = $db_prefix . 'fund_request_items';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_requests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `fund_request_id` int NOT NULL,
            `item_order` int NOT NULL DEFAULT 0,
            `item_name` varchar(255) NOT NULL,
            `description` text NULL,
            `cost` decimal(15,2) NOT NULL DEFAULT 0.00,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_request_items_fund_request_id` (`fund_request_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_request_items_fund_request_id` FOREIGN KEY (`fund_request_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblfund_request_role_staff - THE authority table. Whether a staff member
 * can authorize/approve/md_approve/disburse is decided SOLELY by a live
 * row-exists check against this table (see fund_request_is_role_holder()
 * in helpers/fund_request_helper.php) - never via staff_can()/is_admin(),
 * since Perfex admin-flagged staff otherwise bypass every capability
 * check, which would be a serious hole in a money workflow. staff_id is
 * ON DELETE CASCADE deliberately: an offboarded staffer must lose stage
 * authority immediately, the opposite of fund_requests.requested_by above.
 */
$table = $db_prefix . 'fund_request_role_staff';
if (!$CI->db->table_exists($table)) {
    $staff_table = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `role_key` varchar(30) NOT NULL,
            `staff_id` int NOT NULL,
            `assigned_by` int NULL,
            `date_assigned` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "fund_request_role_staff_role_staff` (`role_key`, `staff_id`),
            KEY `idx_" . $db_prefix . "fund_request_role_staff_staff_id` (`staff_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_request_role_staff_staff_id` FOREIGN KEY (`staff_id`) REFERENCES `$staff_table` (`staffid`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblfund_request_activity_log - the structured audit trail AND the sole
 * source the PDF's 5-column signature block reads from (staff_name /
 * staff_designation are point-in-time SNAPSHOTS, so a printed form from
 * last year keeps showing the designation the approver held back then,
 * even after a promotion or offboarding).
 */
$table = $db_prefix . 'fund_request_activity_log';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_requests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `fund_request_id` int NOT NULL,
            `action` varchar(40) NOT NULL,
            `stage` varchar(30) NULL,
            `staff_id` int NULL,
            `staff_name` varchar(191) NOT NULL,
            `staff_designation` varchar(191) NULL,
            `description` text NULL,
            `additional_data` text NULL,
            `date` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_request_activity_log_frid_action` (`fund_request_id`, `action`),
            CONSTRAINT `fk_" . $db_prefix . "fund_request_activity_log_fund_request_id` FOREIGN KEY (`fund_request_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblfund_request_attachments - metadata only; file_name is always a
 * basename, never a path (see fund_request_handle_attachments() and
 * Fund_request::download_attachment()).
 */
$table = $db_prefix . 'fund_request_attachments';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_requests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `fund_request_id` int NOT NULL,
            `file_name` varchar(255) NOT NULL,
            `filetype` varchar(100) NULL,
            `filesize` int NULL,
            `category` varchar(20) NOT NULL DEFAULT 'general',
            `uploaded_by` int NOT NULL,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_request_attachments_fund_request_id` (`fund_request_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_request_attachments_fund_request_id` FOREIGN KEY (`fund_request_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblfund_request_comments - a free-form discussion thread, deliberately
 * separate from tblfund_request_activity_log: the activity log is a
 * structured, action-only audit trail (and the PDF signature block reads
 * straight from it), while comments are open conversation from anyone who
 * can view the request. staff_name is a point-in-time SNAPSHOT, same
 * reasoning as the activity log's.
 */
$table = $db_prefix . 'fund_request_comments';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_requests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `fund_request_id` int NOT NULL,
            `staff_id` int NOT NULL,
            `staff_name` varchar(191) NOT NULL,
            `comment` text NOT NULL,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_request_comments_fund_request_id` (`fund_request_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_request_comments_fund_request_id` FOREIGN KEY (`fund_request_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * Imprest tables - see helpers/fund_request_imprest_helper.php's own
 * top-of-file docblock for the full design rationale. Same guarded
 * CREATE TABLE convention as everything above; also created via
 * migrations/106_version_106.php for installs that already had the
 * fund_request module active before this feature was added.
 */
$table = $db_prefix . 'fund_imprests';
if (!$CI->db->table_exists($table)) {
    $staff_table = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `reference_no` varchar(32) NOT NULL,
            `title` varchar(255) NOT NULL,
            `note` text NULL,
            `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
            `amount_accounted` decimal(15,2) NOT NULL DEFAULT 0.00,
            `currency` int NOT NULL DEFAULT 1,
            `status` varchar(30) NOT NULL DEFAULT 'pending_authorization',
            `requested_by` int NOT NULL,
            `account_name` varchar(191) NULL,
            `account_number` varchar(50) NULL,
            `bank_name` varchar(150) NULL,
            `bank_code` varchar(20) NULL,
            `disbursement_reference` varchar(100) NULL,
            `disbursement_note` text NULL,
            `rejection_reason` text NULL,
            `rejected_stage` varchar(30) NULL,
            `date_created` datetime NOT NULL,
            `date_updated` datetime NULL,
            `disbursed_at` datetime NULL,
            `closed_at` datetime NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "fund_imprests_reference_no` (`reference_no`),
            KEY `idx_" . $db_prefix . "fund_imprests_status` (`status`),
            KEY `idx_" . $db_prefix . "fund_imprests_requested_by` (`requested_by`),
            CONSTRAINT `fk_" . $db_prefix . "fund_imprests_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `$staff_table` (`staffid`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

$table = $db_prefix . 'fund_imprest_items';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_imprests';
    $fund_requests_table = $db_prefix . 'fund_requests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `imprest_id` int NOT NULL,
            `item_type` varchar(10) NOT NULL DEFAULT 'misc',
            `fund_request_id` int NULL,
            `description` text NULL,
            `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
            `item_order` int NOT NULL DEFAULT 0,
            `retired` tinyint(1) NOT NULL DEFAULT 0,
            `retired_at` datetime NULL,
            `retired_by` int NULL,
            `retirement_note` text NULL,
            `date_created` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_imprest_items_imprest_id` (`imprest_id`),
            KEY `idx_" . $db_prefix . "fund_imprest_items_fund_request_id` (`fund_request_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_imprest_items_imprest_id` FOREIGN KEY (`imprest_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "fund_imprest_items_fund_request_id` FOREIGN KEY (`fund_request_id`) REFERENCES `$fund_requests_table` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

$table = $db_prefix . 'fund_imprest_attachments';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_imprests';
    $items_table = $db_prefix . 'fund_imprest_items';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `imprest_id` int NOT NULL,
            `imprest_item_id` int NULL,
            `file_name` varchar(255) NOT NULL,
            `filetype` varchar(100) NULL,
            `filesize` int NULL,
            `category` varchar(20) NOT NULL DEFAULT 'general',
            `uploaded_by` int NOT NULL,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_imprest_attachments_imprest_id` (`imprest_id`),
            CONSTRAINT `fk_" . $db_prefix . "fund_imprest_attachments_imprest_id` FOREIGN KEY (`imprest_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "fund_imprest_attachments_imprest_item_id` FOREIGN KEY (`imprest_item_id`) REFERENCES `$items_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

$table = $db_prefix . 'fund_imprest_activity_log';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'fund_imprests';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `imprest_id` int NOT NULL,
            `action` varchar(40) NOT NULL,
            `stage` varchar(30) NULL,
            `staff_id` int NULL,
            `staff_name` varchar(191) NOT NULL,
            `staff_designation` varchar(191) NULL,
            `description` text NULL,
            `additional_data` text NULL,
            `date` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "fund_imprest_activity_log_imprest_id_action` (`imprest_id`, `action`),
            CONSTRAINT `fk_" . $db_prefix . "fund_imprest_activity_log_imprest_id` FOREIGN KEY (`imprest_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

if (!is_dir(FUND_REQUEST_UPLOAD_FOLDER . '/imprest')) {
    mkdir(FUND_REQUEST_UPLOAD_FOLDER . '/imprest', 0755, true);
}

// Options
add_option('fund_request_md_threshold', '50000');
add_option('fund_request_max_attachment_mb', '10');
add_option('fund_request_paystack_banks_cache', '');
add_option('fund_request_paystack_banks_cache_time', '0');

// Upload folder + a hard Deny-from-all guard - modules/ sits under the web
// root, and these attachments can include bank details/quotations, so the
// folder must never be directly browsable/fetchable by URL guessing.
if (!is_dir(FUND_REQUEST_UPLOAD_FOLDER)) {
    mkdir(FUND_REQUEST_UPLOAD_FOLDER, 0755, true);
}
if (!file_exists(FUND_REQUEST_UPLOAD_FOLDER . '/index.html')) {
    file_put_contents(FUND_REQUEST_UPLOAD_FOLDER . '/index.html', '');
}
if (!file_exists(FUND_REQUEST_UPLOAD_FOLDER . '/.htaccess')) {
    file_put_contents(FUND_REQUEST_UPLOAD_FOLDER . '/.htaccess', "Order deny,allow\nDeny from all\n");
}

// Email templates
$CI->load->model('emails_model');

$templates = [
    [
        'type' => 'staff',
        'slug' => 'fund_request_action_required',
        'name' => 'Fund Request - Action Required',
        'subject' => 'Fund request {fund_request_number} awaits your {fund_request_stage_label}',
        'message' => 'Hello,<br/><br/>
        A fund request now awaits your <strong>{fund_request_stage_label}</strong>:
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Requested by:</strong> {fund_request_requester}<br/>
        <strong>Amount:</strong> {fund_request_amount}
        <br/><br/>
        <a href="{fund_request_link}">Review this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ],
    [
        'type' => 'staff',
        'slug' => 'fund_request_rejected',
        'name' => 'Fund Request - Rejected',
        'subject' => 'Your fund request {fund_request_number} was rejected',
        'message' => 'Hello,<br/><br/>
        Your fund request was rejected at the <strong>{fund_request_stage_label}</strong> stage by {fund_request_rejected_by}.
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Reason:</strong> {fund_request_rejection_reason}
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ],
    [
        'type' => 'staff',
        'slug' => 'fund_request_disbursed',
        'name' => 'Fund Request - Disbursed',
        'subject' => 'Your fund request {fund_request_number} has been disbursed',
        'message' => 'Hello,<br/><br/>
        Your fund request has been disbursed.
        <br/><br/>
        <strong>Reference:</strong> {fund_request_number}<br/>
        <strong>Title:</strong> {fund_request_title}<br/>
        <strong>Amount:</strong> {fund_request_amount}<br/>
        <strong>Disbursement reference:</strong> {fund_request_disbursement_reference}
        <br/><br/>
        <a href="{fund_request_link}">View this request</a>
        <br/><br/>
        Best regards,<br/>
        {companyname} CRM',
    ],
    fund_request_status_update_email_template(),
    fund_request_blocked_email_template(),
    fund_request_unblocked_email_template(),
    fund_request_comment_added_email_template(),
    fund_request_imprest_action_required_email_template(),
    fund_request_imprest_rejected_email_template(),
    fund_request_imprest_disbursed_email_template(),
    fund_request_imprest_closed_email_template(),
];

foreach ($templates as $template) {
    create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
}

// Version 1.0.8: part payments, payment schedule
require_once(__DIR__ . '/schema_108.php');
