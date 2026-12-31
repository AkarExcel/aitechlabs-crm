<?php

defined('BASEPATH') or exit('No direct script access allowed');

function muse_connector_scopes()
{
    return ['clients:read', 'clients:write-activity', 'business:read', 'finance:read', 'business:write'];
}

/** Endpoint groups that can be switched off in the settings. "writes" covers everything needing business:write. */
function muse_connector_groups()
{
    return ['clients', 'business', 'finance', 'writes'];
}

/**
 * Uploading a newer copy over an installed module does not run install.php again, so settings that arrived in a later
 * version are filled in here. Writes stay off until an administrator switches them on.
 */
function muse_connector_upgrade()
{
    if ((int) get_option('muse_connector_schema') >= 2) {
        return;
    }
    $groups = array_filter(explode(',', (string) get_option('muse_connector_groups')));
    update_option('muse_connector_groups', implode(',', array_unique(array_merge($groups, ['business', 'finance']))));
    add_option('muse_connector_schema', '2');
    update_option('muse_connector_schema', '2');
}

/** The name shown for a customer: company, otherwise the primary contact. @return array id => name */
function muse_connector_client_names(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    $CI    = &get_instance();
    $names = [];
    $rows  = $CI->db->query('SELECT c.userid, c.company, p.firstname, p.lastname FROM ' . db_prefix() . 'clients c
        LEFT JOIN ' . db_prefix() . 'contacts p ON p.userid = c.userid AND p.is_primary = 1 WHERE c.userid IN ?', [$ids])->result();
    foreach ($rows as $r) {
        $names[(int) $r->userid] = trim((string) $r->company) !== '' ? $r->company : trim($r->firstname . ' ' . $r->lastname);
    }

    return $names;
}

/** @return array staff id => full name */
function muse_connector_staff_names()
{
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (get_instance()->db->query('SELECT staffid, firstname, lastname FROM ' . db_prefix() . 'staff')->result() as $r) {
            $names[(int) $r->staffid] = trim($r->firstname . ' ' . $r->lastname);
        }
    }

    return $names;
}

/** {id, name} for a person in an answer, or null. */
function muse_connector_person($id, $names = null)
{
    $id    = (int) $id;
    $names = $names === null ? muse_connector_staff_names() : $names;

    return $id > 0 ? ['id' => $id, 'name' => $names[$id] ?? null] : null;
}

/** Payments plus applied credit notes. @return array invoice id => amount */
function muse_connector_paid(array $invoice_ids)
{
    $ids  = array_values(array_unique(array_filter(array_map('intval', $invoice_ids))));
    $paid = [];
    if (!$ids) {
        return $paid;
    }
    $CI  = &get_instance();
    $sql = 'SELECT invoiceid AS id, SUM(amount) AS amount FROM ' . db_prefix() . 'invoicepaymentrecords WHERE invoiceid IN ? GROUP BY invoiceid
        UNION ALL SELECT invoice_id, SUM(amount) FROM ' . db_prefix() . 'credits WHERE invoice_id IN ? GROUP BY invoice_id';
    foreach ($CI->db->query($sql, [$ids, $ids])->result() as $r) {
        $paid[(int) $r->id] = ($paid[(int) $r->id] ?? 0) + (float) $r->amount;
    }

    return $paid;
}

function muse_connector_invoice_status($status)
{
    return [1 => 'unpaid', 2 => 'paid', 3 => 'partially_paid', 4 => 'overdue', 5 => 'cancelled', 6 => 'draft'][(int) $status] ?? 'unknown';
}

/** CRM task status id => the name used by the API. Statuses added by other modules get a name made from their label. */
function muse_connector_task_statuses()
{
    static $map = null;
    if ($map === null) {
        $map = [1 => 'not_started', 2 => 'awaiting_feedback', 3 => 'testing', 4 => 'in_progress', 5 => 'complete'];
        get_instance()->load->model('tasks_model');
        foreach (get_instance()->tasks_model->get_statuses() as $status) {
            if (!isset($map[(int) $status['id']])) {
                $map[(int) $status['id']] = (int) $status['id'] === 6 ? 'awaiting_confirmation' : slug_it($status['name'], ['separator' => '_']);
            }
        }
    }

    return $map;
}

