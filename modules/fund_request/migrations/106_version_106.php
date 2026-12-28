<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_106 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $db_prefix = db_prefix();
        $char_set = $CI->db->char_set;
        $staff_table = $db_prefix . 'staff';
        $fund_requests_table = $db_prefix . 'fund_requests';

        $table = $db_prefix . 'fund_imprests';
        if (!$CI->db->table_exists($table)) {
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

        require_once(__DIR__ . '/../helpers/fund_request_imprest_helper.php');

        $CI->load->model('emails_model');

        $templates = [
            fund_request_imprest_action_required_email_template(),
            fund_request_imprest_rejected_email_template(),
            fund_request_imprest_disbursed_email_template(),
            fund_request_imprest_closed_email_template(),
        ];

        foreach ($templates as $template) {
            create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
        }
    }
}
