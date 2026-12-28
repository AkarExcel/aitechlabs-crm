<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <?php echo form_open(admin_url('fund_request/save_settings')); ?>
        <div class="row">
            <div class="col-md-8">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_settings'); ?></h4>
                        <hr class="hr-panel-heading">

                        <div class="alert alert-info"><?php echo _l('fund_request_settings_intro'); ?></div>

                        <?php echo render_input('fund_request_md_threshold', 'fund_request_md_threshold', $threshold, 'number', ['step' => '0.01', 'min' => '0', 'required' => true]); ?>
                        <small class="text-muted"><?php echo _l('fund_request_md_threshold_hint'); ?></small>
                        <br><small class="text-muted"><?php echo _l('fund_request_md_can_disburse_hint'); ?></small>

                        <div class="tw-mt-4"></div>
                        <?php echo render_input('fund_request_max_attachment_mb', 'fund_request_max_attachment_mb', $max_attachment_mb, 'number', ['step' => '1', 'min' => '1', 'required' => true]); ?>

                        <div class="tw-mt-4"></div>
                        <?php echo render_input('fund_request_stale_days', 'fund_request_stale_days', $stale_days, 'number', ['step' => '1', 'min' => '1', 'max' => '365', 'required' => true]); ?>
                        <small class="text-muted"><?php echo _l('fund_request_stale_days_hint'); ?></small>

                        <div class="tw-mt-6"></div>
                        <?php foreach (fund_request_role_keys() as $role_key) {
                            $selected = array_column($assignments[$role_key], 'staffid');
                        ?>
                        <?php echo render_select(
                            'fund_request_roles[' . $role_key . '][]',
                            $staff,
                            ['staffid', ['firstname', 'lastname']],
                            'fund_request_role_' . $role_key,
                            $selected,
                            ['multiple' => true, 'data-actions-box' => true],
                            [],
                            '',
                            '',
                            false
                        ); ?>
                        <?php } ?>
                    </div>
                    <div class="panel-footer text-right">
                        <button type="submit" class="btn btn-primary"><?php echo _l('fund_request_save_changes'); ?></button>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('fund_request_current_assignments'); ?></h4>
                        <hr class="hr-panel-heading">
                        <?php foreach (fund_request_role_keys() as $role_key) { ?>
                        <div class="tw-mb-3">
                            <strong><?php echo fund_request_role_label($role_key); ?></strong>
                            <?php if (empty($assignments[$role_key])) { ?>
                            <div class="text-warning"><i class="fa fa-exclamation-triangle"></i> <?php echo _l('fund_request_role_no_staff_warning', fund_request_role_label($role_key)); ?></div>
                            <?php } else { ?>
                            <ul class="list-unstyled tw-mb-0">
                                <?php foreach ($assignments[$role_key] as $a) { ?>
                                <li><?php echo html_escape(trim($a['firstname'] . ' ' . $a['lastname'])); ?><?php echo (int) $a['active'] === 0 ? ' <span class="text-muted">(' . _l('fund_request_inactive_staff') . ')</span>' : ''; ?></li>
                                <?php } ?>
                            </ul>
                            <?php } ?>
                        </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
