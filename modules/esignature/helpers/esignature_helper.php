<?php

defined('BASEPATH') or exit('No direct script access allowed');

function esignature_can_view_any(): bool
{
    return staff_can('view', ESIGNATURE_MODULE_NAME) || staff_can('view_own', ESIGNATURE_MODULE_NAME);
}

function esignature_can_view_document($document): bool
{
    if (!$document) {
        return false;
    }

    if (staff_can('view', ESIGNATURE_MODULE_NAME) || is_admin()) {
        return true;
    }

    if (staff_can('view_own', ESIGNATURE_MODULE_NAME)) {
        return (int) $document->created_by === (int) get_staff_user_id();
    }

    return false;
}

function esignature_status_badge(string $status): string
{
    $map = [
        'draft'       => ['default', _l('esignature_status_draft')],
        'sent'        => ['info', _l('esignature_status_sent')],
        'in_progress' => ['primary', _l('esignature_status_in_progress')],
        'completed'   => ['success', _l('esignature_status_completed')],
        'declined'    => ['danger', _l('esignature_status_declined')],
        'expired'     => ['warning', _l('esignature_status_expired')],
        'cancelled'   => ['default', _l('esignature_status_cancelled')],
    ];

    $cfg = $map[$status] ?? ['default', ucfirst($status)];

    return '<span class="label label-' . $cfg[0] . '">' . e($cfg[1]) . '</span>';
}

function esignature_signer_status_badge(string $status, bool $isLocked = false): string
{
    if ($isLocked) {
        return '<span class="label label-danger">' . e(_l('esignature_signer_locked')) . '</span>';
    }

    $map = [
        'waiting'  => ['default', _l('esignature_signer_waiting')],
        'pending'  => ['info', _l('esignature_signer_pending')],
        'opened'   => ['primary', _l('esignature_signer_opened')],
        'signed'   => ['success', _l('esignature_signer_signed')],
        'declined' => ['danger', _l('esignature_signer_declined')],
    ];

    $cfg = $map[$status] ?? ['default', ucfirst($status)];

    return '<span class="label label-' . $cfg[0] . '">' . e($cfg[1]) . '</span>';
}

function esignature_signer_colors(): array
{
    return [
        '#2563eb', // Blue
        '#059669', // Emerald
        '#d97706', // Amber
        '#7c3aed', // Violet
        '#db2777', // Pink
        '#0891b2', // Cyan
        '#dc2626', // Red
        '#4f46e5', // Indigo
        '#65a30d', // Lime
        '#ea580c', // Orange
    ];
}

function esignature_doc_dir(int $docId): string
{
    return ESIGNATURE_DOCS_FOLDER . $docId . '/';
}

function esignature_template_dir(int $templateId): string
{
    return ESIGNATURE_TEMPLATES_FOLDER . $templateId . '/';
}

function esignature_safe_realpath(string $path, string $allowedRoot): ?string
{
    $realRoot = realpath($allowedRoot);
    $realPath = realpath($path);
    if ($realRoot === false || $realPath === false) {
        return null;
    }

    $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
    $normPath = str_replace('\\', '/', $realPath);

    if (strpos($normPath, $realRoot) !== 0) {
        return null;
    }

    return $realPath;
}

function esignature_parse_browser(?string $ua): string
{
    if (empty($ua)) {
        return 'Unknown';
    }

    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false) {
        $browser = 'Microsoft Edge';
    } elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) {
        $browser = 'Google Chrome';
    } elseif (stripos($ua, 'Firefox/') !== false) {
        $browser = 'Mozilla Firefox';
    } elseif (stripos($ua, 'Safari/') !== false && stripos($ua, 'Chrome/') === false) {
        $browser = 'Apple Safari';
    }

    $os = 'Desktop';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
        $os = 'iOS';
    } elseif (stripos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    } elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    return $browser . ' (' . $os . ')';
}
