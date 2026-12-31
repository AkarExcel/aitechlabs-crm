<?php

defined('BASEPATH') or exit('No direct script access allowed');

// Removes only what this module created. Notes it added to customers stay in the CRM.
$CI = &get_instance();
foreach (['muse_api_tokens', 'muse_api_audit_logs', 'muse_client_activity', 'muse_client_meta', 'muse_rate_limits'] as $table) {
    $CI->db->query('DROP TABLE IF EXISTS `' . db_prefix() . $table . '`');
}
foreach (['crm_name', 'due_days', 'groups', 'dob_field', 'whatsapp_field', 'crm_notes', 'schema'] as $option) {
    delete_option('muse_connector_' . $option);
}
