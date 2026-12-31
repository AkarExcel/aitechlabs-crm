<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Muse Connector
Description: A secure REST API that lets an external AI assistant help run the business. Token access with separate scopes, rate limit and audit log. Clients (calling list, follow-ups, logging calls, birthdays), read-only business and finance views, and a few safe write actions. Does not change any core CRM file.
Version: 1.0.1
Requires at least: 3.0.*
*/

define('MUSE_CONNECTOR_MODULE', 'muse_connector');
define('MUSE_CONNECTOR_API_VERSION', '1.0');

register_language_files(MUSE_CONNECTOR_MODULE, [MUSE_CONNECTOR_MODULE]);
get_instance()->load->helper(MUSE_CONNECTOR_MODULE . '/muse_connector');

register_activation_hook(MUSE_CONNECTOR_MODULE, 'muse_connector_activate');

function muse_connector_activate()
{
    require_once __DIR__ . '/install.php';
}

register_uninstall_hook(MUSE_CONNECTOR_MODULE, 'muse_connector_uninstall');

function muse_connector_uninstall()
{
    require_once __DIR__ . '/uninstall.php';
}

hooks()->add_action('admin_init', 'muse_connector_upgrade');
hooks()->add_action('admin_init', 'muse_connector_menu');

// Perfex keeps no "last edited" time on customers, so note it here for the API's updated_since filter.
hooks()->add_action('client_updated', 'muse_connector_client_updated');
hooks()->add_action('contact_updated', 'muse_connector_contact_changed');
hooks()->add_action('contact_created', 'muse_connector_contact_changed');
hooks()->add_action('after_client_deleted', 'muse_connector_client_deleted');
