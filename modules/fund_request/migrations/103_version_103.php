<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_103 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $table = db_prefix() . 'fund_requests';

        if (!$CI->db->field_exists('blocked', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `blocked` tinyint(1) NOT NULL DEFAULT 0 AFTER `rejected_stage`"
            );
        }
        if (!$CI->db->field_exists('blocked_reason', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `blocked_reason` text NULL AFTER `blocked`"
            );
        }
        if (!$CI->db->field_exists('blocked_by', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `blocked_by` int NULL AFTER `blocked_reason`"
            );
        }
        if (!$CI->db->field_exists('blocked_at', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `blocked_at` datetime NULL AFTER `blocked_by`"
            );
        }

        require_once(__DIR__ . '/../helpers/fund_request_helper.php');

        $CI->load->model('emails_model');

        foreach ([fund_request_blocked_email_template(), fund_request_unblocked_email_template()] as $template) {
            create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
        }
    }
}
