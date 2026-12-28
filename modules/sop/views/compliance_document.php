<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <a href="<?php echo admin_url('sop/compliance'); ?>">&laquo; <?php echo _l('sop_compliance_back'); ?></a>
                        <h4 class="tw-mt-2"><?php echo html_escape($document->title); ?> <span class="label label-default">v<?php echo (int) $document->version_number; ?></span></h4>
                        <hr class="hr-panel-heading">

                        <p>
                            <?php echo _l('sop_compliance_completion'); ?>:
                            <strong><?php echo $completion['acknowledged']; ?> / <?php echo $completion['required']; ?> (<?php echo $completion['pct']; ?>%)</strong>
                        </p>

                        <h5><?php echo _l('sop_compliance_gaps_title'); ?></h5>
                        <?php if (empty($gaps)) { ?>
                        <p class="text-muted"><?php echo _l('sop_compliance_all_acknowledged'); ?></p>
                        <?php } else { ?>
                        <ul class="list-unstyled">
                            <?php foreach ($gaps as $staff) { ?>
                            <li><?php echo html_escape(trim($staff['firstname'] . ' ' . $staff['lastname'])); ?> <span class="text-muted">(<?php echo html_escape($staff['email']); ?>)</span></li>
                            <?php } ?>
                        </ul>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
