<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Fund_request_merge_fields extends App_merge_fields
{
    /**
     * Declares which keys are offered in the "insert merge field" picker
     * in Setup > Email Templates for the 4 fund_request_* templates -
     * purely a UI convenience for the template editor. Substitution itself
     * (format(), below) works regardless of what's listed here.
     */
    public function build()
    {
        $templates = ['fund_request_action_required', 'fund_request_rejected', 'fund_request_disbursed', 'fund_request_status_update', 'fund_request_blocked', 'fund_request_unblocked', 'fund_request_comment_added'];

        $keys = [
            '{fund_request_number}', '{fund_request_title}', '{fund_request_amount}',
            '{fund_request_requester}', '{fund_request_stage_label}', '{fund_request_status}',
            '{fund_request_link}', '{fund_request_rejection_reason}', '{fund_request_disbursement_reference}',
            '{fund_request_hold_comment}', '{fund_request_comment}', '{fund_request_commenter}',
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
     * @param int $fund_request_id
     * @param string $stage_label optional - only meaningful for the
     *   "action required" template, which is reused across all 4 forward
     *   transitions and needs to say which one.
     * @param string $comment_text optional - only meaningful for the
     *   "comment added" template.
     * @param string $commenter_name optional - ditto.
     * @return array<string, string>
     */
    public function format($fund_request_id, $stage_label = '', $comment_text = '', $commenter_name = '')
    {
        $CI = &get_instance();
        $CI->load->model('fund_request/fund_requests_model');

        $request = $CI->fund_requests_model->get($fund_request_id);
        if (!$request) {
            return [];
        }

        $rejected_by = '';
        if ($request->status === 'rejected') {
            if ($stage_label === '') {
                $stage_label = _l('fund_request_stage_' . $request->rejected_stage);
            }

            $log_row = $CI->db->where('fund_request_id', $request->id)->where('action', 'rejected')
                ->order_by('id', 'DESC')->limit(1)->get(db_prefix() . 'fund_request_activity_log')->row();
            $rejected_by = $log_row ? $log_row->staff_name : '';
        }

        return [
            '{fund_request_number}'                 => $request->reference_no,
            '{fund_request_title}'                   => $request->title,
            '{fund_request_amount}'                   => fund_request_format_amount($request->total_amount, $request->currency),
            '{fund_request_requester}'                 => get_staff_full_name($request->requested_by),
            '{fund_request_stage_label}'               => $stage_label,
            '{fund_request_status}'                    => fund_request_status_label($request->status),
            '{fund_request_link}'                       => admin_url('fund_request/view/' . $request->id),
            '{fund_request_rejection_reason}'          => (string) $request->rejection_reason,
            '{fund_request_rejected_by}'                => $rejected_by,
            '{fund_request_disbursement_reference}'    => (string) $request->disbursement_reference,
            '{fund_request_hold_comment}'               => (string) $request->blocked_reason,
            '{fund_request_comment}'                    => $comment_text,
            '{fund_request_commenter}'                  => $commenter_name,
        ];
    }
}
