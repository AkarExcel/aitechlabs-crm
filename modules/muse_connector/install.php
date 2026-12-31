<?php

defined('BASEPATH') or exit('No direct script access allowed');

// Safe to run again: only creates what is missing.
$CI      = &get_instance();
$p       = db_prefix();
$charset = 'ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ' COLLATE=' . $CI->db->dbcollat;

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}muse_api_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `scopes` VARCHAR(255) NOT NULL DEFAULT '',
    `staff_id` INT NOT NULL,
    `last_used_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `token_hash` (`token_hash`)
) $charset");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}muse_api_audit_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `token_id` INT UNSIGNED NOT NULL,
    `token_name` VARCHAR(100) NOT NULL,
    `method` VARCHAR(10) NOT NULL,
    `endpoint` VARCHAR(255) NOT NULL,
    `payload` TEXT NULL,
    `status_code` SMALLINT NOT NULL,
    `ip` VARCHAR(45) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `created_at` (`created_at`)
) $charset");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}muse_client_activity` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `client_id` INT NOT NULL,
    `note_id` INT NULL,
    `type` VARCHAR(20) NOT NULL,
    `summary` TEXT NOT NULL,
    `outcome` VARCHAR(191) NULL,
    `next_follow_up_at` DATETIME NULL,
    `token_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `client_created` (`client_id`, `created_at`),
    KEY `note_id` (`note_id`)
) $charset");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}muse_client_meta` (
    `client_id` INT NOT NULL,
    `last_contacted_at` DATETIME NULL,
    `next_follow_up_at` DATETIME NULL,
    `record_updated_at` DATETIME NULL,
    PRIMARY KEY (`client_id`)
) $charset");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}muse_rate_limits` (
    `token_id` INT UNSIGNED NOT NULL,
    `minute` INT UNSIGNED NOT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`token_id`, `minute`)
) $charset");

add_option('muse_connector_crm_name', get_option('companyname'));
add_option('muse_connector_due_days', '30');
add_option('muse_connector_groups', 'clients,business,finance');
add_option('muse_connector_dob_field', '');
add_option('muse_connector_whatsapp_field', '');
add_option('muse_connector_crm_notes', '1');
muse_connector_upgrade();

// Backfill "last contacted" from what the CRM already knows: customer notes, and the lead a customer was converted from.
$CI->db->query("INSERT INTO `{$p}muse_client_meta` (client_id, last_contacted_at)
    SELECT src.client_id, MAX(src.at) FROM (
        SELECT n.rel_id AS client_id, COALESCE(n.date_contacted, n.dateadded) AS at
          FROM `{$p}notes` n JOIN `{$p}clients` c ON c.userid = n.rel_id WHERE n.rel_type = 'customer'
        UNION ALL
        SELECT c.userid, l.lastcontact FROM `{$p}clients` c JOIN `{$p}leads` l ON l.id = c.leadid WHERE c.leadid > 0 AND l.lastcontact IS NOT NULL
    ) src WHERE src.at IS NOT NULL GROUP BY src.client_id
    ON DUPLICATE KEY UPDATE last_contacted_at = COALESCE(last_contacted_at, VALUES(last_contacted_at))");
