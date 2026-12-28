<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<a href="<?php echo site_url('feedback/feedback_client'); ?>">&larr; <?php echo _l('feedback_back'); ?></a>
<h4 class="tw-font-semibold"><?php echo feedback_title($item); ?> <?php echo feedback_status_label($item->status); ?></h4>
<div class="panel_s">
    <div class="panel-body">
        <?php get_instance()->load->view('feedback/partials/thread', ['item' => $item, 'comments' => $comments, 'files' => $files, 'file_url' => site_url('feedback/feedback_client/file/'), 'comment_url' => site_url('feedback/feedback_client/comment/' . (int) $item->id)]); ?>
    </div>
</div>
