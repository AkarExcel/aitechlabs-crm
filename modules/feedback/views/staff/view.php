<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-<?php echo $handler ? '8' : '9'; ?>">
                <div class="panel_s">
                    <div class="panel-body">
                        <a href="<?php echo admin_url('feedback'); ?>">&larr; <?php echo _l('feedback_back'); ?></a>
                        <h4><?php echo feedback_title($item); ?> <?php echo feedback_status_label($item->status); ?></h4>
                        <?php $this->load->view('feedback/partials/thread', ['item' => $item, 'comments' => $comments, 'files' => $files, 'file_url' => admin_url('feedback/file/'), 'comment_url' => admin_url('feedback/comment/' . (int) $item->id)]); ?>
                    </div>
                </div>
            </div>
            <?php if ($handler) { ?>
            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="tw-mt-0"><?php echo _l('feedback_change_status'); ?></h4>
                        <?php echo form_open(admin_url('feedback/status/' . (int) $item->id)); ?>
                        <div class="form-group">
                            <label><?php echo _l('feedback_new_status'); ?></label>
                            <select name="status" class="form-control">
                                <?php foreach (Feedback_model::STATUSES as $s) { if ($s === $item->status) { continue; } ?><option value="<?php echo $s; ?>"><?php echo _l('feedback_status_' . $s); ?></option><?php } ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('feedback_note'); ?></label>
                            <textarea name="note" class="form-control" rows="4" maxlength="1000"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary"><?php echo _l('feedback_change_status'); ?></button>
                        <?php echo form_close(); ?>
                    </div>
                </div>
            </div>
            <?php } ?>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
