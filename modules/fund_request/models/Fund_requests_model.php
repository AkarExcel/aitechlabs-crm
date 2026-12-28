<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Fund_requests_model extends App_Model
{
    protected $table = 'fund_requests';
    protected $items_table = 'fund_request_items';
    protected $log_table = 'fund_request_activity_log';
    protected $attachments_table = 'fund_request_attachments';
    protected $roles_table = 'fund_request_role_staff';
    protected $comments_table = 'fund_request_comments';

    public function __construct()
    {
        parent::__construct();
    }

    /* =====================================================================
     * READS
     * =================================================================== */

    public function get($id)
    {
        return $this->db->where('id', (int) $id)->get(db_prefix() . $this->table)->row();
    }

    public function get_items($fund_request_id)
    {
        return $this->db->where('fund_request_id', (int) $fund_request_id)
            ->order_by('item_order', 'ASC')
            ->get(db_prefix() . $this->items_table)->result();
    }

    public function get_activity_log($fund_request_id)
    {
        return $this->db->where('fund_request_id', (int) $fund_request_id)
            ->order_by('date', 'ASC')
            ->order_by('id', 'ASC')
            ->get(db_prefix() . $this->log_table)->result();
    }

    public function get_attachments($fund_request_id)
    {
        return $this->db->where('fund_request_id', (int) $fund_request_id)
            ->order_by('date_added', 'ASC')
            ->get(db_prefix() . $this->attachments_table)->result();
    }

    public function get_attachment($attachment_id)
    {
        return $this->db->where('id', (int) $attachment_id)->get(db_prefix() . $this->attachments_table)->row();
    }

    public function get_comments($fund_request_id)
    {
        return $this->db->where('fund_request_id', (int) $fund_request_id)
            ->order_by('date_added', 'ASC')
            ->order_by('id', 'ASC')
            ->get(db_prefix() . $this->comments_table)->result();
    }

    /**
     * The sole source the PDF's 5-column signature block reads from. One
     * query over the activity log, mapped to the 5 form columns.
     *
     * @return array<string, array{staff_name:string, staff_designation:string, date:string}|null>
     */
    public function get_signature_data($fund_request_id)
    {
        $columns = [
            'requested'    => 'submitted',
            'authorized'   => 'authorized',
            'approved'     => 'approved',
            'md_approved'  => 'md_approved',
            'disbursed'    => 'disbursed',
        ];

        $rows = $this->db->where('fund_request_id', (int) $fund_request_id)
            ->where_in('action', array_values($columns))
            ->get(db_prefix() . $this->log_table)->result();

        $by_action = [];
        foreach ($rows as $row) {
            $by_action[$row->action] = $row;
        }

        $signatures = [];
        foreach ($columns as $key => $action) {
            $signatures[$key] = isset($by_action[$action]) ? [
                'staff_name'        => $by_action[$action]->staff_name,
                'staff_designation' => $by_action[$action]->staff_designation,
                'date'              => $by_action[$action]->date,
            ] : null;
        }

        return $signatures;
    }

    /**
     * Grouped by role_key, for the settings page.
     *
     * @return array<string, array>
     */
    public function get_role_assignments()
    {
        $rows = $this->db->select('rs.role_key, s.staffid, s.firstname, s.lastname, s.active, rs.assigned_by, rs.date_assigned')
            ->from(db_prefix() . $this->roles_table . ' rs')
            ->join(db_prefix() . 'staff s', 's.staffid = rs.staff_id')
            ->order_by('rs.role_key', 'ASC')
            ->get()->result_array();

        $grouped = [];
        foreach (fund_request_role_keys() as $role_key) {
            $grouped[$role_key] = [];
        }
        foreach ($rows as $row) {
            $grouped[$row['role_key']][] = $row;
        }

        return $grouped;
    }

    /**
     * The list page's data source - the ONE place this query is built, so
     * there's no second SQL path (e.g. a separate ajax datatable endpoint)
     * that could drift out of sync with the view/view_own visibility rule.
     *
     * @param array{mine?:bool, awaiting?:bool, staff_id?:int} $filters
     * @return array
     */
    public function get_list($filters = [])
    {
        $staff_id = $filters['staff_id'] ?? get_staff_user_id();

        // IMPORTANT: every permission-check call below runs its OWN,
        // separate DB query (is_admin()/staff_can() etc.). CodeIgniter's
        // query builder holds exactly one pending-clause state per
        // connection, so any such nested query MUST be fully resolved
        // to a plain PHP value here, before the select/from/join chain
        // below starts - interleaving them corrupts the builder (a real
        // bug caught during testing: a leftover join clause bled into
        // is_admin()'s own query and produced an ambiguous-column error).
        $can_view_all = fund_request_can_view_all($staff_id);

        $awaiting_statuses = null;
        if (!empty($filters['awaiting'])) {
            $awaiting_statuses = [];
            foreach (fund_request_pending_statuses() as $status) {
                foreach (fund_request_role_keys_for_status($status) as $role_key) {
                    if (fund_request_is_role_holder($role_key, $staff_id)) {
                        $awaiting_statuses[] = $status;
                        break;
                    }
                }
            }

            if (empty($awaiting_statuses)) {
                return [];
            }
        }

        $this->db->select('fr.*, s.firstname, s.lastname')
            ->from(db_prefix() . $this->table . ' fr')
            ->join(db_prefix() . 'staff s', 's.staffid = fr.requested_by', 'left')
            ->order_by('fr.date_created', 'DESC');

        if (!$can_view_all) {
            $this->db->where('fr.requested_by', $staff_id);
        }

        if (!empty($filters['mine'])) {
            $this->db->where('fr.requested_by', $staff_id);
        }

        if ($awaiting_statuses !== null) {
            $this->db->where_in('fr.status', $awaiting_statuses)->where('fr.requested_by !=', $staff_id);
        }

        if (!empty($filters['part'])) {
            $this->db->where('fr.status', 'pending_disbursement')->where('fr.amount_paid >', 0);
        }

        $this->_apply_search($filters);

        return $this->db->get()->result();
    }

    /**
     * Search box and filters on the requests list. Every word typed must be found somewhere
     * (reference, title, purpose, who asked, account details, disbursement reference, an item
     * name or description, or the amount); the other filters narrow the list further.
     */
    protected function _apply_search($f)
    {
        $db = $this->db;
        $p  = db_prefix();

        $terms = preg_split('/\s+/', trim((string) ($f['find'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice($terms, 0, 6) as $term) {
            $like   = $db->escape_like_str($term);
            $fields = ['fr.reference_no', 'fr.title', 'fr.purpose', 'fr.account_name', 'fr.account_number', 'fr.bank_name', 'fr.disbursement_reference'];
            $parts  = [];
            foreach ($fields as $col) {
                $parts[] = "$col LIKE '%$like%'";
            }
            $parts[] = "CONCAT_WS(' ', s.firstname, s.lastname) LIKE '%$like%'";
            $parts[] = "EXISTS (SELECT 1 FROM {$p}fund_request_items it WHERE it.fund_request_id = fr.id AND (it.item_name LIKE '%$like%' OR it.description LIKE '%$like%'))";
            $number = str_replace(',', '', $term);
            if (is_numeric($number)) {
                $parts[] = 'fr.total_amount = ' . (float) $number;
            }
            $db->where('(' . implode(' OR ', $parts) . ')', null, false);
        }

        $status = (string) ($f['status'] ?? '');
        if ($status === 'part_disbursed') {
            $db->where('fr.status', 'pending_disbursement')->where('fr.amount_paid >', 0);
        } elseif ($status === 'on_hold') {
            $db->where('fr.blocked', 1);
        } elseif ($status !== '') {
            $db->where('fr.status', $status);
        }
        if (!empty($f['requested_by'])) {
            $db->where('fr.requested_by', (int) $f['requested_by']);
        }
        if (!empty($f['date_from'])) {
            $db->where('fr.date_created >=', $f['date_from'] . ' 00:00:00');
        }
        if (!empty($f['date_to'])) {
            $db->where('fr.date_created <=', $f['date_to'] . ' 23:59:59');
        }
        if (isset($f['min_amount']) && $f['min_amount'] !== '') {
            $db->where('fr.total_amount >=', (float) $f['min_amount']);
        }
        if (isset($f['max_amount']) && $f['max_amount'] !== '') {
            $db->where('fr.total_amount <=', (float) $f['max_amount']);
        }
    }

    /** People who have sent at least one request: for the "Requested by" filter. */
    public function get_requesters()
    {
        return $this->db->query('SELECT DISTINCT s.staffid, s.firstname, s.lastname FROM ' . db_prefix() . $this->table . ' fr JOIN ' . db_prefix() . 'staff s ON s.staffid = fr.requested_by ORDER BY s.firstname, s.lastname')->result();
    }

    public function count_awaiting_my_action($staff_id = null)
    {
        $staff_id = $staff_id ?: get_staff_user_id();
        $count = 0;

        foreach (fund_request_pending_statuses() as $status) {
            $is_holder = false;
            foreach (fund_request_role_keys_for_status($status) as $role_key) {
                if (fund_request_is_role_holder($role_key, $staff_id)) {
                    $is_holder = true;
                    break;
                }
            }
            if (!$is_holder) {
                continue;
            }

            $count += (int) $this->db->where('status', $status)
                ->where('requested_by !=', $staff_id)
                ->count_all_results(db_prefix() . $this->table);
        }

        return $count;
    }

    /* =====================================================================
     * WRITES - one method per transition, identical shape:
     * load -> permission/status check -> transaction -> CAS update ->
     * activity log -> commit -> notify (outside the transaction, so a
     * mail failure never rolls back a completed money-state change).
     * =================================================================== */

    public function create($data, $items, $account, $attachments_index = 'attachments')
    {
        $items = $this->_sanitize_items($items);
        if (empty($items)) {
            return false;
        }

        $total = 0.0;
        foreach ($items as $item) {
            $total += (float) $item['cost'];
        }

        if (!$this->schedule_matches_total($data['schedule'] ?? [], $total)) {
            return false;
        }

        $threshold = (float) get_option('fund_request_md_threshold');
        $staff_id  = get_staff_user_id();

        $this->db->trans_start();

        $this->db->insert(db_prefix() . $this->table, [
            'reference_no'           => 'PENDING',
            'title'                  => trim((string) $data['title']),
            'purpose'                => trim((string) ($data['purpose'] ?? '')),
            'solution'               => trim((string) ($data['solution'] ?? '')),
            'total_amount'           => $total,
            'currency'               => get_base_currency()->id,
            'md_threshold_snapshot'  => $threshold,
            'md_approval_required'   => $total > $threshold ? 1 : 0,
            'status'                 => 'pending_authorization',
            'requested_by'           => $staff_id,
            'account_name'           => trim((string) ($account['account_name'] ?? '')),
            'account_number'         => trim((string) ($account['account_number'] ?? '')),
            'bank_name'              => trim((string) ($account['bank_name'] ?? '')),
            'bank_code'              => trim((string) ($account['bank_code'] ?? '')),
            'date_created'           => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $this->db->insert_id();

        if ($id) {
            $reference_no = $this->_generate_reference_no($id);
            $this->db->where('id', $id)->update(db_prefix() . $this->table, ['reference_no' => $reference_no]);

            $this->_insert_items($id, $items);
            $this->_save_schedule($id, $data['schedule'] ?? []);
        }

        $this->db->trans_complete();

        if (!$id || !$this->db->trans_status()) {
            return false;
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index);
        }

        $this->_log($id, 'submitted', 'authorization', $reference_no . ' ' . _l('fund_request_created_success'));

        $request = $this->get($id);
        try {
            fund_request_notify_transition($request);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::create notify: ' . $th->getMessage());
        }

        return $id;
    }

    /**
     * A request raised by another module for money that has already been approved (the HRM loans: the MD/CEO approved the loan).
     * With approved_by given it starts at "Pending disbursement": nobody is asked to approve it again, and that MD/CEO's approval is
     * recorded in the log so it shows in the signature block. Without it, it starts at "Pending MD approval" and the MD approves it here.
     * The Accountant or MD pays it as usual; $requested_by can never act on it.
     *
     * $o: title, purpose, solution, items [[item_name, description, cost]], account [account_name, account_number, bank_name, bank_code],
     *     requested_by (staff id), approved_by (staff id of the MD/CEO who approved, or 0), approved_at (datetime), source (short text for the log)
     *
     * @return int|false the new request id
     */
    public function create_from_system(array $o)
    {
        $items     = $this->_sanitize_items($o['items'] ?? []);
        $requester = (int) ($o['requested_by'] ?? 0);
        $approver  = (int) ($o['approved_by'] ?? 0);
        $title     = trim((string) ($o['title'] ?? ''));
        // with the MD/CEO's approval already given it starts at payment; without it, it waits for the MD to approve it here
        $status    = $approver ? 'pending_disbursement' : 'pending_md_approval';
        if (!$items || !$requester || $title === '') {
            return false;
        }
        $total = 0.0;
        foreach ($items as $item) {
            $total += (float) $item['cost'];
        }
        if ($total <= 0) {
            return false;
        }
        $account = (array) ($o['account'] ?? []);
        $now     = date('Y-m-d H:i:s');
        $this->db->trans_start();
        $this->db->insert(db_prefix() . $this->table, [
            'reference_no'           => 'PENDING',
            'title'                  => mb_substr($title, 0, 255),
            'purpose'                => trim((string) ($o['purpose'] ?? '')),
            'solution'               => trim((string) ($o['solution'] ?? '')),
            'total_amount'           => $total,
            'currency'               => get_base_currency()->id,
            'md_threshold_snapshot'  => (float) get_option('fund_request_md_threshold'),
            'md_approval_required'   => 1,
            'status'                 => $status,
            'requested_by'           => $requester,
            'account_name'           => trim((string) ($account['account_name'] ?? '')),
            'account_number'         => trim((string) ($account['account_number'] ?? '')),
            'bank_name'              => trim((string) ($account['bank_name'] ?? '')),
            'bank_code'              => trim((string) ($account['bank_code'] ?? '')),
            'date_created'           => $now,
        ]);
        $id = (int) $this->db->insert_id();
        if ($id) {
            $reference_no = $this->_generate_reference_no($id);
            $this->db->where('id', $id)->update(db_prefix() . $this->table, ['reference_no' => $reference_no]);
            $this->_insert_items($id, $items);
            $source = trim((string) ($o['source'] ?? ''));
            $this->_log_as($id, $requester, 'submitted', 'authorization', $reference_no . ' ' . _l('fund_request_created_success'), $now);
            if ($approver) {
                $this->_log_as($id, $approver, 'md_approved', 'md_approval', fund_request_action_label('md_approved') . ($source !== '' ? ' - ' . $source : ''), $o['approved_at'] ?? $now);
            }
            $this->_log_as($id, 0, 'raised_from', 'authorization', _l($approver ? 'fund_request_raised_from_note' : 'fund_request_raised_from_md_note') . ($source !== '' ? ' (' . $source . ')' : ''), $now);
        }
        $this->db->trans_complete();
        if (!$id || !$this->db->trans_status()) {
            return false;
        }
        try {
            fund_request_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::create_from_system notify: ' . $th->getMessage());
        }

        return $id;
    }

    /**
     * Only reachable via fund_request_can_edit() - own request, still
     * pending_authorization. Re-freezes the threshold snapshot (still
     * legitimate - the request hasn't entered the flow yet).
     */
    public function update($id, $data, $items, $account, $attachments_index = 'attachments')
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_edit($request)) {
            return false;
        }

        $items = $this->_sanitize_items($items);
        if (empty($items)) {
            return false;
        }

        $total = 0.0;
        foreach ($items as $item) {
            $total += (float) $item['cost'];
        }

        if (!$this->schedule_matches_total($data['schedule'] ?? [], $total)) {
            return false;
        }

        $threshold = (float) get_option('fund_request_md_threshold');

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', 'pending_authorization')->update(db_prefix() . $this->table, [
            'title'                 => trim((string) $data['title']),
            'purpose'               => trim((string) ($data['purpose'] ?? '')),
            'solution'              => trim((string) ($data['solution'] ?? '')),
            'total_amount'          => $total,
            'md_threshold_snapshot' => $threshold,
            'md_approval_required'  => $total > $threshold ? 1 : 0,
            'account_name'          => trim((string) ($account['account_name'] ?? '')),
            'account_number'        => trim((string) ($account['account_number'] ?? '')),
            'bank_name'             => trim((string) ($account['bank_name'] ?? '')),
            'bank_code'             => trim((string) ($account['bank_code'] ?? '')),
            'date_updated'          => date('Y-m-d H:i:s'),
        ]);

        $ok = $this->db->affected_rows() >= 0; // 0 affected is fine (identical values)

        if ($ok) {
            $this->db->where('fund_request_id', $id)->delete(db_prefix() . $this->items_table);
            $this->db->where('fund_request_id', $id)->delete(db_prefix() . 'fund_request_schedule');
            $this->_insert_items($id, $items);
            $this->_save_schedule($id, $data['schedule'] ?? []);
        }

        $this->db->trans_complete();

        if (!$ok || !$this->db->trans_status()) {
            return false;
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index);
        }

        $this->_log($id, 'edited', 'authorization', _l('fund_request_updated_success'), json_encode([
            'old_total' => (float) $request->total_amount,
            'new_total' => $total,
        ]));

        return true;
    }

    public function authorize($id, $comment = '')
    {
        return $this->_transition($id, 'pending_authorization', 'authorized', 'authorization', $comment);
    }

    public function approve($id, $comment = '')
    {
        return $this->_transition($id, 'pending_approval', 'approved', 'approval', $comment);
    }

    /**
     * Two paths, both logging the same 'md_approved' action:
     * - Mandatory (md_approval_required=1): the usual CAS transition out
     *   of pending_md_approval, gating the move to pending_disbursement.
     * - Optional (md_approval_required=0): the request is already at
     *   pending_disbursement (MD approval was skipped by design, per the
     *   threshold), so this just records an MD endorsement without
     *   changing status - it never blocks or is required for disbursal.
     */
    public function md_approve($id, $comment = '')
    {
        $request = $this->get($id);
        if (!$request) {
            return false;
        }

        if ((int) $request->md_approval_required === 1) {
            return $this->_transition($id, 'pending_md_approval', 'md_approved', 'md_approval', $comment);
        }

        return $this->_optional_md_approve($request, $comment);
    }

    /**
     * Pays the whole remaining balance in one go (the original "Mark as Disbursed"). Part payments go through record_payment().
     */
    public function disburse($id, $reference, $note = '', $attachments_index = 'disbursement_receipt')
    {
        $request = $this->get($id);
        if (!$request) {
            return false;
        }
        $r = $this->record_payment($id, fund_request_balance($request), $reference, $note, date('Y-m-d'), $attachments_index);

        return !isset($r['error']);
    }

    /**
     * Records one payment against an approved request. Only whoever can act at the disbursement stage (Accountant or MD, never the
     * requester) may do it; the amount can never exceed the balance; when the balance reaches zero the request becomes Disbursed.
     * If the request has a payment schedule, paying more than the next scheduled stage needs a note saying why.
     *
     * @return array ['balance' => float, 'done' => bool] or ['error' => key]
     */
    public function record_payment($id, $amount, $reference, $note = '', $paid_on = null, $attachments_index = 'disbursement_receipt')
    {
        $request = $this->get($id);
        if (!$request || $request->status !== 'pending_disbursement' || !fund_request_can_act_on($request)) {
            return ['error' => 'not_allowed'];
        }
        $block = fund_request_disbursement_block($request);
        if ($block !== '') {
            return ['error' => 'blocked', 'reason' => $block];
        }
        $amount = round((float) str_replace(',', '', (string) $amount), 2);
        $balance = fund_request_balance($request);
        $reference = trim((string) $reference);
        $note = trim((string) $note);
        $paid_on = (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $paid_on) && strtotime($paid_on) !== false && strtotime($paid_on) <= strtotime('+1 day')) ? $paid_on : date('Y-m-d');
        if ($amount <= 0) {
            return ['error' => 'amount_required'];
        }
        if ($amount > $balance + 0.004) {
            return ['error' => 'amount_too_high'];
        }
        if ($reference === '') {
            return ['error' => 'reference_required'];
        }
        $schedule = $this->get_schedule($id);
        if (!empty($schedule)) {
            $prog = fund_request_schedule_progress($schedule, $request->amount_paid);
            if ($prog['next_remaining'] !== null && $amount > $prog['next_remaining'] + 0.004 && mb_strlen($note) < 5) {
                return ['error' => 'schedule_note_required'];
            }
        }
        $new_paid = round((float) $request->amount_paid + $amount, 2);
        $new_balance = max(0.0, round((float) $request->total_amount - $new_paid, 2));
        $done = $new_balance <= 0.004;
        $now = date('Y-m-d H:i:s');
        $staff_id = get_staff_user_id();

        $this->db->trans_start();
        $upd = ['amount_paid' => $new_paid, 'date_updated' => $now, 'stale_reminder_date' => null, 'disbursement_reference' => $reference, 'disbursement_note' => $note];
        if ($done) {
            $upd['status'] = 'disbursed';
            $upd['disbursed_at'] = $now;
        }
        $this->db->where('id', $id)->where('status', 'pending_disbursement')->where('amount_paid', $request->amount_paid)->update(db_prefix() . $this->table, $upd);
        $affected = $this->db->affected_rows();
        $payment_id = 0;
        if ($affected === 1) {
            $this->db->insert(db_prefix() . 'fund_request_payments', ['fund_request_id' => (int) $id, 'amount' => $amount, 'reference' => $reference, 'note' => $note !== '' ? $note : null,
                'paid_on' => $paid_on, 'paid_by' => $staff_id, 'source' => 'direct', 'date_created' => $now]);
            $payment_id = (int) $this->db->insert_id();
            $this->_log($id, $done ? 'disbursed' : 'part_payment', 'disbursement', $done ? _l('fund_request_status_disbursed') : _l('fund_request_activity_part_payment'), json_encode([
                'amount' => $amount, 'reference' => $reference, 'balance' => $new_balance,
            ]));
        }
        $this->db->trans_complete();
        if ($affected !== 1 || !$this->db->trans_status()) {
            return ['error' => 'failed'];
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index, 'receipt', $payment_id);
        }

        if ($done) {
            $this->_changed($id);
        }
        try {
            if ($done) {
                fund_request_notify_transition($this->get($id));
            } else {
                fund_request_notify_payment($this->get($id), $amount, $reference, $new_balance);
            }
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::record_payment notify: ' . $th->getMessage());
        }

        return ['balance' => $new_balance, 'done' => $done];
    }

    /** The MD stops paying a partly paid request: the unpaid balance is closed with a reason and the request counts as Disbursed. */
    public function close_balance($id, $reason)
    {
        $request = $this->get($id);
        $reason = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $reason)), 0, 500);
        if (!$request || !fund_request_can_close_balance($request)) {
            return ['error' => 'not_allowed'];
        }
        if (mb_strlen($reason) < 5) {
            return ['error' => 'reason_required'];
        }
        $balance = fund_request_balance($request);
        $now = date('Y-m-d H:i:s');
        $this->db->trans_start();
        $this->db->where('id', $id)->where('status', 'pending_disbursement')->update(db_prefix() . $this->table, ['status' => 'disbursed', 'disbursed_at' => $now, 'balance_closed' => 1,
            'balance_closed_reason' => $reason, 'balance_closed_by' => get_staff_user_id(), 'balance_closed_at' => $now, 'date_updated' => $now]);
        $affected = $this->db->affected_rows();
        if ($affected === 1) {
            $this->_log($id, 'balance_closed', 'disbursement', _l('fund_request_activity_balance_closed') . ': ' . $reason, json_encode(['unpaid' => $balance, 'reason' => $reason]));
        }
        $this->db->trans_complete();
        if ($affected !== 1 || !$this->db->trans_status()) {
            return ['error' => 'failed'];
        }
        $this->_changed($id);
        try {
            fund_request_notify_balance_closed($this->get($id), $reason);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::close_balance notify: ' . $th->getMessage());
        }

        return ['unpaid' => $balance];
    }

    public function get_payments($fund_request_id)
    {
        return $this->db->where('fund_request_id', (int) $fund_request_id)->order_by('paid_on')->order_by('id')->get(db_prefix() . 'fund_request_payments')->result();
    }

    public function get_schedule($fund_request_id)
    {
        if (!$this->db->table_exists(db_prefix() . 'fund_request_schedule')) {
            return [];
        }

        return $this->db->where('fund_request_id', (int) $fund_request_id)->order_by('stage_order')->order_by('id')->get(db_prefix() . 'fund_request_schedule')->result();
    }

    /** Clean rows from the posted form: [['description','amount','due_note']...] without empty lines. */
    public function sanitize_schedule($rows)
    {
        $out = [];
        foreach ((array) $rows as $r) {
            $desc = mb_substr(trim((string) ($r['description'] ?? '')), 0, 255);
            $raw = str_replace(',', '', (string) ($r['amount'] ?? ''));
            if ($desc === '' || !is_numeric($raw) || (float) $raw <= 0) {
                continue;
            }
            $out[] = ['description' => $desc, 'amount' => round((float) $raw, 2), 'due_note' => mb_substr(trim((string) ($r['due_note'] ?? '')), 0, 255)];
        }

        return $out;
    }

    /** A payment schedule is optional; when given, its stages must add up to the request total. */
    public function schedule_matches_total($rows, $total)
    {
        $clean = $this->sanitize_schedule($rows);
        if (empty($clean)) {
            return true;
        }
        $sum = 0.0;
        foreach ($clean as $r) {
            $sum += $r['amount'];
        }

        return abs($sum - (float) $total) <= 0.01;
    }

    protected function _save_schedule($id, $rows)
    {
        foreach ($this->sanitize_schedule($rows) as $i => $r) {
            $this->db->insert(db_prefix() . 'fund_request_schedule', ['fund_request_id' => (int) $id, 'stage_order' => $i + 1, 'description' => $r['description'], 'amount' => $r['amount'], 'due_note' => $r['due_note'] !== '' ? $r['due_note'] : null]);
        }
    }

    /**
     * Disburses a fund request as part of retiring an Imprest that bundled
     * it. Deliberately does NOT go through disburse()/fund_request_can_act_on() -
     * that gate refuses any request currently locked into an active imprest
     * (see fund_request_is_linked_to_active_imprest() in
     * helpers/fund_request_helper.php), precisely so it can't be disbursed
     * directly, outside the imprest flow, while bundled. Retiring it FROM
     * that same imprest is the one legitimate exception - this is that
     * narrow side door. Only ever called from
     * Fund_imprest_model::retire_item(), which has already independently
     * verified imprest ownership/status via
     * fund_request_imprest_can_retire_item() before reaching here, so no
     * separate authorization check is needed on this end - just the same
     * CAS status guard disburse() itself uses.
     */
    public function disburse_via_imprest($id, $reference, $note = '')
    {
        $request = $this->get($id);
        if (!$request || $request->status !== 'pending_disbursement' || fund_request_disbursement_block($request) !== '') {
            return false;
        }

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', 'pending_disbursement')->update(db_prefix() . $this->table, [
            'status'                 => 'disbursed',
            'disbursement_reference' => trim((string) $reference),
            'disbursement_note'      => trim((string) $note),
            'disbursed_at'           => date('Y-m-d H:i:s'),
            'amount_paid'            => $request->total_amount,
            'date_updated'           => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->db->insert(db_prefix() . 'fund_request_payments', ['fund_request_id' => (int) $id, 'amount' => $request->total_amount, 'reference' => trim((string) $reference), 'note' => trim((string) $note) ?: null,
                'paid_on' => date('Y-m-d'), 'paid_by' => get_staff_user_id(), 'source' => 'imprest', 'date_created' => date('Y-m-d H:i:s')]);
            $this->_log($id, 'disbursed', 'disbursement', _l('fund_request_status_disbursed'), json_encode([
                'amount'    => (float) $request->total_amount,
                'reference' => trim((string) $reference),
            ]));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        $this->_changed($id);
        try {
            fund_request_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::disburse_via_imprest notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Adds a payment receipt to an ALREADY disbursed request - the
     * physical receipt/bank alert often only arrives after the transfer
     * clears, not at the moment disburse() runs. Gated by
     * fund_request_can_manage_receipt(), not fund_request_can_act_on()
     * (which refuses everything once a request is terminal).
     */
    public function upload_receipt($id, $attachments_index = 'disbursement_receipt')
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_manage_receipt($request)) {
            return false;
        }

        if (empty($_FILES[$attachments_index]['name'])) {
            return false;
        }

        // a receipt added afterwards belongs to the latest payment, when there is one
        $last = $this->db->select('id')->where('fund_request_id', (int) $id)->order_by('id', 'DESC')->limit(1)->get(db_prefix() . 'fund_request_payments')->row();
        $this->_store_attachments($id, $attachments_index, 'receipt', $last ? (int) $last->id : 0);

        return true;
    }

    public function reject($id, $reason)
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            return false;
        }

        $request = $this->get($id);
        if (!$request || !fund_request_can_act_on($request) || (float) $request->amount_paid > 0) {
            return false;
        }

        $stage = fund_request_stage_for_status($request->status);

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', $request->status)->update(db_prefix() . $this->table, [
            'status'           => 'rejected',
            'rejection_reason' => $reason,
            'rejected_stage'   => $stage,
            'date_updated'     => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'rejected', $stage, _l('fund_request_status_rejected') . ': ' . $reason, json_encode(['reason' => $reason]));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        $this->_changed($id);
        try {
            fund_request_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::reject notify: ' . $th->getMessage());
        }

        return true;
    }

    public function cancel($id)
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_cancel($request)) {
            return false;
        }

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', $request->status)->update(db_prefix() . $this->table, [
            'status'       => 'cancelled',
            'date_updated' => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'cancelled', fund_request_stage_for_status($request->status), _l('fund_request_cancelled_success'));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        $this->_changed($id);
        try {
            fund_request_notify_transition($request);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::cancel notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * MD-only hold: freezes the request in place (status unchanged) with a
     * mandatory comment. While blocked, fund_request_can_act_on() refuses
     * every stage action including reject - see block()'s counterpart,
     * unblock().
     */
    public function block($id, $comment)
    {
        $comment = trim((string) $comment);
        if ($comment === '') {
            return false;
        }

        $request = $this->get($id);
        if (!$request || !fund_request_can_block($request)) {
            return false;
        }

        $staff_id = get_staff_user_id();

        $this->db->trans_start();

        $this->db->where('id', $id)->where('blocked', 0)->update(db_prefix() . $this->table, [
            'blocked'        => 1,
            'blocked_reason' => $comment,
            'blocked_by'     => $staff_id,
            'blocked_at'     => date('Y-m-d H:i:s'),
            'date_updated'   => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'blocked', fund_request_stage_for_status($request->status), _l('fund_request_activity_blocked') . ' - ' . $comment, json_encode(['comment' => $comment]));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            fund_request_notify_block_change($this->get($id), true);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::block notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Lifts an MD hold. $comment is optional (unlike block()'s, which is
     * mandatory).
     */
    public function unblock($id, $comment = '')
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_unblock($request)) {
            return false;
        }

        $comment = trim((string) $comment);

        $this->db->trans_start();

        $this->db->where('id', $id)->where('blocked', 1)->update(db_prefix() . $this->table, [
            'blocked'        => 0,
            'blocked_reason' => null,
            'blocked_by'     => null,
            'blocked_at'     => null,
            'date_updated'   => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $description = _l('fund_request_activity_unblocked');
            if ($comment !== '') {
                $description .= ' - ' . $comment;
            }
            $this->_log($id, 'unblocked', fund_request_stage_for_status($request->status), $description, $comment !== '' ? json_encode(['comment' => $comment]) : null);
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            fund_request_notify_block_change($this->get($id), false);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::unblock notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * A free-form comment, open to anyone who can view the request
     * (requester + all 4 roles) - not gated by fund_request_can_act_on()
     * or the MD hold, since this isn't a stage action. Re-checks
     * eligibility server-side rather than trusting the caller.
     */
    public function add_comment($id, $comment_text)
    {
        $comment_text = trim((string) $comment_text);
        if ($comment_text === '') {
            return false;
        }

        $request = $this->get($id);
        if (!$request || !fund_request_can_comment($request)) {
            return false;
        }

        $staff_id = get_staff_user_id();
        $staff_name = get_staff_full_name($staff_id);

        $this->db->insert(db_prefix() . $this->comments_table, [
            'fund_request_id' => $id,
            'staff_id'        => $staff_id,
            'staff_name'      => $staff_name,
            'comment'         => $comment_text,
            'date_added'      => date('Y-m-d H:i:s'),
        ]);

        try {
            fund_request_notify_comment($request, $comment_text, $staff_id, $staff_name);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::add_comment notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Gated by the controller: uploader or requester, only while the
     * parent request is still pending_authorization.
     */
    public function delete_attachment($attachment_id)
    {
        $attachment = $this->get_attachment($attachment_id);
        if (!$attachment) {
            return false;
        }

        $path = fund_request_upload_path($attachment->fund_request_id) . $attachment->file_name;
        if (is_file($path)) {
            @unlink($path);
        }

        $deleted = (bool) $this->db->where('id', $attachment_id)->delete(db_prefix() . $this->attachments_table);

        if ($deleted) {
            $this->_log($attachment->fund_request_id, 'attachment_deleted', null, _l('fund_request_attachments') . ': ' . $attachment->file_name);
        }

        return $deleted;
    }

    public function delete($id)
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_delete($request)) {
            return false;
        }

        try {
            hooks()->do_action('fund_request_deleted', (int) $id);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::delete hook: ' . $th->getMessage());
        }
        $upload_path = fund_request_upload_path($id);
        if (is_dir($upload_path)) {
            array_map('unlink', glob($upload_path . '*.*') ?: []);
            @rmdir($upload_path);
        }

        return (bool) $this->db->where('id', $id)->delete(db_prefix() . $this->table);
    }

    /* =====================================================================
     * ROLE ASSIGNMENT (admin settings page)
     * =================================================================== */

    /**
     * $posted: [role_key => [staff_id, staff_id, ...], ...]. Diff-and-sync
     * per role_key, patterned on Projects_model::add_edit_members() -
     * deletes removed rows, inserts new ones, leaves unchanged ones alone.
     * Every role_key and staff_id is validated before use.
     */
    public function save_role_assignments($posted)
    {
        $CI = &get_instance();
        $CI->load->model('staff_model');
        $active_staff_ids = array_column($CI->staff_model->get('', ['active' => 1]), 'staffid');

        foreach (fund_request_role_keys() as $role_key) {
            $incoming = isset($posted[$role_key]) && is_array($posted[$role_key]) ? $posted[$role_key] : [];
            $incoming = array_values(array_unique(array_filter(array_map('intval', $incoming))));
            $incoming = array_values(array_intersect($incoming, $active_staff_ids));

            $existing = array_column(
                $this->db->select('staff_id')->where('role_key', $role_key)->get(db_prefix() . $this->roles_table)->result_array(),
                'staff_id'
            );

            foreach (array_diff($existing, $incoming) as $remove_id) {
                $this->db->where(['role_key' => $role_key, 'staff_id' => $remove_id])->delete(db_prefix() . $this->roles_table);
            }

            foreach (array_diff($incoming, $existing) as $add_id) {
                $this->db->insert(db_prefix() . $this->roles_table, [
                    'role_key'      => $role_key,
                    'staff_id'      => $add_id,
                    'assigned_by'   => get_staff_user_id(),
                    'date_assigned' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        log_activity('Fund Request: role assignments updated by ' . get_staff_full_name(get_staff_user_id()));

        return true;
    }

    /* =====================================================================
     * INTERNALS
     * =================================================================== */

    /**
     * Shared body for the 3 simple forward transitions (authorize/approve/
     * md_approve): CAS update guarded on the expected status, log, commit.
     * disburse()/reject()/cancel() are similar but branch on data/target
     * status differently, so they're not folded into this helper.
     */
    protected function _transition($id, $expected_status, $action, $stage, $comment = '')
    {
        $request = $this->get($id);
        if (!$request || !fund_request_can_act_on($request) || $request->status !== $expected_status) {
            return false;
        }

        $next_status = fund_request_next_status($request->status, (int) $request->md_approval_required === 1);
        if (!$next_status) {
            return false;
        }

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', $expected_status)->update(db_prefix() . $this->table, [
            'status'       => $next_status,
            'date_updated' => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $description = fund_request_action_label($action);
            if (trim((string) $comment) !== '') {
                $description .= ' - ' . trim((string) $comment);
            }
            $this->_log($id, $action, $stage, $description, $comment !== '' ? json_encode(['comment' => $comment]) : null);
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            fund_request_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::_transition notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * The optional-approval path: doesn't move status (already at
     * pending_disbursement), just logs the endorsement. Re-checks
     * eligibility server-side rather than trusting the caller.
     */
    protected function _optional_md_approve($request, $comment = '')
    {
        if (!fund_request_can_optionally_md_approve($request)) {
            return false;
        }

        $description = _l('fund_request_md_optional_approved');
        if (trim((string) $comment) !== '') {
            $description .= ' - ' . trim((string) $comment);
        }

        $this->_log($request->id, 'md_approved', 'md_approval', $description, json_encode(['comment' => $comment, 'optional' => true]));

        try {
            fund_request_notify_transition($this->get($request->id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::_optional_md_approve notify: ' . $th->getMessage());
        }

        return true;
    }

    /** A log line written for a named person (used when a request is raised for someone else's decision, so the signature block shows who). */
    protected function _log_as($fund_request_id, $staff_id, $action, $stage, $description, $when = null)
    {
        $this->db->insert(db_prefix() . $this->log_table, [
            'fund_request_id'   => $fund_request_id,
            'action'            => $action,
            'stage'             => $stage,
            'staff_id'          => (int) $staff_id ?: null,
            'staff_name'        => $staff_id ? get_staff_full_name($staff_id) : 'System',
            'staff_designation' => $staff_id ? $this->_staff_designation($staff_id) : null,
            'description'       => $description,
            'additional_data'   => null,
            'date'              => $when ?: date('Y-m-d H:i:s'),
        ]);
    }

    /** Tells other modules (the HRM loans) that a request was paid, rejected or cancelled. Never breaks the action that caused it. */
    protected function _changed($id)
    {
        try {
            hooks()->do_action('fund_request_status_changed', (int) $id);
        } catch (\Throwable $th) {
            log_message('error', 'fund_requests_model::_changed: ' . $th->getMessage());
        }
    }

    protected function _log($fund_request_id, $action, $stage, $description, $additional_data = null)
    {
        $staff_id = get_staff_user_id();

        $this->db->insert(db_prefix() . $this->log_table, [
            'fund_request_id'   => $fund_request_id,
            'action'            => $action,
            'stage'             => $stage,
            'staff_id'          => $staff_id ?: null,
            'staff_name'        => $staff_id ? get_staff_full_name($staff_id) : 'System',
            'staff_designation' => $staff_id ? $this->_staff_designation($staff_id) : null,
            'description'       => $description,
            'additional_data'   => $additional_data,
            'date'              => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Perfex has no dedicated "job title" field distinct from the
     * permission role - the staff member's role name (Setup > Roles) is
     * the closest equivalent and is what's used for the PDF's DESIGNATION
     * row.
     */
    protected function _staff_designation($staff_id)
    {
        $row = $this->db->select('roles.name')
            ->from(db_prefix() . 'staff s')
            ->join(db_prefix() . 'roles roles', 'roles.roleid = s.role', 'left')
            ->where('s.staffid', $staff_id)
            ->get()->row();

        return $row && $row->name ? $row->name : '';
    }

    protected function _sanitize_items($items)
    {
        $clean = [];
        $order = 0;
        foreach ((array) $items as $item) {
            $name = trim((string) ($item['item_name'] ?? ''));
            // The form displays costs with thousand-separator commas
            // (e.g. "10,000") and strips them again before submitting -
            // but never trust client-side cleanup alone for a money
            // field, so strip commas here too regardless of what the
            // browser actually sent.
            $raw_cost = str_replace(',', '', (string) ($item['cost'] ?? ''));
            $cost = is_numeric($raw_cost) ? (float) $raw_cost : null;
            if ($name === '' || $cost === null || $cost < 0) {
                continue;
            }

            $clean[] = [
                'item_order'  => $order++,
                'item_name'   => $name,
                'description' => trim((string) ($item['description'] ?? '')),
                'cost'        => $cost,
            ];
        }

        return $clean;
    }

    protected function _insert_items($fund_request_id, $items)
    {
        foreach ($items as $item) {
            $item['fund_request_id'] = $fund_request_id;
            $this->db->insert(db_prefix() . $this->items_table, $item);
        }
    }

    protected function _store_attachments($fund_request_id, $index_name, $category = 'general', $payment_id = 0)
    {
        $uploaded = fund_request_handle_attachments($fund_request_id, $index_name);
        if (!$uploaded) {
            return;
        }

        $staff_id = get_staff_user_id();
        foreach ($uploaded as $file) {
            $this->db->insert(db_prefix() . $this->attachments_table, [
                'fund_request_id' => $fund_request_id,
                'file_name'       => $file['file_name'],
                'filetype'        => $file['filetype'],
                'filesize'        => $file['filesize'] ?? null,
                'category'        => $category,
                'payment_id'      => $payment_id ?: null,
                'uploaded_by'     => $staff_id,
                'date_added'      => date('Y-m-d H:i:s'),
            ]);
        }

        if ($category === 'receipt') {
            $this->_log($fund_request_id, 'receipt_added', 'disbursement', count($uploaded) . ' ' . _l('fund_request_receipt_log_suffix'));
        } else {
            $this->_log($fund_request_id, 'attachment_added', null, count($uploaded) . ' attachment(s) added');
        }
    }

    protected function _generate_reference_no($id)
    {
        return 'FR-' . date('Y') . '-' . str_pad($id, 5, '0', STR_PAD_LEFT);
    }
}
