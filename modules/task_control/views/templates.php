<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-12">
<div class="panel_s"><div class="panel-body">
    <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2">
        <h4 class="tw-m-0"><?php echo _l('task_control_templates'); ?></h4>
        <?php if ($can_manage) { ?><a href="<?php echo admin_url('task_control/template'); ?>" class="btn btn-primary"><i class="fa fa-plus"></i> <?php echo _l('task_control_new_template'); ?></a><?php } ?>
    </div>
    <p class="text-muted tw-mt-2"><?php echo _l('task_control_templates_intro'); ?></p>
    <hr class="hr-panel-heading">
    <table class="table"><thead><tr><th><?php echo _l('task_control_template_name'); ?></th><th><?php echo _l('task_control_template_steps'); ?></th><th></th></tr></thead><tbody>
    <?php foreach ($templates as $t) { ?>
        <tr><td><strong><?php echo html_escape($t->name); ?></strong><br><small class="text-muted"><?php echo html_escape((string) $t->description); ?></small></td><td><?php echo (int) $t->steps; ?></td>
            <td class="text-right">
                <a href="<?php echo admin_url('task_control/use_template/' . $t->id); ?>" class="btn btn-success btn-sm"><?php echo _l('task_control_use_template'); ?></a>
                <?php if ($can_manage) { ?>
                <a href="<?php echo admin_url('task_control/template/' . $t->id); ?>" class="btn btn-default btn-sm"><?php echo _l('edit'); ?></a>
                <?php echo form_open(admin_url('task_control/delete_template/' . $t->id), ['style' => 'display:inline;']); ?>
                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('delete'); ?></button>
                <?php echo form_close(); ?>
                <?php } ?>
            </td></tr>
    <?php } ?>
    <?php if (empty($templates)) { ?><tr><td colspan="3" class="text-muted text-center"><?php echo _l('task_control_no_templates'); ?></td></tr><?php } ?>
    </tbody></table>
</div></div>
</div></div></div></div>
<?php init_tail(); ?>
</body></html>
