<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_101 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $table = db_prefix() . 'fund_requests';

        if (!$CI->db->field_exists('bank_code', $table)) {
            $CI->db->query(
                "ALTER TABLE `$table` ADD COLUMN `bank_code` varchar(20) NULL AFTER `bank_name`"
            );
        }

        add_option('fund_request_paystack_banks_cache', '');
        add_option('fund_request_paystack_banks_cache_time', '0');
    }
}
