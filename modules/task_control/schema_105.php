<?php

defined('BASEPATH') or exit('No direct script access allowed');

// 1.0.5: comments on to-dos. Safe to run more than once.
$CI = &get_instance();
$p  = db_prefix();
$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}task_control_todo_comments` (
    `id` int NOT NULL AUTO_INCREMENT,
    `todoid` int NOT NULL,
    `staff_id` int NOT NULL,
    `comment` text NOT NULL,
    `date_added` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `todoid` (`todoid`)
) ENGINE=InnoDB DEFAULT CHARSET={$CI->db->char_set};");
