<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-8">
                <div class="panel_s">
                    <div class="panel-body">
                        <a href="<?php echo admin_url('feedback'); ?>">&larr; <?php echo _l('feedback_back'); ?></a>
                        <h4><?php echo _l('feedback_new'); ?></h4>
                        <p class="text-muted"><?php echo _l('feedback_intro'); ?></p>
                        <?php $this->load->view('feedback/partials/form', ['action' => admin_url('feedback/create'), 'old' => $old]); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
