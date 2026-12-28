<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
// Needs: $f $me $prev $confirm $trend $ageing $priorities $lists $print
$t  = $me;
$pv = $prev;
$pct = function ($v) { return $v === null ? '<span class="tc-muted">-</span>' : $v . '<small>%</small>'; };
$dec = function ($v) { return $v === null ? '<span class="tc-muted">-</span>' : rtrim(rtrim(number_format($v, 1), '0'), '.'); };
$delta = function ($now, $before, $good_up, $suffix = '') {
    if ($now === null || $before === null) {
        return '<span class="tc-muted">' . _l('task_control_no_comparison') . '</span>';
    }
    $d = round($now - $before, 1);
    if ($d == 0) {
        return '<span class="tc-delta flat">' . _l('task_control_no_change') . '</span>';
    }
    $good = $good_up ? $d > 0 : $d < 0;

    return '<span class="tc-delta ' . ($good ? 'good' : 'bad') . '">' . ($d > 0 ? '&#9650; +' : '&#9660; ') . rtrim(rtrim(number_format($d, 1), '0'), '.') . $suffix . '</span> <span class="tc-muted">' . _l('task_control_vs_previous') . '</span>';
};
$card = function ($cls, $label, $value, $foot) {
    return '<div class="tc-card ' . $cls . '"><div class="lbl">' . $label . '</div><div class="val">' . $value . '</div><div class="foot">' . $foot . '</div></div>';
};
$has_trend = array_sum($trend['on_time']) + array_sum($trend['late']) > 0;
$due_done  = $t->due_on_time + $t->due_late + $t->due_not_done;
$tasks_table = function ($rows, $show_done, $show_moves = false) {
    if (empty($rows)) {
        return '<div class="tc-empty" style="padding:14px 0;">' . _l('task_control_nothing_here') . '</div>';
    }
    $h = '<div class="tc-scroll"><table class="tc-table"><thead><tr><th class="l">' . _l('task') . '</th><th class="l">' . _l('task_add_edit_priority') . '</th><th class="l">' . _l('task_control_due') . '</th>'
        . ($show_done ? '<th class="l">' . _l('task_control_done_on') . '</th><th>' . _l('task_control_days_late_short') . '</th>' : '<th>' . _l('task_control_days_overdue_short') . '</th>') . ($show_moves ? '<th>' . _l('task_control_redated_short') . '</th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td class="l name">#' . (int) $r->id . ' ' . html_escape($r->name) . '</td><td class="l">' . html_escape($r->priority_name) . '</td><td class="l">' . ($r->duedate ? _d($r->duedate) : '-') . '</td>'
            . ($show_done ? '<td class="l">' . (((int) $r->status === 5 && $r->comp) ? _d(substr($r->comp, 0, 10)) : '-') . '</td><td>' . ($r->days_over ?: '') . '</td>' : '<td>' . ($r->days_over ?: '') . '</td>')
            . ($show_moves ? '<td>' . (int) $r->moves . '</td>' : '') . '</tr>';
    }

    return $h . '</tbody></table></div>';
};
?>
<div class="tc-cards">
    <?php
    echo $card('blue', _l('task_control_k_completed'), $t->completed, $delta($t->completed, $pv->completed, true));
    echo $card('ok', _l('task_control_k_on_time'), $pct($t->on_time_pct), $delta($t->on_time_pct, $pv->on_time_pct, true, ' pts') . '<br><span class="tc-muted">' . _l('task_control_on_late_line', [$t->on_time, $t->late]) . '</span>');
    echo $card('ok', _l('task_control_k_delivery'), $pct($t->delivery_pct), $delta($t->delivery_pct, $pv->delivery_pct, true, ' pts') . '<br><span class="tc-muted">' . _l('task_control_k_delivery_of', [$t->due_on_time, $t->due_total]) . '</span>');
    echo $card('', _l('task_control_k_first_time'), $pct($t->first_time_pct), $delta($t->first_time_pct, $pv->first_time_pct, true, ' pts') . '<br><span class="tc-muted">' . _l('task_control_k_first_time_hint', $t->completed_sent_back) . '</span>');
    echo $card('', _l('task_control_k_avg_finish'), $dec($t->avg_days_to_finish), $delta($t->avg_days_to_finish, $pv->avg_days_to_finish, false, ' d'));
    echo $card('', _l('task_control_k_avg_late'), $dec($t->avg_days_late), $delta($t->avg_days_late, $pv->avg_days_late, false, ' d') . '<br><span class="tc-muted">' . _l('task_control_k_avg_late_hint', $t->late) . '</span>');
    echo $card('warn', _l('task_control_k_overdue'), $t->overdue_now, '<span class="tc-muted">' . _l('task_control_k_overdue_of', $t->open_now) . '</span>');
    echo $card('info', _l('task_control_k_awaiting'), $t->awaiting_now, '<span class="tc-muted">' . _l('task_control_k_awaiting_own') . '</span>');
    echo $card('', _l('task_control_k_redated'), $t->redated, $delta($t->redated, $pv->redated, false));
    echo $card('', _l('task_control_k_high'), $t->high_completed, '<span class="tc-muted">' . _l('task_control_k_high_hint') . '</span>');
    echo $card('', _l('task_control_k_confirmed'), $confirm['n'], '<span class="tc-muted">' . ($confirm['days'] === null ? _l('task_control_k_confirmed_none') : _l('task_control_k_confirmed_days', $confirm['days'])) . '</span>');
    ?>
