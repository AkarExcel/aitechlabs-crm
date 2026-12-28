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
                                <h4 class="tw-m-0"><?php echo html_escape($imprest->reference_no); ?> - <?php echo html_escape($imprest->title); ?></h4>
                                <span class="label label-<?php echo fund_request_imprest_status_css_class($imprest->status); ?>"><?php echo fund_request_imprest_status_label($imprest->status); ?></span>
                            </div>
                        </div>
                        <hr class="hr-panel-heading">

                        <?php if ($imprest->status === 'rejected') { ?>
                        <div class="alert alert-danger">
                            <strong><?php echo _l('fund_request_status_rejected'); ?> (<?php echo _l('fund_request_stage_' . $imprest->rejected_stage); ?>):</strong>
                            <?php echo html_escape($imprest->rejection_reason); ?>
                        </div>
                        <?php } ?>

                        <table class="table">
                            <tr><th style="width:220px;"><?php echo _l('fund_request_requested_by'); ?></th><td><?php echo html_escape(get_staff_full_name($imprest->requested_by)); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_date_submitted'); ?></th><td><?php echo _dt($imprest->date_created); ?></td></tr>
                            <?php if (!empty($imprest->note)) { ?>
                            <tr><th><?php echo _l('fund_request_imprest_note'); ?></th><td><?php echo nl2br(html_escape($imprest->note)); ?></td></tr>
                            <?php } ?>
                            <tr><th><?php echo _l('fund_request_total'); ?></th><td><?php echo fund_request_format_amount($imprest->total_amount, $imprest->currency); ?></td></tr>
                            <?php if (in_array($imprest->status, ['disbursed', 'closed'], true)) { ?>
                            <tr><th><?php echo _l('fund_request_imprest_amount_accounted'); ?></th><td><?php echo fund_request_format_amount($imprest->amount_accounted, $imprest->currency); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_imprest_amount_left'); ?></th><td><strong><?php echo fund_request_format_amount($imprest->total_amount - $imprest->amount_accounted, $imprest->currency); ?></strong></td></tr>
                            <?php } ?>
                        </table>

                        <h4><?php echo _l('fund_request_imprest_items'); ?></h4>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('fund_request_imprest_item_type'); ?></th>
                                    <th><?php echo _l('fund_request_item_description'); ?></th>
                                    <th class="text-right"><?php echo _l('fund_request_item_cost'); ?></th>
                                    <th><?php echo _l('fund_request_status'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item) { ?>
                                <tr>
                                    <td>
                                        <?php if ($item->item_type === 'linked') { ?>
                                        <span class="label label-info"><?php echo _l('fund_request_imprest_item_type_linked'); ?></span>
                                        <a href="<?php echo admin_url('fund_request/view/' . $item->fund_request_id); ?>"><?php echo html_escape($item->fund_request_reference_no); ?></a>
                                        <?php } else { ?>
                                        <span class="label label-default"><?php echo _l('fund_request_imprest_item_type_misc'); ?></span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo html_escape($item->description); ?></td>
                                    <td class="text-right"><?php echo fund_request_format_amount($item->amount, $imprest->currency); ?></td>
                                    <td>
                                        <?php if ($item->retired) { ?>
                                        <span class="label label-success"><?php echo _l('fund_request_imprest_item_retired'); ?></span>
                                        <?php } else { ?>
                                        <span class="label label-default"><?php echo _l('fund_request_imprest_item_pending'); ?></span>
                                        <?php } ?>
                                    </td>
                                </tr>
                                <?php } ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2" class="text-right"><strong><?php echo _l('fund_request_total'); ?></strong></td>
                                    <td class="text-right"><strong><?php echo fund_request_format_amount($imprest->total_amount, $imprest->currency); ?></strong></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>

                        <h4><?php echo _l('fund_request_account_details'); ?></h4>
                        <table class="table">
                            <tr><th style="width:220px;"><?php echo _l('fund_request_account_name'); ?></th><td><?php echo html_escape($imprest->account_name); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_account_number'); ?></th><td><?php echo html_escape($imprest->account_number); ?></td></tr>
                            <tr><th><?php echo _l('fund_request_bank_name'); ?></th><td><?php echo html_escape($imprest->bank_name); ?></td></tr>
                        </table>

                        <?php if (count($attachments) > 0) { ?>
                        <h4><?php echo _l('fund_request_attachments'); ?></h4>
                        <ul class="list-unstyled">
                            <?php foreach ($attachments as $attachment) { ?>
                            <li class="tw-flex tw-items-center tw-gap-2">
                                <span><i class="fa fa-paperclip"></i> <?php echo html_escape($attachment->file_name); ?></span>
                                <?php if (fund_request_attachment_previewable($attachment->file_name)) { ?>
                                <a href="<?php echo admin_url('fund_request/imprest/preview_attachment/' . $attachment->id); ?>" target="_blank" rel="noopener" class="text-muted" title="<?php echo _l('fund_request_view'); ?>"><i class="fa fa-eye"></i></a>
                                <?php } ?>
                                <a href="<?php echo admin_url('fund_request/imprest/download_attachment/' . $attachment->id); ?>" class="text-muted" title="<?php echo _l('fund_request_download'); ?>"><i class="fa fa-download"></i></a>
                                <?php if (!empty($attachment->imprest_item_id)) { ?>
                                <span class="text-muted">(<?php echo _l('fund_request_imprest_retirement_receipt'); ?>)</span>
                                <?php } ?>
                            </li>
                            <?php } ?>
                        </ul>
                        <?php } ?>

                        <?php if ($imprest->status === 'disbursed') { ?>
                        <h4 class="tw-mt-6"><?php echo _l('fund_request_imprest_retire_panel_title'); ?></h4>
                        <p class="text-muted"><?php echo _l('fund_request_imprest_retire_panel_hint'); ?></p>

                        <?php
                        $unretired_items = array_values(array_filter($items, function ($i) { return empty($i->retired); }));
                        $items_json = [];
                        foreach ($unretired_items as $i) {
                            $items_json[$i->id] = [
                                'reference'   => $i->item_type === 'linked' ? $i->fund_request_reference_no : '',
                                'description' => $i->description,
                                'amount'      => fund_request_format_amount($i->amount, $imprest->currency),
                                'type'        => $i->item_type,
                            ];
                        }
                        ?>

                        <?php if (!empty($unretired_items)) { ?>
                        <?php echo form_open_multipart(admin_url('fund_request/imprest/retire_item/' . $imprest->id), ['id' => 'imprest-retire-form']); ?>
                            <input type="hidden" name="item_id" id="imprest-retire-item-id" value="">

                            <div class="form-group">
                                <label><?php echo _l('fund_request_imprest_select_item_to_retire'); ?></label>
                                <select id="imprest-retire-item-select" class="form-control" data-width="100%">
                                    <option value=""><?php echo _l('dropdown_non_selected_tex'); ?></option>
                                    <?php foreach ($unretired_items as $i) { ?>
                                    <option value="<?php echo (int) $i->id; ?>"><?php echo html_escape($i->description) . ' - ' . fund_request_format_amount($i->amount, $imprest->currency); ?></option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div id="imprest-retire-item-details" class="tw-mb-3" style="display:none;">
                                <table class="table">
                                    <tr id="imprest-retire-detail-reference-row"><th style="width:200px;"><?php echo _l('fund_request_reference'); ?></th><td id="imprest-retire-detail-reference"></td></tr>
                                    <tr><th><?php echo _l('fund_request_item_description'); ?></th><td id="imprest-retire-detail-description"></td></tr>
                                    <tr><th><?php echo _l('fund_request_item_cost'); ?></th><td id="imprest-retire-detail-amount"></td></tr>
                                </table>

                                <div id="imprest-retire-linked-fields">
                                    <?php echo render_input('disbursement_reference', 'fund_request_disbursement_reference', '', 'text'); ?>
                                </div>

                                <div id="imprest-retire-misc-fields" style="display:none;">
                                    <?php echo render_textarea('note', 'fund_request_imprest_retirement_note', '', ['rows' => 2, 'placeholder' => _l('fund_request_imprest_retirement_note_placeholder')]); ?>
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_imprest_retirement_receipt'); ?></label>
                                        <input type="file" name="retirement_receipt[]" class="form-control" multiple>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-success tw-mt-2"><?php echo _l('fund_request_imprest_confirm_retirement'); ?></button>
                            </div>
                        <?php echo form_close(); ?>
                        <?php } else { ?>
                        <p class="text-muted"><?php echo _l('fund_request_imprest_all_items_retired'); ?></p>
                        <?php } ?>

                        <script>
                        "use strict";
                        (function () {
                            var items = <?php echo json_encode($items_json, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
                            var select = document.getElementById('imprest-retire-item-select');
                            var form = document.getElementById('imprest-retire-form');
                            if (!select || !form) { return; }

                            select.addEventListener('change', function () {
                                var item = items[this.value];
                                var details = document.getElementById('imprest-retire-item-details');
                                document.getElementById('imprest-retire-item-id').value = this.value || '';

                                if (!item) { details.style.display = 'none'; return; }

                                var refRow = document.getElementById('imprest-retire-detail-reference-row');
                                refRow.style.display = item.reference ? '' : 'none';
                                document.getElementById('imprest-retire-detail-reference').textContent = item.reference || '';
                                document.getElementById('imprest-retire-detail-description').textContent = item.description;
                                document.getElementById('imprest-retire-detail-amount').textContent = item.amount;

                                document.getElementById('imprest-retire-linked-fields').style.display = item.type === 'linked' ? '' : 'none';
                                document.getElementById('imprest-retire-misc-fields').style.display = item.type === 'misc' ? '' : 'none';

                                var noteField = form.querySelector('[name="note"]');
                                if (noteField) { noteField.required = item.type === 'misc'; }

                                details.style.display = '';
                            });
                        })();
                        </script>
                        <?php } ?>
                    </div>
                </div>

                <?php $this->load->view(FUND_REQUEST_MODULE . '/imprest/includes/timeline', ['activity_log' => $activity_log]); ?>
            </div>

            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_status'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php if ($can_act) { ?>
                        <div class="tw-mt-2">
                            <?php if ($imprest->status === 'pending_authorization') { ?>
                            <?php echo form_open(admin_url('fund_request/imprest/authorize_request/' . $imprest->id)); ?>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('fund_request_authorize'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } elseif ($imprest->status === 'pending_disbursement') { ?>
                            <?php echo form_open(admin_url('fund_request/imprest/disburse_request/' . $imprest->id)); ?>
                                <input type="text" name="disbursement_reference" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_disbursement_reference'); ?>" required>
                                <textarea name="disbursement_note" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_disbursement_note'); ?>"></textarea>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('fund_request_disburse'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>

                            <?php echo form_open(admin_url('fund_request/imprest/reject_request/' . $imprest->id), ['class' => 'tw-mt-2']); ?>
                                <textarea name="rejection_reason" class="form-control tw-mb-2" placeholder="<?php echo _l('fund_request_rejection_reason'); ?>" required></textarea>
                                <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('fund_request_reject'); ?></button>
                            <?php echo form_close(); ?>
                        </div>
                        <?php } ?>

                        <?php if ($can_cancel) { ?>
                        <?php echo form_open(admin_url('fund_request/imprest/cancel_request/' . $imprest->id), ['class' => 'tw-mt-2']); ?>
                            <button type="submit" class="btn btn-default btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('fund_request_cancel_request'); ?></button>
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
