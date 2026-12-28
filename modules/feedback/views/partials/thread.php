<?php defined('BASEPATH') or exit('No direct script access allowed');
// $item, $comments, $files, $file_url (base address of a file), $comment_url
$CI = &get_instance();
$by_comment = [];
foreach ($files as $file) {
    $by_comment[(int) $file->comment_id][] = $file;
}
$list_files = function ($rows) use ($file_url) {
    foreach ((array) $rows as $f) {
        echo '<div><a href="' . $file_url . (int) $f->id . '" target="_blank"><i class="fa fa-paperclip"></i> ' . html_escape(Feedback_model::unpack($f->name)) . '</a> <small class="text-muted">(' . max(1, round($f->size / 1024)) . ' KB)</small></div>';
    }
};
?>
<p class="text-muted">
    <?php echo _l('feedback_type_' . $item->type); ?> &middot; <?php echo _l('feedback_sent_by'); ?> <strong><?php echo html_escape($CI->feedback_model->person_name($item->author_type, $item->author_id)); ?></strong>
    &middot; <?php echo _dt($item->created_at); ?>
    <?php if ($item->area) { ?> &middot; <?php echo html_escape(Feedback_model::unpack($item->area)); ?><?php } ?>
</p>
<div style="word-wrap:break-word;overflow-wrap:anywhere;"><?php echo feedback_text($item->body); ?></div>
<?php if (!empty($by_comment[0])) { ?><div class="mtop10"><?php $list_files($by_comment[0]); ?></div><?php } ?>

<?php if ($comments) { ?>
<hr>
<h5><?php echo _l('feedback_conversation'); ?></h5>
<?php foreach ($comments as $c) { ?>
<div style="border-left:3px solid <?php echo $c->status_to ? '#f0ad4e' : ($c->author_type === 'staff' ? '#337ab7' : '#5cb85c'); ?>;padding:4px 0 4px 12px;margin-bottom:14px;word-wrap:break-word;overflow-wrap:anywhere;">
    <div class="text-muted"><small><strong><?php echo html_escape($CI->feedback_model->person_name($c->author_type, $c->author_id)); ?></strong> &middot; <?php echo _dt($c->created_at); ?></small></div>
    <?php if ($c->status_to) { ?><div><?php echo _l('feedback_status_changed'); ?> <?php echo feedback_status_label($c->status_to); ?></div><?php } ?>
    <?php if ($c->body !== null && $c->body !== '') { ?><div><?php echo feedback_text($c->body); ?></div><?php } ?>
    <?php $list_files($by_comment[(int) $c->id] ?? []); ?>
</div>
<?php } ?>
<?php } ?>

<hr>
<?php echo form_open_multipart($comment_url); ?>
<div class="form-group">
    <label for="fb-reply"><?php echo _l('feedback_reply'); ?></label>
    <textarea name="body" id="fb-reply" class="form-control" rows="3" maxlength="3000"></textarea>
</div>
<div class="form-group"><input type="file" name="files[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"></div>
<button type="submit" class="btn btn-default"><?php echo _l('feedback_reply_button'); ?></button>
<?php echo form_close(); ?>
