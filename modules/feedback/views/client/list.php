<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="clearfix">
    <a href="<?php echo site_url('feedback/feedback_client/create'); ?>" class="btn btn-primary pull-right"><?php echo _l('feedback_new'); ?></a>
    <h4 class="tw-font-semibold tw-mt-0"><?php echo _l('feedback'); ?></h4>
</div>
<p class="text-muted"><?php echo _l('feedback_intro'); ?></p>
<div class="panel_s">
    <div class="panel-body">
        <?php if (!$items) { ?>
        <p class="text-muted"><?php echo _l('feedback_none'); ?></p>
        <?php } else { ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th><?php echo _l('feedback_title'); ?></th><th><?php echo _l('feedback_type'); ?></th><th><?php echo _l('feedback_status'); ?></th><th><?php echo _l('feedback_updated'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($items as $i) { ?>
                    <tr>
                        <td><a href="<?php echo site_url('feedback/feedback_client/show/' . (int) $i->id); ?>"><?php echo feedback_title($i); ?></a></td>
                        <td><?php echo _l('feedback_type_' . $i->type); ?></td>
                        <td><?php echo feedback_status_label($i->status); ?></td>
                        <td><?php echo _dt($i->updated_at); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?php } ?>
    </div>
</div>
