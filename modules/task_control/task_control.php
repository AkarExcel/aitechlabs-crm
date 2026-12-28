<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Task Control
Module URI: https://decentitservice.com
Description: Adds accountability to CRM tasks: required task fields, completion confirmation by the task creator (or the line manager), overdue escalation and daily/weekly digests, subtasks, "waits for" dependencies, task templates, and reports by staff and department. Does not change any core CRM file.
Version: 1.0.5
Requires at least: 3.0.*
Author: DECENT IT SERVICES LTD
Author URI: https://decentitservice.com
*/

define('TASK_CONTROL_MODULE', 'task_control');
// The extra task status added by this module: the assignee says "done", the confirmer has not yet confirmed.
define('TASK_CONTROL_STATUS_AWAITING', 6);

$CI = &get_instance();
$CI->load->helper(TASK_CONTROL_MODULE . '/task_control');
$CI->load->helper(TASK_CONTROL_MODULE . '/task_control_todo');

register_language_files(TASK_CONTROL_MODULE, [TASK_CONTROL_MODULE]);

register_activation_hook(TASK_CONTROL_MODULE, function () {
    require_once(__DIR__ . '/install.php');
});

register_cron_task('task_control_cron');

hooks()->add_filter('before_get_task_statuses', 'task_control_add_status');
hooks()->add_action('admin_init', 'task_control_permissions');
hooks()->add_action('admin_init', 'task_control_menu');
hooks()->add_action('admin_init', 'task_control_guard');
hooks()->add_action('task_status_changed', 'task_control_on_status_changed');
hooks()->add_filter('get_dashboard_widgets', 'task_control_todo_widgets');
hooks()->add_action('after_add_task', 'task_control_on_task_added');
hooks()->add_action('task_assignee_added', 'task_control_on_assignee_added');
hooks()->add_action('after_update_task', 'task_control_on_task_updated');
hooks()->add_action('task_deleted', 'task_control_on_task_deleted');
hooks()->add_filter('before_update_task', 'task_control_capture_old', 10, 2);
hooks()->add_action('task_follower_added', 'task_control_log_follower');
hooks()->add_action('task_comment_added', 'task_control_log_comment_added');
hooks()->add_action('task_comment_updated', 'task_control_log_comment_updated');
hooks()->add_action('task_comment_deleted', 'task_control_log_comment_deleted');
hooks()->add_action('task_checklist_item_created', 'task_control_log_checklist_added');
hooks()->add_action('task_timer_started', 'task_control_log_timer_started');
hooks()->add_action('before_task_description_section', 'task_control_task_panel');
hooks()->add_action('app_admin_footer', 'task_control_footer_js');

function task_control_permissions()
{
    register_staff_capabilities(TASK_CONTROL_MODULE, [
        'capabilities' => [
            'view'   => _l('task_control_cap_view_all_reports'),
            'create' => _l('task_control_cap_manage_templates'),
        ],
    ], _l('task_control'));
}

function task_control_menu()
{
    $CI = &get_instance();
    if (!is_staff_logged_in()) {
        return;
    }
    $CI->app_menu->add_sidebar_menu_item('task-control', [
        'name'     => _l('task_control'),
        'icon'     => 'fa fa-clipboard-check',
        'href'     => admin_url('task_control/awaiting'),
        'position' => 17,
    ]);
    $CI->app_menu->add_sidebar_children_item('task-control', [
        'slug' => 'task_control_todo', 'name' => _l('task_control_todo_menu'), 'icon' => 'fa fa-list-check', 'href' => admin_url('task_control/mytodo'),
    ]);
    if (task_control_todo_can_assign()) {
        $CI->app_menu->add_sidebar_children_item('task-control', [
            'slug' => 'task_control_todo_assigned', 'name' => _l('task_control_todo_assigned_menu'), 'icon' => 'fa fa-people-arrows', 'href' => admin_url('task_control/mytodo/assigned'),
        ]);
    }
    $CI->app_menu->add_sidebar_children_item('task-control', [
        'slug' => 'task_control_awaiting', 'name' => _l('task_control_awaiting_menu'), 'icon' => 'fa fa-hourglass-half', 'href' => admin_url('task_control/awaiting'),
    ]);
    $CI->app_menu->add_sidebar_children_item('task-control', [
        'slug' => 'task_control_mine', 'name' => _l('task_control_my_summary'), 'icon' => 'fa fa-user-check', 'href' => admin_url('task_control/staff_summary/' . get_staff_user_id()),
    ]);
    if (task_control_can_see_reports()) {
        $CI->app_menu->add_sidebar_children_item('task-control', [
            'slug' => 'task_control_reports', 'name' => _l('task_control_reports'), 'icon' => 'fa fa-chart-bar', 'href' => admin_url('task_control/reports'),
        ]);
    }
    $CI->app_menu->add_sidebar_children_item('task-control', [
        'slug' => 'task_control_templates', 'name' => _l('task_control_templates'), 'icon' => 'fa fa-copy', 'href' => admin_url('task_control/templates'),
    ]);
    if (is_admin()) {
        $CI->app_menu->add_sidebar_children_item('task-control', [
            'slug' => 'task_control_settings', 'name' => _l('task_control_settings'), 'icon' => 'fa fa-cog', 'href' => admin_url('task_control/settings'),
        ]);
    }
}
