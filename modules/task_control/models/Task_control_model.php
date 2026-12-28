<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Task_control_model extends App_Model
{
    /** Tasks waiting for confirmation that this person may confirm, or that this person completed. */
    public function awaiting_for($staff_id)
    {
        $p    = db_prefix();
        $rows = $this->db->query("SELECT t.*, m.completed_by, m.completed_at FROM {$p}tasks t LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id
            WHERE t.status = " . TASK_CONTROL_STATUS_AWAITING . ' ORDER BY m.completed_at')->result();
        $mine = [];
        $wait = [];
        foreach ($rows as $t) {
            if (task_control_can_confirm($t, $staff_id)) {
                $mine[] = $t;
            } elseif (in_array((int) $staff_id, task_control_assignee_ids($t->id), true) || (int) $t->addedfrom === (int) $staff_id) {
                $wait[] = $t;
            }
        }

        return ['to_confirm' => $mine, 'waiting' => $wait];
    }

    /**
     * One row per staff member: open, overdue, awaiting confirmation, and what was completed in the period.
     * $scope = null for everyone, or a list of staff ids.
     */
    public function report_staff($from, $to, $scope = null, $department_id = 0)
    {
        $p      = db_prefix();
        $from_e = $this->db->escape($from);
        $to_e   = $this->db->escape($to);
        $comp   = 'DATE(COALESCE(m.completed_at, t.datefinished))';
        $where  = ' WHERE 1=1';
        if (is_array($scope)) {
            $where .= ' AND a.staffid IN (' . (empty($scope) ? '0' : implode(',', array_map('intval', $scope))) . ')';
        }
        if ($department_id) {
            $where .= ' AND m.department_id = ' . (int) $department_id;
        }
        $sql = "SELECT a.staffid,
            SUM(t.status IN (1,2,3,4)) AS open_now,
            SUM(t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE()) AS overdue_now,
            SUM(t.status = " . TASK_CONTROL_STATUS_AWAITING . ") AS awaiting_now,
            SUM(t.status = 5 AND {$comp} BETWEEN {$from_e} AND {$to_e}) AS completed,
            SUM(t.status = 5 AND {$comp} BETWEEN {$from_e} AND {$to_e} AND (t.duedate IS NULL OR {$comp} <= t.duedate)) AS on_time,
            AVG(CASE WHEN t.status = 5 AND {$comp} BETWEEN {$from_e} AND {$to_e} AND t.duedate IS NOT NULL AND {$comp} > t.duedate THEN DATEDIFF({$comp}, t.duedate) END) AS avg_days_late
            FROM {$p}task_assigned a JOIN {$p}tasks t ON t.id = a.taskid LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id
            {$where} GROUP BY a.staffid";
        $rows = $this->db->query($sql)->result();
        $out  = [];
        foreach ($rows as $r) {
            $s = $this->db->select('firstname, lastname, active')->where('staffid', (int) $r->staffid)->get($p . 'staff')->row();
            if (!$s) {
                continue;
            }
            $dep = $this->db->query("SELECT d.name FROM {$p}staff_departments sd JOIN {$p}departments d ON d.departmentid = sd.departmentid WHERE sd.staffid = " . (int) $r->staffid . ' ORDER BY d.departmentid LIMIT 1')->row();
            $r->name       = trim($s->firstname . ' ' . $s->lastname) . ((int) $s->active === 0 ? ' (' . _l('task_control_inactive') . ')' : '');
            $r->department = $dep ? $dep->name : '';
            $r->on_time_pct = (int) $r->completed > 0 ? round(100 * (int) $r->on_time / (int) $r->completed) : null;
            if ((int) $r->open_now + (int) $r->awaiting_now + (int) $r->completed === 0) {
                continue; // nothing open and nothing finished in the period: leave the row out
            }
            $out[] = $r;
        }
        usort($out, function ($a, $b) {
            return strcasecmp($a->name, $b->name);
        });

        return $out;
    }

    /** One row per department, counted by task (a task with two assignees counts once). */
    public function report_departments($from, $to, $scope = null)
    {
        $p      = db_prefix();
        $from_e = $this->db->escape($from);
        $to_e   = $this->db->escape($to);
        $comp   = 'DATE(COALESCE(m.completed_at, t.datefinished))';
        $where  = '';
        if (is_array($scope)) {
            $where = ' WHERE t.id IN (SELECT taskid FROM ' . $p . 'task_assigned WHERE staffid IN (' . (empty($scope) ? '0' : implode(',', array_map('intval', $scope))) . '))';
        }
        $sql = "SELECT COALESCE(d.name, '') AS department,
            SUM(t.status IN (1,2,3,4)) AS open_now,
            SUM(t.status IN (1,2,3,4) AND t.duedate IS NOT NULL AND t.duedate < CURDATE()) AS overdue_now,
            SUM(t.status = " . TASK_CONTROL_STATUS_AWAITING . ") AS awaiting_now,
            SUM(t.status = 5 AND {$comp} BETWEEN {$from_e} AND {$to_e}) AS completed,
            SUM(t.status = 5 AND {$comp} BETWEEN {$from_e} AND {$to_e} AND (t.duedate IS NULL OR {$comp} <= t.duedate)) AS on_time
            FROM {$p}tasks t LEFT JOIN {$p}task_control_meta m ON m.task_id = t.id LEFT JOIN {$p}departments d ON d.departmentid = m.department_id
            {$where} GROUP BY d.departmentid, d.name ORDER BY d.name";
        $rows = $this->db->query($sql)->result();
        foreach ($rows as $r) {
            $r->on_time_pct = (int) $r->completed > 0 ? round(100 * (int) $r->on_time / (int) $r->completed) : null;
            if ($r->department === '') {
                $r->department = _l('task_control_no_department');
            }
        }

        return $rows;
    }

    /* ---------------- templates ---------------- */

    public function get_templates()
    {
        $p = db_prefix();

        return $this->db->query("SELECT tp.*, (SELECT COUNT(*) FROM {$p}task_control_template_steps s WHERE s.template_id = tp.id) AS steps FROM {$p}task_control_templates tp ORDER BY tp.name")->result();
    }

    public function get_template($id)
    {
        $t = $this->db->where('id', (int) $id)->get(db_prefix() . 'task_control_templates')->row();
        if ($t) {
            $t->steps = $this->db->where('template_id', (int) $id)->order_by('step_order')->order_by('id')->get(db_prefix() . 'task_control_template_steps')->result();
        }

        return $t;
    }

    public function save_template($id, $post)
    {
        $name  = mb_substr(trim((string) ($post['name'] ?? '')), 0, 191);
        $title = mb_substr(trim((string) ($post['main_title'] ?? '')), 0, 191);
        if ($name === '' || $title === '') {
            return false;
        }
        $steps = [];
        foreach ((array) ($post['steps'] ?? []) as $s) {
            $st = mb_substr(trim((string) ($s['title'] ?? '')), 0, 191);
            if ($st === '') {
                continue;
            }
            $steps[] = [
                'title' => $st, 'description' => trim((string) ($s['description'] ?? '')), 'priority' => max(1, (int) ($s['priority'] ?? 2)),
                'due_offset_days' => max(0, (int) ($s['due_offset_days'] ?? 0)), 'default_assignee' => !empty($s['default_assignee']) ? (int) $s['default_assignee'] : null,
                'waits_for_previous' => !empty($s['waits_for_previous']) ? 1 : 0,
            ];
        }
        $data = ['name' => $name, 'description' => trim((string) ($post['description'] ?? '')), 'main_title' => $title,
            'main_description' => trim((string) ($post['main_description'] ?? '')), 'priority' => max(1, (int) ($post['priority'] ?? 2))];
        $p = db_prefix();
        $this->db->trans_start();
        if ($id) {
            $this->db->where('id', (int) $id)->update($p . 'task_control_templates', $data);
            $this->db->where('template_id', (int) $id)->delete($p . 'task_control_template_steps');
        } else {
            $data['created_by']   = get_staff_user_id();
            $data['date_created'] = date('Y-m-d H:i:s');
            $this->db->insert($p . 'task_control_templates', $data);
            $id = $this->db->insert_id();
        }
        foreach ($steps as $i => $s) {
            $s['template_id'] = (int) $id;
            $s['step_order']  = $i + 1;
            $this->db->insert($p . 'task_control_template_steps', $s);
        }
        $this->db->trans_complete();

        return $this->db->trans_status() ? (int) $id : false;
    }

    public function delete_template($id)
    {
        $p = db_prefix();
        $this->db->where('template_id', (int) $id)->delete($p . 'task_control_template_steps');
        $this->db->where('id', (int) $id)->delete($p . 'task_control_templates');
    }

    /** Creates one task through the CRM's own model, so every CRM rule and hook still applies. */
    public function create_task($name, $description, $priority, $start_ymd, $due_ymd, $assignee_ids, $rel_type = '', $rel_id = '')
    {
        $this->load->model('tasks_model');
        $data = [
            'name' => $name, 'description' => $description !== '' ? $description : $name, 'priority' => $priority,
            'startdate' => _d($start_ymd), 'duedate' => _d($due_ymd), 'assignees' => array_values((array) $assignee_ids),
            'rel_type' => $rel_type, 'rel_id' => $rel_id,
        ];

        return $this->tasks_model->add($data);
    }

    public function create_from_template($template_id, $start_ymd, $main_assignee, $suffix, $step_default_assignee)
    {
        $tpl = $this->get_template($template_id);
        if (!$tpl) {
            return false;
        }
        $max = 0;
        foreach ($tpl->steps as $s) {
            $max = max($max, (int) $s->due_offset_days);
        }
        $due   = date('Y-m-d', strtotime($start_ymd . ' +' . $max . ' days'));
        $title = trim($tpl->main_title . ($suffix !== '' ? ' - ' . $suffix : ''));
        $main  = $this->create_task($title, $tpl->main_description !== '' ? $tpl->main_description : (string) $tpl->description, (int) $tpl->priority, $start_ymd, $due, [$main_assignee]);
        if (!$main) {
            return false;
        }
        $prev = 0;
        foreach ($tpl->steps as $s) {
            $assignee = $s->default_assignee ? (int) $s->default_assignee : (int) $step_default_assignee;
            $step_due = date('Y-m-d', strtotime($start_ymd . ' +' . (int) $s->due_offset_days . ' days'));
            $sid      = $this->create_task($s->title, (string) $s->description, (int) $s->priority, $start_ymd, $step_due, [$assignee]);
            if ($sid) {
                task_control_meta_set($sid, ['parent_id' => (int) $main]);
                task_control_log($sid, 'subtask', 'was created from a template as a step of #' . $main);
                if ($s->waits_for_previous && $prev) {
                    $this->db->insert(db_prefix() . 'task_control_dependencies', ['task_id' => (int) $sid, 'depends_on_id' => (int) $prev, 'added_by' => get_staff_user_id(), 'date_added' => date('Y-m-d H:i:s')]);
                }
                $prev = $sid;
            }
        }

        return (int) $main;
    }
}
