<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once(__DIR__ . '/helpers/sop_helper.php');

$CI = &get_instance();
$db_prefix = db_prefix();
$char_set  = $CI->db->char_set;

/**
 * tblsop_categories - an OPTIONAL 2nd level under a document's Department.
 * A department can have zero categories and its SOPs simply won't use
 * one (tblsop_documents.category_id is nullable - see below). Categories
 * exist for departments that want finer-grained organization, not as a
 * requirement. department_id is ON DELETE RESTRICT: an admin must
 * reassign/remove a department's categories before deleting the
 * department itself, rather than silently orphaning SOPs.
 */
$table = $db_prefix . 'sop_categories';
if (!$CI->db->table_exists($table)) {
    $departments_table = $db_prefix . 'departments';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `department_id` int NOT NULL,
            `name` varchar(191) NOT NULL,
            `description` text NULL,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `created_by` int NULL,
            `date_created` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "sop_categories_department_name` (`department_id`, `name`),
            CONSTRAINT `fk_" . $db_prefix . "sop_categories_department_id` FOREIGN KEY (`department_id`) REFERENCES `$departments_table` (`departmentid`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_documents - the main record. `content` is ALWAYS the purified
 * value (see sop_purify_content() in helpers/sop_helper.php) - never
 * store raw POST here. author_id is ON DELETE RESTRICT deliberately: a
 * compliance/audit record must survive a staff deletion (deactivate the
 * staff member instead of deleting them if they have authored SOPs).
 */
$table = $db_prefix . 'sop_documents';
if (!$CI->db->table_exists($table)) {
    $departments_table = $db_prefix . 'departments';
    $categories_table  = $db_prefix . 'sop_categories';
    $staff_table       = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `department_id` int NOT NULL,
            `category_id` int NULL,
            `title` varchar(255) NOT NULL,
            `content` mediumtext NULL,
            `status` varchar(20) NOT NULL DEFAULT 'draft',
            `version_number` int NOT NULL DEFAULT 0,
            `requires_acknowledgment` tinyint(1) NOT NULL DEFAULT 0,
            `applies_to_all_staff` tinyint(1) NOT NULL DEFAULT 0,
            `author_id` int NOT NULL,
            `rejection_reason` text NULL,
            `rejected_by` int NULL,
            `last_edited_by` int NULL,
            `last_published_at` datetime NULL,
            `last_published_by` int NULL,
            `date_created` datetime NOT NULL,
            `date_updated` datetime NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "sop_documents_status` (`status`),
            KEY `idx_" . $db_prefix . "sop_documents_department_id` (`department_id`),
            KEY `idx_" . $db_prefix . "sop_documents_category_id` (`category_id`),
            KEY `idx_" . $db_prefix . "sop_documents_author_id` (`author_id`),
            CONSTRAINT `fk_" . $db_prefix . "sop_documents_department_id` FOREIGN KEY (`department_id`) REFERENCES `$departments_table` (`departmentid`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "sop_documents_category_id` FOREIGN KEY (`category_id`) REFERENCES `$categories_table` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "sop_documents_author_id` FOREIGN KEY (`author_id`) REFERENCES `$staff_table` (`staffid`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_document_versions - a content snapshot taken every time a
 * revision is approved. This is both the version-history record AND the
 * source that a reject-of-a-revision restores from (see
 * Sop_documents_model::reject()).
 */
$table = $db_prefix . 'sop_document_versions';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'sop_documents';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `sop_document_id` int NOT NULL,
            `version_number` int NOT NULL,
            `title` varchar(255) NOT NULL,
            `content` mediumtext NOT NULL,
            `change_summary` text NULL,
            `published_by` int NOT NULL,
            `published_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "sop_document_versions_doc_version` (`sop_document_id`, `version_number`),
            CONSTRAINT `fk_" . $db_prefix . "sop_document_versions_sop_document_id` FOREIGN KEY (`sop_document_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_department_approvers - THE authority table, exact shape of
 * fund_request's tblfund_request_role_staff. Whether a staff member can
 * approve/reject SOPs for a department is decided SOLELY by a live
 * row-exists check against this table (see sop_is_department_approver()
 * in helpers/sop_helper.php) - never via staff_can()/is_admin(). staff_id
 * is ON DELETE CASCADE deliberately: an offboarded staffer must lose
 * approval authority immediately - the opposite of author_id above.
 */
$table = $db_prefix . 'sop_department_approvers';
if (!$CI->db->table_exists($table)) {
    $departments_table = $db_prefix . 'departments';
    $staff_table       = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `department_id` int NOT NULL,
            `staff_id` int NOT NULL,
            `assigned_by` int NULL,
            `date_assigned` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "sop_department_approvers_dept_staff` (`department_id`, `staff_id`),
            KEY `idx_" . $db_prefix . "sop_department_approvers_staff_id` (`staff_id`),
            CONSTRAINT `fk_" . $db_prefix . "sop_department_approvers_department_id` FOREIGN KEY (`department_id`) REFERENCES `$departments_table` (`departmentid`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "sop_department_approvers_staff_id` FOREIGN KEY (`staff_id`) REFERENCES `$staff_table` (`staffid`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_acknowledgments - "presence of a row = acknowledged", the same
 * shape as core Perfex's tbldismissed_announcements, extended with
 * version_number so a revision requires a FRESH acknowledgment - a row
 * for an older version no longer counts once the document is republished.
 * staff_id is ON DELETE RESTRICT: a compliance record must survive a
 * staff deletion, same reasoning as author_id.
 */
$table = $db_prefix . 'sop_acknowledgments';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'sop_documents';
    $staff_table  = $db_prefix . 'staff';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `sop_document_id` int NOT NULL,
            `version_number` int NOT NULL,
            `staff_id` int NOT NULL,
            `date_acknowledged` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_" . $db_prefix . "sop_acknowledgments_doc_version_staff` (`sop_document_id`, `version_number`, `staff_id`),
            CONSTRAINT `fk_" . $db_prefix . "sop_acknowledgments_sop_document_id` FOREIGN KEY (`sop_document_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_" . $db_prefix . "sop_acknowledgments_staff_id` FOREIGN KEY (`staff_id`) REFERENCES `$staff_table` (`staffid`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_activity_log - structured audit trail, same shape as
 * tblfund_request_activity_log including point-in-time SNAPSHOTTED
 * staff_name/staff_designation. Individual acknowledgments are
 * deliberately NOT logged here (too high-volume, would drown out the
 * substantive approval history) - tblsop_acknowledgments IS the audit
 * trail for those.
 */
$table = $db_prefix . 'sop_activity_log';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'sop_documents';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `sop_document_id` int NOT NULL,
            `action` varchar(40) NOT NULL,
            `status` varchar(20) NULL,
            `staff_id` int NULL,
            `staff_name` varchar(191) NOT NULL,
            `staff_designation` varchar(191) NULL,
            `description` text NULL,
            `additional_data` text NULL,
            `date` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "sop_activity_log_frid_action` (`sop_document_id`, `action`),
            CONSTRAINT `fk_" . $db_prefix . "sop_activity_log_sop_document_id` FOREIGN KEY (`sop_document_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

/**
 * tblsop_attachments - metadata only; file_name is always a basename,
 * never a path (see sop_handle_attachments() and Sop::download_attachment()).
 */
$table = $db_prefix . 'sop_attachments';
if (!$CI->db->table_exists($table)) {
    $parent_table = $db_prefix . 'sop_documents';
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `sop_document_id` int NOT NULL,
            `file_name` varchar(255) NOT NULL,
            `filetype` varchar(100) NULL,
            `filesize` int NULL,
            `uploaded_by` int NOT NULL,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_" . $db_prefix . "sop_attachments_sop_document_id` (`sop_document_id`),
            CONSTRAINT `fk_" . $db_prefix . "sop_attachments_sop_document_id` FOREIGN KEY (`sop_document_id`) REFERENCES `$parent_table` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $char_set . ";"
    );
}

// Options
add_option('sop_max_attachment_mb', '10');

// Upload folder + a hard Deny-from-all guard - modules/ sits under the
// web root, and internal-procedure attachments must never be directly
// browsable/fetchable by URL guessing.
if (!is_dir(SOP_UPLOAD_FOLDER)) {
    mkdir(SOP_UPLOAD_FOLDER, 0755, true);
}
if (!file_exists(SOP_UPLOAD_FOLDER . '/index.html')) {
    file_put_contents(SOP_UPLOAD_FOLDER . '/index.html', '');
}
if (!file_exists(SOP_UPLOAD_FOLDER . '/.htaccess')) {
    file_put_contents(SOP_UPLOAD_FOLDER . '/.htaccess', "Order deny,allow\nDeny from all\n");
}

// Email templates
$CI->load->model('emails_model');

$templates = [
    sop_submitted_for_review_email_template(),
    sop_published_email_template(),
    sop_acknowledgment_required_email_template(),
    sop_rejected_email_template(),
];

foreach ($templates as $template) {
    create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
}

// Version 1.0.5: SOP numbers, review dates
require_once(__DIR__ . '/schema_105.php');
