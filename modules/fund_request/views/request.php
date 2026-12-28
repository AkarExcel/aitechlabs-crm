<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
// Used both for the initial server-rendered total and by the JS live
// recalculation, so the two never disagree on symbol/placement/separators.
$fr_currency = isset($request) ? get_currency($request->currency) : get_base_currency();
?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <?php echo form_open_multipart(admin_url('fund_request/request' . (isset($request) ? '/' . $request->id : '')), ['id' => 'fund-request-form']); ?>
        <div class="row">
            <div class="col-md-9">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_form_title'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php echo render_input('title', 'fund_request_title', isset($request) ? $request->title : '', 'text', ['placeholder' => _l('fund_request_title_placeholder'), 'required' => true]); ?>

                        <?php echo render_textarea('purpose', 'fund_request_purpose', isset($request) ? $request->purpose : '', ['rows' => 3, 'required' => true]); ?>
                        <small class="text-muted"><?php echo _l('fund_request_purpose_hint'); ?></small>

                        <div class="tw-mt-4"></div>
                        <?php echo render_textarea('solution', 'fund_request_solution', isset($request) ? $request->solution : '', ['rows' => 4, 'required' => true]); ?>
                        <small class="text-muted"><?php echo _l('fund_request_solution_hint'); ?></small>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_items'); ?></h4>
                            <p class="text-muted"><?php echo _l('fund_request_items_hint'); ?></p>

                            <table class="table" id="fund-request-items-table">
                                <thead>
                                    <tr>
                                        <th style="width:25%"><?php echo _l('fund_request_item_name'); ?></th>
                                        <th><?php echo _l('fund_request_item_description'); ?></th>
                                        <th style="width:15%"><?php echo _l('fund_request_item_cost'); ?></th>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody id="fund-request-items-body">
                                    <?php
                                    /**
                                     * items[][item_name]/items[][description]/items[][cost]
                                     * (empty brackets on all three) looks reasonable but is
                                     * a real, confirmed-by-testing PHP gotcha: PHP does NOT
                                     * correlate repeated empty-bracket keys across DIFFERENT
                                     * field names into the same row - it auto-increments a
                                     * SEPARATE counter per distinct full key path, so one
                                     * row's 3 fields land as 3 SEPARATE, incomplete "items"
                                     * (items[0]=[item_name only], items[1]=[description
                                     * only], items[2]=[cost only]) instead of one item with
                                     * all 3 keys. Every row's 3 fields must share an
                                     * EXPLICIT numeric index instead - fund-request.js's
                                     * add-row handler assigns the next index the same way.
                                     */
                                    $existing_items = isset($items) && count($items) > 0 ? $items : [null];
                                    $item_index = 0;
                                    foreach ($existing_items as $item) { ?>
                                    <tr class="fund-request-item-row">
                                        <td><input type="text" class="form-control" name="items[<?php echo $item_index; ?>][item_name]" value="<?php echo $item ? html_escape($item->item_name) : ''; ?>" required></td>
                                        <td><textarea class="form-control" name="items[<?php echo $item_index; ?>][description]" rows="3"><?php echo $item ? html_escape($item->description) : ''; ?></textarea></td>
                                        <td><input type="text" inputmode="decimal" class="form-control fund-request-item-cost" name="items[<?php echo $item_index; ?>][cost]" value="<?php echo $item ? html_escape($item->cost) : ''; ?>" required></td>
                                        <td><button type="button" class="btn btn-danger btn-icon fund-request-remove-item"><i class="fa fa-times"></i></button></td>
                                    </tr>
                                    <?php $item_index++; } ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="2" class="text-right"><strong><?php echo _l('fund_request_total'); ?></strong></td>
                                        <td colspan="2"><strong id="fund-request-total-display"><?php echo app_format_money(isset($request) ? $request->total_amount : 0, $fr_currency); ?></strong></td>
                                    </tr>
                                </tfoot>
                            </table>
                            <button type="button" class="btn btn-default btn-sm" id="fund-request-add-item"><i class="fa fa-plus"></i> <?php echo _l('fund_request_add_item'); ?></button>

                            <div class="alert alert-info tw-mt-4">
                                <?php echo _l('fund_request_md_threshold_notice'); ?>
                            </div>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_schedule_title'); ?> <small class="text-muted">(<?php echo _l('fund_request_optional'); ?>)</small></h4>
                            <p class="text-muted"><?php echo _l('fund_request_schedule_hint'); ?></p>
                            <table class="table" id="fund-request-schedule-table">
                                <thead>
                                    <tr>
                                        <th><?php echo _l('fund_request_schedule_stage'); ?></th>
                                        <th><?php echo _l('fund_request_schedule_when'); ?></th>
                                        <th style="width:180px;"><?php echo _l('fund_request_item_cost'); ?></th>
                                        <th style="width:50px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="fund-request-schedule-body">
                                    <?php
                                    $sched_rows = (isset($schedule) && count($schedule) > 0) ? $schedule : [];
                                    $sched_index = 0;
                                    foreach ($sched_rows as $sr) { ?>
                                    <tr class="fund-request-schedule-row">
                                        <td><input type="text" class="form-control" name="schedule[<?php echo $sched_index; ?>][description]" value="<?php echo html_escape($sr->description); ?>" maxlength="255"></td>
                                        <td><input type="text" class="form-control" name="schedule[<?php echo $sched_index; ?>][due_note]" value="<?php echo html_escape((string) $sr->due_note); ?>" maxlength="255"></td>
                                        <td><input type="text" inputmode="decimal" class="form-control" name="schedule[<?php echo $sched_index; ?>][amount]" value="<?php echo html_escape($sr->amount); ?>"></td>
                                        <td><button type="button" class="btn btn-danger btn-icon fund-request-remove-stage"><i class="fa fa-times"></i></button></td>
                                    </tr>
                                    <?php $sched_index++; } ?>
                                </tbody>
                            </table>
                            <button type="button" class="btn btn-default btn-sm" id="fund-request-add-stage"><i class="fa fa-plus"></i> <?php echo _l('fund_request_schedule_add'); ?></button>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_account_details'); ?></h4>
                            <?php
                            $account_locked = isset($request) && $request->status !== 'pending_authorization';
                            if ($account_locked) { ?>
                            <div class="alert alert-warning"><?php echo _l('fund_request_account_locked_notice'); ?></div>
                            <?php } ?>
                            <?php
                            // render_input() stringifies every key in the attrs array
                            // unconditionally - passing 'disabled' => false still emits
                            // a literal disabled="" attribute, which HTML treats as
                            // disabled regardless of the value. It's a boolean/presence
                            // attribute, so the key must be omitted entirely when not
                            // locked, never passed as false.
                            $account_field_attrs = ['required' => true];
                            if ($account_locked) {
                                $account_field_attrs['disabled'] = 'disabled';
                            }
                            $paystack_usable = fund_request_paystack_usable();
                            ?>
                            <?php if ($paystack_usable) { ?>
                            <p class="text-muted"><?php echo _l('fund_request_account_verify_hint'); ?></p>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_bank_name'); ?></label>
                                        <select id="fund_request_bank_select" class="form-control" data-live-search="true" data-width="100%"<?php echo $account_locked ? ' disabled' : ''; ?>>
                                            <option value=""><?php echo _l('dropdown_non_selected_tex'); ?></option>
                                            <?php if (isset($request) && !empty($request->bank_name)) { ?>
                                            <option value="<?php echo html_escape($request->bank_code); ?>" data-name="<?php echo html_escape($request->bank_name); ?>" selected><?php echo html_escape($request->bank_name); ?></option>
                                            <?php } ?>
                                        </select>
                                        <input type="hidden" name="bank_name" id="fund_request_bank_name_hidden" value="<?php echo isset($request) ? html_escape($request->bank_name) : ''; ?>">
                                        <input type="hidden" name="bank_code" id="fund_request_bank_code" value="<?php echo isset($request) ? html_escape($request->bank_code) : ''; ?>">
                                        <small id="fund_request_bank_list_status" class="text-danger"></small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_account_number'); ?></label>
                                        <input type="text" name="account_number" id="fund_request_account_number" class="form-control" maxlength="10" inputmode="numeric" placeholder="0123456789" value="<?php echo isset($request) ? html_escape($request->account_number) : ''; ?>"<?php echo $account_locked ? ' disabled' : ''; ?> required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><?php echo _l('fund_request_account_name'); ?></label>
                                        <input type="text" name="account_name" id="fund_request_account_name" class="form-control" readonly placeholder="<?php echo _l('fund_request_account_name_placeholder'); ?>" value="<?php echo isset($request) ? html_escape($request->account_name) : ''; ?>" required>
                                        <small id="fund_request_account_name_status" class="text-muted"></small>
                                    </div>
                                </div>
                            </div>
                            <?php } else { ?>
                            <div class="row">
                                <div class="col-md-4"><?php echo render_input('account_name', 'fund_request_account_name', isset($request) ? $request->account_name : '', 'text', $account_field_attrs); ?></div>
                                <div class="col-md-4"><?php echo render_input('account_number', 'fund_request_account_number', isset($request) ? $request->account_number : '', 'text', $account_field_attrs); ?></div>
                                <div class="col-md-4"><?php echo render_input('bank_name', 'fund_request_bank_name', isset($request) ? $request->bank_name : '', 'text', $account_field_attrs); ?></div>
                            </div>
                            <?php } ?>
                        </div>

                        <div class="tw-mt-6">
                            <h4><?php echo _l('fund_request_attachments'); ?></h4>
                            <p class="text-muted"><?php echo _l('fund_request_attachments_hint'); ?></p>
                            <input type="file" name="attachments[]" multiple class="form-control">
                        </div>
                    </div>
                    <div class="panel-footer text-right">
                        <button type="submit" class="btn btn-primary">
                            <?php echo isset($request) ? _l('fund_request_save_changes') : _l('fund_request_submit_request'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </div>
</div>

<template id="fund-request-schedule-row-template">
    <tr class="fund-request-schedule-row">
        <td><input type="text" class="form-control" name="schedule[__INDEX__][description]" maxlength="255"></td>
        <td><input type="text" class="form-control" name="schedule[__INDEX__][due_note]" maxlength="255"></td>
        <td><input type="text" inputmode="decimal" class="form-control" name="schedule[__INDEX__][amount]"></td>
        <td><button type="button" class="btn btn-danger btn-icon fund-request-remove-stage"><i class="fa fa-times"></i></button></td>
    </tr>
</template>

<template id="fund-request-item-row-template">
    <tr class="fund-request-item-row">
        <td><input type="text" class="form-control" name="items[__INDEX__][item_name]" required></td>
        <td><textarea class="form-control" name="items[__INDEX__][description]" rows="3"></textarea></td>
        <td><input type="text" inputmode="decimal" class="form-control fund-request-item-cost" name="items[__INDEX__][cost]" required></td>
        <td><button type="button" class="btn btn-danger btn-icon fund-request-remove-item"><i class="fa fa-times"></i></button></td>
    </tr>
</template>

<?php
/**
 * init_tail() runs here, BEFORE both <script> blocks below, even though
 * it visually reads as "footer" content - it's what actually outputs the
 * <script src="jquery...">/bootstrap-select/theme bundle tags. A block
 * placed before it runs before jQuery exists on the page at all, which
 * silently threw "jQuery is not defined" and killed the entire bank-select
 * script on its very first line (confirmed via a real browser console
 * during testing - this is why the bank dropdown never showed a selection,
 * no JS had ever touched it). Every other admin view in this codebase
 * (core and modules/hrm alike) calls init_tail() before its own custom
 * <script> tags for exactly this reason.
 */
init_tail();
?>

<script>
"use strict";
(function () {
    var totalDisplay = document.getElementById('fund-request-total-display');
    var itemsForm = document.getElementById('fund-request-form');

    // Cost inputs are type="text" (not type="number") specifically so they
    // can show thousand-separator commas while being typed into - a native
    // number input silently strips anything that isn't a digit/decimal
    // point, so commas are impossible there. parseCostValue()/
    // formatCostValue() are the two halves of that: parse strips commas
    // back out again (used for totals and, implicitly, whatever the
    // server receives - it also strips them defensively server-side,
    // see Fund_requests_model::_sanitize_items()).
    function parseCostValue(raw) {
        var n = parseFloat(String(raw || '').replace(/,/g, ''));

        return isNaN(n) ? 0 : n;
    }

    function formatCostValue(raw) {
        var cleaned = String(raw || '').replace(/[^\d.]/g, '');
        var firstDot = cleaned.indexOf('.');
        if (firstDot !== -1) {
            cleaned = cleaned.substring(0, firstDot + 1) + cleaned.substring(firstDot + 1).replace(/\./g, '');
        }
        var parts = cleaned.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        if (parts.length > 1) { parts[1] = parts[1].substring(0, 2); }

        return parts.join('.');
    }

    function formatCostInput(el) {
        var cursorPos = el.selectionStart;
        var oldValue = el.value;
        var digitsBeforeCursor = oldValue.substring(0, cursorPos).replace(/\D/g, '').length;

        el.value = formatCostValue(oldValue);

        var count = 0, pos = 0;
        for (; pos < el.value.length; pos++) {
            if (/\d/.test(el.value[pos])) { count++; }
            if (count >= digitsBeforeCursor) { pos++; break; }
        }
        el.setSelectionRange(pos, pos);
    }

    // Mirrors app_format_money()'s own symbol/placement/separator logic
    // (application/helpers/sales_helper.php) exactly, so the JS-recalculated
    // total never disagrees with the initial server-rendered one.
    var currencySymbol = <?php echo json_encode($fr_currency->symbol); ?>;
    var currencyPlacement = <?php echo json_encode($fr_currency->placement); ?>;
    var decimalSeparator = <?php echo json_encode($fr_currency->decimal_separator); ?>;
    var thousandSeparator = <?php echo json_encode($fr_currency->thousand_separator); ?>;

    function formatMoney(amount) {
        var fixed = amount.toFixed(2);
        var parts = fixed.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSeparator);
        var formatted = parts.join(decimalSeparator);

        return currencyPlacement === 'after' ? formatted + currencySymbol : currencySymbol + formatted;
    }

    function recalcTotal() {
        var total = 0;
        document.querySelectorAll('.fund-request-item-cost').forEach(function (el) {
            total += parseCostValue(el.value);
        });
        if (totalDisplay) { totalDisplay.textContent = formatMoney(total); }
    }

    // Starts past however many rows the server already rendered, and only
    // ever increases - never reuses an index, even across remove+add, so
    // two different rows can never collide on the same items[N] key.
    var nextItemIndex = document.querySelectorAll('.fund-request-item-row').length;

    var nextStageIndex = <?php echo (int) $sched_index; ?>;
    document.getElementById('fund-request-add-stage').addEventListener('click', function () {
        var clone = document.getElementById('fund-request-schedule-row-template').content.cloneNode(true);
        clone.querySelectorAll('[name*="__INDEX__"]').forEach(function (el) {
            el.name = el.name.replace('__INDEX__', nextStageIndex);
        });
        nextStageIndex++;
        document.getElementById('fund-request-schedule-body').appendChild(clone);
    });
    document.getElementById('fund-request-schedule-body').addEventListener('click', function (e) {
        var btn = e.target.closest('.fund-request-remove-stage');
        if (btn) { btn.closest('tr').remove(); }
    });

    document.getElementById('fund-request-add-item').addEventListener('click', function () {
        var template = document.getElementById('fund-request-item-row-template');
        var clone = template.content.cloneNode(true);
        clone.querySelectorAll('[name*="__INDEX__"]').forEach(function (el) {
            el.name = el.name.replace('__INDEX__', nextItemIndex);
        });
        nextItemIndex++;
        document.getElementById('fund-request-items-body').appendChild(clone);
    });

    document.getElementById('fund-request-items-body').addEventListener('click', function (e) {
        var btn = e.target.closest('.fund-request-remove-item');
        if (!btn) { return; }
        var rows = document.querySelectorAll('.fund-request-item-row');
        if (rows.length > 1) {
            btn.closest('tr').remove();
            recalcTotal();
        }
    });

    document.getElementById('fund-request-items-body').addEventListener('input', function (e) {
        if (e.target.classList.contains('fund-request-item-cost')) {
            formatCostInput(e.target);
            recalcTotal();
        }
    });

    // The server only ever needs the plain number - strip the display
    // commas back out of every cost field right before the browser
    // actually submits the form.
    if (itemsForm) {
        itemsForm.addEventListener('submit', function () {
            document.querySelectorAll('.fund-request-item-cost').forEach(function (el) {
                el.value = parseCostValue(el.value);
            });
        });
    }

    // Pre-filled values (editing an existing request) start as plain
    // "1000.00" from the database - format them on load too.
    document.querySelectorAll('.fund-request-item-cost').forEach(function (el) {
        el.value = formatCostValue(el.value);
    });

    recalcTotal();
})();
</script>

