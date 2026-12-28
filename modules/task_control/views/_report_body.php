<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
// Shared by the screen report and the print report. Needs: $f $totals $prev $people $departments $trend $ageing $priorities $workload $attention $prev_from $prev_to $print
$t = $totals;
$pv = $prev;
$pct = function ($v) { return $v === null ? '<span class="tc-muted">-</span>' : $v . '<small>%</small>'; };
$dec = function ($v) { return $v === null ? '<span class="tc-muted">-</span>' : rtrim(rtrim(number_format($v, 1), '0'), '.'); };
$num = function ($v, $kind, $staff = '', $red = false) use ($print) {
    $v = (int) $v;
    if ($print) {
        return $v;
    }

    return '<a href="#" class="tc-num' . ($v === 0 ? ' zero' : ($red ? ' red' : '')) . '" data-kind="' . $kind . '" data-staff="' . $staff . '">' . $v . '</a>';
};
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
$card = function ($cls, $label, $value, $foot, $kind = '') use ($print) {
    $link = (!$print && $kind !== '') ? '<a href="#" class="tc-cardlink tc-num" data-kind="' . $kind . '" data-staff="" title="' . e(_l('task_control_click_to_see')) . '"></a>' : '';

    return '<div class="tc-card ' . $cls . '">' . $link . '<div class="lbl">' . $label . '</div><div class="val">' . $value . '</div><div class="foot">' . $foot . '</div></div>';
};
$has_trend = array_sum($trend['on_time']) + array_sum($trend['late']) > 0;
$due_done = $t->due_on_time + $t->due_late + $t->due_not_done;
?>
<div class="tc-notice tc-noprint" style="display:none;"></div>

<div class="tc-cards">
    <?php
    echo $card('blue', _l('task_control_k_completed'), $t->completed, $delta($t->completed, $pv->completed, true), 'completed');
    echo $card('ok', _l('task_control_k_on_time'), $pct($t->on_time_pct), $delta($t->on_time_pct, $pv->on_time_pct, true, ' pts'), 'on_time');
    echo $card('ok', _l('task_control_k_delivery'), $pct($t->delivery_pct), $delta($t->delivery_pct, $pv->delivery_pct, true, ' pts') . '<br><span class="tc-muted">' . _l('task_control_k_delivery_of', [$t->due_on_time, $t->due_total]) . '</span>', 'due');
    echo $card('warn', _l('task_control_k_overdue'), $t->overdue_now, '<span class="tc-muted">' . _l('task_control_k_overdue_of', $t->open_now) . '</span>', 'overdue');
    echo $card('info', _l('task_control_k_awaiting'), $t->awaiting_now, '<span class="tc-muted">' . _l('task_control_k_awaiting_hint') . '</span>', 'awaiting');
    echo $card('', _l('task_control_k_avg_late'), $dec($t->avg_days_late), $delta($t->avg_days_late, $pv->avg_days_late, false, ' d') . '<br><span class="tc-muted">' . _l('task_control_k_avg_late_hint', $t->late) . '</span>', 'late');
    echo $card('', _l('task_control_k_avg_finish'), $dec($t->avg_days_to_finish), $delta($t->avg_days_to_finish, $pv->avg_days_to_finish, false, ' d') . '<br><span class="tc-muted">' . _l('task_control_k_avg_finish_hint') . '</span>');
    echo $card('', _l('task_control_k_first_time'), $pct($t->first_time_pct), $delta($t->first_time_pct, $pv->first_time_pct, true, ' pts') . '<br><span class="tc-muted">' . _l('task_control_k_first_time_hint', $t->completed_sent_back) . '</span>', 'sent_back');
    echo $card('', _l('task_control_k_redated'), $t->redated, $delta($t->redated, $pv->redated, false) . '<br><span class="tc-muted">' . _l('task_control_k_redated_hint') . '</span>', 'redated');
    ?>
</div>

