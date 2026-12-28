<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * All the numbers behind the task report and the staff summary.
 * Every function takes the same filter array:
 *   from, to (Y-m-d), department, staff, priority, status ('', open, awaiting, complete), creator, scope (null = everyone, or a list of staff ids)
 */
class Task_control_report_model extends App_Model
{
    protected $p;

    public function __construct()
    {
        parent::__construct();
        $this->p = db_prefix();
    }

    /* ---------------- building blocks ---------------- */

    protected function comp()
    {
        return 'DATE(COALESCE(m.completed_at, t.datefinished))';
    }

    protected function ids($list)
    {
        return empty($list) ? '0' : implode(',', array_map('intval', $list));
    }

    /** Conditions shared by every query. $by_person is true when the query is already joined to task_assigned as "a". */
    protected function where($f, $by_person)
    {
        $w = [];
        if (!empty($f['department'])) {
            $w[] = 'm.department_id = ' . (int) $f['department'];
        }
        if (!empty($f['priority'])) {
            $w[] = 't.priority = ' . (int) $f['priority'];
        }
        if (!empty($f['creator'])) {
            $w[] = 't.addedfrom = ' . (int) $f['creator'] . ' AND t.is_added_from_contact = 0';
        }
        switch ($f['status'] ?? '') {
            case 'open':
                $w[] = 't.status IN (1,2,3,4)';
                break;
            case 'awaiting':
                $w[] = 't.status = ' . TASK_CONTROL_STATUS_AWAITING;
                break;
            case 'complete':
                $w[] = 't.status = 5';
                break;
        }
        $staff = !empty($f['staff']) ? [(int) $f['staff']] : null;
        $scope = isset($f['scope']) && is_array($f['scope']) ? $f['scope'] : null;
        foreach ([$staff, $scope] as $list) {
            if ($list === null) {
                continue;
            }
            $w[] = $by_person ? 'a.staffid IN (' . $this->ids($list) . ')'
                : 'EXISTS (SELECT 1 FROM ' . $this->p . 'task_assigned xa WHERE xa.taskid = t.id AND xa.staffid IN (' . $this->ids($list) . '))';
        }

        return empty($w) ? '1=1' : implode(' AND ', $w);
    }

    protected function selects($from, $to)
    {
        $p      = $this->p;
        $c      = $this->comp();
        $fe     = $this->db->escape($from);
        $te     = $this->db->escape($to);
        $done   = "t.status = 5 AND {$c} BETWEEN {$fe} AND {$te}";
        $due_in = "t.duedate IS NOT NULL AND t.duedate BETWEEN {$fe} AND {$te}";
        $sentbk = "EXISTS (SELECT 1 FROM {$p}task_control_log sl WHERE sl.task_id = t.id AND sl.action = 'sent_back')";
        $moved  = "EXISTS (SELECT 1 FROM {$p}task_control_due_log dl WHERE dl.task_id = t.id AND dl.date_changed >= {$fe} AND dl.date_changed < DATE_ADD({$te}, INTERVAL 1 DAY))";

        return "COUNT(DISTINCT t.id) AS tasks,
            COALESCE(SUM(t.status IN (1,2,3,4)), 0) AS open_now,
            COALESCE(SUM(t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE()), 0) AS overdue_now,
            COALESCE(SUM(t.status = " . TASK_CONTROL_STATUS_AWAITING . "), 0) AS awaiting_now,
            COALESCE(SUM({$done}), 0) AS completed,
            COALESCE(SUM({$done} AND (t.duedate IS NULL OR {$c} <= t.duedate)), 0) AS on_time,
            COALESCE(SUM({$done} AND t.duedate IS NOT NULL AND {$c} > t.duedate), 0) AS late,
            AVG(CASE WHEN {$done} AND t.duedate IS NOT NULL AND {$c} > t.duedate THEN DATEDIFF({$c}, t.duedate) END) AS avg_days_late,
            AVG(CASE WHEN {$done} THEN GREATEST(0, DATEDIFF({$c}, DATE(COALESCE(t.startdate, t.dateadded)))) END) AS avg_days_to_finish,
            COALESCE(SUM({$done} AND t.priority >= 3), 0) AS high_completed,
            COALESCE(SUM({$due_in}), 0) AS due_total,
            COALESCE(SUM({$due_in} AND t.status = 5 AND {$c} <= t.duedate), 0) AS due_on_time,
            COALESCE(SUM({$due_in} AND t.status = 5 AND {$c} > t.duedate), 0) AS due_late,
            COALESCE(SUM({$due_in} AND t.status <> 5), 0) AS due_not_done,
            COALESCE(SUM({$done} AND {$sentbk}), 0) AS completed_sent_back,
            COALESCE(SUM({$moved}), 0) AS redated";
    }

