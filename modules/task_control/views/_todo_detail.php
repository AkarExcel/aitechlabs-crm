<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php if (task_control_todo_has_comments()) { ?>
<div style="margin-bottom:12px;">
    <strong><?php echo _l('task_control_todo_comments'); ?></strong>
    <?php if (empty($comments)) { ?><div class="text-muted" style="font-size:12px;"><?php echo _l('task_control_todo_no_comments'); ?></div><?php } ?>
    <?php foreach ($comments as $c) { ?>
    <div class="td-comment" data-comment="<?php echo (int) $c->id; ?>">
        <div class="td-comment-head"><strong><?php echo html_escape(task_control_staff_name($c->staff_id)); ?></strong> <span class="text-muted"><?php echo _dt($c->date_added); ?></span>
            <?php if ((int) $c->staff_id === (int) get_staff_user_id()) { ?><a class="td-comment-del text-muted" title="<?php echo e(_l('delete')); ?>"><i class="fa fa-xmark"></i></a><?php } ?></div>
        <div class="td-comment-text"><?php echo task_control_todo_linkify($c->comment); ?></div>
    </div>
    <?php } ?>
    <div style="display:flex;gap:6px;margin-top:6px;align-items:flex-start;"><textarea class="form-control td-comment-input" rows="2" maxlength="3000" placeholder="<?php echo e(_l('task_control_todo_comment_hint')); ?>"></textarea><button type="button" class="btn btn-primary btn-sm td-comment-add"><?php echo _l('task_control_todo_comment_send'); ?></button></div>
</div>
<?php } ?>
<div>
    <strong><?php echo _l('task_control_todo_steps'); ?></strong>
    <?php if (empty($steps)) { ?><div class="text-muted" style="font-size:12px;"><?php echo _l('task_control_todo_no_steps'); ?></div><?php } ?>
    <?php foreach ($steps as $s) { ?>
    <div class="td-step <?php echo $s->finished ? 'done' : ''; ?>" data-step="<?php echo (int) $s->id; ?>">
        <input type="checkbox" class="td-step-check" <?php echo $s->finished ? 'checked' : ''; ?>><span style="flex:1;"><?php echo html_escape($s->description); ?></span>
        <a class="td-step-del text-muted" style="cursor:pointer;"><i class="fa fa-xmark"></i></a>
    </div>
    <?php } ?>
    <div style="display:flex;gap:6px;margin-top:6px;"><input type="text" class="form-control td-step-input" maxlength="255" placeholder="<?php echo e(_l('task_control_todo_add_step')); ?>" style="height:30px;"><button type="button" class="btn btn-default btn-sm td-step-add"><?php echo _l('task_control_todo_add'); ?></button></div>
</div>
<div style="margin-top:12px;">
    <strong><?php echo _l('task_control_todo_history'); ?></strong>
    <ul class="td-hist">
        <?php foreach ($history as $h) { ?>
        <li><?php echo _dt($h->date_added); ?> - <strong><?php echo html_escape($h->staff_id ? task_control_staff_name($h->staff_id) : _l('task_control_system')); ?></strong> <?php echo html_escape($h->description); ?></li>
        <?php } ?>
    </ul>
</div>
