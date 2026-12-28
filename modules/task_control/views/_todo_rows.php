<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
// Needs: $rows, $show_owner. Each row is one to-do.
$me  = (int) get_staff_user_id();
$pri = task_control_todo_priorities();
if (empty($rows)) { ?>
<div class="td-empty"><?php echo _l('task_control_todo_empty'); ?></div>
<?php return; }
foreach ($rows as $r) {
    $finished = (int) $r->finished === 1;
    $given    = !empty($r->assigned_by);
    $mine     = !isset($r->staffid) || (int) $r->staffid === $me;
    list($due_text, $due_cls) = task_control_todo_due_info($r->due_date, $finished);
    $labels = $r->labels ? explode(',', $r->labels) : [];
    $text   = task_control_todo_text($r->description);
?>
<div class="td-item <?php echo $finished ? 'done' : ''; ?>" data-id="<?php echo (int) $r->todoid; ?>">
    <div class="td-main">
        <?php if ($mine) { ?><input type="checkbox" class="td-check" <?php echo $finished ? 'checked' : ''; ?> title="<?php echo e(_l('task_control_todo_tick')); ?>"><?php } else { ?><span class="td-check" style="width:18px;"></span><?php } ?>
        <div class="td-body">
            <div class="td-text"><?php echo task_control_todo_linkify($text); ?></div>
            <div class="td-meta">
                <?php if ($show_owner && !empty($r->owner_name)) { ?><span class="td-chip"><i class="fa fa-user"></i> <?php echo html_escape($r->owner_name); ?></span><?php } ?>
                <?php if ((int) $r->priority === 3) { ?><span class="td-chip urgent"><?php echo $pri[3]; ?></span><?php } elseif ((int) $r->priority === 1) { ?><span class="td-chip low"><?php echo $pri[1]; ?></span><?php } ?>
                <?php if ($due_text !== '') { ?><span class="td-chip <?php echo $due_cls; ?>"><i class="fa fa-calendar"></i> <?php echo html_escape($due_text); ?></span><?php } ?>
                <?php if ($given && $mine) { ?><span class="td-chip from"><i class="fa fa-user-tie"></i> <?php echo _l('task_control_todo_from_x', html_escape(task_control_staff_name($r->assigned_by))); ?></span><?php } ?>
                <?php foreach ($labels as $l) { ?><span class="td-chip label">#<?php echo html_escape($l); ?></span><?php } ?>
                <?php if ((int) $r->steps_total > 0) { ?><span class="td-chip"><i class="fa fa-list-check"></i> <?php echo (int) $r->steps_done; ?>/<?php echo (int) $r->steps_total; ?></span><?php } ?>
                <?php if ($finished && $r->datefinished) { ?><span><?php echo _l('task_control_todo_done_on', _d(substr($r->datefinished, 0, 10))); ?></span><?php } ?>
                <?php if (!empty($r->comments_total)) { ?><span class="td-chip"><i class="fa fa-comment"></i> <?php echo (int) $r->comments_total; ?></span><?php } ?>
                <a href="#" class="td-toggle-detail"><?php echo _l(task_control_todo_has_comments() ? 'task_control_todo_details_c' : 'task_control_todo_details'); ?></a>
            </div>
        </div>
        <div class="td-actions">
            <?php
            $can_edit   = $mine ? !$given || true : ((int) $r->assigned_by === $me && !$finished);
            $can_delete = $mine ? !$given : ((int) $r->assigned_by === $me && !$finished);
            if ($can_edit) { ?>
            <a class="td-edit" title="<?php echo e(_l('edit')); ?>" data-id="<?php echo (int) $r->todoid; ?>" data-text="<?php echo html_escape($text); ?>" data-due="<?php echo html_escape((string) $r->due_date); ?>"
               data-priority="<?php echo (int) $r->priority; ?>" data-labels="<?php echo html_escape((string) $r->labels); ?>" data-given="<?php echo ($mine && $given) ? 1 : 0; ?>"><i class="fa-regular fa-pen-to-square"></i></a>
            <?php } ?>
            <?php if (!$mine && $finished && (int) $r->assigned_by === $me) { ?><a class="td-reopen" title="<?php echo e(_l('task_control_todo_reopen')); ?>"><i class="fa fa-rotate-left"></i></a><?php } ?>
            <?php if ($can_delete) { ?><a class="td-delete" title="<?php echo e(_l('delete')); ?>"><i class="fa fa-xmark"></i></a><?php } ?>
        </div>
    </div>
    <div class="td-detail"></div>
</div>
<?php } ?>
