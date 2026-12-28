<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Makes tblsop_documents.category_id optional. Categories themselves
 * (tblsop_categories) are unchanged and still fully usable - this only
 * drops the requirement that every SOP have one. No data migration is
 * needed: category_id already only ever held a valid category id or was
 * about to be rejected by the old required-field validation, so relaxing
 * the column to NULL-able is safe on any existing row.
 */
class Migration_Version_101 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $db_prefix = db_prefix();
        $table = $db_prefix . 'sop_documents';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        $column = $CI->db->query(
            "SELECT IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'category_id'",
            [$table]
        )->row();

        if ($column && strtoupper($column->IS_NULLABLE) === 'NO') {
            $CI->db->query("ALTER TABLE `" . $table . "` MODIFY `category_id` int NULL;");
        }
    }
}
