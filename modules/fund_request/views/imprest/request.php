<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php $imp_currency = get_base_currency(); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <?php echo form_open_multipart(admin_url('fund_request/imprest/request'), ['id' => 'imprest-form']); ?>
        <div class="row">
            <div class="col-md-9">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_imprest_form_title'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php echo render_input('title', 'fund_request_imprest_title', '', 'text', ['placeholder' => _l('fund_request_imprest_title_placeholder'), 'required' => true]); ?>
                        <?php echo render_textarea('note', 'fund_request_imprest_note', '', ['rows' => 3]); ?>
                        <small class="text-muted"><?php echo _l('fund_request_imprest_note_hint'); ?></small>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_imprest_linked_requests'); ?></h4>
                            <p class="text-muted"><?php echo _l('fund_request_imprest_linked_requests_hint'); ?></p>

                            <select name="linked_fund_requests[]" id="imprest-linked-select" class="form-control" multiple data-live-search="true" data-width="100%">
                                <?php foreach ($eligible_requests as $fr) { ?>
                                <option value="<?php echo (int) $fr->id; ?>"
                                    data-amount="<?php echo (float) $fr->total_amount; ?>">
                                    <?php echo html_escape($fr->reference_no . ' - ' . $fr->title . ' (' . trim($fr->firstname . ' ' . $fr->lastname) . ') - ' . app_format_money($fr->total_amount, $imp_currency)); ?>
                                </option>
                                <?php } ?>
                            </select>
                            <?php if (empty($eligible_requests)) { ?>
                            <p class="text-muted tw-mt-2"><?php echo _l('fund_request_imprest_no_eligible_requests'); ?></p>
                            <?php } ?>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_imprest_misc_items'); ?></h4>
                            <p class="text-muted"><?php echo _l('fund_request_imprest_misc_items_hint'); ?></p>

                            <table class="table" id="imprest-misc-items-table">
                                <thead>
                                    <tr>
                                        <th><?php echo _l('fund_request_imprest_misc_description'); ?></th>
                                        <th style="width:20%"><?php echo _l('fund_request_item_cost'); ?></th>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody id="imprest-misc-items-body"></tbody>
                            </table>
                            <button type="button" class="btn btn-default btn-sm" id="imprest-add-misc-item"><i class="fa fa-plus"></i> <?php echo _l('fund_request_imprest_add_misc_item'); ?></button>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_imprest_grand_total'); ?></h4>
                            <h3 id="imprest-total-display"><?php echo app_format_money(0, $imp_currency); ?></h3>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_account_details'); ?></h4>
                            <?php $paystack_usable = fund_request_paystack_usable(); ?>
                            <?php if ($paystack_usable) { ?>
                            <p class="text-muted"><?php echo _l('fund_request_account_verify_hint'); ?></p>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_bank_name'); ?></label>
                                        <select id="fund_request_bank_select" class="form-control" data-live-search="true" data-width="100%">
                                            <option value=""><?php echo _l('dropdown_non_selected_tex'); ?></option>
                                        </select>
                                        <input type="hidden" name="bank_name" id="fund_request_bank_name_hidden" value="">
                                        <input type="hidden" name="bank_code" id="fund_request_bank_code" value="">
                                        <small id="fund_request_bank_list_status" class="text-danger"></small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_account_number'); ?></label>
                                        <input type="text" name="account_number" id="fund_request_account_number" class="form-control" maxlength="10" inputmode="numeric" placeholder="0123456789" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_account_name'); ?></label>
                                        <input type="text" name="account_name" id="fund_request_account_name" class="form-control" readonly placeholder="<?php echo _l('fund_request_account_name_placeholder'); ?>" required>
                                        <small id="fund_request_account_name_status" class="text-muted"></small>
                                    </div>
                                </div>
                            </div>
                            <?php } else { ?>
                            <div class="row">
                                <div class="col-md-4"><?php echo render_input('account_name', 'fund_request_account_name', '', 'text', ['required' => true]); ?></div>
                                <div class="col-md-4"><?php echo render_input('account_number', 'fund_request_account_number', '', 'text', ['required' => true]); ?></div>
                                <div class="col-md-4"><?php echo render_input('bank_name', 'fund_request_bank_name', '', 'text', ['required' => true]); ?></div>
                            </div>
                            <?php } ?>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_attachments'); ?></h4>
                            <input type="file" name="attachments[]" multiple class="form-control">
                        </div>
                    </div>
                    <div class="panel-footer text-right">
                        <button type="submit" class="btn btn-primary"><?php echo _l('fund_request_imprest_submit_request'); ?></button>
                    </div>
                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </div>
</div>

<template id="imprest-misc-item-row-template">
    <tr class="imprest-misc-item-row">
        <td><input type="text" class="form-control" name="misc_items[__INDEX__][description]" placeholder="<?php echo _l('fund_request_imprest_misc_description_placeholder'); ?>" required></td>
        <td><input type="text" inputmode="decimal" class="form-control imprest-misc-item-amount" name="misc_items[__INDEX__][amount]" required></td>
        <td><button type="button" class="btn btn-danger btn-icon imprest-remove-misc-item"><i class="fa fa-times"></i></button></td>
    </tr>
</template>

<?php init_tail(); ?>

