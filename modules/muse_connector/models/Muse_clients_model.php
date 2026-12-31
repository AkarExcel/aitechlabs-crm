<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Customers and their primary contact, read from the CRM's own tables. "Client" in the API means a Perfex customer.
 */
class Muse_clients_model extends App_Model
{
    public const ACTIVITY_TYPES = ['call', 'whatsapp', 'email', 'meeting', 'note'];

    private const NEVER = '1000-01-01 00:00:00';

    private function t($name)
    {
        return db_prefix() . $name;
    }

    /** SELECT and joins shared by every client list. "last_contacted_at" is the latest of what we logged and what the CRM shows. */
    private function base()
    {
        $never = "'" . self::NEVER . "'";
        $last  = "NULLIF(GREATEST(COALESCE(m.last_contacted_at, $never), COALESCE(nc.at, $never), COALESCE(l.lastcontact, $never)), $never)";

        $select = 'c.userid AS id, c.company, c.active, c.datecreated, c.phonenumber AS company_phone, c.leadid,
            p.id AS contact_id, p.firstname, p.lastname, p.email, p.phonenumber AS contact_phone,
            m.next_follow_up_at, ' . $last . ' AS last_contacted_at';

        $from = $this->t('clients') . ' c
            LEFT JOIN ' . $this->t('contacts') . ' p ON p.id = (SELECT p2.id FROM ' . $this->t('contacts') . ' p2 WHERE p2.userid = c.userid ORDER BY p2.is_primary DESC, p2.active DESC, p2.id LIMIT 1)
            LEFT JOIN ' . $this->t('muse_client_meta') . ' m ON m.client_id = c.userid
            LEFT JOIN (SELECT rel_id, MAX(date_contacted) AS at FROM ' . $this->t('notes') . " WHERE rel_type = 'customer' GROUP BY rel_id) nc ON nc.rel_id = c.userid
            LEFT JOIN " . $this->t('leads') . ' l ON l.id = c.leadid AND c.leadid > 0';

        foreach (['dob', 'whatsapp'] as $what) {
            $field = muse_connector_custom_field($what);
            if (!$field) {
                $select .= ", NULL AS $what";
                continue;
            }
            $owner   = $field->fieldto === 'contacts' ? 'p.id' : 'c.userid';
            $fieldto = $field->fieldto === 'contacts' ? 'contacts' : 'customers';
            $select .= ", (SELECT v.value FROM " . $this->t('customfieldsvalues') . " v WHERE v.fieldid = " . (int) $field->id . " AND v.fieldto = '$fieldto' AND v.relid = $owner LIMIT 1) AS $what";
        }

        return [$select, $from, $last];
    }

    /** @return array ['rows' => [...], 'total' => n] */
    private function page(array $where, array $binds, $order, $page, $per_page)
    {
        list($select, $from) = $this->base();
        $sql   = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->query("SELECT COUNT(*) AS n FROM $from $sql", $binds)->row()->n;
        $rows  = $this->db->query("SELECT $select FROM $from $sql ORDER BY $order LIMIT " . (int) $per_page . ' OFFSET ' . (int) (($page - 1) * $per_page), $binds)->result();

        return ['rows' => $this->present($rows), 'total' => $total];
    }

    private function status_filter($status, array &$where)
    {
        if ($status === 'active') {
            $where[] = 'c.active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'c.active = 0';
        }
    }

    public function listing(array $f)
    {
        list(, , $last) = $this->base();
        $where = [];
        $binds = [];
        $this->status_filter($f['status'], $where);
        if ($f['search'] !== '') {
            $like    = '%' . $this->db->escape_like_str($f['search']) . '%';
            $columns = ['c.company', 'c.phonenumber', 'p.firstname', 'p.lastname', "CONCAT(p.firstname, ' ', p.lastname)", 'p.email', 'p.phonenumber'];
            $where[] = '(' . implode(' OR ', array_map(function ($col) { return "$col LIKE ? ESCAPE '!'"; }, $columns)) . ')';
            $binds   = array_merge($binds, array_fill(0, count($columns), $like));
        }
        if ($f['updated_since'] !== null) {
            $where[] = "GREATEST(c.datecreated, COALESCE(p.datecreated, c.datecreated), COALESCE(m.record_updated_at, c.datecreated), COALESCE($last, c.datecreated),
                COALESCE((SELECT MAX(n.dateadded) FROM " . $this->t('notes') . " n WHERE n.rel_type = 'customer' AND n.rel_id = c.userid), c.datecreated)) >= ?";
            $binds[] = $f['updated_since'];
        }

        return $this->page($where, $binds, 'c.userid', $f['page'], $f['per_page']);
    }

