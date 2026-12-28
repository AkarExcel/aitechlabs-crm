<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Shared by install.php (fresh install) and migrations/101 (Upgrade Database). Safe to run more than once. */
$CI = &get_instance();
$p  = db_prefix();
$cs = $CI->db->char_set;

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_meta` (
    `task_id` int NOT NULL,
    `parent_id` int NULL,
    `department_id` int NULL,
    `completed_by` int NULL,
    `completed_at` datetime NULL,
    `confirmed_by` int NULL,
    `confirmed_at` datetime NULL,
    `send_back_reason` text NULL,
    `sent_back_by` int NULL,
    `sent_back_at` datetime NULL,
    `escalated_at` datetime NULL,
    `confirm_reminder_at` datetime NULL,
    PRIMARY KEY (`task_id`),
    KEY `parent_id` (`parent_id`),
    KEY `department_id` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_dependencies` (
    `id` int NOT NULL AUTO_INCREMENT,
    `task_id` int NOT NULL,
    `depends_on_id` int NOT NULL,
    `added_by` int NULL,
    `date_added` datetime NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `task_dep` (`task_id`,`depends_on_id`),
    KEY `depends_on_id` (`depends_on_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_due_log` (
    `id` int NOT NULL AUTO_INCREMENT,
    `task_id` int NOT NULL,
    `old_due` date NULL,
    `new_due` date NULL,
    `reason` text NULL,
    `changed_by` int NULL,
    `date_changed` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `task_id` (`task_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_templates` (
    `id` int NOT NULL AUTO_INCREMENT,
    `name` varchar(191) NOT NULL,
    `description` text NULL,
    `main_title` varchar(191) NOT NULL,
    `main_description` text NULL,
    `priority` int NOT NULL DEFAULT 2,
    `created_by` int NULL,
    `date_created` datetime NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_template_steps` (
    `id` int NOT NULL AUTO_INCREMENT,
    `template_id` int NOT NULL,
    `step_order` int NOT NULL DEFAULT 0,
    `title` varchar(191) NOT NULL,
    `description` text NULL,
    `priority` int NOT NULL DEFAULT 2,
    `due_offset_days` int NOT NULL DEFAULT 0,
    `default_assignee` int NULL,
    `waits_for_previous` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `template_id` (`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_log` (
    `id` int NOT NULL AUTO_INCREMENT,
    `task_id` int NOT NULL,
    `staff_id` int NULL,
    `action` varchar(40) NOT NULL,
    `description` text NOT NULL,
    `date_added` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `task_date` (`task_id`,`date_added`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_todo_meta` (
    `todoid` int NOT NULL,
    `due_date` date NULL,
    `priority` tinyint NOT NULL DEFAULT 2,
    `labels` varchar(255) NULL,
    `assigned_by` int NULL,
    `assigned_at` datetime NULL,
    `reminder_date` date NULL,
    PRIMARY KEY (`todoid`),
    KEY `due_date` (`due_date`),
    KEY `assigned_by` (`assigned_by`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_todo_steps` (
    `id` int NOT NULL AUTO_INCREMENT,
    `todoid` int NOT NULL,
    `description` varchar(255) NOT NULL,
    `finished` tinyint(1) NOT NULL DEFAULT 0,
    `finished_at` datetime NULL,
    `sort_order` int NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `todoid` (`todoid`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_todo_log` (
    `id` int NOT NULL AUTO_INCREMENT,
    `todoid` int NOT NULL,
    `staff_id` int NULL,
    `action` varchar(40) NOT NULL,
    `description` text NOT NULL,
    `date_added` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `todoid` (`todoid`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$options = [
    'task_control_installed_at'        => date('Y-m-d H:i:s'),
    'task_control_require_assignee'    => '1',
    'task_control_require_due'         => '1',
    'task_control_require_description' => '1',
    'task_control_require_priority'    => '1',
    'task_control_backup_days'         => '3',
    'task_control_fallback_manager'    => '',
    'task_control_cron_last_daily'     => '',
    'task_control_cron_last_weekly'    => '',
    'task_control_sweep_last'          => '0',
    'task_control_report_recipients'   => '',
    'task_control_todo_assigners'      => '',
];
foreach ($options as $name => $value) {
    if (!$CI->db->where('name', $name)->get($p . 'options')->row()) {
        add_option($name, $value, 0);
    }
}

// Every existing task gets a record with its department (the first assignee's first department).
$CI->db->query("INSERT IGNORE INTO `{$p}task_control_meta` (task_id, department_id)
    SELECT t.id, (SELECT sd.departmentid FROM `{$p}staff_departments` sd
        WHERE sd.staffid = (SELECT ta.staffid FROM `{$p}task_assigned` ta WHERE ta.taskid = t.id ORDER BY ta.id LIMIT 1)
        ORDER BY sd.departmentid LIMIT 1)
    FROM `{$p}tasks` t");

// Tasks that existed before the log did get one starting line, so every task has a history.
$CI->db->query("INSERT INTO `{$p}task_control_log` (task_id, staff_id, action, description, date_added)
    SELECT t.id, CASE WHEN t.is_added_from_contact = 0 THEN t.addedfrom ELSE NULL END, 'created', 'Task created (earlier history was not recorded)', t.dateadded
    FROM `{$p}tasks` t WHERE NOT EXISTS (SELECT 1 FROM `{$p}task_control_log` l WHERE l.task_id = t.id)");
