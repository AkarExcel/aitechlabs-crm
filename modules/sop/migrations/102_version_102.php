<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Adds tblsop_documents.last_edited_by - who made the most recent edit.
 * Editing is now open to administrators and department approvers as well
 * as the author, so approval needs to know who wrote the content waiting
 * for review (they may not approve it themselves). NULL on every existing
 * row, which simply means "no edit by anyone other than the author yet".
 */
class Migration_Version_102 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $table = db_prefix() . 'sop_documents';

        if ($CI->db->table_exists($table) && !$CI->db->field_exists('last_edited_by', $table)) {
            $CI->db->query("ALTER TABLE `" . $table . "` ADD `last_edited_by` int NULL AFTER `rejected_by`;");
        }
    }
}
