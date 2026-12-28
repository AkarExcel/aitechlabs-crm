<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-8">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2">
                            <div>
                                <h4 class="tw-m-0"><?php echo html_escape($request->reference_no); ?> - <?php echo html_escape($request->title); ?></h4>
                                <span class="label label-<?php echo fund_request_display_status_css($request); ?>"><?php echo fund_request_display_status($request); ?></span>
                                <?php if ((int) $request->md_approval_required === 0) { ?>
                                <span class="label label-default"><?php echo _l('fund_request_md_not_required_badge'); ?></span>
                                <?php } ?>
                                <?php if (fund_request_is_external($request)) { ?>
                                <span class="label label-default"><?php echo _l('fund_request_external_badge'); ?></span>
                                <?php } ?>
                                <?php if (fund_request_appointed_manager_skipped($request)) { ?>
                                <span class="label label-default"><?php echo _l('fund_request_am_skipped_badge'); ?></span>
                                <?php } ?>
                                <?php if (!empty($request->blocked)) { ?>
                                <span class="label label-danger"><i class="fa fa-lock"></i> <?php echo _l('fund_request_on_hold_badge'); ?></span>
                                <?php } ?>
                            </div>
                            <a href="<?php echo admin_url('fund_request/pdf/' . $request->id); ?>" class="btn btn-default" target="_blank">
                                <i class="fa fa-file-pdf-o"></i> <?php echo _l('fund_request_print_pdf'); ?>
                            </a>
                        </div>
                        <hr class="hr-panel-heading">

                        <?php if (!empty($request->blocked)) { ?>
                        <div class="alert alert-danger" style="border:2px solid #dc3545;">
                            <div><?php echo _l('fund_request_on_hold_banner_intro'); ?></div>
                            <div style="color:#dc3545;font-weight:bold;font-size:15px;" class="tw-mt-2">
                                <?php echo html_escape($request->blocked_reason); ?>
                            </div>
                        </div>
                        <?php } ?>

                        <?php if ($deadlocked) { ?>
                        <div class="alert alert-warning"><?php echo _l('fund_request_stage_deadlocked', fund_request_role_labels_for_status($request->status)); ?></div>
                        <?php } ?>

                        <?php if ($request->status === 'rejected') { ?>
                        <div class="alert alert-danger">
                            <strong><?php echo _l('fund_request_status_rejected'); ?> (<?php echo _l('fund_request_stage_' . $request->rejected_stage); ?>):</strong>
                            <?php echo html_escape($request->rejection_reason); ?>
                        </div>
                        <?php } ?>

                        <table class="table">
                            <tr><th style="width:220px;"><?php echo _l('fund_request_requested_by'); ?></th><td><?php echo html_escape(get_staff_full_name($request->requested_by)); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_date_submitted'); ?></th><td><?php echo _dt($request->date_created); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_purpose'); ?></th><td><?php echo nl2br(html_escape($request->purpose)); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_solution'); ?></th><td><?php echo nl2br(html_escape($request->solution)); ?></td></tr>
                        </table>

                        <h4><?php echo _l('fund_request_items'); ?></h4>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('fund_request_item_name'); ?></th>
                                    <th><?php echo _l('fund_request_item_description'); ?></th>
                                    <th class="text-right"><?php echo _l('fund_request_item_cost'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item) { ?>
                                <tr>
                                    <td><?php echo html_escape($item->item_name); ?></td>
                                    <td><?php echo html_escape($item->description); ?></td>
                                    <td class="text-right"><?php echo fund_request_format_amount($item->cost, $request->currency); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2" class="text-right"><strong><?php echo _l('fund_request_total'); ?></strong></td>
                                    <td class="text-right"><strong><?php echo fund_request_format_amount($request->total_amount, $request->currency); ?></strong></td>
                                </tr>
                            </tfoot>
                        </table>

                        <?php if (!empty($schedule_progress)) { ?>
                        <h4><?php echo _l('fund_request_schedule_title'); ?></h4>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th><?php echo _l('fund_request_schedule_stage'); ?></th>
                                    <th><?php echo _l('fund_request_schedule_when'); ?></th>
                                    <th class="text-right"><?php echo _l('fund_request_item_cost'); ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($schedule_progress['rows'] as $i => $sp) { ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><?php echo html_escape($sp['row']->description); ?></td>
                                    <td><?php echo html_escape((string) $sp['row']->due_note); ?></td>
                                    <td class="text-right"><?php echo fund_request_format_amount($sp['row']->amount, $request->currency); ?></td>
                                    <td>
                                        <?php if ($sp['state'] === 'paid') { ?>
                                        <span class="label label-success"><?php echo _l('fund_request_schedule_state_paid'); ?></span>
                                        <?php } elseif ($sp['state'] === 'part') { ?>
                                        <span class="label label-warning"><?php echo _l('fund_request_schedule_state_part'); ?></span>
                                        <?php } else { ?>
                                        <span class="label label-default"><?php echo _l('fund_request_schedule_state_due'); ?></span>
                                        <?php } ?>
                                    </td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                        <?php } ?>

                        <?php if (!empty($payments)) {
                            $payments_by_id = [];
                            foreach ($payments as $pp) {
                                $payments_by_id[(int) $pp->id] = $pp;
                            }
                        ?>
                        <h4><?php echo _l('fund_request_payments_title'); ?></h4>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('fund_request_payment_date'); ?></th>
                                    <th><?php echo _l('fund_request_payment_reference'); ?></th>
                                    <th><?php echo _l('fund_request_payment_paid_by'); ?></th>
                                    <th class="text-right"><?php echo _l('fund_request_payment_amount'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $pp) { ?>
                                <tr>
                                    <td><?php echo _d($pp->paid_on); ?></td>
                                    <td><?php echo html_escape((string) $pp->reference); ?><?php echo !empty($pp->note) ? '<br><small class="text-muted">' . html_escape($pp->note) . '</small>' : ''; ?></td>
                                    <td><?php echo $pp->paid_by ? html_escape(get_staff_full_name($pp->paid_by)) : ''; ?></td>
                                    <td class="text-right"><?php echo fund_request_format_amount($pp->amount, $request->currency); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-right"><strong><?php echo _l('fund_request_payments_total'); ?></strong></td>
                                    <td class="text-right"><strong><?php echo fund_request_format_amount($request->amount_paid, $request->currency); ?></strong></td>
                                </tr>
                                <?php if ((int) $request->balance_closed === 1) { ?>
                                <tr>
                                    <td colspan="3" class="text-right"><?php echo _l('fund_request_balance_closed_label'); ?></td>
                                    <td class="text-right"><?php echo fund_request_format_amount((float) $request->total_amount - (float) $request->amount_paid, $request->currency); ?></td>
                                </tr>
                                <?php } elseif ($part_paid) { ?>
                                <tr>
                                    <td colspan="3" class="text-right"><strong><?php echo _l('fund_request_balance_left'); ?></strong></td>
                                    <td class="text-right"><strong><?php echo fund_request_format_amount($balance, $request->currency); ?></strong></td>
                                </tr>
                                <?php } ?>
                            </tfoot>
                        </table>
                        <?php if ((int) $request->balance_closed === 1) { ?>
                        <div class="alert alert-warning">
                            <strong><?php echo _l('fund_request_balance_closed_label'); ?>:</strong>
                            <?php echo html_escape((string) $request->balance_closed_reason); ?>
                            <?php if (!empty($request->balance_closed_by)) { ?>
                            <br><small><?php echo html_escape(get_staff_full_name($request->balance_closed_by)); ?>, <?php echo _dt($request->balance_closed_at); ?></small>
                            <?php } ?>
                        </div>
                        <?php } ?>
                        <?php } ?>

                        <h4><?php echo _l('fund_request_account_details'); ?></h4>
                        <table class="table">
                            <tr><th style="width:220px;"><?php echo _l('fund_request_account_name'); ?></th><td><?php echo html_escape($request->account_name); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_account_number'); ?></th><td><?php echo html_escape($request->account_number); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_bank_name'); ?></th><td><?php echo html_escape($request->bank_name); ?></td></tr>
                        </table>

                        <?php if (count($attachments) > 0) { ?>
                        <h4><?php echo _l('fund_request_attachments'); ?></h4>
                        <ul class="list-unstyled">
                            <?php foreach ($attachments as $attachment) { ?>
                            <li class="tw-flex tw-items-center tw-gap-2">
                                <span><i class="fa fa-paperclip"></i> <?php echo html_escape($attachment->file_name); ?></span>
                                <?php if (fund_request_attachment_previewable($attachment->file_name)) { ?>
                                <a href="<?php echo admin_url('fund_request/preview_attachment/' . $attachment->id); ?>" target="_blank" rel="noopener" class="text-muted" title="<?php echo _l('fund_request_view'); ?>"><i class="fa fa-eye"></i></a>
                                <?php } ?>
                                <a href="<?php echo admin_url('fund_request/download_attachment/' . $attachment->id); ?>" class="text-muted" title="<?php echo _l('fund_request_download'); ?>"><i class="fa fa-download"></i></a>
                            </li>
                            <?php } ?>
                        </ul>
                        <?php } ?>

                        <?php if ($request->status === 'disbursed' || $part_paid) { ?>
                        <h4><?php echo _l('fund_request_payment_receipts'); ?></h4>
                        <?php if (count($receipts) > 0) { ?>
                        <ul class="list-unstyled">
                            <?php foreach ($receipts as $receipt) { ?>
                            <li class="tw-flex tw-items-center tw-gap-2">
                                <span><i class="fa fa-receipt"></i> <?php echo html_escape($receipt->file_name); ?></span>
                                <?php if (!empty($receipt->payment_id) && isset($payments_by_id[(int) $receipt->payment_id])) { ?>
                                <small class="text-muted">(<?php echo _d($payments_by_id[(int) $receipt->payment_id]->paid_on); ?>, <?php echo fund_request_format_amount($payments_by_id[(int) $receipt->payment_id]->amount, $request->currency); ?>)</small>
                                <?php } ?>
<?php if (fund_request_attachment_previewable($receipt->file_name)) { ?>
                                <a href="<?php echo admin_url('fund_request/preview_attachment/' . $receipt->id); ?>" target="_blank" rel="noopener" class="text-muted" title="<?php echo _l('fund_request_view'); ?>"><i class="fa fa-eye"></i></a>
                                <?php } ?>
                                <a href="<?php echo admin_url('fund_request/download_attachment/' . $receipt->id); ?>" class="text-muted" title="<?php echo _l('fund_request_download'); ?>"><i class="fa fa-download"></i></a>
                            </li>
                            <?php } ?>
                        </ul>
                        <?php } elseif ($can_manage_receipt) { ?>
                        <p class="text-muted"><?php echo _l('fund_request_no_receipt_uploaded_yet'); ?></p>
                        <?php } ?>

                        <?php if ($can_manage_receipt) { ?>
                        <?php echo form_open_multipart(admin_url('fund_request/upload_receipt/' . $request->id), ['class' => 'tw-flex tw-items-center tw-gap-2']); ?>
                            <input type="file" name="disbursement_receipt[]" class="form-control" multiple>
                            <button type="submit" class="btn btn-default"><?php echo _l('fund_request_upload_receipt'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>
                        <?php } ?>
                    </div>
                </div>

                <?php $this->load->view(FUND_REQUEST_MODULE . '/includes/timeline', ['activity_log' => $activity_log]); ?>

                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_comments'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php if (count($comments) > 0) { ?>
                        <ul class="list-unstyled">
                            <?php foreach ($comments as $comment) { ?>
                            <li class="tw-mb-3 tw-pb-3" style="border-bottom:1px solid #eee;">
                                <div>
                                    <strong><?php echo html_escape($comment->staff_name); ?></strong>
                                    <span class="text-muted pull-right"><?php echo _dt($comment->date_added); ?></span>
                                </div>
                                <div><?php echo nl2br(html_escape($comment->comment)); ?></div>
                            </li>
                            <?php } ?>
                        </ul>
                        <?php } else { ?>
                        <p class="text-muted"><?php echo _l('fund_request_no_comments_yet'); ?></p>
                        <?php } ?>

                        <?php if ($can_comment) { ?>
                        <?php echo form_open(admin_url('fund_request/add_comment/' . $request->id)); ?>
                            <textarea name="comment" class="form-control tw-mb-2" rows="3" placeholder="<?php echo _l('fund_request_comment_placeholder'); ?>" required></textarea>
                            <button type="submit" class="btn btn-default"><?php echo _l('fund_request_add_comment'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_status'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php
                        // The 4 pending stages only - "disbursed" is the
                        // completion of the last one (Disbursement), not a
                        // separate row, so it isn't listed here; $fully_done
                        // below marks every row complete once the request
                        // actually reaches it.
                        $progress_steps = fund_request_pending_statuses();
                        if ((int) $request->md_approval_required === 0) {
                            $progress_steps = array_values(array_diff($progress_steps, ['pending_md_approval']));
                        }
                        if (fund_request_appointed_manager_skipped($request)) {
                            $progress_steps = array_values(array_diff($progress_steps, ['pending_approval']));
                        }
                        $current_step_index = array_search($request->status, $progress_steps, true);
                        $fully_done = $request->status === 'disbursed';

                        foreach ($progress_steps as $i => $step) {
                            $done = $fully_done || ($current_step_index !== false && $i < $current_step_index);
                            $active = !$fully_done && $request->status === $step;
                            $icon = $done ? 'fa-check-circle text-success' : ($active ? 'fa-dot-circle-o text-primary' : 'fa-circle-o text-muted');
                            echo '<div class="tw-mb-2"><i class="fa ' . $icon . '"></i> ' . fund_request_progress_step_label($step, $done) . '</div>';
                        }
                        if (in_array($request->status, ['rejected', 'cancelled'], true)) {
                            echo '<div class="tw-mb-2"><i class="fa fa-times-circle text-danger"></i> ' . fund_request_status_label($request->status) . '</div>';
                        }
                        ?>

                        <?php if ($blocked_reason) { ?>
                        <div class="alert alert-info tw-mt-4"><?php echo html_escape($blocked_reason); ?></div>
                        <?php } ?>

                        <?php if ($can_act) { ?>
                        <div class="tw-mt-4">
                            <?php if ($request->status === 'pending_authorization') { ?>
                            <?php echo form_open(admin_url('fund_request/authorize_request/' . $request->id)); ?>
                                <textarea name="comment" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_comment_optional'); ?>"></textarea>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('fund_request_authorize'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } elseif ($request->status === 'pending_approval') { ?>
                            <?php echo form_open(admin_url('fund_request/approve_request/' . $request->id)); ?>
                                <textarea name="comment" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_comment_optional'); ?>"></textarea>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('fund_request_approve'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } elseif ($request->status === 'pending_md_approval') { ?>
                            <?php echo form_open(admin_url('fund_request/md_approve_request/' . $request->id)); ?>
                                <textarea name="comment" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_comment_optional'); ?>"></textarea>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('fund_request_md_approve'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } elseif ($request->status === 'pending_disbursement') { ?>
                            <?php echo form_open_multipart(admin_url('fund_request/disburse_request/' . $request->id)); ?>
                                <div class="alert alert-info tw-mb-2">
                                    <?php echo _l('fund_request_balance_left'); ?>: <strong><?php echo fund_request_format_amount($balance, $request->currency); ?></strong>
                                    <?php if (!empty($schedule_progress) && $schedule_progress['next_index'] !== null) { $nx = $schedule_progress['rows'][$schedule_progress['next_index']]; ?>
                                    <br><small><?php echo _l('fund_request_next_stage', [html_escape($nx['row']->description), fund_request_format_amount($schedule_progress['next_remaining'], $request->currency)]); ?></small>
                                    <?php } ?>
                                </div>
                                <label class="tw-mb-1"><?php echo _l('fund_request_payment_amount'); ?></label>
                                <input type="number" step="0.01" min="0.01" max="<?php echo html_escape($balance); ?>" name="payment_amount" class="form-control tw-mb-2" value="<?php echo html_escape($balance); ?>" required>
                                <small class="text-muted"><?php echo _l('fund_request_payment_amount_hint'); ?></small>
                                <label class="tw-mb-1 tw-mt-2"><?php echo _l('fund_request_payment_date'); ?></label>
                                <input type="date" name="paid_on" class="form-control tw-mb-2" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d', strtotime('+1 day')); ?>">
                                <input type="text" name="disbursement_reference" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_disbursement_reference'); ?>" required>
                                <textarea name="disbursement_note" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_disbursement_note'); ?>"></textarea>
                                <label class="tw-mb-1"><?php echo _l('fund_request_disbursement_receipt'); ?></label>
                                <input type="file" name="disbursement_receipt[]" class="form-control tw-mb-1" multiple>
                                <small class="text-muted"><?php echo _l('fund_request_disbursement_receipt_hint'); ?></small>
                                <button type="submit" class="btn btn-success btn-block tw-mt-2"><?php echo _l('fund_request_record_payment'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>

                            <?php if ($part_paid) { ?>
                            <p class="text-muted tw-mt-2"><?php echo _l('fund_request_cannot_reject_after_payment'); ?></p>
                            <?php } else { ?>
                            <?php echo form_open(admin_url('fund_request/reject_request/' . $request->id), ['class' => 'tw-mt-2']); ?>
                                <textarea name="rejection_reason" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_rejection_reason'); ?>" required></textarea>
                                <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('fund_request_reject'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>
                        </div>
                        <?php } ?>

                        <?php if ($can_close_balance) { ?>
                        <hr>
                        <?php echo form_open(admin_url('fund_request/close_balance/' . $request->id)); ?>
                            <p class="text-muted"><?php echo _l('fund_request_close_balance_hint', fund_request_format_amount($balance, $request->currency)); ?></p>
                            <textarea name="reason" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_close_balance_reason'); ?>" required></textarea>
                            <button type="submit" class="btn btn-warning btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('fund_request_close_balance'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_optionally_md_approve) { ?>
                        <div class="tw-mt-4">
                            <?php echo form_open(admin_url('fund_request/md_approve_request/' . $request->id)); ?>
                                <p class="text-muted"><?php echo _l('fund_request_md_optional_hint'); ?></p>
                                <textarea name="comment" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_comment_optional'); ?>"></textarea>
                                <button type="submit" class="btn btn-default btn-block"><?php echo _l('fund_request_md_approve_optional'); ?></button>
                            <?php echo form_close(); ?>
                        </div>
                        <?php } ?>

                        <?php if ($can_edit) { ?>
                        <a href="<?php echo admin_url('fund_request/request/' . $request->id); ?>" class="btn btn-default btn-block tw-mt-2"><?php echo _l('fund_request_edit'); ?></a>
                        <?php } ?>

                        <?php if ($can_cancel) { ?>
                        <?php echo form_open(admin_url('fund_request/cancel_request/' . $request->id), ['class' => 'tw-mt-2']); ?>
                            <button type="submit" class="btn btn-default btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('fund_request_cancel_request'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_delete) { ?>
                        <?php echo form_open(admin_url('fund_request/delete/' . $request->id), ['class' => 'tw-mt-2']); ?>
                            <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('delete'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_block) { ?>
                        <hr>
                        <?php echo form_open(admin_url('fund_request/block_request/' . $request->id)); ?>
                            <p class="text-muted"><?php echo _l('fund_request_block_hint'); ?></p>
                            <textarea name="block_reason" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_block_reason_placeholder'); ?>" required></textarea>
                            <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><i class="fa fa-lock"></i> <?php echo _l('fund_request_block'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_unblock) { ?>
                        <hr>
                        <?php echo form_open(admin_url('fund_request/unblock_request/' . $request->id)); ?>
                            <textarea name="comment" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_unblock_comment_placeholder'); ?>"></textarea>
                            <button type="submit" class="btn btn-success btn-block"><i class="fa fa-unlock"></i> <?php echo _l('fund_request_unblock'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