    /** Never contacted first, then the longest ago. */
    public function due_for_contact($days, $status, $page, $per_page)
    {
        list(, , $last) = $this->base();
        $where = ["($last IS NULL OR $last < ?)"];
        $binds = [date('Y-m-d H:i:s', time() - $days * 86400)];
        $this->status_filter($status, $where);

        return $this->page($where, $binds, 'last_contacted_at IS NOT NULL, last_contacted_at, c.userid', $page, $per_page);
    }

    /** Clients whose birthday falls between today and $within days from now, soonest first. */
    public function birthdays($within, $status)
    {
        list($select, $from) = $this->base();
        $where = [];
        $this->status_filter($status, $where);
        $rows = $this->db->query("SELECT $select FROM $from" . ($where ? ' WHERE ' . implode(' AND ', $where) : ''))->result();

        $today = new DateTimeImmutable('today');
        $due   = [];
        foreach ($this->present($rows) as $client) {
            if ($client['date_of_birth'] === null) {
                continue;
            }
            list(, $month, $day) = array_map('intval', explode('-', $client['date_of_birth']));
            $year = (int) $today->format('Y');
            // 29 February is marked on 1 March in other years: setDate rolls it over
            $next = $today->setDate($year, $month, $day);
            if ($next < $today) {
                $next = $today->setDate($year + 1, $month, $day);
            }
            $days = (int) $today->diff($next)->days;
            if ($days <= $within) {
                $due[] = $client + ['next_birthday' => $next->format('Y-m-d'), 'days_until' => $days];
            }
        }
        usort($due, function ($a, $b) {
            return [$a['days_until'], $a['name']] <=> [$b['days_until'], $b['name']];
        });

        return $due;
    }

    /** Follow-up dates logged through the API that have arrived (or arrive within $within days), the oldest first. */
    public function follow_ups($within, $status, $page, $per_page)
    {
        $where = ['m.next_follow_up_at IS NOT NULL', 'm.next_follow_up_at < ?'];
        $binds = [date('Y-m-d 00:00:00', strtotime('+' . ((int) $within + 1) . ' days'))];
        $this->status_filter($status, $where);
        list($select, $from) = $this->base();
        $sql   = ' WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->query("SELECT COUNT(*) AS n FROM $from $sql", $binds)->row()->n;
        $rows  = $this->db->query("SELECT $select FROM $from $sql ORDER BY m.next_follow_up_at, c.userid LIMIT " . (int) $per_page . ' OFFSET ' . (int) (($page - 1) * $per_page), $binds)->result();

        $out = [];
        foreach ($this->present($rows) as $i => $client) {
            // what was said when the follow-up was set
            $last = $this->db->query('SELECT type, summary, outcome FROM ' . $this->t('muse_client_activity') . ' WHERE client_id = ? AND next_follow_up_at IS NOT NULL ORDER BY id DESC LIMIT 1', [$client['id']])->row();
            $out[] = $client + [
                'next_follow_up_at' => muse_connector_iso($rows[$i]->next_follow_up_at),
                'overdue'           => substr($rows[$i]->next_follow_up_at, 0, 10) < date('Y-m-d'),
                'about'             => $last ? ['type' => $last->type, 'summary' => $last->summary, 'outcome' => $last->outcome] : null,
            ];
        }

        return ['rows' => $out, 'total' => $total];
    }

