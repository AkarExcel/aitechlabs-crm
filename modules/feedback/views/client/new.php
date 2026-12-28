<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<a href="<?php echo site_url('feedback/feedback_client'); ?>">&larr; <?php echo _l('feedback_back'); ?></a>
<h4 class="tw-font-semibold"><?php echo _l('feedback_new'); ?></h4>
<p class="text-muted"><?php echo _l('feedback_intro'); ?></p>
<div class="panel_s">
    <div class="panel-body">
        <?php get_instance()->load->view('feedback/partials/form', ['action' => site_url('feedback/feedback_client/create'), 'old' => $old]); ?>
    </div>
</div>
