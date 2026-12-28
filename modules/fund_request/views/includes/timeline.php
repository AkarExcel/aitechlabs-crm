<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="panel_s">
    <div class="panel-body">
        <h4><?php echo _l('fund_request_activity_log'); ?></h4>
        <hr class="hr-panel-heading">
        <ul class="list-unstyled">
            <?php foreach ($activity_log as $entry) { ?>
            <li class="tw-mb-3 tw-pb-3" style="border-bottom:1px solid #eee;">
                <div>
                    <strong><?php echo html_escape($entry->staff_name); ?></strong>
                    <?php if (!empty($entry->staff_designation)) { ?>
                    <span class="text-muted">(<?php echo html_escape($entry->staff_designation); ?>)</span>
                    <?php } ?>
                    <span class="text-muted pull-right"><?php echo _dt($entry->date); ?></span>
                </div>
                <div><?php echo html_escape($entry->description); ?></div>
            </li>
            <?php } ?>
            <?php if (empty($activity_log)) { ?>
            <li class="text-muted"><?php echo _l('fund_request_no_requests'); ?></li>
            <?php } ?>
        </ul>
    </div>
</div>
