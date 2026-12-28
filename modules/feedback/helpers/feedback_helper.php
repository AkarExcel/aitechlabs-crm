<?php

defined('BASEPATH') or exit('No direct script access allowed');

function feedback_permissions()
{
    register_staff_capabilities(FEEDBACK_MODULE, [
        'capabilities' => [
            'manage' => _l('feedback_cap_manage'),
        ],
    ], _l('feedback'));
}

function feedback_is_handler($staff_id = null)
{
    $staff_id = $staff_id ?: get_staff_user_id();

    return $staff_id && (is_admin($staff_id) || staff_can('manage', 'feedback', $staff_id));
}

function feedback_menu()
{
    $CI = &get_instance();
    if (!is_staff_logged_in()) {
        return;
    }
    $badge = [];
    if (feedback_is_handler()) {
        $CI->load->model('feedback/feedback_model');
        $new = $CI->feedback_model->count_new();
        if ($new > 0) {
            $badge = ['value' => $new, 'color' => '#dc2626', 'type' => 'danger'];
        }
    }
    $CI->app_menu->add_sidebar_menu_item('feedback', [
        'name'     => _l('feedback'),
        'icon'     => 'fa-regular fa-lightbulb',
        'href'     => admin_url('feedback'),
        'position' => 20,
        'badge'    => $badge,
    ]);
}

function feedback_client_menu()
{
    if (is_client_logged_in()) {
        add_theme_menu_item(FEEDBACK_MODULE, [
            'name'     => _l('feedback'),
            'href'     => site_url('feedback/feedback_client'),
            'position' => 13,
        ]);
    }
}

/** The folder of one item's files, closed to direct web access. */
function feedback_upload_dir($item_id)
{
    $root = FCPATH . 'uploads/feedback/';
    if (!is_dir($root)) {
        @mkdir($root, 0755, true);
    }
    if (!is_file($root . '.htaccess')) {
        @file_put_contents($root . '.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n");
    }
    if (!is_file($root . 'index.html')) {
        @file_put_contents($root . 'index.html', '');
    }
    $dir = $root . (int) $item_id . '/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . 'index.html', '');
    }

    return $dir;
}

/** Sends a stored file to a person already checked to be allowed to see its item. */
function feedback_send_file($file)
{
    $path = FCPATH . 'uploads/feedback/' . (int) $file->item_id . '/' . basename($file->stored);
    if (!is_file($path)) {
        show_404();
    }
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
    $ext   = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="' . str_replace('"', '', Feedback_model::unpack($file->name)) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=600');
    readfile($path);
    die;
}

/** Plain stored text as safe HTML, with line breaks and clickable web addresses. */
function feedback_text($stored)
{
    $html = html_escape(Feedback_model::unpack((string) $stored));
    $html = preg_replace('~\b(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~i', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $html);

    return nl2br($html);
}

function feedback_title($item)
{
    return html_escape(Feedback_model::unpack($item->title));
}

function feedback_status_label($status)
{
    $class = ['new' => 'info', 'reviewing' => 'warning', 'planned' => 'primary', 'done' => 'success', 'declined' => 'default'][$status] ?? 'default';

    return '<span class="label label-' . $class . '">' . _l('feedback_status_' . $status) . '</span>';
}

/* ---------------- telling people ---------------- */

/** Work that must not make the person wait (email), done after the page has been sent. */
function feedback_after_response($fn)
{
    register_shutdown_function(function () use ($fn) {
        ignore_user_abort(true);
        @set_time_limit(120);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $fn();
        } catch (\Throwable $e) {
            log_message('error', 'feedback email: ' . $e->getMessage());
        }
    });
}

function feedback_send_email($to, $subject, $html)
{
    $to = trim((string) $to);
    if ($to === '') {
        return false;
    }
    $CI = &get_instance();
    $CI->email->clear(true);
    $CI->email->from(get_option('smtp_email'), get_option('companyname'));
    $CI->email->to($to);
    $CI->email->subject($subject);
    $CI->email->message('<div style="font-family:Arial,sans-serif;font-size:14px;">' . $html . '<p style="color:#888;font-size:12px;">' . html_escape(get_option('companyname')) . '</p></div>');

    return @$CI->email->send();
}

