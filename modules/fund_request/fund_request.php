<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Fund Requests
Module URI: https://decentitservice.com
Description: Multi-stage fund requisition and disbursement approval workflow (staff request -> Operations Manager authorization -> appointed manager approval -> conditional MD approval -> Accountant disbursement), with admin-assigned approver roles and a strict, permission-gated audit trail. Also includes Imprest: a bulk cash advance to the Accountant (Operations Manager authorize -> MD disburse) covering several existing fund requests plus miscellaneous items, retired/accounted for item by item.
Version: 1.1.5
Requires at least: 3.0.*
Author: DECENT IT SERVICES LTD
Author URI: https://decentitservice.com
*/

define('FUND_REQUEST_MODULE', 'fund_request');
define('FUND_REQUEST_UPLOAD_FOLDER', module_dir_path(FUND_REQUEST_MODULE, 'uploads'));

$CI = &get_instance();
$CI->load->helper(FUND_REQUEST_MODULE . '/fund_request');
$CI->load->helper(FUND_REQUEST_MODULE . '/fund_request_imprest');

register_language_files(FUND_REQUEST_MODULE, [FUND_REQUEST_MODULE, FUND_REQUEST_MODULE . '_imprest']);

register_activation_hook(FUND_REQUEST_MODULE, function () {
    require_once(__DIR__ . '/install.php');
});

register_merge_fields('fund_request/merge_fields/fund_request_merge_fields');
register_merge_fields('fund_request/merge_fields/fund_imprest_merge_fields');

register_cron_task('fund_request_stale_balance_reminders');
hooks()->add_action('admin_init', 'fund_request_permissions');
hooks()->add_action('admin_init', 'fund_request_init_menu_items');

/**
 * Only ordinary Perfex capabilities live here: general visibility (view/
 * view_own), whether you can submit a request at all (create), and narrow
 * self-record edit/delete. Deliberately NOT registered here: authorize /
 * approve / md_approve / disburse - those are never Setup > Roles
 * checkboxes. Stage authority is granted in exactly one place, the
 * module's own Settings page (fund_request/settings, admin-only), and is
 * checked live against tblfund_request_role_staff - see
 * fund_request_is_role_holder() in helpers/fund_request_helper.php for why.
 */
function fund_request_permissions()
{
    $capabilities = [];
    $capabilities['capabilities'] = [
        'view'     => _l('permission_view') . '(' . _l('permission_global') . ')',
        'view_own' => _l('permission_view_own'),
        'create'   => _l('permission_create'),
        'edit'     => _l('permission_edit'),
        'delete'   => _l('permission_delete'),
    ];

    register_staff_capabilities(FUND_REQUEST_MODULE, $capabilities, _l('fund_requests'));
}

/**
 * Sidebar menu - visibility here is a UX affordance only, every target
 * still re-gates server-side regardless of whether the menu item is shown.
 */
function fund_request_init_menu_items()
{
    $CI = &get_instance();

    $canViewAll   = fund_request_can_view_all();
    $canCreate    = staff_can('create', FUND_REQUEST_MODULE);
    $canViewOwn   = staff_can('view_own', FUND_REQUEST_MODULE);
    $isRoleHolder = fund_request_is_any_role_holder();
    $isAdmin      = is_admin();

    $canCreateImprest    = fund_request_imprest_can_create();
    $isImprestRoleHolder = fund_request_imprest_is_any_role_holder();

    if (!$canViewAll && !$canCreate && !$canViewOwn && !$isRoleHolder && !$isAdmin && !$canCreateImprest && !$isImprestRoleHolder) {
        return;
    }

    $CI->app_menu->add_sidebar_menu_item('fund-requests', [
        'name' => _l('fund_requests'),
        'icon' => 'fa fa-money-bill-wave',
        'href' => admin_url('fund_request/requests'),
        'position' => 40,
    ]);

    if ($canViewAll) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_all',
            'name' => _l('fund_request_all_requests'),
            'icon' => 'fa fa-list-alt',
            'href' => admin_url('fund_request/requests'),
        ]);
    }

    if ($canCreate || $canViewOwn) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_mine',
            'name' => _l('fund_request_my_requests'),
            'icon' => 'fa fa-inbox',
            'href' => admin_url('fund_request/requests?mine=1'),
        ]);
    }

    if ($isRoleHolder) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_awaiting',
            'name' => _l('fund_request_awaiting_my_action'),
            'icon' => 'fa fa-hourglass-half',
            'href' => admin_url('fund_request/requests?awaiting=1'),
        ]);
    }

    if ($canCreate) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_new',
            'name' => _l('fund_request_new_request'),
            'icon' => 'fa fa-plus-circle',
            'href' => admin_url('fund_request/request'),
        ]);
    }

    if ($canCreateImprest || $isImprestRoleHolder || $canViewAll || $isAdmin) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_imprest',
            'name' => _l('fund_request_imprest_menu'),
            'icon' => 'fa fa-hand-holding-usd',
            'href' => admin_url('fund_request/imprest/requests'),
        ]);
    }

    if ($isAdmin) {
        $CI->app_menu->add_sidebar_children_item('fund-requests', [
            'slug' => 'fund_request_settings',
            'name' => _l('fund_request_settings'),
            'icon' => 'fa fa-cog',
            'href' => admin_url('fund_request/settings'),
        ]);
    }
}
