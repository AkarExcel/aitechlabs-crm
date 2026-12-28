<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Version 1.0.5 schema (used by both install.php for fresh installs and migrations/105 for upgrades; idempotent):
 *  - system-generated SOP numbers (tblsop_documents.sop_number, unique) with two series: SOPs and CRM user guides
 *  - last reviewed / next review dates, and a log of reviews (tblsop_reviews)
 *  - number prefixes and counters kept in options
 * Existing documents are numbered in the order they were created, and published SOPs get review dates.
 */
$CI = &get_instance();
$p  = db_prefix();
$t  = $p . 'sop_documents';

if ($CI->db->table_exists($t)) {
    $cols = [
        'sop_number'            => 'VARCHAR(40) NULL',
        'last_reviewed_at'      => 'DATE NULL',
        'next_review_date'      => 'DATE NULL',
        'proposed_review_date'  => 'DATE NULL',
        'review_reminder_stage' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'last_review_reminder'  => 'DATE NULL',
    ];
    foreach ($cols as $col => $def) {
        if (!$CI->db->field_exists($col, $t)) {
            $CI->db->query('ALTER TABLE `' . $t . '` ADD COLUMN `' . $col . '` ' . $def);
        }
    }
    $has_index = $CI->db->query("SHOW INDEX FROM `{$t}` WHERE Key_name = 'uniq_{$p}sop_documents_number'")->num_rows() > 0;
    if (!$has_index) {
        $CI->db->query("ALTER TABLE `{$t}` ADD UNIQUE KEY `uniq_{$p}sop_documents_number` (`sop_number`)");
    }
}

if (!$CI->db->table_exists($p . 'sop_reviews')) {
    $CI->db->query('CREATE TABLE `' . $p . 'sop_reviews` (
        `id` int NOT NULL AUTO_INCREMENT,
        `sop_document_id` int NOT NULL,
        `version_number` int NOT NULL DEFAULT 0,
        `reviewed_by` int NOT NULL,
        `reviewed_at` datetime NOT NULL,
        `outcome` varchar(20) NOT NULL,
        `note` varchar(255) NULL,
        `next_review_date` date NULL,
        PRIMARY KEY (`id`),
        KEY `idx_' . $p . 'sop_reviews_doc` (`sop_document_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
}

foreach (['sop_number_prefix_sop' => 'TCRE-SOP', 'sop_number_prefix_guide' => 'TCRE-UG', 'sop_number_digits' => '3', 'sop_number_seq_sop' => '0', 'sop_number_seq_guide' => '0', 'sop_cron_last_reviews' => ''] as $opt => $val) {
    if (get_option($opt) === '' && !$CI->db->where('name', $opt)->count_all_results($p . 'options')) {
        add_option($opt, $val);
    }
}

if ($CI->db->table_exists($t) && function_exists('sop_assign_missing_numbers')) {
    sop_assign_missing_numbers();
    sop_backfill_review_dates();
}
