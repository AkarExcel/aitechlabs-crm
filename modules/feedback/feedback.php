<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Feedback & Ideas
Module URI: https://decentitservice.com
Description: One place for staff and clients to send ideas, report technical errors in the CRM, suggest improvements and ask for features, with screenshots. Each person sees only what they sent. Administrators and staff given "Manage feedback" see everything, reply, ask for details and move each item through New, Reviewing, Planned, Done or Declined (a reason is required to decline). Bell and email alerts. Does not change any core CRM file.
Version: 1.0.0
Requires at least: 3.0.*
Author: DECENT IT SERVICES LTD
Author URI: https://decentitservice.com
*/

define('FEEDBACK_MODULE', 'feedback');

$CI = &get_instance();
$CI->load->helper(FEEDBACK_MODULE . '/feedback');

register_language_files(FEEDBACK_MODULE, [FEEDBACK_MODULE]);

register_activation_hook(FEEDBACK_MODULE, function () {
    require_once(__DIR__ . '/install.php');
});

hooks()->add_action('admin_init', 'feedback_permissions');
hooks()->add_action('admin_init', 'feedback_menu');
hooks()->add_action('clients_init', 'feedback_client_menu');