    protected function finish($r)
    {
        foreach (['tasks', 'open_now', 'overdue_now', 'awaiting_now', 'completed', 'on_time', 'late', 'high_completed', 'due_total', 'due_on_time', 'due_late', 'due_not_done', 'completed_sent_back', 'redated'] as $k) {
            $r->$k = (int) ($r->$k ?? 0);
        }
        $r->avg_days_late      = $r->avg_days_late === null ? null : round((float) $r->avg_days_late, 1);
        $r->avg_days_to_finish = $r->avg_days_to_finish === null ? null : round((float) $r->avg_days_to_finish, 1);
        $r->on_time_pct        = $r->completed > 0 ? (int) round(100 * $r->on_time / $r->completed) : null;
        $r->delivery_pct       = $r->due_total > 0 ? (int) round(100 * $r->due_on_time / $r->due_total) : null;
        $r->first_time_pct     = $r->completed > 0 ? (int) round(100 * ($r->completed - $r->completed_sent_back) / $r->completed) : null;

        return $r;
    }

    /* ---------------- metrics ---------------- */

    /** One row for the whole filtered set (a task with two assignees counts once). */
    public function totals($f)
    {
        $row = $this->db->query('SELECT ' . $this->selects($f['from'], $f['to']) . " FROM {$this->p}tasks t LEFT JOIN {$this->p}task_control_meta m ON m.task_id = t.id WHERE " . $this->where($f, false))->row();

        return $this->finish($row);
    }