<script>
"use strict";
jQuery(function ($) {
    var select = $('#imprest-linked-select');
    if (typeof select.selectpicker === 'function') {
        select.selectpicker({ showSubtext: true });
    }

    // Mirrors app_format_money()'s own symbol/placement/separator logic, so
    // the JS-recalculated total never disagrees with anything server-side.
    var currencySymbol = <?php echo json_encode($imp_currency->symbol); ?>;
    var currencyPlacement = <?php echo json_encode($imp_currency->placement); ?>;
    var decimalSeparator = <?php echo json_encode($imp_currency->decimal_separator); ?>;
    var thousandSeparator = <?php echo json_encode($imp_currency->thousand_separator); ?>;

    function formatMoney(amount) {
        var fixed = amount.toFixed(2);
        var parts = fixed.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSeparator);
        var formatted = parts.join(decimalSeparator);

        return currencyPlacement === 'after' ? formatted + currencySymbol : currencySymbol + formatted;
    }

    function parseAmount(raw) {
        var n = parseFloat(String(raw || '').replace(/,/g, ''));

        return isNaN(n) ? 0 : n;
    }

    function recalcTotal() {
        var total = 0;
        select.find('option:selected').each(function () {
            total += parseFloat($(this).data('amount')) || 0;
        });
        $('.imprest-misc-item-amount').each(function () {
            total += parseAmount($(this).val());
        });
        $('#imprest-total-display').text(formatMoney(total));
    }

    select.on('change', recalcTotal);

    var nextIndex = 0;
    $('#imprest-add-misc-item').on('click', function () {
        var template = document.getElementById('imprest-misc-item-row-template');
        var clone = document.importNode(template.content, true);
        $(clone).find('[name*="__INDEX__"]').each(function () {
            this.name = this.name.replace('__INDEX__', nextIndex);
        });
        nextIndex++;
        document.getElementById('imprest-misc-items-body').appendChild(clone);
    });

    $('#imprest-misc-items-body').on('click', '.imprest-remove-misc-item', function () {
        $(this).closest('tr').remove();
        recalcTotal();
    });

    $('#imprest-misc-items-body').on('input', '.imprest-misc-item-amount', recalcTotal);

    recalcTotal();
});
</script>

<?php if ($paystack_usable) { ?>
<script>
"use strict";
jQuery(function ($) {
    var banksLoaded = false;
    var select = $('#fund_request_bank_select');

    if (typeof select.selectpicker === 'function') {
        select.selectpicker({ showSubtext: true });
    }

    function loadBanks() {
        if (banksLoaded) return;
        var statusEl = $('#fund_request_bank_list_status');
        statusEl.text("<?php echo _l('fund_request_loading_banks'); ?>").removeClass('text-danger');

        $.get("<?php echo site_url(FUND_REQUEST_MODULE . '/get_banks'); ?>").done(function (resp) {
            try {
                resp = typeof resp === 'string' ? JSON.parse(resp) : resp;
            } catch (e) {
                statusEl.text("<?php echo _l('fund_request_bank_list_unavailable'); ?>").addClass('text-danger');
                return;
            }
            if (resp.banks && resp.banks.length) {
                resp.banks.forEach(function (bank) {
                    select.append($('<option>', { value: bank.code, text: bank.name, 'data-name': bank.name }));
                });
                if (typeof select.selectpicker === 'function') {
                    select.selectpicker('refresh');
                }
                banksLoaded = true;
                statusEl.text('');
            } else {
                statusEl.text(resp.message || "<?php echo _l('fund_request_bank_list_unavailable'); ?>").addClass('text-danger');
            }
        }).fail(function () {
            statusEl.text("<?php echo _l('fund_request_bank_list_unavailable'); ?>").addClass('text-danger');
        });
    }

    select.on('change', function () {
        var opt = $(this).find('option:selected');
        $('#fund_request_bank_code').val($(this).val());
        $('#fund_request_bank_name_hidden').val(opt.data('name') || opt.text());
        maybeResolveAccount();
    });

    var resolveTimeout;
    function maybeResolveAccount() {
        var bankCode = $('#fund_request_bank_code').val();
        var accountNumber = $('#fund_request_account_number').val();
        var nameField = $('#fund_request_account_name');
        var statusEl = $('#fund_request_account_name_status');

        nameField.val('');
        statusEl.text('').removeClass('text-danger text-success');

        if (!bankCode || !/^\d{10}$/.test(accountNumber)) return;

        clearTimeout(resolveTimeout);
        statusEl.text("<?php echo _l('fund_request_verifying_account'); ?>");
        resolveTimeout = setTimeout(function () {
            $.post("<?php echo site_url(FUND_REQUEST_MODULE . '/resolve_bank_account'); ?>", {
                account_number: accountNumber,
                bank_code: bankCode
            }).done(function (resp) {
                try {
                    resp = typeof resp === 'string' ? JSON.parse(resp) : resp;
                } catch (e) {
                    statusEl.text("<?php echo _l('fund_request_account_verification_failed'); ?>").addClass('text-danger');
                    return;
                }
                if (resp.status) {
                    nameField.val(resp.account_name);
                    statusEl.text("<?php echo _l('fund_request_account_verified'); ?>").addClass('text-success');
                } else {
                    statusEl.text(resp.message || "<?php echo _l('fund_request_account_verification_failed'); ?>").addClass('text-danger');
                }
            }).fail(function () {
                statusEl.text("<?php echo _l('fund_request_account_verification_failed'); ?>").addClass('text-danger');
            });
        }, 600);
    }

    $('#fund_request_account_number').on('input', maybeResolveAccount);

    loadBanks();
});
</script>
<?php } ?>

</body>
</html>
