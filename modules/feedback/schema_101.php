<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Shared by install.php (fresh install) and migrations/101 (Upgrade Database). Safe to run more than once. */
$CI = &get_instance();
$p  = db_prefix();
$cs = $CI->db->char_set;

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}feedback_items` (
    `id` int NOT NULL AUTO_INCREMENT,
    `type` varchar(15) NOT NULL,
    `title` varchar(255) NOT NULL,
    `body` text NOT NULL,
    `area` varchar(190) NULL,
    `status` varchar(12) NOT NULL DEFAULT 'new',
    `author_type` varchar(10) NOT NULL,
    `author_id` int NOT NULL,
    `client_id` int NULL,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `author` (`author_type`,`author_id`),
    KEY `status` (`status`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}feedback_comments` (
    `id` int NOT NULL AUTO_INCREMENT,
    `item_id` int NOT NULL,
    `author_type` varchar(10) NOT NULL,
    `author_id` int NOT NULL,
    `body` text NULL,
    `status_to` varchar(12) NULL,
    `created_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");

$CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}feedback_files` (
    `id` int NOT NULL AUTO_INCREMENT,
    `item_id` int NOT NULL,
    `comment_id` int NULL,
    `stored` varchar(80) NOT NULL,
    `name` varchar(190) NOT NULL,
    `size` int NOT NULL,
    `created_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET={$cs};");
