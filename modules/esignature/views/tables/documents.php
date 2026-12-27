<?php

defined('BASEPATH') or exit('No direct script access allowed');

$aColumns = [
    db_prefix() . 'esignature_documents.id as id',
    'title',
    'status',
    'rel_type',
    'created_at',
    'expires_at',
];

$sIndexColumn = 'id';
$sTable       = db_prefix() . 'esignature_documents';
$where        = [];

if (!staff_can('view', ESIGNATURE_MODULE_NAME) && !is_admin()) {
    $where[] = 'AND ' . db_prefix() . 'esignature_documents.created_by=' . (int) get_staff_user_id();
}

$result  = data_tables_init($aColumns, $sIndexColumn, $sTable, [], $where, ['rel_id', 'signing_order_enabled']);
$output  = $result['output'];
$rResult = $result['rResult'];

foreach ($rResult as $aRow) {
    $row = [];
    $id  = (int) $aRow['id'];

    $titleHtml = '<a href="' . admin_url('esignature/view/' . $id) . '" class="tw-font-medium">' . e($aRow['title']) . '</a>';
    $titleHtml .= '<div class="row-options">';
    $titleHtml .= '<a href="' . admin_url('esignature/view/' . $id) . '">' . _l('view') . '</a>';
    if ($aRow['status'] === 'draft' && staff_can('create', ESIGNATURE_MODULE_NAME)) {
        $titleHtml .= ' | <a href="' . admin_url('esignature/design/' . $id) . '">' . _l('esignature_design_fields') . '</a>';
    }
    if (staff_can('delete', ESIGNATURE_MODULE_NAME)) {
        $titleHtml .= ' | <a href="' . admin_url('esignature/delete/' . $id) . '" class="text-danger _delete">' . _l('delete') . '</a>';
    }
    $titleHtml .= '</div>';

    $signersTotal  = total_rows(db_prefix() . 'esignature_signers', ['document_id' => $id]);
    $signersSigned = total_rows(db_prefix() . 'esignature_signers', ['document_id' => $id, 'status' => 'signed']);

    $relLabel = '-';
    if (!empty($aRow['rel_type']) && !empty($aRow['rel_id'])) {
        $relLabel = ucfirst($aRow['rel_type']) . ' #' . (int) $aRow['rel_id'];
    }

    $row[] = $id;
    $row[] = $titleHtml;
    $row[] = esignature_status_badge($aRow['status']);
    $row[] = $signersSigned . ' / ' . $signersTotal;
    $row[] = e($relLabel);
    $row[] = e(_dt($aRow['created_at']));
    $row[] = !empty($aRow['expires_at']) ? e(_dt($aRow['expires_at'])) : '-';

    $row['DT_RowClass'] = 'has-row-options';
    $output['aaData'][] = $row;
}