function muse_connector_priorities()
{
    return [1 => 'low', 2 => 'medium', 3 => 'high', 4 => 'urgent'];
}

function muse_connector_group_enabled($group)
{
    return in_array($group, explode(',', (string) get_option('muse_connector_groups')), true);
}

function muse_connector_crm_name()
{
    $name = trim((string) get_option('muse_connector_crm_name'));

    return $name !== '' ? $name : (string) get_option('companyname');
}

function muse_connector_due_days()
{
    $days = (int) get_option('muse_connector_due_days');

    return $days > 0 ? $days : 30;
}

/**
 * The custom field holding date of birth or WhatsApp number: the one chosen in the module settings, otherwise the first
 * active customer or contact field whose name says so. Returns null when this CRM has none.
 *
 * @param  string $what 'dob' | 'whatsapp'
 */
function muse_connector_custom_field($what)
{
    static $found = [];
    if (array_key_exists($what, $found)) {
        return $found[$what];
    }

    $CI     = &get_instance();
    $option = $what === 'dob' ? 'muse_connector_dob_field' : 'muse_connector_whatsapp_field';
    $chosen = (string) get_option($option);
    if ($chosen === 'none') {
        return $found[$what] = null;
    }

    $fields = $CI->db->query('SELECT id, fieldto, name FROM ' . db_prefix() . "customfields WHERE fieldto IN ('contacts', 'customers') AND active = 1 ORDER BY fieldto, id")->result();
    foreach ($fields as $field) {
        if ($chosen !== '' && (int) $field->id === (int) $chosen) {
            return $found[$what] = $field;
        }
    }
    $pattern = $what === 'dob' ? '/birth\s*day|date of birth|\bd\.?o\.?b\b/i' : '/whats\s*app/i';
    foreach ($fields as $field) {
        if (preg_match($pattern, $field->name)) {
            return $found[$what] = $field;
        }
    }

    return $found[$what] = null;
}

/** True when a module is active and its table is there, so related data is only offered where it exists. */
function muse_connector_has($module, $table)
{
    $CI = &get_instance();

    return $CI->app_modules->is_active($module) && $CI->db->table_exists(db_prefix() . $table);
}

function muse_connector_menu()
{
    if (!is_admin()) {
        return;
    }
    get_instance()->app_menu->add_setup_menu_item('muse-connector', [
        'name'     => _l('muse_connector'),
        'href'     => admin_url('muse_connector'),
        'position' => 66,
        'badge'    => [],
    ]);
}

function muse_connector_touch_client($client_id)
{
    $CI = &get_instance();
    if ((int) $client_id < 1 || !$CI->db->table_exists(db_prefix() . 'muse_client_meta')) {
        return;
    }
    $now = date('Y-m-d H:i:s');
    $CI->db->query('INSERT INTO ' . db_prefix() . 'muse_client_meta (client_id, record_updated_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE record_updated_at = ?', [(int) $client_id, $now, $now]);
}

function muse_connector_client_updated($data)
{
    muse_connector_touch_client(is_array($data) ? ($data['id'] ?? 0) : $data);
}

function muse_connector_contact_changed($contact_id)
{
    $CI  = &get_instance();
    $row = $CI->db->query('SELECT userid FROM ' . db_prefix() . 'contacts WHERE id = ?', [(int) $contact_id])->row();
    if ($row) {
        muse_connector_touch_client($row->userid);
    }
}

function muse_connector_client_deleted($client_id)
{
    $CI = &get_instance();
    foreach (['muse_client_meta', 'muse_client_activity'] as $table) {
        if ($CI->db->table_exists(db_prefix() . $table)) {
            $CI->db->query('DELETE FROM ' . db_prefix() . $table . ' WHERE client_id = ?', [(int) $client_id]);
        }
    }
}

/** A database date and time as ISO 8601 with the CRM's time zone. */
function muse_connector_iso($value)
{
    if (!$value || strpos($value, '0000') === 0) {
        return null;
    }
    $time = strtotime($value);

    return $time === false ? null : date('c', $time);
}