    /** One row per person. */
    public function people($f)
    {
        $p    = $this->p;
        $rows = $this->db->query('SELECT a.staffid AS gid, ' . $this->selects($f['from'], $f['to']) . " FROM {$p}tasks t JOIN {$p}task_assigned a ON a.taskid = t.id
            LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id WHERE " . $this->where($f, true) . ' GROUP BY a.staffid')->result();
        $confirm = [];
        foreach ($this->db->query("SELECT confirmed_by AS sid, COUNT(*) AS n, AVG(TIMESTAMPDIFF(HOUR, completed_at, confirmed_at)) / 24 AS days FROM {$p}task_control_meta
            WHERE confirmed_at IS NOT NULL AND completed_at IS NOT NULL AND confirmed_by IS NOT NULL AND DATE(confirmed_at) BETWEEN " . $this->db->escape($f['from']) . ' AND ' . $this->db->escape($f['to']) . ' GROUP BY confirmed_by')->result() as $c) {
            $confirm[(int) $c->sid] = $c;
        }
        $out = [];
        foreach ($rows as $r) {
            $s = $this->db->select('firstname, lastname, active, profile_image')->where('staffid', (int) $r->gid)->get($p . 'staff')->row();
            if (!$s) {
                continue;
            }
            $r = $this->finish($r);
            if ($r->open_now + $r->awaiting_now + $r->completed + $r->due_total === 0) {
                continue; // nothing to report for this person in this view
            }
            $dep = $this->db->query("SELECT d.name FROM {$p}staff_departments sd JOIN {$p}departments d ON d.departmentid = sd.departmentid WHERE sd.staffid = " . (int) $r->gid . ' ORDER BY d.departmentid LIMIT 1')->row();
            $r->name       = trim($s->firstname . ' ' . $s->lastname);
            $r->active     = (int) $s->active;
            $r->department = $dep ? $dep->name : '';
            $r->confirmed_n    = isset($confirm[(int) $r->gid]) ? (int) $confirm[(int) $r->gid]->n : 0;
            $r->confirm_days   = isset($confirm[(int) $r->gid]) && $confirm[(int) $r->gid]->days !== null ? round((float) $confirm[(int) $r->gid]->days, 1) : null;
            $out[] = $r;
        }
        usort($out, function ($a, $b) {
            return strcasecmp($a->name, $b->name);
        });

        return $out;
    }

    /** One row per department of the task (the first assignee's department). */
    public function departments($f)
    {
        $p    = $this->p;
        $rows = $this->db->query('SELECT m.department_id AS gid, COALESCE(d.name, \'\') AS dname, ' . $this->selects($f['from'], $f['to']) . " FROM {$p}tasks t
            LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id LEFT JOIN {$p}departments d ON d.departmentid = m.department_id WHERE " . $this->where($f, false) . ' GROUP BY m.department_id, d.name ORDER BY d.name')->result();
        foreach ($rows as $r) {
            $r        = $this->finish($r);
            $r->name  = $r->dname === '' ? _l('task_control_no_department') : $r->dname;
        }

        return $rows;
    }

    /** Completed per week (or per month for long periods): on time and late. */
    public function trend($f)
    {
        $days  = max(1, (int) ((strtotime($f['to']) - strtotime($f['from'])) / 86400) + 1);
        $month = $days > 100;
        $fmt   = $month ? '%Y-%m' : '%x-%v';
        $c     = $this->comp();
        $rows  = $this->db->query("SELECT DATE_FORMAT({$c}, '{$fmt}') AS b, SUM(t.duedate IS NULL OR {$c} <= t.duedate) AS on_time, SUM(t.duedate IS NOT NULL AND {$c} > t.duedate) AS late
            FROM {$this->p}tasks t LEFT JOIN {$this->p}task_control_meta m ON m.task_id = t.id WHERE t.status = 5 AND {$c} BETWEEN " . $this->db->escape($f['from']) . ' AND ' . $this->db->escape($f['to'])
            . ' AND ' . $this->where($f, false) . ' GROUP BY b')->result();
        $by = [];
        foreach ($rows as $r) {
            $by[$r->b] = $r;
        }
        $labels = $on = $late = $pct = [];
        $cur    = $month ? strtotime(date('Y-m-01', strtotime($f['from']))) : strtotime('monday this week', strtotime($f['from']) + 86400 * 0);
        if (!$month && date('N', strtotime($f['from'])) == 1) {
            $cur = strtotime($f['from']);
        }
        $end = strtotime($f['to']);
        while ($cur <= $end) {
            $key = $month ? date('Y-m', $cur) : date('o-W', $cur);
            $o   = isset($by[$key]) ? (int) $by[$key]->on_time : 0;
            $l   = isset($by[$key]) ? (int) $by[$key]->late : 0;
            $labels[] = $month ? date('M Y', $cur) : date('j M', $cur);
            $on[]     = $o;
            $late[]   = $l;
            $pct[]    = ($o + $l) > 0 ? (int) round(100 * $o / ($o + $l)) : null;
            $cur      = $month ? strtotime('+1 month', $cur) : strtotime('+1 week', $cur);
        }

        return ['unit' => $month ? 'month' : 'week', 'labels' => $labels, 'on_time' => $on, 'late' => $late, 'pct' => $pct];
    }

    /** Open tasks that are overdue, in age bands. */
    public function ageing($f)
    {
        $row = $this->db->query("SELECT
            COALESCE(SUM(DATEDIFF(CURDATE(), t.duedate) BETWEEN 1 AND 7), 0) AS d7,
            COALESCE(SUM(DATEDIFF(CURDATE(), t.duedate) BETWEEN 8 AND 30), 0) AS d30,
            COALESCE(SUM(DATEDIFF(CURDATE(), t.duedate) BETWEEN 31 AND 90), 0) AS d90,
            COALESCE(SUM(DATEDIFF(CURDATE(), t.duedate) > 90), 0) AS d90p
            FROM {$this->p}tasks t LEFT JOIN {$this->p}task_control_meta m ON m.task_id = t.id WHERE t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE() AND " . $this->where($f, false))->row();

        return [(int) $row->d7, (int) $row->d30, (int) $row->d90, (int) $row->d90p];
    }

    /** Open work by priority. */
    public function open_by_priority($f)
    {
        $rows = $this->db->query("SELECT t.priority, COUNT(*) AS n FROM {$this->p}tasks t LEFT JOIN {$this->p}task_control_meta m ON m.task_id = t.id WHERE t.status IN (1,2,3,4,6) AND " . $this->where($f, false) . ' GROUP BY t.priority')->result();
        $by   = [];
        foreach ($rows as $r) {
            $by[(int) $r->priority] = (int) $r->n;
        }
        $labels = $vals = $colors = [];
        foreach (get_tasks_priorities() as $pr) {
            $labels[] = $pr['name'];
            $vals[]   = $by[(int) $pr['id']] ?? 0;
            $colors[] = $pr['color'] ?? '#64748b';
        }

        return ['labels' => $labels, 'values' => $vals, 'colors' => $colors];
    }

    /* ---------------- task lists (drill-down, needs-attention) ---------------- */

    protected function kind_condition($kind, $f)
    {
        $c  = $this->comp();
        $fe = $this->db->escape($f['from']);
        $te = $this->db->escape($f['to']);
        $p  = $this->p;
        $done = "t.status = 5 AND {$c} BETWEEN {$fe} AND {$te}";
        switch ($kind) {
            case 'open':
                return 't.status IN (1,2,3,4)';
            case 'overdue':
                return 't.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE()';
            case 'awaiting':
                return 't.status = ' . TASK_CONTROL_STATUS_AWAITING;
            case 'completed':
                return $done;
            case 'on_time':
                return "{$done} AND (t.duedate IS NULL OR {$c} <= t.duedate)";
            case 'late':
                return "{$done} AND t.duedate IS NOT NULL AND {$c} > t.duedate";
            case 'high':
                return "{$done} AND t.priority >= 3";
            case 'due':
                return "t.duedate IS NOT NULL AND t.duedate BETWEEN {$fe} AND {$te}";
            case 'due_not_done':
                return "t.duedate IS NOT NULL AND t.duedate BETWEEN {$fe} AND {$te} AND t.status <> 5";
            case 'sent_back':
                return "{$done} AND EXISTS (SELECT 1 FROM {$p}task_control_log sl WHERE sl.task_id = t.id AND sl.action = 'sent_back')";
            case 'redated':
                return "EXISTS (SELECT 1 FROM {$p}task_control_due_log dl WHERE dl.task_id = t.id AND dl.date_changed >= {$fe} AND dl.date_changed < DATE_ADD({$te}, INTERVAL 1 DAY))";
        }

        return '1=0';
    }

    public function kinds()
    {
        return ['open', 'overdue', 'awaiting', 'completed', 'on_time', 'late', 'high', 'due', 'due_not_done', 'sent_back', 'redated'];
    }

    /** The tasks behind a number. $staff limits it to one person (still inside the allowed scope). */
    public function tasks($kind, $f, $staff = 0, $limit = 500)
    {
        if (!in_array($kind, $this->kinds(), true)) {
            return [];
        }
        $p = $this->p;
        $g = $f;
        if ($staff) {
            $g['staff'] = (int) $staff;
        }
        $order = in_array($kind, ['overdue', 'due_not_done'], true) ? 't.duedate ASC' : ($kind === 'awaiting' ? 'm.completed_at ASC' : ($kind === 'redated' ? 'moves DESC' : 't.duedate DESC, t.id DESC'));
        $rows = $this->db->query("SELECT t.id, t.name, t.status, t.priority, t.duedate, t.startdate, t.addedfrom, COALESCE(m.completed_at, t.datefinished) AS comp, m.completed_at, m.confirmed_at,
            (SELECT GROUP_CONCAT(CONCAT(s.firstname, ' ', s.lastname) SEPARATOR ', ') FROM {$p}task_assigned xa JOIN {$p}staff s ON s.staffid = xa.staffid WHERE xa.taskid = t.id) AS assignees,
            (SELECT COUNT(*) FROM {$p}task_control_due_log dl WHERE dl.task_id = t.id) AS moves
            FROM {$p}tasks t LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id
            WHERE " . $this->where($g, false) . ' AND ' . $this->kind_condition($kind, $f) . " ORDER BY {$order} LIMIT " . (int) $limit)->result();
        $today = date('Y-m-d');
        foreach ($rows as $r) {
            $r->days_over = null;
            if ($r->duedate) {
                $ref = ((int) $r->status === 5 && $r->comp) ? substr($r->comp, 0, 10) : $today;
                $d   = (int) floor((strtotime($ref) - strtotime($r->duedate)) / 86400);
                $r->days_over = $d > 0 ? $d : 0;
            }
            $r->priority_name = task_priority($r->priority);
            $r->status_name   = task_control_status_name($r->status);
            $r->creator       = $r->addedfrom ? task_control_staff_name($r->addedfrom) : '';
        }

        return $rows;
    }

    /** Tasks this person confirmed for others, and how fast. */
    public function confirm_stats($staff, $f)
    {
        $row = $this->db->query("SELECT COUNT(*) AS n, AVG(TIMESTAMPDIFF(HOUR, completed_at, confirmed_at)) / 24 AS days FROM {$this->p}task_control_meta WHERE confirmed_by = " . (int) $staff
            . ' AND completed_at IS NOT NULL AND confirmed_at IS NOT NULL AND DATE(confirmed_at) BETWEEN ' . $this->db->escape($f['from']) . ' AND ' . $this->db->escape($f['to']))->row();

        return ['n' => (int) $row->n, 'days' => $row->days === null ? null : round((float) $row->days, 1)];
    }

    /* ---------------- previous period ---------------- */

    public function previous_period($from, $to)
    {
        $days = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;

        return [date('Y-m-d', strtotime($from . ' -' . $days . ' days')), date('Y-m-d', strtotime($from . ' -1 day'))];
    }
}
