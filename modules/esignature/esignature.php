<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: E-Signature
Description: Send any PDF or templated contract to be signed online with multi-signer order, field placement, access codes, reminders, expiry, and SHA-256 audit certificate.
Version: 1.0.0
Requires at least: 3.4.*
Author: AI Tech Labs
*/

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

define('ESIGNATURE_MODULE_NAME', 'esignature');
define('ESIGNATURE_UPLOADS_FOLDER', FCPATH . 'uploads/esignature/');
define('ESIGNATURE_DOCS_FOLDER', ESIGNATURE_UPLOADS_FOLDER . 'docs/');
define('ESIGNATURE_TEMPLATES_FOLDER', ESIGNATURE_UPLOADS_FOLDER . 'templates/');

register_activation_hook(ESIGNATURE_MODULE_NAME, 'esignature_module_activation_hook');
register_uninstall_hook(ESIGNATURE_MODULE_NAME, 'esignature_module_uninstall_hook');
register_language_files(ESIGNATURE_MODULE_NAME, [ESIGNATURE_MODULE_NAME]);
register_merge_fields(['esignature/merge_fields/esignature_merge_fields']);
register_cron_task('esignature_cron_run');

hooks()->add_action('admin_init', 'esignature_module_init_menu_items');
hooks()->add_action('admin_init', 'esignature_permissions');
hooks()->add_filter('numbers_of_features_using_cron_job', 'esignature_numbers_of_features_using_cron_job');
hooks()->add_filter('used_cron_features', 'esignature_used_cron_features');
hooks()->add_filter('module_esignature_action_links', 'module_esignature_action_links');
hooks()->add_action('after_lead_lead_tabs', 'esignature_lead_tab');
hooks()->add_action('after_lead_tabs_content', 'esignature_lead_tab_content');

function esignature_module_activation_hook()
{
    $CI = &get_instance();
    require_once __DIR__ . '/install.php';
}

function esignature_module_uninstall_hook()
{
    $CI = &get_instance();
    require_once __DIR__ . '/uninstall.php';
}

function module_esignature_action_links(array $actions): array
{
    $actions[] = '<a href="' . admin_url('esignature') . '">' . _l('esignature') . '</a>';
    return $actions;
}

function esignature_permissions()
{
    $capabilities = [
        'capabilities' => [
            'view_own'  => _l('permission_view_own'),
            'view'      => _l('permission_view') . ' (' . _l('permission_global') . ')',
            'create'    => _l('permission_create'),
            'delete'    => _l('permission_delete'),
            'templates' => _l('esignature_permission_templates'),
        ],
    ];

    register_staff_capabilities(ESIGNATURE_MODULE_NAME, $capabilities, _l('esignature'));
}

function esignature_module_init_menu_items()
{
    $CI = &get_instance();
    $CI->load->helper(ESIGNATURE_MODULE_NAME . '/esignature');

    if (esignature_can_view_any()) {
        $CI->app_menu->add_sidebar_menu_item('esignature', [
            'name'     => _l('esignature'),
            'collapse' => true,
            'position' => 28,
            'icon'     => 'fa-solid fa-file-signature',
        ]);

        $CI->app_menu->add_sidebar_children_item('esignature', [
            'slug'     => 'esignature-documents',
            'name'     => _l('esignature_documents'),
            'href'     => admin_url('esignature'),
            'position' => 5,
        ]);

        if (staff_can('create', ESIGNATURE_MODULE_NAME)) {
            $CI->app_menu->add_sidebar_children_item('esignature', [
                'slug'     => 'esignature-create',
                'name'     => _l('esignature_new_document'),
                'href'     => admin_url('esignature/create'),
                'position' => 10,
            ]);
        }

        if (staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            $CI->app_menu->add_sidebar_children_item('esignature', [
                'slug'     => 'esignature-templates',
                'name'     => _l('esignature_templates'),
                'href'     => admin_url('esignature/templates'),
                'position' => 15,
            ]);
        }

        $CI->app_tabs->add_customer_profile_tab('esignature', [
            'name'     => _l('esignature'),
            'icon'     => 'fa-solid fa-file-signature',
            'view'     => 'esignature/tabs/customer_tab',
            'position' => 45,
            'visible'  => true,
        ]);

        $CI->app_tabs->add_project_tab('esignature', [
            'name'     => _l('esignature'),
            'icon'     => 'fa-solid fa-file-signature',
            'view'     => 'esignature/tabs/project_tab',
            'position' => 45,
            'visible'  => true,
        ]);
    }
}

function esignature_lead_tab($lead)
{
    if (!empty($lead) && esignature_can_view_any()) {
        echo '<li role="presentation"><a href="#lead_esignature" aria-controls="lead_esignature" role="tab" data-toggle="tab"><i class="fa-solid fa-file-signature menu-icon"></i> ' . _l('esignature') . '</a></li>';
    }
}

function esignature_lead_tab_content($lead)
{
    if (!empty($lead) && esignature_can_view_any()) {
        $CI = &get_instance();
        $CI->load->view('esignature/tabs/lead_tab', ['lead' => $lead]);
    }
}

function esignature_numbers_of_features_using_cron_job($number)
{
    $CI = &get_instance();
    if ($CI->db->table_exists(db_prefix() . 'esignature_documents')) {
        $CI->db->where_in('status', ['sent', 'in_progress']);
        $CI->db->group_start();
        $CI->db->where('expires_at IS NOT NULL', null, false);
        $CI->db->or_where('reminder_interval_days >', 0);
        $CI->db->group_end();
        $number += (int) $CI->db->count_all_results(db_prefix() . 'esignature_documents');
    }

    return $number;
}

function esignature_used_cron_features($features)
{
    $CI = &get_instance();
    if ($CI->db->table_exists(db_prefix() . 'esignature_documents')) {
        $CI->db->where_in('status', ['sent', 'in_progress']);
        $CI->db->group_start();
        $CI->db->where('expires_at IS NOT NULL', null, false);
        $CI->db->or_where('reminder_interval_days >', 0);
        $CI->db->group_end();
        if ($CI->db->count_all_results(db_prefix() . 'esignature_documents') > 0) {
            $features[] = _l('esignature');
        }
    }

    return $features;
}

function esignature_cron_run($manually = false)
{
    $CI = &get_instance();
    $CI->load->library(ESIGNATURE_MODULE_NAME . '/esignature_cron');
    $CI->esignature_cron->run($manually);
}
