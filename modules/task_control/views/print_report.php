<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title><?php echo html_escape(_l('task_control_reports') . ' ' . $f['from'] . ' - ' . $f['to']); ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
@page{size:A4 landscape;margin:10mm;}
*{box-sizing:border-box;} body{font-family:-apple-system,"Segoe UI",Helvetica,Arial,sans-serif;margin:0;padding:14px;background:#fff;color:#0f172a;}
.print-head{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:14px;}
.print-head h1{font-size:20px;margin:0;} .print-head .meta{font-size:11px;color:#475569;text-align:right;}
.btnbar{margin-bottom:10px;} .btnbar button{padding:6px 14px;border:1px solid #cbd5e1;background:#f8fafc;border-radius:6px;cursor:pointer;}
@media print{.btnbar{display:none;} body{padding:0;}}
.tc-panel,.tc-card{page-break-inside:avoid;} .tc-table tr{page-break-inside:avoid;}
</style>
<script src="<?php echo base_url('assets/plugins/jquery/jquery.min.js'); ?>"></script>
<script src="<?php echo base_url('assets/plugins/Chart.js/Chart.min.js'); ?>"></script>
</head><body>
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_css'); ?>
<div class="btnbar"><button onclick="window.print()"><?php echo _l('task_control_print_now'); ?></button></div>
<div class="print-head">
    <div><h1><?php echo html_escape(get_option('companyname')); ?> - <?php echo _l('task_control_reports'); ?></h1>
        <div style="font-size:12px;color:#475569;"><?php echo _l('task_control_period_line2', [_d($f['from']), _d($f['to']), _d($prev_from), _d($prev_to)]); ?></div></div>
    <div class="meta"><?php echo _l('task_control_generated', [html_escape(task_control_staff_name(get_staff_user_id())), _dt(date('Y-m-d H:i:s'))]); ?><br>
        <?php echo html_escape(task_control_filter_text($f)); ?></div>
</div>
<div class="tc-wrap">
<?php $this->load->view(TASK_CONTROL_MODULE . '/_report_body', array_merge(get_defined_vars(), ['print' => true])); ?>
</div>
<?php if (!empty($auto)) { ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 700); });</script><?php } ?>
</body></html>
