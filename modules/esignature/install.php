<?php

defined('BASEPATH') or exit('No direct script access allowed');

$charset = $CI->db->char_set ?: 'utf8mb4';

if (!$CI->db->table_exists(db_prefix() . 'esignature_templates')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "esignature_templates` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(255) NOT NULL,
        `description` TEXT NULL,
        `template_type` ENUM('html','pdf') NOT NULL DEFAULT 'html',
        `html_content` LONGTEXT NULL,
        `pdf_file` VARCHAR(255) NULL,
        `page_count` INT(11) NOT NULL DEFAULT 0,
        `render_mode` ENUM('fpdi_vector','raster_images') NOT NULL DEFAULT 'fpdi_vector',
        `signer_slots_json` TEXT NULL,
        `fields_layout_json` LONGTEXT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_by` INT(11) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NULL,
        PRIMARY KEY (`id`),
        KEY `idx_type_active` (`template_type`, `is_active`)
    ) ENGINE=InnoDB DEFAULT CHARSET={$charset};");
}

if (!$CI->db->table_exists(db_prefix() . 'esignature_documents')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "esignature_documents` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `title` VARCHAR(255) NOT NULL,
        `subject` VARCHAR(255) NOT NULL,
        `message` TEXT NULL,
        `status` ENUM('draft','sent','in_progress','completed','declined','expired','cancelled') NOT NULL DEFAULT 'draft',
        `source_type` ENUM('upload','html_template','pdf_template') NOT NULL DEFAULT 'upload',
        `template_id` INT(11) NULL,
        `rel_type` ENUM('customer','project','lead') NULL,
        `rel_id` INT(11) NULL,
        `original_file` VARCHAR(255) NOT NULL,
        `original_sha256` CHAR(64) NOT NULL,
        `signed_file` VARCHAR(255) NULL,
        `signed_sha256` CHAR(64) NULL,
        `page_count` INT(11) NOT NULL DEFAULT 1,
        `render_mode` ENUM('fpdi_vector','raster_images') NOT NULL DEFAULT 'fpdi_vector',
        `signing_order_enabled` TINYINT(1) NOT NULL DEFAULT 0,
        `require_access_code` TINYINT(1) NOT NULL DEFAULT 0,
        `require_esign_consent` TINYINT(1) NOT NULL DEFAULT 1,
        `expires_at` DATETIME NULL,
        `reminder_interval_days` INT(11) NULL,
        `last_reminder_at` DATETIME NULL,
        `rel_file_id` INT(11) NULL,
        `created_by` INT(11) NOT NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NULL,
        `sent_at` DATETIME NULL,
        `completed_at` DATETIME NULL,
        `cancelled_at` DATETIME NULL,
        PRIMARY KEY (`id`),
        KEY `idx_status` (`status`),
        KEY `idx_created_by` (`created_by`),
        KEY `idx_rel` (`rel_type`, `rel_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET={$charset};");
}

if (!$CI->db->table_exists(db_prefix() . 'esignature_signers')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "esignature_signers` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `document_id` INT(11) NOT NULL,
        `signer_order` INT(11) NOT NULL DEFAULT 1,
        `source_type` ENUM('contact','staff','custom') NOT NULL DEFAULT 'custom',
        `contact_id` INT(11) NULL,
        `staff_id` INT(11) NULL,
        `name` VARCHAR(200) NOT NULL,
        `email` VARCHAR(200) NOT NULL,
        `status` ENUM('waiting','pending','opened','signed','declined') NOT NULL DEFAULT 'waiting',
        `token_hash` CHAR(64) NULL,
        `token_encrypted` TEXT NULL,
        `access_code_hash` VARCHAR(255) NULL,
        `access_code_sent_at` DATETIME NULL,
        `access_code_attempts` TINYINT(4) NOT NULL DEFAULT 0,
        `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
        `opened_at` DATETIME NULL,
        `signed_at` DATETIME NULL,
        `declined_at` DATETIME NULL,
        `decline_reason` TEXT NULL,
        `consent_agreed_at` DATETIME NULL,
        `ip_address` VARCHAR(45) NULL,
        `user_agent` VARCHAR(512) NULL,
        `signature_image_path` VARCHAR(255) NULL,
        PRIMARY KEY (`id`),
        KEY `idx_document_order` (`document_id`, `signer_order`),
        UNIQUE KEY `uniq_token_hash` (`token_hash`)
    ) ENGINE=InnoDB DEFAULT CHARSET={$charset};");
}

if (!$CI->db->table_exists(db_prefix() . 'esignature_fields')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "esignature_fields` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `document_id` INT(11) NOT NULL,
        `signer_id` INT(11) NOT NULL,
        `field_type` ENUM('signature','initials','date','name','text','checkbox') NOT NULL,
        `page_number` INT(11) NOT NULL DEFAULT 1,
        `x_pct` DECIMAL(8,4) NOT NULL,
        `y_pct` DECIMAL(8,4) NOT NULL,
        `w_pct` DECIMAL(8,4) NOT NULL,
        `h_pct` DECIMAL(8,4) NOT NULL,
        `required` TINYINT(1) NOT NULL DEFAULT 1,
        `label` VARCHAR(120) NULL,
        `value` TEXT NULL,
        `filled_at` DATETIME NULL,
        PRIMARY KEY (`id`),
        KEY `idx_document_page` (`document_id`, `page_number`),
        KEY `idx_signer` (`signer_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET={$charset};");
}

if (!$CI->db->table_exists(db_prefix() . 'esignature_events')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "esignature_events` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `document_id` INT(11) NOT NULL,
        `signer_id` INT(11) NULL,
        `event_type` VARCHAR(60) NOT NULL,
        `actor_type` ENUM('staff','signer','cron','system') NOT NULL DEFAULT 'system',
        `actor_id` INT(11) NULL,
        `actor_name` VARCHAR(200) NULL,
        `actor_email` VARCHAR(200) NULL,
        `ip_address` VARCHAR(45) NULL,
        `user_agent` VARCHAR(512) NULL,
        `metadata_json` TEXT NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_document_time` (`document_id`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET={$charset};");
}

$uploadDirs = [
    FCPATH . 'uploads/esignature/',
    FCPATH . 'uploads/esignature/docs/',
    FCPATH . 'uploads/esignature/templates/',
];

foreach ($uploadDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!file_exists($dir . 'index.html')) {
        @file_put_contents($dir . 'index.html', '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><p>Directory access is forbidden.</p></body></html>');
    }
}

$rootHtaccess = FCPATH . 'uploads/esignature/.htaccess';
if (!file_exists($rootHtaccess)) {
    @file_put_contents($rootHtaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n");
}

// Register customizable Perfex email templates
create_email_template(
    'Signature requested: {esignature_document_title}',
    '<p>Hello {esignature_signer_name},</p>'
    . '<p>{esignature_sender_name} has sent you <strong>{esignature_document_title}</strong> to review and sign.</p>'
    . '<p>{esignature_document_message}</p>'
    . '<p><a href="{esignature_link}" style="display:inline-block;padding:10px 18px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:4px;">Review &amp; Sign Document</a></p>'
    . '<p>If the button does not work, copy and paste this link:<br>{esignature_link}</p>'
    . '<p>{esignature_expiry_note}</p>'
    . '<p>Regards,<br>{companyname}</p>',
    'esignature',
    'E-Signature Request',
    'esignature-sign-request',
    1
);

create_email_template(
    'Your verification code for {esignature_document_title}',
    '<p>Hello {esignature_signer_name},</p>'
    . '<p>Your one-time access code to open and sign <strong>{esignature_document_title}</strong> is:</p>'
    . '<p style="font-size:24px;font-weight:bold;letter-spacing:4px;">{esignature_access_code}</p>'
    . '<p>Do not share this code with anyone.</p>'
    . '<p>Regards,<br>{companyname}</p>',
    'esignature',
    'E-Signature Access Code',
    'esignature-access-code',
    1
);

create_email_template(
    'Reminder: Please sign {esignature_document_title}',
    '<p>Hello {esignature_signer_name},</p>'
    . '<p>This is a friendly reminder to review and sign <strong>{esignature_document_title}</strong>.</p>'
    . '<p><a href="{esignature_link}" style="display:inline-block;padding:10px 18px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:4px;">Review &amp; Sign Document</a></p>'
    . '<p>{esignature_expiry_note}</p>'
    . '<p>Regards,<br>{companyname}</p>',
    'esignature',
    'E-Signature Reminder',
    'esignature-reminder',
    1
);

create_email_template(
    'Document declined: {esignature_document_title}',
    '<p>Hello {esignature_sender_name},</p>'
    . '<p><strong>{esignature_signer_name}</strong> ({esignature_signer_email}) has declined to sign <strong>{esignature_document_title}</strong>.</p>'
    . '<p><strong>Reason:</strong> {esignature_decline_reason}</p>'
    . '<p>View status: <a href="{esignature_admin_link}">{esignature_document_title}</a></p>',
    'esignature',
    'E-Signature Declined Notice',
    'esignature-declined',
    1
);

create_email_template(
    'Completed: {esignature_document_title} (Signed Copy Attached)',
    '<p>Hello {esignature_recipient_name},</p>'
    . '<p>All signers have completed <strong>{esignature_document_title}</strong>.</p>'
    . '<p>The signed PDF with its Certificate of Completion is attached to this email.</p>'
    . '<p>SHA-256 Document Hash: <code>{esignature_document_hash}</code></p>'
    . '<p>Regards,<br>{companyname}</p>',
    'esignature',
    'E-Signature Completed',
    'esignature-completed',
    1
);
