<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Read-only views of tasks, leads, staff, properties, sales, projects, subscriptions and training. */
class Muse_business_model extends App_Model
{
    private function t($name)
    {
        return db_prefix() . $name;
    }

    private function page($select, $from, array $where, array $binds, $order, $page, $per_page)
    {
        $sql   = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->query("SELECT COUNT(*) AS n FROM $from $sql", $binds)->row()->n;
        $rows  = $this->db->query("SELECT $select FROM $from $sql ORDER BY $order LIMIT " . (int) $per_page . ' OFFSET ' . (int) (($page - 1) * $per_page), $binds)->result();

        return ['rows' => $rows, 'total' => $total];
    }

    private function like($value)
    {
        return '%' . $this->db->escape_like_str($value) . '%';
    }

    /* ---------------- tasks ---------------- */

    public function tasks(array $f, $page, $per_page)
    {
        $where = [];
        $binds = [];
        if ($f['status'] === 'open') {
            $where[] = 't.status <> 5';
        } elseif ($f['status'] !== null) {
            $where[] = 't.status = ?';
            $binds[] = $f['status'];
        }
        if ($f['assignee_id']) {
            $where[] = 'EXISTS (SELECT 1 FROM ' . $this->t('task_assigned') . ' a WHERE a.taskid = t.id AND a.staffid = ?)';
            $binds[] = $f['assignee_id'];
        }
        if ($f['due_before']) {
            $where[] = 't.duedate IS NOT NULL AND t.duedate < ?';
            $binds[] = $f['due_before'];
        }
        if ($f['overdue']) {
            // finished work waiting for confirmation is not the assignee's to chase
            $where[] = 't.status IN (1, 2, 3, 4) AND t.duedate IS NOT NULL AND t.duedate < ?';
            $binds[] = date('Y-m-d');
        }
        if ($f['waiting_confirmation']) {
            $where[] = 't.status = 6';
        }
        if ($f['search'] !== '') {
            $where[] = "t.name LIKE ? ESCAPE '!'";
            $binds[] = $this->like($f['search']);
        }
        if ($f['id']) {
            $where[] = 't.id = ?';
            $binds[] = $f['id'];
        }
        $result = $this->page('t.id, t.name, t.status, t.priority, t.startdate, t.duedate, t.dateadded, t.datefinished, t.rel_type, t.rel_id', $this->t('tasks') . ' t',
            $where, $binds, 't.status = 5, t.duedate IS NULL, t.duedate, t.id DESC', $page, $per_page);

        return ['rows' => $this->present_tasks($result['rows']), 'total' => $result['total']];
    }

    private function present_tasks(array $rows)
    {
        if (!$rows) {
            return [];
        }
        $ids    = array_map(function ($r) { return (int) $r->id; }, $rows);
        $people = [];
        foreach ($this->db->query('SELECT taskid, staffid FROM ' . $this->t('task_assigned') . ' WHERE taskid IN ? ORDER BY id', [$ids])->result() as $a) {
            $people[(int) $a->taskid][] = muse_connector_person($a->staffid);
        }
        $statuses   = muse_connector_task_statuses();
        $priorities = muse_connector_priorities();

        return array_map(function ($r) use ($people, $statuses, $priorities) {
            $assignees = $people[(int) $r->id] ?? [];

            return [
                'id'                => (int) $r->id,
                'title'             => $r->name,
                'status'            => $statuses[(int) $r->status] ?? (string) $r->status,
                'priority'          => $priorities[(int) $r->priority] ?? null,
                'assignee'          => $assignees[0] ?? null,
                'assignees'         => $assignees,
                'due_at'            => $r->duedate ?: null,
                'overdue'           => in_array((int) $r->status, [1, 2, 3, 4], true) && $r->duedate && $r->duedate < date('Y-m-d'),
                'created_at'        => muse_connector_iso($r->dateadded),
                'completed_at'      => muse_connector_iso($r->datefinished),
                'related_client_id' => $this->client_of($r->rel_type, $r->rel_id),
            ];
        }, $rows);
    }

