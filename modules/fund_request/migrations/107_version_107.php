<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Adds disbursement account details (account_name/account_number/
 * bank_name/bank_code) to tblfund_imprests, matching the same fields
 * tblfund_requests has always had - so an Imprest can specify where the
 * cash advance should be paid to, exactly like an ordinary fund request.
 */
class Migration_Version_107 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $db_prefix = db_prefix();
        $table = $db_prefix . 'fund_imprests';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        $existing_columns = $CI->db->list_fields($table);

        if (!in_array('account_name', $existing_columns, true)) {
            $CI->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `account_name` varchar(191) NULL AFTER `requested_by`;");
        }
        if (!in_array('account_number', $existing_columns, true)) {
            $CI->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `account_number` varchar(50) NULL AFTER `account_name`;");
        }
        if (!in_array('bank_name', $existing_columns, true)) {
            $CI->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `bank_name` varchar(150) NULL AFTER `account_number`;");
        }
        if (!in_array('bank_code', $existing_columns, true)) {
            $CI->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `bank_code` varchar(20) NULL AFTER `bank_name`;");
        }
    }
}
