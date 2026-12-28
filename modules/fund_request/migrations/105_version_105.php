<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_105 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $db_prefix = db_prefix();
        $char_set = $CI->db->char_set;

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

        require_once(__DIR__ . '/../helpers/fund_request_helper.php');

        $CI->load->model('emails_model');

        $template = fund_request_comment_added_email_template();
        create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
    }
}
