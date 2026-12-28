<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_compliance_dashboard'); ?></h4>
                        <hr class="hr-panel-heading">

                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('sop_title_field'); ?></th>
                                    <th><?php echo _l('sop_department'); ?></th>
                                    <th><?php echo _l('sop_version'); ?></th>
                                    <th><?php echo _l('sop_compliance_completion'); ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row) { $document = $row['document']; $completion = $row['completion']; ?>
                                <tr>
                                    <td><a href="<?php echo admin_url('sop/view/' . $document->id); ?>"><?php echo html_escape($document->title); ?></a></td>
                                    <td><?php echo html_escape($document->department_name); ?></td>
                                    <td>v<?php echo (int) $document->version_number; ?></td>
                                    <td>
                                        <?php echo $completion['acknowledged']; ?> / <?php echo $completion['required']; ?> (<?php echo $completion['pct']; ?>%)
                                        <div class="progress tw-mt-1" style="height:6px;max-width:160px;">
                                            <div class="progress-bar progress-bar-success" style="width:<?php echo $completion['pct']; ?>%"></div>
                                        </div>
                                    </td>
                                    <td><a href="<?php echo admin_url('sop/compliance_document/' . $document->id); ?>"><?php echo _l('sop_compliance_view_gaps'); ?></a></td>
                                </tr>
                                <?php } ?>
                                <?php if (empty($rows)) { ?>
                                <tr>
                                    <td colspan="5" class="text-muted text-center"><?php echo _l('sop_compliance_no_documents'); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