<div class="tc-grid tc-g-8-4">
    <div class="tc-panel">
        <h5><?php echo _l('task_control_c_trend'); ?></h5>
        <div class="hint"><?php echo $trend['unit'] === 'month' ? _l('task_control_c_trend_month') : _l('task_control_c_trend_week'); ?></div>
        <?php if ($has_trend) { ?><div class="tc-chart"><canvas id="tc-trend"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_nothing_completed'); ?></div><?php } ?>
    </div>
    <div class="tc-panel">
        <h5><?php echo _l('task_control_c_outcome'); ?></h5>
        <div class="hint"><?php echo _l('task_control_c_outcome_hint', $t->due_total); ?></div>
        <?php if ($due_done > 0) { ?><div class="tc-chart"><canvas id="tc-outcome"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_nothing_due'); ?></div><?php } ?>
    </div>
</div>

<div class="tc-grid tc-g-6-3-3">
    <div class="tc-panel">
        <h5><?php echo _l('task_control_c_workload'); ?></h5>
        <div class="hint"><?php echo _l('task_control_c_workload_hint'); ?></div>
        <?php if (!empty($workload['labels'])) { ?><div class="tc-chart tall"><canvas id="tc-workload"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_no_data'); ?></div><?php } ?>
    </div>
    <div class="tc-panel">
        <h5><?php echo _l('task_control_c_ageing'); ?></h5>
        <div class="hint"><?php echo _l('task_control_c_ageing_hint'); ?></div>
        <?php if (array_sum($ageing) > 0) { ?><div class="tc-chart tall"><canvas id="tc-ageing"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_nothing_overdue'); ?></div><?php } ?>
    </div>
    <div class="tc-panel">
        <h5><?php echo _l('task_control_c_priority'); ?></h5>
        <div class="hint"><?php echo _l('task_control_c_priority_hint'); ?></div>
        <?php if (array_sum($priorities['values']) > 0) { ?><div class="tc-chart tall"><canvas id="tc-priority"></canvas></div><?php } else { ?><div class="tc-empty"><?php echo _l('task_control_no_data'); ?></div><?php } ?>
    </div>
</div>

<div class="tc-grid tc-g-3">
    <?php
    $lists = [
        ['key' => 'overdue', 'title' => _l('task_control_a_overdue'), 'hint' => _l('task_control_a_overdue_hint'), 'kind' => 'overdue'],
        ['key' => 'awaiting', 'title' => _l('task_control_a_awaiting'), 'hint' => _l('task_control_a_awaiting_hint'), 'kind' => 'awaiting'],
        ['key' => 'redated', 'title' => _l('task_control_a_redated'), 'hint' => _l('task_control_a_redated_hint'), 'kind' => 'redated'],
    ];
    foreach ($lists as $l) { ?>
    <div class="tc-panel">
        <h5><?php echo $l['title']; ?></h5>
        <div class="hint"><?php echo $l['hint']; ?></div>
        <?php if (empty($attention[$l['key']])) { ?><div class="tc-empty" style="padding:18px 0;"><?php echo _l('task_control_nothing_here'); ?></div><?php } else { ?>
        <ul class="tc-list">
            <?php foreach ($attention[$l['key']] as $r) { ?>
            <li>
                <?php if ($print) { ?><span class="t">#<?php echo (int) $r->id; ?> <?php echo html_escape($r->name); ?></span><?php } else { ?>
                <a class="t" href="<?php echo admin_url('tasks/view/' . $r->id); ?>" target="_blank">#<?php echo (int) $r->id; ?> <?php echo html_escape($r->name); ?></a><?php } ?>
                <div class="m"><?php echo html_escape((string) $r->assignees ?: _l('task_control_nobody')); ?> &middot;
                    <?php if ($l['key'] === 'overdue') { echo _l('task_control_days_overdue', (int) $r->days_over); }
                    elseif ($l['key'] === 'awaiting') { echo $r->completed_at ? _l('task_control_waiting_since', _d(substr($r->completed_at, 0, 10))) : ''; }
                    else { echo _l('task_control_moved_times', (int) $r->moves); } ?></div>
            </li>
            <?php } ?>
        </ul>
        <?php if (!$print) { ?><a href="#" class="tc-num" data-kind="<?php echo $l['kind']; ?>" data-staff=""><?php echo _l('task_control_see_all'); ?></a><?php } ?>
        <?php } ?>
    </div>
    <?php } ?>
</div>

<div class="tc-panel" style="margin-bottom:16px;">
    <h5><?php echo _l('task_control_by_department'); ?></h5>
    <div class="hint"><?php echo _l('task_control_by_department_hint'); ?></div>
    <div class="tc-scroll"><table class="tc-table" id="tc-dept-table">
        <thead><tr><th><?php echo _l('department'); ?></th><th><?php echo _l('task_control_open_now'); ?></th><th><?php echo _l('task_control_overdue_now'); ?></th><th><?php echo _l('task_control_awaiting_short'); ?></th><th><?php echo _l('task_control_completed'); ?></th><th><?php echo _l('task_control_on_time_pct'); ?></th><th><?php echo _l('task_control_k_delivery'); ?></th><th><?php echo _l('task_control_first_time_short'); ?></th><th><?php echo _l('task_control_redated_short'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($departments as $r) { ?>
            <tr><td class="l name"><?php echo html_escape($r->name); ?></td><td><?php echo $r->open_now; ?></td><td><?php echo $r->overdue_now; ?></td><td><?php echo $r->awaiting_now; ?></td><td><?php echo $r->completed; ?></td>
                <td><?php echo $pct($r->on_time_pct); ?></td><td><?php echo $pct($r->delivery_pct); ?></td><td><?php echo $pct($r->first_time_pct); ?></td><td><?php echo $r->redated; ?></td></tr>
        <?php } ?>
        <?php if (empty($departments)) { ?><tr><td colspan="9" class="l tc-muted"><?php echo _l('task_control_no_data'); ?></td></tr><?php } ?>
        </tbody></table></div>
</div>

<div class="tc-panel" style="margin-bottom:16px;">
    <div class="tc-head" style="margin-bottom:6px;"><div><h5><?php echo _l('task_control_by_staff'); ?></h5><div class="tc-sub"><?php echo _l('task_control_by_staff_hint'); ?></div></div></div>
    <div class="tc-scroll"><table class="tc-table" id="tc-people">
        <thead><tr>
            <th><?php echo _l('task_control_person'); ?></th><th class="l"><?php echo _l('department'); ?></th>
            <th><?php echo _l('task_control_open_now'); ?></th><th><?php echo _l('task_control_overdue_now'); ?></th><th><?php echo _l('task_control_awaiting_short'); ?></th>
            <th><?php echo _l('task_control_completed'); ?></th><th><?php echo _l('task_control_on_time_pct'); ?></th><th><?php echo _l('task_control_avg_late'); ?></th><th><?php echo _l('task_control_k_avg_finish'); ?></th>
            <th><?php echo _l('task_control_k_delivery'); ?></th><th><?php echo _l('task_control_first_time_short'); ?></th><th><?php echo _l('task_control_redated_short'); ?></th>
            <th><?php echo _l('task_control_confirmed_short'); ?></th><th><?php echo _l('task_control_confirm_days_short'); ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($people as $r) { ?>
            <tr>
                <td class="l name"><?php if ($print) { echo html_escape($r->name); } else { ?><a href="<?php echo admin_url('task_control/staff_summary/' . $r->gid . '?' . http_build_query(['period' => $f['period'], 'from' => $f['custom_from'], 'to' => $f['custom_to']])); ?>"><?php echo html_escape($r->name); ?></a><?php } ?>
                    <?php if (!$r->active) { ?> <span class="tc-tag"><?php echo _l('task_control_inactive'); ?></span><?php } ?></td>
                <td class="l"><?php echo html_escape($r->department); ?></td>
                <td data-order="<?php echo $r->open_now; ?>"><?php echo $num($r->open_now, 'open', $r->gid); ?></td>
                <td data-order="<?php echo $r->overdue_now; ?>"><?php echo $num($r->overdue_now, 'overdue', $r->gid, true); ?></td>
                <td data-order="<?php echo $r->awaiting_now; ?>"><?php echo $num($r->awaiting_now, 'awaiting', $r->gid); ?></td>
                <td data-order="<?php echo $r->completed; ?>"><?php echo $num($r->completed, 'completed', $r->gid); ?></td>
                <td data-order="<?php echo $r->on_time_pct === null ? -1 : $r->on_time_pct; ?>"><?php echo $pct($r->on_time_pct); ?></td>
                <td data-order="<?php echo $r->avg_days_late === null ? -1 : $r->avg_days_late; ?>"><?php echo $dec($r->avg_days_late); ?></td>
                <td data-order="<?php echo $r->avg_days_to_finish === null ? -1 : $r->avg_days_to_finish; ?>"><?php echo $dec($r->avg_days_to_finish); ?></td>
                <td data-order="<?php echo $r->delivery_pct === null ? -1 : $r->delivery_pct; ?>"><?php echo $pct($r->delivery_pct); ?></td>
                <td data-order="<?php echo $r->first_time_pct === null ? -1 : $r->first_time_pct; ?>"><?php echo $pct($r->first_time_pct); ?></td>
                <td data-order="<?php echo $r->redated; ?>"><?php echo $num($r->redated, 'redated', $r->gid); ?></td>
                <td data-order="<?php echo $r->confirmed_n; ?>"><?php echo $r->confirmed_n ?: '<span class="tc-muted">0</span>'; ?></td>
                <td data-order="<?php echo $r->confirm_days === null ? -1 : $r->confirm_days; ?>"><?php echo $dec($r->confirm_days); ?></td>
            </tr>
        <?php } ?>
        <?php if (empty($people)) { ?><tr><td colspan="14" class="l tc-muted"><?php echo _l('task_control_no_data'); ?></td></tr><?php } ?>
        </tbody></table></div>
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
        <dt><?php echo _l('task_control_confirm_days_short'); ?></dt><dd><?php echo _l('task_control_def_confirm'); ?></dd>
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
      {label: <?php echo json_encode(_l('task_control_on_time_pct')); ?>, type: 'line', borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,.08)', fill: false, lineTension: 0.2, pointRadius: 3, spanGaps: true, data: <?php echo json_encode($trend['pct']); ?>, yAxisID: 'pct'}]},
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
  <?php if (!empty($workload['labels'])) { ?>
  if ((el = document.getElementById('tc-workload'))) {
    new Chart(el, {type: 'horizontalBar', data: {labels: <?php echo json_encode($workload['labels']); ?>, datasets: [
      {label: <?php echo json_encode(_l('task_control_on_track')); ?>, backgroundColor: '#60a5fa', data: <?php echo json_encode($workload['on_track']); ?>},
      {label: <?php echo json_encode(_l('task_control_overdue_now')); ?>, backgroundColor: '#ef4444', data: <?php echo json_encode($workload['overdue']); ?>},
      {label: <?php echo json_encode(_l('task_control_awaiting_short')); ?>, backgroundColor: '#f59e0b', data: <?php echo json_encode($workload['awaiting']); ?>}]},
      options: $.extend({}, B, {scales: {xAxes: [{stacked: true, ticks: intTicks}], yAxes: [{stacked: true, gridLines: {display: false}}]}})});
  }
  <?php } ?>
  <?php if (array_sum($ageing) > 0) { ?>
  if ((el = document.getElementById('tc-ageing'))) {
    new Chart(el, {type: 'bar', data: {labels: ['1-7', '8-30', '31-90', '90+'], datasets: [{label: <?php echo json_encode(_l('task_control_overdue_now')); ?>, backgroundColor: ['#fbbf24', '#f97316', '#ef4444', '#991b1b'], data: <?php echo json_encode($ageing); ?>}]},
      options: $.extend({}, B, {legend: {display: false}, scales: {xAxes: [{gridLines: {display: false}, scaleLabel: {display: true, labelString: <?php echo json_encode(_l('task_control_days_late')); ?>}}], yAxes: [{ticks: intTicks}]}})});
  }
  <?php } ?>
  <?php if (array_sum($priorities['values']) > 0) { ?>
  if ((el = document.getElementById('tc-priority'))) {
    new Chart(el, {type: 'bar', data: {labels: <?php echo json_encode($priorities['labels']); ?>, datasets: [{label: <?php echo json_encode(_l('task_control_open_now')); ?>, backgroundColor: <?php echo json_encode($priorities['colors']); ?>, data: <?php echo json_encode($priorities['values']); ?>}]},
      options: $.extend({}, B, {legend: {display: false}, scales: {xAxes: [{gridLines: {display: false}}], yAxes: [{ticks: intTicks}]}})});
  }
  <?php } ?>
});
</script>
