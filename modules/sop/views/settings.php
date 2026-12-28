<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_settings'); ?></h4>
                        <hr class="hr-panel-heading">
                        <div class="alert alert-info"><?php echo _l('sop_settings_intro'); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_categories'); ?></h4>
                        <hr class="hr-panel-heading">

                        <div class="row">
                            <?php foreach ($departments as $department) { $department_id = (int) $department['departmentid']; ?>
                            <div class="col-md-4 tw-mb-4">
                                <strong><?php echo html_escape($department['name']); ?></strong>
                                <ul class="list-unstyled tw-mt-2 tw-mb-2">
                                    <?php if (empty($categories[$department_id])) { ?>
                                    <li class="text-muted"><?php echo _l('sop_no_categories_yet'); ?></li>
                                    <?php } ?>
                                    <?php foreach (($categories[$department_id] ?? []) as $category) { ?>
                                    <li class="tw-flex tw-items-center tw-justify-between tw-gap-2 tw-mb-1">
                                        <span><?php echo html_escape($category['name']); ?><?php echo (int) $category['is_active'] === 0 ? ' <span class="text-muted">(' . _l('sop_inactive_category') . ')</span>' : ''; ?></span>
                                        <?php echo form_open(admin_url('sop/delete_category/' . $category['id']), ['style' => 'display:inline;']); ?>
                                            <button type="submit" class="btn btn-link btn-sm text-danger" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');" title="<?php echo _l('sop_delete'); ?>"><i class="fa fa-trash-o"></i></button>
                                        <?php echo form_close(); ?>
                                    </li>
                                    <?php } ?>
                                </ul>
                                <?php echo form_open(admin_url('sop/create_category')); ?>
                                    <input type="hidden" name="department_id" value="<?php echo $department_id; ?>">
                                    <input type="text" name="name" class="form-control tw-mb-1" placeholder="<?php echo _l('sop_category_name'); ?>" required>
                                    <button type="submit" class="btn btn-default btn-sm"><?php echo _l('sop_add_category'); ?></button>
                                <?php echo form_close(); ?>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php echo form_open(admin_url('sop/save_settings')); ?>
        <div class="row">
            <div class="col-md-8">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_department_approvers'); ?></h4>
                        <hr class="hr-panel-heading">

                        <div class="row">
                            <div class="col-md-4"><?php echo render_input('sop_number_prefix_sop', 'sop_number_prefix_sop', $prefix_sop, 'text', ['maxlength' => 20]); ?></div>
                            <div class="col-md-4"><?php echo render_input('sop_number_prefix_guide', 'sop_number_prefix_guide', $prefix_guide, 'text', ['maxlength' => 20]); ?></div>
                        </div>
                        <p class="text-muted"><small><?php echo _l('sop_number_prefix_hint'); ?></small></p>
                        <?php echo render_input('sop_max_attachment_mb', 'sop_max_attachment_mb', $max_attachment_mb, 'number', ['step' => '1', 'min' => '1', 'required' => true]); ?>

                        <div class="tw-mt-4"></div>
                        <?php foreach ($departments as $department) {
                            $department_id = (int) $department['departmentid'];
                            $selected = array_column($assignments[$department_id] ?? [], 'staffid');
                        ?>
                        <?php echo render_select(
                            'sop_approvers[' . $department_id . '][]',
                            $staff,
                            ['staffid', ['firstname', 'lastname']],
                            '',
                            $selected,
                            ['multiple' => true, 'data-actions-box' => true, 'title' => $department['name']],
                            [],
                            '',
                            '',
                            false
                        ); ?>
                        <?php } ?>
                    </div>
                    <div class="panel-footer text-right">
                        <button type="submit" class="btn btn-primary"><?php echo _l('sop_save_changes'); ?></button>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_department_approvers'); ?></h4>
                        <hr class="hr-panel-heading">
                        <?php foreach ($departments as $department) { $department_id = (int) $department['departmentid']; ?>
                        <div class="tw-mb-3">
                            <strong><?php echo html_escape($department['name']); ?></strong>
                            <?php if (empty($assignments[$department_id])) { ?>
                            <div class="text-warning"><i class="fa fa-exclamation-triangle"></i> <?php echo _l('sop_no_approvers_warning'); ?></div>
                            <?php } else { ?>
                            <ul class="list-unstyled tw-mb-0">
                                <?php foreach ($assignments[$department_id] as $a) { ?>
                                <li><?php echo html_escape(trim($a['firstname'] . ' ' . $a['lastname'])); ?><?php echo (int) $a['active'] === 0 ? ' <span class="text-muted">(' . _l('sop_inactive_staff') . ')</span>' : ''; ?></li>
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
