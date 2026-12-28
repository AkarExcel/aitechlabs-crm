<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Version 1.0.8 schema (used by install.php for fresh installs and migrations/108 for upgrades; idempotent):
 *  - part payments: tblfund_request_payments, amount_paid on the request, optional close of an unpaid balance by the MD
 *  - an optional payment schedule per request: tblfund_request_schedule
 *  - receipts can be linked to the payment they belong to
 * Requests that were already disbursed are given one payment equal to their total, so every figure adds up.
 */
$CI = &get_instance();
$p  = db_prefix();
$rq = $p . 'fund_requests';

if ($CI->db->table_exists($rq)) {
    foreach ([
        'amount_paid'           => 'DECIMAL(15,2) NOT NULL DEFAULT 0.00',
        'balance_closed'        => 'TINYINT(1) NOT NULL DEFAULT 0',
        'balance_closed_reason' => 'TEXT NULL',
        'balance_closed_by'     => 'INT NULL',
        'balance_closed_at'     => 'DATETIME NULL',
        'stale_reminder_date'   => 'DATE NULL',
    ] as $col => $def) {
        if (!$CI->db->field_exists($col, $rq)) {
            $CI->db->query('ALTER TABLE `' . $rq . '` ADD COLUMN `' . $col . '` ' . $def);
        }
    }
}

if ($CI->db->table_exists($rq) && !$CI->db->table_exists($p . 'fund_request_payments')) {
    $CI->db->query('CREATE TABLE `' . $p . 'fund_request_payments` (
        `id` int NOT NULL AUTO_INCREMENT,
        `fund_request_id` int NOT NULL,
        `amount` decimal(15,2) NOT NULL,
        `reference` varchar(100) NULL,
        `note` text NULL,
        `paid_on` date NOT NULL,
        `paid_by` int NULL,
        `source` varchar(12) NOT NULL DEFAULT \'direct\',
        `date_created` datetime NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_' . $p . 'fund_request_payments_request` (`fund_request_id`),
        CONSTRAINT `fk_' . $p . 'fund_request_payments_request` FOREIGN KEY (`fund_request_id`) REFERENCES `' . $rq . '` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
}

if ($CI->db->table_exists($rq) && !$CI->db->table_exists($p . 'fund_request_schedule')) {
    $CI->db->query('CREATE TABLE `' . $p . 'fund_request_schedule` (
        `id` int NOT NULL AUTO_INCREMENT,
        `fund_request_id` int NOT NULL,
        `stage_order` int NOT NULL DEFAULT 0,
        `description` varchar(255) NOT NULL,
        `amount` decimal(15,2) NOT NULL,
        `due_note` varchar(255) NULL,
        PRIMARY KEY (`id`),
        KEY `idx_' . $p . 'fund_request_schedule_request` (`fund_request_id`),
        CONSTRAINT `fk_' . $p . 'fund_request_schedule_request` FOREIGN KEY (`fund_request_id`) REFERENCES `' . $rq . '` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
}

$att = $p . 'fund_request_attachments';
if ($CI->db->table_exists($att) && !$CI->db->field_exists('payment_id', $att)) {
    $CI->db->query('ALTER TABLE `' . $att . '` ADD COLUMN `payment_id` int NULL AFTER `category`');
}

foreach (['fund_request_stale_days' => '14', 'fund_request_cron_last_stale' => ''] as $opt => $val) {
    if (get_option($opt) === '' && !$CI->db->where('name', $opt)->count_all_results($p . 'options')) {
        add_option($opt, $val);
    }
}

// Requests disbursed before part payments existed: one payment for the full amount.
if ($CI->db->table_exists($p . 'fund_request_payments') && $CI->db->field_exists('amount_paid', $rq)) {
    $legacy = $CI->db->query("SELECT r.id, r.total_amount, r.disbursement_reference, r.disbursed_at,
            (SELECT l.staff_id FROM {$p}fund_request_activity_log l WHERE l.fund_request_id = r.id AND l.action = 'disbursed' ORDER BY l.id DESC LIMIT 1) AS paid_by
        FROM {$rq} r WHERE r.status = 'disbursed' AND r.amount_paid = 0 AND r.balance_closed = 0
          AND NOT EXISTS (SELECT 1 FROM {$p}fund_request_payments pp WHERE pp.fund_request_id = r.id)")->result();
    foreach ($legacy as $r) {
        $CI->db->insert($p . 'fund_request_payments', ['fund_request_id' => $r->id, 'amount' => $r->total_amount, 'reference' => $r->disbursement_reference,
            'paid_on' => $r->disbursed_at ? substr($r->disbursed_at, 0, 10) : date('Y-m-d'), 'paid_by' => $r->paid_by ?: null, 'source' => 'legacy', 'date_created' => $r->disbursed_at ?: date('Y-m-d H:i:s')]);
        $CI->db->where('id', $r->id)->update($rq, ['amount_paid' => $r->total_amount]);
    }
}