    private static function phone_key($phone)
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        // the last ten digits match 0803... with +234803...
        return strlen($digits) >= 7 ? substr($digits, -10) : '';
    }

    /** Clients with the same phone number, email address or name. */
    public function duplicates(array $in)
    {
        $phone = self::phone_key($in['phone']);
        $email = mb_strtolower($in['email']);
        $names = array_filter([mb_strtolower($in['name']), mb_strtolower($in['company'])]);
        $found = [];
        $rows  = $this->db->query('SELECT c.userid, c.company, c.phonenumber, p.firstname, p.lastname, p.email, p.phonenumber AS contact_phone
            FROM ' . $this->t('clients') . ' c LEFT JOIN ' . $this->t('contacts') . ' p ON p.userid = c.userid')->result();
        foreach ($rows as $r) {
            $person = trim($r->firstname . ' ' . $r->lastname);
            $on     = [];
            if ($phone !== '' && ($phone === self::phone_key($r->phonenumber) || $phone === self::phone_key($r->contact_phone))) {
                $on[] = 'phone';
            }
            if ($email !== '' && $email === mb_strtolower(trim((string) $r->email))) {
                $on[] = 'email';
            }
            if (array_intersect($names, array_filter([mb_strtolower(trim((string) $r->company)), mb_strtolower($person)]))) {
                $on[] = 'name';
            }
            if ($on) {
                $id         = (int) $r->userid;
                $found[$id] = ['id' => $id, 'name' => $person !== '' ? $person : $r->company,
                    'matched_on' => array_values(array_unique(array_merge($found[$id]['matched_on'] ?? [], $on)))];
            }
        }

        return array_slice(array_values($found), 0, 10);
    }

    /**
     * Creates the customer and primary contact with the CRM's own function. No welcome email, no portal password.
     * The caller must already be acting as a staff member.
     */
    public function create(array $in)
    {
        $this->load->model('clients_model');
        $parts = preg_split('/\s+/', $in['name']);
        $last  = count($parts) > 1 ? array_pop($parts) : '';
        $id    = $this->clients_model->add([
            'company'               => $in['company'] !== '' ? $in['company'] : $in['name'],
            'phonenumber'           => $in['phone'],
            'address'               => $in['address'],
            'city'                  => $in['city'],
            'state'                 => $in['state'],
            'firstname'             => implode(' ', $parts),
            'lastname'              => $last,
            'email'                 => $in['email'],
            'is_primary'            => 1,
            'donotsendwelcomeemail' => true,
        ], true);
        $found = $id ? $this->one($id) : null;

        return $found ? $found['client'] : null;
    }

    /** Database rows to the API's client shape. */
    private function present(array $rows)
    {
        if (!$rows) {
            return [];
        }
        $ids  = array_map(function ($r) { return (int) $r->id; }, $rows);
        $tags = [];
        $sql  = 'SELECT cg.customer_id, g.name FROM ' . $this->t('customer_groups') . ' cg JOIN ' . $this->t('customers_groups') . ' g ON g.id = cg.groupid WHERE cg.customer_id IN ? ORDER BY g.name';
        foreach ($this->db->query($sql, [$ids])->result() as $g) {
            $tags[(int) $g->customer_id][] = $g->name;
        }

        return array_map(function ($r) use ($tags) {
            $person = trim($r->firstname . ' ' . $r->lastname);
            $phone  = trim((string) $r->contact_phone) !== '' ? trim($r->contact_phone) : trim((string) $r->company_phone);

            return [
                'id'                => (int) $r->id,
                'name'              => $person !== '' ? $person : (string) $r->company,
                'phone'             => $phone !== '' ? $phone : null,
                'whatsapp'          => trim((string) $r->whatsapp) !== '' ? trim($r->whatsapp) : null,
                'email'             => trim((string) $r->email) !== '' ? trim($r->email) : null,
                'company_or_type'   => trim((string) $r->company) !== '' ? $r->company : null,
                'status'            => (int) $r->active === 1 ? 'active' : 'inactive',
                'date_of_birth'     => $this->date_only($r->dob),
                'created_at'        => muse_connector_iso($r->datecreated),
                'last_contacted_at' => muse_connector_iso($r->last_contacted_at),
                'tags'              => $tags[(int) $r->id] ?? [],
            ];
        }, $rows);
    }

    private function date_only($value)
    {
        $value = substr(trim((string) $value), 0, 10);
        $date  = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value && $value > '1900-01-01' ? $value : null;
    }

    public function count($status)
    {
        $where = [];
        $this->status_filter($status, $where);

        return (int) $this->db->query('SELECT COUNT(*) AS n FROM ' . $this->t('clients') . ' c' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''))->row()->n;
    }

    public function exists($id)
    {
        return (bool) $this->db->query('SELECT userid FROM ' . $this->t('clients') . ' WHERE userid = ?', [(int) $id])->row();
    }

    private function one($id)
    {
        list($select, $from) = $this->base();
        $row = $this->db->query("SELECT $select FROM $from WHERE c.userid = ?", [(int) $id])->row();

        return $row ? ['row' => $row, 'client' => $this->present([$row])[0]] : null;
    }

    /** The full profile. Money amounts are only included when the token may see finance. */
    public function profile($id, $with_money)
    {
        $found = $this->one($id);
        if (!$found) {
            return null;
        }
        $id = (int) $id;
        $c  = $this->db->query('SELECT c.*, co.short_name AS country_name FROM ' . $this->t('clients') . ' c LEFT JOIN ' . $this->t('countries') . ' co ON co.country_id = c.country WHERE c.userid = ?', [$id])->row();

        $contacts = array_map(function ($p) {
            return [
                'id' => (int) $p->id, 'name' => trim($p->firstname . ' ' . $p->lastname), 'title' => $p->title ?: null,
                'email' => $p->email ?: null, 'phone' => $p->phonenumber ?: null, 'is_primary' => (int) $p->is_primary === 1, 'active' => (int) $p->active === 1,
            ];
        }, $this->db->query('SELECT id, firstname, lastname, title, email, phonenumber, is_primary, active FROM ' . $this->t('contacts') . ' WHERE userid = ? ORDER BY is_primary DESC, id', [$id])->result());

        $recent = $this->activity($id, 1, 5);

        return $found['client'] + [
            'next_follow_up_at' => muse_connector_iso($found['row']->next_follow_up_at),
            'address'           => [
                'street' => $c->address ?: null, 'city' => $c->city ?: null, 'state' => $c->state ?: null,
                'zip' => $c->zip ?: null, 'country' => $c->country_name ?: null,
            ],
            'website'       => $c->website ?: null,
            'contacts'      => $contacts,
            'notes_summary' => ['total_interactions' => $recent['total'], 'latest' => $recent['rows']],
            'related'       => (object) $this->related($id, $with_money),
        ];
    }

    /** Data from whichever parts this CRM actually uses. A part the CRM does not have is left out altogether. */
    private function related($id, $with_money)
    {
        $out = [];

        if (muse_connector_has('project_register', 'project_register_unit_sales')) {
            $rows = $this->db->query('SELECT r.short_name, r.full_name, u.unit_no, u.block, u.unit_type, s.kind, s.date_sold, s.invoice_ref, s.sale_price
                FROM ' . $this->t('project_register_unit_sales') . ' s
                JOIN ' . $this->t('project_register_units') . ' u ON u.id = s.unit_id
                JOIN ' . $this->t('project_register') . " r ON r.id = u.register_id
                WHERE s.client_id = ? AND s.state = 'active' ORDER BY s.date_sold, s.id", [$id])->result();
            $out['properties'] = array_map(function ($u) use ($with_money) {
                return [
                    'project' => $u->short_name ?: $u->full_name, 'unit' => $u->unit_no, 'block' => $u->block ?: null, 'unit_type' => $u->unit_type ?: null,
                    'status' => $u->kind, 'date' => $u->date_sold, 'invoice' => $u->invoice_ref ?: null,
                ] + ($with_money ? ['sale_price' => (float) $u->sale_price] : []);
            }, $rows);
        }

        if (muse_connector_has('payment_plans', 'payment_plans')) {
            $rows = $this->db->query('SELECT pl.invoice_id, pl.template_name, pl.start_date, pl.end_date, pl.status, i.total
                FROM ' . $this->t('payment_plans') . ' pl LEFT JOIN ' . $this->t('invoices') . ' i ON i.id = pl.invoice_id WHERE pl.client_id = ? ORDER BY pl.end_date', [$id])->result();
            $paid = muse_connector_paid(array_map(function ($r) { return (int) $r->invoice_id; }, $rows));
            $out['payment_plans'] = array_map(function ($pl) use ($with_money, $paid) {
                $money = [];
                if ($with_money) {
                    $done  = $paid[(int) $pl->invoice_id] ?? 0;
                    $money = ['total' => (float) $pl->total, 'paid' => round($done, 2), 'balance' => round(max(0, (float) $pl->total - $done), 2)];
                }

                return ['plan' => $pl->template_name, 'status' => $pl->status, 'start_date' => $pl->start_date, 'end_date' => $pl->end_date] + $money;
            }, $rows);
        }

        if ($with_money) {
            $rows = $this->db->query('SELECT id, formatted_number, prefix, number, date, duedate, total, status FROM ' . $this->t('invoices') . ' WHERE clientid = ? AND status <> 6 ORDER BY date DESC, id DESC LIMIT 50', [$id])->result();
            $paid = muse_connector_paid(array_map(function ($r) { return (int) $r->id; }, $rows));
            $names = [1 => 'unpaid', 2 => 'paid', 3 => 'partially_paid', 4 => 'overdue', 5 => 'cancelled'];
            $out['invoices'] = array_map(function ($i) use ($paid, $names) {
                $done = $paid[(int) $i->id] ?? 0;

                return [
                    'number' => $i->formatted_number ?: $i->prefix . $i->number, 'date' => $i->date, 'due_date' => $i->duedate,
                    'status' => $names[(int) $i->status] ?? 'unknown', 'total' => (float) $i->total, 'paid' => round($done, 2),
                    'balance' => in_array((int) $i->status, [2, 5], true) ? 0.0 : round(max(0, (float) $i->total - $done), 2),
                ];
            }, $rows);
        }

        if ($this->has_any('projects')) {
            $names = [1 => 'not_started', 2 => 'in_progress', 3 => 'on_hold', 4 => 'cancelled', 5 => 'finished'];
            $out['projects'] = array_map(function ($r) use ($names) {
                return ['name' => $r->name, 'status' => $names[(int) $r->status] ?? 'unknown', 'deadline' => $r->deadline];
            }, $this->db->query('SELECT name, status, deadline FROM ' . $this->t('projects') . ' WHERE clientid = ? ORDER BY id DESC', [$id])->result());
        }

        if ($this->has_any('subscriptions')) {
            $out['subscriptions'] = array_map(function ($r) {
                return ['name' => $r->name, 'status' => $r->status ?: 'not_subscribed', 'renewal_date' => $r->next_billing_cycle ? date('Y-m-d', (int) $r->next_billing_cycle) : null];
            }, $this->db->query('SELECT name, status, next_billing_cycle FROM ' . $this->t('subscriptions') . ' WHERE clientid = ? ORDER BY id DESC', [$id])->result());
        }

        return $out;
    }

    private function has_any($table)
    {
        return (bool) $this->db->query('SELECT 1 FROM ' . $this->t($table) . ' LIMIT 1')->row();
    }

    /**
     * Interactions, newest first: what was logged through the API, notes staff wrote on the customer, and notes on the lead
     * the customer came from.
     */
    public function activity($id, $page, $per_page)
    {
        $id     = (int) $id;
        $lead   = (int) ($this->db->query('SELECT leadid FROM ' . $this->t('clients') . ' WHERE userid = ?', [$id])->row()->leadid ?? 0);
        $union  = 'SELECT a.id, a.type, a.summary, a.created_at, a.outcome, a.next_follow_up_at, \'api\' AS source
                FROM ' . $this->t('muse_client_activity') . ' a WHERE a.client_id = ?
            UNION ALL
            SELECT n.id, \'note\', n.description, n.dateadded, NULL, NULL, \'crm\'
                FROM ' . $this->t('notes') . ' n WHERE ((n.rel_type = \'customer\' AND n.rel_id = ?) OR (n.rel_type = \'lead\' AND n.rel_id = ? AND ? > 0))
                AND NOT EXISTS (SELECT 1 FROM ' . $this->t('muse_client_activity') . ' x WHERE x.note_id = n.id)';
        $binds  = [$id, $id, $lead, $lead];
        $total  = (int) $this->db->query("SELECT COUNT(*) AS n FROM ($union) u", $binds)->row()->n;
        $rows   = $this->db->query("SELECT * FROM ($union) u ORDER BY created_at DESC, id DESC LIMIT " . (int) $per_page . ' OFFSET ' . (int) (($page - 1) * $per_page), $binds)->result();

        return ['total' => $total, 'rows' => array_map([$this, 'present_activity'], $rows)];
    }

    private function present_activity($r)
    {
        $summary = $r->summary;
        if ($r->source === 'crm') {
            $summary = html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>\s*/i', "\n", $summary)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return [
            'type'              => $r->type,
            'summary'           => trim($summary),
            'created_at'        => muse_connector_iso($r->created_at),
            'outcome'           => $r->outcome,
            'next_follow_up_at' => muse_connector_iso($r->next_follow_up_at),
            'source'            => $r->source,
        ];
    }

    /**
     * Logs a contact. A copy goes on the customer's Notes tab (unless switched off) so staff see it in the CRM.
     *
     * @param array $in type, summary, outcome (or null), next_follow_up_at ('Y-m-d H:i:s' or null)
     */
    public function log_activity($client_id, array $in, $token)
    {
        $now       = date('Y-m-d H:i:s');
        $client_id = (int) $client_id;
        $note_id   = null;

        $this->db->trans_start();
        if (get_option('muse_connector_crm_notes') === '1') {
            $labels = ['call' => 'Call', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'meeting' => 'Meeting', 'note' => 'Note'];
            $text   = $labels[$in['type']] . ' (logged by ' . $token->name . '): ' . $in['summary']
                . ($in['outcome'] !== null ? "\nOutcome: " . $in['outcome'] : '')
                . ($in['next_follow_up_at'] !== null ? "\nNext follow-up: " . _dt($in['next_follow_up_at']) : '');
            $this->db->insert($this->t('notes'), [
                'rel_type'       => 'customer',
                'rel_id'         => $client_id,
                'description'    => nl2br(html_escape($text)),
                'date_contacted' => $in['type'] === 'note' ? null : $now,
                'addedfrom'      => (int) $token->staff_id,
                'dateadded'      => $now,
            ]);
            $note_id = $this->db->insert_id();
        }
        $this->db->insert($this->t('muse_client_activity'), [
            'client_id'         => $client_id,
            'note_id'           => $note_id,
            'type'              => $in['type'],
            'summary'           => $in['summary'],
            'outcome'           => $in['outcome'],
            'next_follow_up_at' => $in['next_follow_up_at'],
            'token_id'          => (int) $token->id,
            'created_at'        => $now,
        ]);
        $activity_id = $this->db->insert_id();

        // A contact replaces the earlier follow-up date; a plain note leaves it unless it brings a new one.
        $follow = $in['type'] === 'note' && $in['next_follow_up_at'] === null ? 'next_follow_up_at' : 'VALUES(next_follow_up_at)';
        $this->db->query('INSERT INTO ' . $this->t('muse_client_meta') . ' (client_id, last_contacted_at, next_follow_up_at) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_contacted_at = VALUES(last_contacted_at), next_follow_up_at = ' . $follow, [$client_id, $now, $in['next_follow_up_at']]);
        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            return null;
        }
        $found = $this->one($client_id);

        return [
            'id'                => (int) $activity_id,
            'client_id'         => $client_id,
            'type'              => $in['type'],
            'summary'           => $in['summary'],
            'outcome'           => $in['outcome'],
            'next_follow_up_at' => muse_connector_iso($in['next_follow_up_at']),
            'created_at'        => muse_connector_iso($now),
            'client'            => [
                'last_contacted_at' => $found['client']['last_contacted_at'],
                'next_follow_up_at' => muse_connector_iso($found['row']->next_follow_up_at),
            ],
        ];
    }
}
