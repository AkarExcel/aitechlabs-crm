<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_104 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $table = db_prefix() . 'fund_request_attachments';

        if (!$CI->db->field_exists('category', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `category` varchar(20) NOT NULL DEFAULT 'general' AFTER `filesize`"
            );
        }
    }
}
