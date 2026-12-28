<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$me     = (int) get_staff_user_id();
$counts = task_control_todo_counts($me);
$rows   = task_control_todo_list($me, ['filter' => 'open', 'limit' => 6]);
?>
<div class="widget" id="widget-<?php echo create_widget_id(); ?>" data-name="<?php echo e(_l('task_control_todo_widget')); ?>">
    <div class="panel_s todo-panel">
        <div class="panel-body padding-10">
            <div class="widget-dragger"></div>
            <div class="tw-flex tw-justify-between tw-items-center tw-p-1.5">
                <p class="tw-font-semibold tw-mb-0 tw-text-neutral-700"><i class="fa fa-list-check"></i> <?php echo _l('task_control_todo_widget'); ?></p>
                <a href="<?php echo admin_url('task_control/mytodo'); ?>" class="tw-text-sm"><?php echo _l('home_widget_view_all'); ?></a>
            </div>
            <hr class="-tw-mx-3 tw-mt-2 tw-mb-3">
            <p class="tw-mb-2" style="font-size:12px;">
                <span class="label label-warning"><?php echo (int) $counts->open_n; ?> <?php echo _l('task_control_todo_f_open'); ?></span>
                <?php if ((int) $counts->overdue_n > 0) { ?><span class="label label-danger"><?php echo (int) $counts->overdue_n; ?> <?php echo _l('task_control_todo_f_overdue'); ?></span><?php } ?>
                <?php if ((int) $counts->today_n > 0) { ?><span class="label label-info"><?php echo (int) $counts->today_n; ?> <?php echo _l('task_control_todo_f_today'); ?></span><?php } ?>
                <?php if ((int) $counts->managers_n > 0) { ?><span class="label label-default"><?php echo (int) $counts->managers_n; ?> <?php echo _l('task_control_todo_f_managers'); ?></span><?php } ?>
            </p>
            <?php if (empty($rows)) { ?><p class="text-muted"><?php echo _l('task_control_todo_empty'); ?></p><?php } else { ?>
            <ul class="list-unstyled" style="margin:0;">
                <?php foreach ($rows as $r) { list($dt, $dc) = task_control_todo_due_info($r->due_date, false); ?>
                <li style="padding:5px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">
                    <?php echo (int) $r->priority === 3 ? '<span class="text-danger"><strong>!</strong></span> ' : ''; ?><?php echo html_escape(mb_substr(task_control_todo_text($r->description), 0, 90)); ?>
                    <?php if ($dt !== '') { ?><span class="label label-<?php echo $dc === 'over' ? 'danger' : ($dc === 'today' ? 'warning' : 'default'); ?>" style="margin-left:4px;"><?php echo html_escape($dt); ?></span><?php } ?>
                    <?php if (!empty($r->assigned_by)) { ?><small class="text-muted"> - <?php echo _l('task_control_todo_from_x', html_escape(task_control_staff_name($r->assigned_by))); ?></small><?php } ?>
                </li>
                <?php } ?>
            </ul>
            <?php } ?>
        </div>
    </div>
</div>
