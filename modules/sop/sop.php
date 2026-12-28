<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: SOPs
Module URI: https://decentitservice.com
Description: Standard Operating Procedures - department-scoped SOPs authored in a rich-text editor, taken through a Draft -> Pending Review -> Published approval workflow by admin-assigned department approvers, with optional staff acknowledgment tracking and a compliance dashboard.
Version: 1.0.5
Requires at least: 3.0.*
Author: DECENT IT SERVICES LTD
Author URI: https://decentitservice.com
*/

define('SOP_MODULE', 'sop');
define('SOP_UPLOAD_FOLDER', module_dir_path(SOP_MODULE, 'uploads'));

$CI = &get_instance();
$CI->load->helper(SOP_MODULE . '/sop');

register_language_files(SOP_MODULE, [SOP_MODULE]);

register_activation_hook(SOP_MODULE, function () {
    require_once(__DIR__ . '/install.php');
});

register_merge_fields('sop/merge_fields/sop_merge_fields');

register_cron_task('sop_review_reminders');
hooks()->add_action('admin_init', 'sop_permissions');
hooks()->add_action('admin_init', 'sop_init_menu_items');

/**
 * Only ordinary Perfex capabilities live here: general visibility
 * (view), whether you can author an SOP at all (create), and narrow
 * self-record edit/delete. Deliberately NOT registered here: approve/
 * reject - those are never Setup > Roles checkboxes. Approval authority
 * is granted in exactly one place, the module's own Settings page
 * (sop/settings, admin-only), and is checked live against
 * tblsop_department_approvers - see sop_is_department_approver() in
 * helpers/sop_helper.php for why (is_admin()-flagged staff bypass every
 * registered capability, which would let any admin rubber-stamp SOPs
 * they were never appointed to own). Also deliberately NOT registered:
 * 'view_own' - every staff member can already view SOPs relevant to
 * them unconditionally (see sop_can_view_own() in helpers/
 * sop_helper.php) - it's a baseline right, not a per-staff toggle, so a
 * checkbox for it here would just be misleading (checking/unchecking it
 * would do nothing).
 */
function sop_permissions()
{
    $capabilities = [];
    $capabilities['capabilities'] = [
        'view'   => _l('permission_view') . '(' . _l('permission_global') . ')',
        'create' => _l('permission_create'),
        'edit'   => _l('permission_edit'),
        'delete' => _l('permission_delete'),
    ];

    register_staff_capabilities(SOP_MODULE, $capabilities, _l('sops'));
}

/**
 * Sidebar menu - visibility here is a UX affordance only, every target
 * still re-gates server-side regardless of whether the menu item is shown.
 */
function sop_init_menu_items()
{
    $CI = &get_instance();

    $canViewAll = sop_can_view_all();
    $canCreate  = staff_can('create', SOP_MODULE);
    $canViewOwn = sop_can_view_own();
    $isApprover = sop_is_any_department_approver() || sop_is_md();
    $isAdmin    = is_admin();

    if (!$canViewAll && !$canCreate && !$canViewOwn && !$isApprover && !$isAdmin) {
        return;
    }

    $CI->app_menu->add_sidebar_menu_item('sops', [
        'name'     => _l('sops'),
        'icon'     => 'fa fa-book',
        'href'     => admin_url('sop/documents'),
        'position' => 42,
    ]);

    $CI->app_menu->add_sidebar_children_item('sops', [
        'slug' => 'sop_browse',
        'name' => _l('sop_browse'),
        'icon' => 'fa fa-list-alt',
        'href' => admin_url('sop/documents'),
    ]);

    if ($canCreate || $canViewOwn) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_mine',
            'name' => _l('sop_my_documents'),
            'icon' => 'fa fa-inbox',
            'href' => admin_url('sop/documents?mine=1'),
        ]);
    }

    if ($isApprover) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_pending',
            'name' => _l('sop_pending_my_approval'),
            'icon' => 'fa fa-hourglass-half',
            'href' => admin_url('sop/documents?pending=1'),
        ]);
    }

    if ($canCreate) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_new',
            'name' => _l('sop_new'),
            'icon' => 'fa fa-plus-circle',
            'href' => admin_url('sop/document'),
        ]);
    }

    if (!empty(sop_guide_category_ids())) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_user_guides',
            'name' => _l('sop_user_guides'),
            'icon' => 'fa fa-book',
            'href' => admin_url('sop/documents?guides=1'),
        ]);
    }
    if ($canViewAll || $isApprover) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_compliance',
            'name' => _l('sop_compliance_dashboard'),
            'icon' => 'fa fa-check-square-o',
            'href' => admin_url('sop/compliance'),
        ]);
    }

    if ($isAdmin) {
        $CI->app_menu->add_sidebar_children_item('sops', [
            'slug' => 'sop_settings',
            'name' => _l('sop_settings'),
            'icon' => 'fa fa-cog',
            'href' => admin_url('sop/settings'),
        ]);
    }
}