<?php if ($paystack_usable) { ?>
<script>
"use strict";
jQuery(function ($) {
    var banksLoaded = false;
    var select = $('#fund_request_bank_select');
    var preselectedCode = String($('#fund_request_bank_code').val() || '');

    // This theme's own bootstrap-select init (global.js, bundled by
    // init_tail() above) also converts this <select> into a widget on its
    // own generic pass over every <select> on the page. Initializing it
    // explicitly here too is safe (idempotent - a harmless re-init) and
    // guarantees the widget reflects the pre-selected bank immediately,
    // rather than depending on which of the two initializations runs
    // first.
    if (typeof select.selectpicker === 'function') {
        select.selectpicker({ showSubtext: true });
        if (preselectedCode) { select.selectpicker('val', preselectedCode); }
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
                    if (preselectedCode && String(bank.code) === preselectedCode) return; // already rendered server-side
                    select.append($('<option>', { value: bank.code, text: bank.name, 'data-name': bank.name }));
                });
                if (typeof select.selectpicker === 'function') {
                    select.selectpicker('refresh');
                    // '.selectpicker(\'refresh\')' rebuilds the dropdown's
                    // option LIST but has been unreliable, across versions,
                    // about also re-syncing the visible button LABEL to the
                    // current value - re-asserting it explicitly via
                    // bootstrap-select's own 'val' method is the documented,
                    // reliable way to force the label to match.
                    if (preselectedCode) { select.selectpicker('val', preselectedCode); }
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
