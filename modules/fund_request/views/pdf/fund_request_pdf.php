<?php

defined('BASEPATH') or exit('No direct script access allowed');

$dimensions = $pdf->getPageDimensions();

$info_left = pdf_logo_url();
$info_right = '<h2>' . _l('fund_request_form_title') . '</h2><h4>' . html_escape($request->reference_no) . '</h4>';

pdf_multi_row($info_left, $info_right, $pdf, ($dimensions['wk'] / 2) - $dimensions['lm']);

$pdf->ln(10);

$html = '<div style="color:#424242;">';
$html .= format_organization_info();
$html .= '</div><br>';

if ($request->status === 'rejected') {
    $html .= '<p style="color:#c0392b;"><strong>' . _l('fund_request_rejected_stamp', [_l('fund_request_stage_' . $request->rejected_stage), html_escape($request->rejection_reason)]) . '</strong></p>';
} elseif ($request->status === 'cancelled') {
    $html .= '<p style="color:#7f8c8d;"><strong>' . _l('fund_request_cancelled_stamp') . '</strong></p>';
}

$html .= '<p><strong>1. ' . _l('fund_request_title') . ':</strong> ' . html_escape($request->title) . '</p>';
$html .= '<p><strong>2. ' . _l('fund_request_purpose') . ':</strong><br>' . nl2br(html_escape($request->purpose)) . '</p>';
$html .= '<p><strong>3. ' . _l('fund_request_solution') . ':</strong><br>' . nl2br(html_escape($request->solution)) . '</p>';

$html .= '<p><strong>4. ' . _l('fund_request_items') . ':</strong></p>';
$html .= '<table cellpadding="5" border="1" style="border-collapse:collapse;width:100%;">';
$html .= '<tr style="background-color:#f2f2f2;"><th width="8%">S/N</th><th width="30%">' . _l('fund_request_item_name') . '</th><th width="42%">' . _l('fund_request_item_description') . '</th><th width="20%">' . _l('fund_request_item_cost') . '</th></tr>';

$sn = 1;
foreach ($items as $item) {
    $html .= '<tr>';
    $html .= '<td>' . $sn++ . '</td>';
    $html .= '<td>' . html_escape($item->item_name) . '</td>';
    $html .= '<td>' . html_escape($item->description) . '</td>';
    $html .= '<td align="right">' . app_format_money($item->cost, $currency) . '</td>';
    $html .= '</tr>';
}

$html .= '<tr style="background-color:#f2f2f2;"><td colspan="3" align="right"><strong>' . _l('fund_request_total') . '</strong></td><td align="right"><strong>' . app_format_money($request->total_amount, $currency) . '</strong></td></tr>';
$html .= '</table><br>';

$html .= '<p><strong>' . _l('fund_request_account_details') . ':</strong></p>';
$html .= '<table cellpadding="5" border="1" style="border-collapse:collapse;width:100%;">';
$html .= '<tr style="background-color:#f2f2f2;"><th>' . _l('fund_request_account_name') . '</th><th>' . _l('fund_request_account_number') . '</th><th>' . _l('fund_request_bank_name') . '</th></tr>';
$html .= '<tr><td>' . html_escape($request->account_name) . '</td><td>' . html_escape($request->account_number) . '</td><td>' . html_escape($request->bank_name) . '</td></tr>';
$html .= '</table><br>';

