<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Fund_imprest_merge_fields extends App_merge_fields
{
    /**
     * Declares which keys are offered in the "insert merge field" picker in
     * Setup > Email Templates for the 4 fund_request_imprest_* templates -
     * purely a UI convenience. Substitution itself (format(), below) works
     * regardless of what's listed here.
     */
    public function build()
    {
        $templates = ['fund_request_imprest_action_required', 'fund_request_imprest_rejected', 'fund_request_imprest_disbursed', 'fund_request_imprest_closed'];

        $keys = [
            '{imprest_number}', '{imprest_title}', '{imprest_total_amount}', '{imprest_amount_accounted}',
            '{imprest_amount_left}', '{imprest_requester}', '{imprest_stage_label}', '{imprest_status}',
            '{imprest_link}', '{imprest_rejection_reason}',
        ];

        $fields = [];
        foreach ($keys as $key) {
            $fields[] = [
                'name'      => ucfirst(trim(str_replace(['{', '}', '_'], ' ', $key))),
                'key'       => $key,
                'available' => [],
                'templates' => $templates,
            ];
        }

        return $fields;
    }

    /**
     * @param int $imprest_id
     * @param string $stage_label optional - only meaningful for the
     *   "action required" template, which is reused for both forward
     *   transitions (authorization then disbursement) and needs to say
     *   which one.
     * @return array<string, string>
     */
    public function format($imprest_id, $stage_label = '')
    {
        $CI = &get_instance();
        $CI->load->model('fund_request/fund_imprest_model');

        $imprest = $CI->fund_imprest_model->get($imprest_id);
        if (!$imprest) {
            return [];
        }

        if ($imprest->status === 'rejected' && $stage_label === '') {
            $stage_label = _l('fund_request_stage_' . $imprest->rejected_stage);
        }

        return [
            '{imprest_number}'           => $imprest->reference_no,
            '{imprest_title}'            => $imprest->title,
            '{imprest_total_amount}'     => fund_request_format_amount($imprest->total_amount, $imprest->currency),
            '{imprest_amount_accounted}' => fund_request_format_amount($imprest->amount_accounted, $imprest->currency),
            '{imprest_amount_left}'      => fund_request_format_amount($imprest->total_amount - $imprest->amount_accounted, $imprest->currency),
            '{imprest_requester}'        => get_staff_full_name($imprest->requested_by),
            '{imprest_stage_label}'      => $stage_label,
            '{imprest_status}'           => fund_request_imprest_status_label($imprest->status),
            '{imprest_link}'             => admin_url('fund_request/imprest/view/' . $imprest->id),
            '{imprest_rejection_reason}' => (string) $imprest->rejection_reason,
        ];
    }
}