    private function client_of($type, $id)
    {
        if (!$id) {
            return null;
        }
        if ($type === 'customer') {
            return (int) $id;
        }
        $tables = ['project' => ['projects', 'clientid'], 'invoice' => ['invoices', 'clientid']];
        if (!isset($tables[$type])) {
            return null;
        }
        list($table, $column) = $tables[$type];
        $row = $this->db->query("SELECT $column AS client FROM " . $this->t($table) . ' WHERE id = ?', [(int) $id])->row();

        return $row && $row->client ? (int) $row->client : null;
    }

    public function task($id)
    {
        $found = $this->tasks(['status' => null, 'assignee_id' => null, 'due_before' => null, 'overdue' => false, 'waiting_confirmation' => false, 'search' => '', 'id' => (int) $id], 1, 1);

        return $found['rows'][0] ?? null;
    }

    /* ---------------- leads ---------------- */

    public function lead_statuses()
    {
        return $this->db->query('SELECT id, name, isdefault FROM ' . $this->t('leads_status') . ' ORDER BY statusorder')->result();
    }

    public function lead_sources()
    {
        return $this->db->query('SELECT id, name FROM ' . $this->t('leads_sources') . ' ORDER BY name')->result();
    }

    private function interest_field()
    {
        $row = $this->db->query('SELECT id FROM ' . $this->t('customfields') . " WHERE fieldto = 'leads' AND active = 1 AND name LIKE '%interest%' ORDER BY id LIMIT 1")->row();

        return $row ? (int) $row->id : 0;
    }