/**
 * Tells people about an item. $to = [['type' => 'staff'|'contact', 'id' => n], ...]. Staff get the bell and an
 * email; client contacts get an email (they have no bell). The person who did it is never told.
 */
function feedback_tell($item, array $to, $key, array $args, $subject, $message, $by)
{
    $CI = &get_instance();
    $CI->load->model('feedback/feedback_model');
    $bells  = [];
    $emails = [];
    foreach ($to as $p) {
        if ($p['type'] === $by['type'] && (int) $p['id'] === (int) $by['id']) {
            continue;
        }
        if ($p['type'] === 'staff') {
            add_notification(['description' => $key, 'touserid' => (int) $p['id'], 'fromuserid' => $by['type'] === 'staff' ? (int) $by['id'] : 0, 'link' => 'feedback/view/' . (int) $item->id, 'additional_data' => serialize($args)]);
            $bells[] = (int) $p['id'];
            $link = admin_url('feedback/view/' . (int) $item->id);
        } else {
            $link = site_url('feedback/feedback_client/show/' . (int) $item->id);
        }
        $email = $CI->feedback_model->person_email($p['type'], $p['id']);
        if ($email !== '') {
            $emails[] = [$email, $message . '<p><strong>' . feedback_title($item) . '</strong></p><p><a href="' . $link . '">' . _l('feedback_open') . '</a></p>'];
        }
    }
    if ($bells && function_exists('pusher_trigger_notification')) {
        pusher_trigger_notification($bells);
    }
    if ($emails) {
        feedback_after_response(function () use ($emails, $subject) {
            foreach ($emails as $e) {
                feedback_send_email($e[0], $subject, $e[1]);
            }
        });
    }
}

function feedback_handlers_list()
{
    $CI = &get_instance();
    $CI->load->model('feedback/feedback_model');

    return array_map(function ($id) { return ['type' => 'staff', 'id' => $id]; }, $CI->feedback_model->handler_ids());
}

function feedback_notify_new($item, $by)
{
    $CI = &get_instance();
    $name = $CI->feedback_model->person_name($by['type'], $by['id']);
    feedback_tell($item, feedback_handlers_list(), 'not_feedback_new', [_l('feedback_type_' . $item->type), $name], _l('feedback_mail_new', _l('feedback_type_' . $item->type)),
        '<p>' . html_escape($name) . ' ' . _l('feedback_mail_new_body') . ' (' . _l('feedback_type_' . $item->type) . '):</p>', $by);
}

function feedback_notify_comment($item, $by)
{
    $CI = &get_instance();
    $name  = $CI->feedback_model->person_name($by['type'], $by['id']);
    $owner = ['type' => $item->author_type, 'id' => (int) $item->author_id];
    $is_owner = $by['type'] === $owner['type'] && (int) $by['id'] === $owner['id'];
    // the sender wrote: tell the handlers. A handler wrote: tell the sender.
    feedback_tell($item, $is_owner ? feedback_handlers_list() : [$owner], 'not_feedback_reply', [$name], _l('feedback_mail_reply'),
        '<p>' . html_escape($name) . ' ' . _l('feedback_mail_reply_body') . '</p>', $by);
}

function feedback_notify_status($item, $by, $status, $note)
{
    feedback_tell($item, [['type' => $item->author_type, 'id' => (int) $item->author_id]], 'not_feedback_status', [_l('feedback_status_' . $status)], _l('feedback_mail_status'),
        '<p>' . _l('feedback_mail_status_body') . ' <strong>' . _l('feedback_status_' . $status) . '</strong>.</p>' . (trim((string) $note) !== '' ? '<p>' . nl2br(html_escape(trim($note))) . '</p>' : ''), $by);
}
