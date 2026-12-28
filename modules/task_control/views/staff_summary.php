<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_css'); ?>
<?php
$presets = ['this_month' => 'task_control_p_month', 'last_month' => 'task_control_p_last_month', 'this_quarter' => 'task_control_p_quarter', 'last_30' => 'task_control_p_30', 'this_year' => 'task_control_p_year'];
$initial = mb_strtoupper(mb_substr($staff->firstname, 0, 1));
?>
<div id="wrapper"><div class="content"><div class="tc-wrap">
    <div class="tc-head">
        <div style="display:flex;gap:12px;align-items:center;">
            <div class="tc-avatar"><?php echo html_escape($initial); ?></div>
            <div>
                <h4><?php echo html_escape(trim($staff->firstname . ' ' . $staff->lastname)); ?> <?php echo $staff->active ? '' : '<span class="tc-tag">' . _l('task_control_inactive') . '</span>'; ?></h4>
                <div class="tc-sub"><?php echo html_escape(trim(($position_name ?: '') . ($department_name ? ' &middot; ' . $department_name : ''), ' &middot;')); ?><?php echo $manager_name ? ' &middot; ' . _l('task_control_reports_to', html_escape($manager_name)) : ''; ?></div>
                <div class="tc-sub"><?php echo _l('task_control_period_line2', [_d($f['from']), _d($f['to']), _d($prev_from), _d($prev_to)]); ?></div>
            </div>
        </div>
        <div class="tc-noprint">
            <a class="btn btn-default" target="_blank" href="<?php echo admin_url('task_control/staff_print/' . $staff->staffid . '?' . http_build_query(['period' => $f['period'], 'from' => $f['custom_from'], 'to' => $f['custom_to'], 'auto' => 1])); ?>"><i class="fa fa-print"></i> <?php echo _l('task_control_print_appraisal'); ?></a>
            <a class="btn btn-default" href="<?php echo admin_url('task_control/reports_csv?what=tasks&kind=completed&staff=' . $staff->staffid . '&staff_id=' . $staff->staffid . '&period=' . $f['period'] . '&from=' . urlencode((string) $f['custom_from']) . '&to=' . urlencode((string) $f['custom_to'])); ?>"><i class="fa fa-file-csv"></i> <?php echo _l('task_control_export_csv'); ?></a>
        </div>
    </div>
    <div class="tc-bar tc-noprint"><div class="tc-chips" style="margin:0;">
        <?php foreach ($presets as $k => $l) { ?><a class="tc-chip-btn <?php echo $f['period'] === $k ? 'on' : ''; ?>" href="<?php echo admin_url('task_control/staff_summary/' . $staff->staffid . '?period=' . $k); ?>"><?php echo _l($l); ?></a><?php } ?>
        <form method="get" style="display:inline-flex;gap:6px;align-items:center;margin-left:8px;"><input type="hidden" name="period" value="custom">
            <input type="text" name="from" class="form-control datepicker" style="width:120px;height:30px;" value="<?php echo $f['period'] === 'custom' ? _d($f['from']) : ''; ?>" placeholder="<?php echo e(_l('task_control_from')); ?>" autocomplete="off">
            <input type="text" name="to" class="form-control datepicker" style="width:120px;height:30px;" value="<?php echo $f['period'] === 'custom' ? _d($f['to']) : ''; ?>" placeholder="<?php echo e(_l('task_control_to')); ?>" autocomplete="off">
            <button class="btn btn-default btn-sm" type="submit"><?php echo _l('task_control_apply'); ?></button></form>
    </div></div>
    <div class="tc-notice"><?php echo _l('task_control_appraisal_note'); ?></div>
    <?php $this->load->view(TASK_CONTROL_MODULE . '/_staff_body', array_merge(get_defined_vars(), ['print' => false])); ?>
</div></div></div>
<?php init_tail(); ?>
<script src="<?php echo base_url('assets/plugins/Chart.js/Chart.min.js'); ?>"></script>
</body></html>