    public function leads(array $f, $page, $per_page)
    {
        $where = [];
        $binds = [];
        if ($f['status'] === 'lost') {
            $where[] = 'l.lost = 1';
        } elseif ($f['status'] === 'junk') {
            $where[] = 'l.junk = 1';
        } elseif ($f['status'] !== null) {
            $where[] = 'l.status = ? AND l.lost = 0 AND l.junk = 0';
            $binds[] = $f['status'];
        }
        if ($f['source'] !== null) {
            $where[] = 'l.source = ?';
            $binds[] = $f['source'];
        }
        if ($f['created_since']) {
            $where[] = 'l.dateadded >= ?';
            $binds[] = $f['created_since'];
        }
        if ($f['search'] !== '') {
            $columns = ['l.name', 'l.phonenumber', 'l.email', 'l.company'];
            $where[] = '(' . implode(' OR ', array_map(function ($c) { return "$c LIKE ? ESCAPE '!'"; }, $columns)) . ')';
            $binds   = array_merge($binds, array_fill(0, count($columns), $this->like($f['search'])));
        }
        if ($f['id']) {
            $where[] = 'l.id = ?';
            $binds[] = $f['id'];
        }
        $field    = $this->interest_field();
        $interest = $field ? '(SELECT v.value FROM ' . $this->t('customfieldsvalues') . " v WHERE v.fieldid = $field AND v.fieldto = 'leads' AND v.relid = l.id LIMIT 1)" : 'NULL';
        $never    = "'1000-01-01 00:00:00'";
        $last     = "NULLIF(GREATEST(COALESCE(l.lastcontact, $never), COALESCE(l.last_status_change, $never),
            COALESCE((SELECT MAX(n.dateadded) FROM " . $this->t('notes') . " n WHERE n.rel_type = 'lead' AND n.rel_id = l.id), $never),
            COALESCE((SELECT MAX(x.date) FROM " . $this->t('lead_activity_log') . " x WHERE x.leadid = l.id), $never)), $never)";

        $result = $this->page("l.id, l.name, l.phonenumber, l.email, l.company, l.description, l.lost, l.junk, l.dateadded, l.client_id, l.date_converted, s.name AS status_name, so.name AS source_name, l.assigned, $interest AS interest, $last AS last_activity",
            $this->t('leads') . ' l LEFT JOIN ' . $this->t('leads_status') . ' s ON s.id = l.status LEFT JOIN ' . $this->t('leads_sources') . ' so ON so.id = l.source',
            $where, $binds, 'l.dateadded DESC, l.id DESC', $page, $per_page);

        $result['rows'] = array_map(function ($r) {
            $notes = trim(html_entity_decode(strip_tags((string) $r->description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return [
                'id'               => (int) $r->id,
                'name'             => $r->name,
                'phone'            => $r->phonenumber ?: null,
                'email'            => $r->email ?: null,
                'company'          => $r->company ?: null,
                'interest'         => trim((string) $r->interest) !== '' ? $r->interest : null,
                'notes'            => $notes !== '' ? mb_substr($notes, 0, 500) : null,
                'status'           => (int) $r->lost === 1 ? 'lost' : ((int) $r->junk === 1 ? 'junk' : $r->status_name),
                'source'           => $r->source_name,
                'assigned_to'      => muse_connector_person($r->assigned),
                'converted'        => !empty($r->date_converted),
                'created_at'       => muse_connector_iso($r->dateadded),
                'last_activity_at' => muse_connector_iso($r->last_activity),
            ];
        }, $result['rows']);

        return $result;
    }

    public function lead($id)
    {
        $found = $this->leads(['status' => null, 'source' => null, 'created_since' => null, 'search' => '', 'id' => (int) $id], 1, 1);

        return $found['rows'][0] ?? null;
    }

    /* ---------------- staff directory: nothing about pay or private life ---------------- */

    public function staff()
    {
        $position = 'NULL';
        $join     = '';
        if ($this->db->table_exists($this->t('job_position')) && $this->db->field_exists('job_position', $this->t('staff'))) {
            $position = 'j.position_name';
            $join     = ' LEFT JOIN ' . $this->t('job_position') . ' j ON j.position_id = s.job_position';
        }
        $rows = $this->db->query("SELECT s.staffid, s.firstname, s.lastname, s.email, s.phonenumber, r.name AS role_name, $position AS position_name
            FROM " . $this->t('staff') . ' s LEFT JOIN ' . $this->t('roles') . " r ON r.roleid = s.role $join
            WHERE s.active = 1 AND s.is_not_staff = 0 ORDER BY s.firstname, s.lastname")->result();

        return array_map(function ($r) {
            return [
                'id'    => (int) $r->staffid,
                'name'  => trim($r->firstname . ' ' . $r->lastname),
                'role'  => $r->position_name ?: ($r->role_name ?: null),
                'email' => $r->email ?: null,
                'phone' => $r->phonenumber ?: null,
            ];
        }, $rows);
    }

    /* ---------------- properties and sales (Project Register) ---------------- */

    public function properties()
    {
        $rows = $this->db->query('SELECT r.id, r.code, r.full_name, r.short_name, r.location, r.type, r.status,
                COUNT(u.id) AS total, COALESCE(SUM(u.status = \'available\'), 0) AS available, COALESCE(SUM(u.status = \'reserved\'), 0) AS reserved,
                COALESCE(SUM(u.status = \'sold\'), 0) AS sold, MIN(NULLIF(u.price, 0)) AS price_from, MAX(NULLIF(u.price, 0)) AS price_to
            FROM ' . $this->t('project_register') . ' r LEFT JOIN ' . $this->t('project_register_units') . " u ON u.register_id = r.id
            WHERE r.status NOT IN ('requested', 'rejected')
            GROUP BY r.id, r.code, r.full_name, r.short_name, r.location, r.type, r.status ORDER BY r.full_name")->result();

        return array_map(function ($r) {
            return [
                'id'              => (int) $r->id,
                'code'            => $r->code ?: null,
                'name'            => $r->full_name ?: $r->short_name,
                'location'        => $r->location ?: null,
                'type'            => $r->type ?: null,
                'status'          => $r->status,
                'price_from'      => $r->price_from !== null ? (float) $r->price_from : null,
                'price_to'        => $r->price_to !== null ? (float) $r->price_to : null,
                'units'           => ['total' => (int) $r->total, 'available' => (int) $r->available, 'reserved' => (int) $r->reserved, 'sold' => (int) $r->sold],
                'units_available' => (int) $r->available,
            ];
        }, $rows);
    }

    /**
     * One line per client and invoice, because one invoice can cover many units. Units with no invoice are grouped by
     * project, with what was paid unknown (null).
     */
    public function sales($client_id, $with_balance, $with_money)
    {
        $rows = $this->db->query('SELECT s.client_id, s.client_name, s.invoice_id, s.sale_price, s.date_sold, s.kind, u.unit_no, u.block, r.id AS register_id, r.full_name, r.short_name
            FROM ' . $this->t('project_register_unit_sales') . ' s
            JOIN ' . $this->t('project_register_units') . ' u ON u.id = s.unit_id
            JOIN ' . $this->t('project_register') . " r ON r.id = u.register_id
            WHERE s.state = 'active'" . ($client_id ? ' AND s.client_id = ' . (int) $client_id : '') . ' ORDER BY s.date_sold DESC, s.id DESC')->result();

        $sales = [];
        foreach ($rows as $r) {
            $buyer = $r->client_id ? 'c' . $r->client_id : 'n' . mb_strtolower((string) $r->client_name);
            $key   = $buyer . '|' . ($r->invoice_id ? 'i' . $r->invoice_id : 'r' . $r->register_id);
            if (!isset($sales[$key])) {
                $sales[$key] = ['client_id' => (int) $r->client_id, 'client_name' => $r->client_name, 'invoice_id' => (int) $r->invoice_id,
                    'projects' => [], 'units' => [], 'units_value' => 0.0, 'date' => $r->date_sold, 'status' => $r->kind];
            }
            $sales[$key]['projects'][$r->short_name ?: $r->full_name] = true;
            $sales[$key]['units'][] = ['unit' => $r->unit_no, 'block' => $r->block ?: null];
            $sales[$key]['units_value'] += (float) $r->sale_price;
        }

        $invoice_ids = array_values(array_filter(array_column($sales, 'invoice_id')));
        $invoices    = [];
        if ($invoice_ids) {
            foreach ($this->db->query('SELECT id, total, status, duedate, formatted_number, prefix, number FROM ' . $this->t('invoices') . ' WHERE id IN ?', [$invoice_ids])->result() as $i) {
                $invoices[(int) $i->id] = $i;
            }
        }
        $plan_end = [];
        if ($invoice_ids && muse_connector_has('payment_plans', 'payment_plans')) {
            foreach ($this->db->query('SELECT invoice_id, end_date FROM ' . $this->t('payment_plans') . ' WHERE invoice_id IN ? AND closed_at IS NULL', [$invoice_ids])->result() as $pl) {
                $plan_end[(int) $pl->invoice_id] = $pl->end_date;
            }
        }
        $paid  = muse_connector_paid($invoice_ids);
        $names = muse_connector_client_names(array_column($sales, 'client_id'));

        $out = [];
        foreach ($sales as $s) {
            $invoice = $invoices[$s['invoice_id']] ?? null;
            $amount  = $invoice ? (float) $invoice->total : $s['units_value'];
            $done    = $invoice ? round($paid[$s['invoice_id']] ?? 0, 2) : null;
            $balance = !$invoice ? null : (in_array((int) $invoice->status, [2, 5], true) ? 0.0 : round(max(0, $amount - $done), 2));
            if ($with_balance && !$balance) {
                continue;
            }
            $due = $balance ? ($plan_end[$s['invoice_id']] ?? $invoice->duedate) : null;
            $row = [
                'client'           => ['id' => $s['client_id'] ?: null, 'name' => $names[$s['client_id']] ?? $s['client_name']],
                'property'         => implode(', ', array_keys($s['projects'])),
                'units'            => $s['units'],
                'status'           => $s['status'],
                'date'             => $s['date'],
                'invoice'          => $invoice ? ($invoice->formatted_number ?: $invoice->prefix . $invoice->number) : null,
                'next_payment_due' => $due,
                'overdue'          => (bool) ($due && $due < date('Y-m-d')),
            ];
            if ($with_money) {
                $row += ['amount' => $amount, 'paid' => $done, 'balance' => $balance];
            }
            $out[] = $row;
        }

        return $out;
    }

    /* ---------------- CRM projects and subscriptions ---------------- */

    public function projects()
    {
        $rows   = $this->db->query('SELECT id, name, status, clientid, start_date, deadline, date_finished FROM ' . $this->t('projects') . ' ORDER BY id DESC')->result();
        $names  = muse_connector_client_names(array_map(function ($r) { return (int) $r->clientid; }, $rows));
        $status = [1 => 'not_started', 2 => 'in_progress', 3 => 'on_hold', 4 => 'cancelled', 5 => 'finished'];

        return array_map(function ($r) use ($names, $status) {
            return ['id' => (int) $r->id, 'name' => $r->name, 'status' => $status[(int) $r->status] ?? 'unknown',
                'client' => muse_connector_person($r->clientid, $names), 'start_date' => $r->start_date, 'deadline' => $r->deadline,
                'finished_at' => muse_connector_iso($r->date_finished)];
        }, $rows);
    }

    public function subscriptions()
    {
        $rows  = $this->db->query('SELECT id, name, clientid, status, quantity, next_billing_cycle, ends_at, date_subscribed FROM ' . $this->t('subscriptions') . ' ORDER BY id DESC')->result();
        $names = muse_connector_client_names(array_map(function ($r) { return (int) $r->clientid; }, $rows));
        $date  = function ($stamp) { return $stamp ? date('Y-m-d', (int) $stamp) : null; };

        return array_map(function ($r) use ($names, $date) {
            return ['id' => (int) $r->id, 'name' => $r->name, 'client' => muse_connector_person($r->clientid, $names),
                'status' => $r->status ?: 'not_subscribed', 'quantity' => (int) $r->quantity, 'next_billing_date' => $date($r->next_billing_cycle),
                'ends_at' => $date($r->ends_at), 'subscribed_at' => muse_connector_iso($r->date_subscribed)];
        }, $rows);
    }

    /* ---------------- staff training (HR module) ---------------- */

    public function courses($with_money)
    {
        $rows = $this->db->query('SELECT c.id, c.title, c.provider, c.duration_hours, c.cost, c.active,
                (SELECT MIN(s.start_date) FROM ' . $this->t('hrm_training_session') . ' s WHERE s.course_id = c.id AND s.start_date >= CURDATE()) AS next_session
            FROM ' . $this->t('hrm_training_course') . ' c ORDER BY c.title')->result();

        return array_map(function ($r) use ($with_money) {
            return ['id' => (int) $r->id, 'title' => $r->title, 'provider' => $r->provider ?: null, 'duration_hours' => $r->duration_hours !== null ? (float) $r->duration_hours : null,
                'active' => (int) $r->active === 1, 'next_session' => $r->next_session] + ($with_money ? ['cost' => (float) $r->cost] : []);
        }, $rows);
    }

    public function enrolments()
    {
        $rows = $this->db->query('SELECT e.id, e.staff_id, e.status, e.attended, e.completed_at, e.date_created, c.title, s.start_date, s.end_date
            FROM ' . $this->t('hrm_training_enrolment') . ' e
            LEFT JOIN ' . $this->t('hrm_training_session') . ' s ON s.id = e.session_id
            LEFT JOIN ' . $this->t('hrm_training_course') . ' c ON c.id = s.course_id ORDER BY e.id DESC')->result();

        return array_map(function ($r) {
            return ['id' => (int) $r->id, 'course' => $r->title, 'staff' => muse_connector_person($r->staff_id), 'status' => $r->status,
                'attended' => (bool) $r->attended, 'session_start' => $r->start_date, 'session_end' => $r->end_date,
                'completed_at' => muse_connector_iso($r->completed_at), 'created_at' => muse_connector_iso($r->date_created)];
        }, $rows);
    }

    /* ---------------- summary ---------------- */

    public function summary($staff_id)
    {
        $tasks = $this->t('tasks');
        $mine  = 'EXISTS (SELECT 1 FROM ' . $this->t('task_assigned') . ' a WHERE a.taskid = t.id AND a.staffid = ' . (int) $staff_id . ')';
        $row   = $this->db->query("SELECT COALESCE(SUM(t.status <> 5), 0) AS total_open, COALESCE(SUM(t.status IN (1,2,3,4) AND t.duedate < ?), 0) AS total_overdue,
                COALESCE(SUM(t.status <> 5 AND $mine), 0) AS mine_open, COALESCE(SUM(t.status IN (1,2,3,4) AND t.duedate < ? AND $mine), 0) AS mine_overdue,
                COALESCE(SUM(t.status = 6), 0) AS awaiting_confirmation FROM $tasks t", [date('Y-m-d'), date('Y-m-d')])->row();

        return [
            'tasks' => array_map('intval', (array) $row),
            'leads' => ['new_this_week' => (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->t('leads') . ' WHERE dateadded >= ?', [date('Y-m-d 00:00:00', strtotime('-6 days'))])->row()->n],
        ];
    }
}