</div>

<div class="tc-grid tc-g-8-4">
    <div class="tc-panel"><h5><?php echo _l('task_control_c_trend'); ?></h5><div class="hint"><?php echo $trend['unit'] === 'month' ? _l('task_control_c_trend_month') : _l('task_control_c_trend_week'); ?></div>
        <?php if ($has_trend) { ?><div class="tc-chart"><canvas id="tc-trend"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_nothing_completed'); ?></div><?php } ?></div>
    <div class="tc-panel"><h5><?php echo _l('task_control_c_outcome'); ?></h5><div class="hint"><?php echo _l('task_control_c_outcome_hint', $t->due_total); ?></div>
        <?php if ($due_done > 0) { ?><div class="tc-chart"><canvas id="tc-outcome"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_nothing_due'); ?></div><?php } ?></div>
</div>

<div class="tc-panel" style="margin-bottom:12px;"><h5><?php echo _l('task_control_s_completed_list'); ?> (<?php echo count($lists['completed']); ?>)</h5><div class="hint"><?php echo _l('task_control_s_completed_hint'); ?></div><?php echo $tasks_table($lists['completed'], true); ?></div>
<div class="tc-grid tc-g-2">
    <div class="tc-panel"><h5><?php echo _l('task_control_a_overdue'); ?> (<?php echo count($lists['overdue']); ?>)</h5><div class="hint"><?php echo _l('task_control_s_overdue_hint'); ?></div><?php echo $tasks_table($lists['overdue'], false); ?></div>
    <div class="tc-panel"><h5><?php echo _l('task_control_s_open_list'); ?> (<?php echo count($lists['open']); ?>)</h5><div class="hint"><?php echo _l('task_control_s_open_hint'); ?></div><?php echo $tasks_table($lists['open'], false); ?></div>
</div>
<div class="tc-grid tc-g-2">
    <div class="tc-panel"><h5><?php echo _l('task_control_t_sent_back'); ?> (<?php echo count($lists['sent_back']); ?>)</h5><div class="hint"><?php echo _l('task_control_s_sentback_hint'); ?></div><?php echo $tasks_table($lists['sent_back'], true); ?></div>
    <div class="tc-panel"><h5><?php echo _l('task_control_t_redated'); ?> (<?php echo count($lists['redated']); ?>)</h5><div class="hint"><?php echo _l('task_control_s_redated_hint'); ?></div><?php echo $tasks_table($lists['redated'], false, true); ?></div>
</div>

<div class="tc-panel">
    <h5><?php echo _l('task_control_defs_title'); ?></h5>
    <dl class="tc-defs">
        <dt><?php echo _l('task_control_k_completed'); ?></dt><dd><?php echo _l('task_control_def_completed'); ?></dd>
        <dt><?php echo _l('task_control_k_on_time'); ?></dt><dd><?php echo _l('task_control_def_on_time'); ?></dd>
        <dt><?php echo _l('task_control_k_delivery'); ?></dt><dd><?php echo _l('task_control_def_delivery'); ?></dd>
        <dt><?php echo _l('task_control_k_first_time'); ?></dt><dd><?php echo _l('task_control_def_first_time'); ?></dd>
        <dt><?php echo _l('task_control_k_redated'); ?></dt><dd><?php echo _l('task_control_def_redated'); ?></dd>
        <dt><?php echo _l('task_control_k_avg_finish'); ?></dt><dd><?php echo _l('task_control_def_finish'); ?></dd>
        <dt><?php echo _l('task_control_k_confirmed'); ?></dt><dd><?php echo _l('task_control_def_confirm'); ?></dd>
    </dl>
    <p class="tc-muted" style="margin:6px 0 0;"><?php echo _l('task_control_defs_note'); ?></p>
</div>

<script>
window.addEventListener('load', function () {
  if (typeof Chart === 'undefined' || typeof $ === 'undefined') { return; }
  var B = {animation: {duration: 0}, maintainAspectRatio: false, legend: {position: 'bottom', labels: {boxWidth: 12}}};
  var intTicks = {beginAtZero: true, callback: function (v) { return Number.isInteger(v) ? v : null; }};
  var el;
  <?php if ($has_trend) { ?>
  if ((el = document.getElementById('tc-trend'))) {
    new Chart(el, {type: 'bar', data: {labels: <?php echo json_encode($trend['labels']); ?>, datasets: [
      {label: <?php echo json_encode(_l('task_control_on_time')); ?>, backgroundColor: '#22c55e', data: <?php echo json_encode($trend['on_time']); ?>, yAxisID: 'count'},
      {label: <?php echo json_encode(_l('task_control_late')); ?>, backgroundColor: '#ef4444', data: <?php echo json_encode($trend['late']); ?>, yAxisID: 'count'},
      {label: <?php echo json_encode(_l('task_control_on_time_pct')); ?>, type: 'line', borderColor: '#2563eb', fill: false, lineTension: 0.2, pointRadius: 3, spanGaps: true, data: <?php echo json_encode($trend['pct']); ?>, yAxisID: 'pct'}]},
      options: $.extend({}, B, {scales: {xAxes: [{stacked: true, gridLines: {display: false}}], yAxes: [
        {id: 'count', stacked: true, ticks: intTicks},
        {id: 'pct', position: 'right', gridLines: {drawOnChartArea: false}, ticks: {min: 0, max: 100, callback: function (v) { return v + '%'; }}}]}})});
  }
  <?php } ?>
  <?php if ($due_done > 0) { ?>
  if ((el = document.getElementById('tc-outcome'))) {
    new Chart(el, {type: 'doughnut', data: {labels: [<?php echo json_encode(_l('task_control_delivered_on_time')); ?>, <?php echo json_encode(_l('task_control_delivered_late')); ?>, <?php echo json_encode(_l('task_control_not_done')); ?>], datasets: [{data: [<?php echo (int) $t->due_on_time; ?>, <?php echo (int) $t->due_late; ?>, <?php echo (int) $t->due_not_done; ?>], backgroundColor: ['#22c55e', '#f59e0b', '#ef4444']}]}, options: $.extend({}, B, {cutoutPercentage: 62})});
  }
  <?php } ?>
});
</script>