$CI = &get_instance();
$pdf_payments = $CI->db->where('fund_request_id', (int) $request->id)->order_by('paid_on')->order_by('id')->get(db_prefix() . 'fund_request_payments')->result();
$pdf_schedule = $CI->db->table_exists(db_prefix() . 'fund_request_schedule') ? $CI->db->where('fund_request_id', (int) $request->id)->order_by('stage_order')->order_by('id')->get(db_prefix() . 'fund_request_schedule')->result() : [];
if (!empty($pdf_schedule)) {
    $html .= '<p><strong>' . _l('fund_request_schedule_title') . ':</strong></p><table cellpadding="5" border="1" style="border-collapse:collapse;width:100%;"><tr style="background-color:#f2f2f2;"><th width="8%">S/N</th><th width="40%">' . _l('fund_request_schedule_stage') . '</th><th width="32%">' . _l('fund_request_schedule_when') . '</th><th width="20%">' . _l('fund_request_item_cost') . '</th></tr>';
    foreach ($pdf_schedule as $i => $sr) {
        $html .= '<tr><td>' . ($i + 1) . '</td><td>' . html_escape($sr->description) . '</td><td>' . html_escape((string) $sr->due_note) . '</td><td align="right">' . app_format_money($sr->amount, $currency) . '</td></tr>';
    }
    $html .= '</table><br>';
}
if (!empty($pdf_payments)) {
    $html .= '<p><strong>' . _l('fund_request_payments_title') . ':</strong></p><table cellpadding="5" border="1" style="border-collapse:collapse;width:100%;"><tr style="background-color:#f2f2f2;"><th width="20%">' . _l('fund_request_payment_date') . '</th><th width="52%">' . _l('fund_request_payment_reference') . '</th><th width="28%">' . _l('fund_request_payment_amount') . '</th></tr>';
    $paid_sum = 0.0;
    foreach ($pdf_payments as $pp) {
        $paid_sum += (float) $pp->amount;
        $html .= '<tr><td>' . _d($pp->paid_on) . '</td><td>' . html_escape((string) $pp->reference) . '</td><td align="right">' . app_format_money($pp->amount, $currency) . '</td></tr>';
    }
    $html .= '<tr style="background-color:#f2f2f2;"><td colspan="2" align="right"><strong>' . _l('fund_request_payments_total') . '</strong></td><td align="right"><strong>' . app_format_money($paid_sum, $currency) . '</strong></td></tr>';
    if ((int) $request->balance_closed === 1) {
        $html .= '<tr><td colspan="2" align="right">' . _l('fund_request_balance_closed_label') . ': ' . html_escape((string) $request->balance_closed_reason) . '</td><td align="right">' . app_format_money((float) $request->total_amount - $paid_sum, $currency) . '</td></tr>';
    } elseif ($request->status === 'pending_disbursement') {
        $html .= '<tr><td colspan="2" align="right"><strong>' . _l('fund_request_balance_left') . '</strong></td><td align="right"><strong>' . app_format_money((float) $request->total_amount - $paid_sum, $currency) . '</strong></td></tr>';
    }
    $html .= '</table><br>';
}

// 5-column signature block, sourced solely from the activity-log
// signature data resolved by Fund_requests_model::get_signature_data().
$columns = [
    'requested'   => _l('fund_request_signature_requested_by'),
    'authorized'  => _l('fund_request_signature_authorized_by'),
    'approved'    => _l('fund_request_signature_approved_by'),
    'md_approved' => _l('fund_request_signature_md_approval'),
    'disbursed'   => _l('fund_request_signature_disbursed_by'),
];

$html .= '<table cellpadding="4" border="1" style="border-collapse:collapse;width:100%;font-size:9px;">';
$html .= '<tr style="background-color:#f2f2f2;">';
foreach ($columns as $label) {
    $html .= '<th width="20%">' . $label . '</th>';
}
$html .= '</tr>';

$rows = ['staff_name' => _l('fund_request_signature_name'), 'staff_designation' => _l('fund_request_signature_designation'), 'signature' => _l('fund_request_signature_signature'), 'date' => _l('fund_request_signature_date')];

foreach ($rows as $field => $row_label) {
    $html .= '<tr><td colspan="5" style="border:none;padding:2px;"><strong>' . $row_label . '</strong></td></tr>';
    $html .= '<tr>';
    foreach ($columns as $key => $label) {
        $sig = $signatures[$key];

        if ($key === 'md_approved' && !$sig && (int) $request->md_approval_required === 0) {
            $cell = $field === 'staff_name' ? _l('fund_request_md_not_required_badge') : '';
        } elseif ($key === 'approved' && !$sig && fund_request_appointed_manager_skipped($request)) {
            $cell = $field === 'staff_name' ? _l('fund_request_am_skipped_badge') : '';
        } elseif (!$sig && in_array($key, ['authorized', 'approved'], true) && fund_request_is_external($request)) {
            $cell = $field === 'staff_name' ? _l('fund_request_external_badge') : '';
        } elseif (!$sig) {
            $cell = '';
        } elseif ($field === 'signature') {
            $cell = _l('fund_request_electronically_approved_by', [html_escape($sig['staff_name']), _d($sig['date'])]);
        } elseif ($field === 'date') {
            $cell = _d($sig['date']);
        } else {
            $cell = html_escape($sig[$field]);
        }

        $html .= '<td>' . $cell . '</td>';
    }
    $html .= '</tr>';
}

$html .= '</table>';

$pdf->writeHTML($html, true, false, false, false, '');
