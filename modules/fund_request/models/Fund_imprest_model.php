<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Fund_imprest_model extends App_Model
{
    protected $table = 'fund_imprests';
    protected $items_table = 'fund_imprest_items';
    protected $log_table = 'fund_imprest_activity_log';
    protected $attachments_table = 'fund_imprest_attachments';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('fund_request/fund_requests_model');
    }

    /* =====================================================================
     * READS
     * =================================================================== */

    public function get($id)
    {
        return $this->db->where('id', (int) $id)->get(db_prefix() . $this->table)->row();
    }

    /**
     * Left-joins the linked fund request's own (live, stable) reference_no -
     * a misc item's fund_request_reference_no comes back null. This is what
     * lets the retirement panel show the actual FR reference number, not
     * just the imprest item's own snapshotted description.
     */
    public function get_items($imprest_id)
    {
        return $this->db->select('ii.*, fr.reference_no AS fund_request_reference_no')
            ->from(db_prefix() . $this->items_table . ' ii')
            ->join(db_prefix() . 'fund_requests fr', 'fr.id = ii.fund_request_id', 'left')
            ->where('ii.imprest_id', (int) $imprest_id)
            ->order_by('ii.item_order', 'ASC')
            ->get()->result();
    }

    public function get_item($item_id)
    {
        return $this->db->select('ii.*, fr.reference_no AS fund_request_reference_no')
            ->from(db_prefix() . $this->items_table . ' ii')
            ->join(db_prefix() . 'fund_requests fr', 'fr.id = ii.fund_request_id', 'left')
            ->where('ii.id', (int) $item_id)
            ->get()->row();
    }

    public function get_activity_log($imprest_id)
    {
        return $this->db->where('imprest_id', (int) $imprest_id)
            ->order_by('date', 'ASC')
            ->order_by('id', 'ASC')
            ->get(db_prefix() . $this->log_table)->result();
    }

    public function get_attachments($imprest_id)
    {
        return $this->db->where('imprest_id', (int) $imprest_id)
            ->order_by('date_added', 'ASC')
            ->get(db_prefix() . $this->attachments_table)->result();
    }

    public function get_attachment($attachment_id)
    {
        return $this->db->where('id', (int) $attachment_id)->get(db_prefix() . $this->attachments_table)->row();
    }

    /**
     * The list page's data source - the ONE place this query is built,
     * mirroring Fund_requests_model::get_list()'s own comment: every
     * permission-check call is resolved to a plain PHP value BEFORE the
     * select/from/join chain starts, since CodeIgniter's query builder
     * holds exactly one pending-clause state per connection and
     * interleaving nested permission queries mid-chain corrupts it (a real,
     * confirmed bug in the main module - not repeating it here).
     *
     * @param array{mine?:bool, awaiting?:bool, staff_id?:int} $filters
     * @return array
     */
    public function get_list($filters = [])
    {
        $staff_id = $filters['staff_id'] ?? get_staff_user_id();

        $can_view_all = fund_request_imprest_can_view_all($staff_id);

        $awaiting_statuses = null;
        if (!empty($filters['awaiting'])) {
            $awaiting_statuses = [];
            foreach (fund_request_imprest_pending_statuses() as $status) {
                if (fund_request_is_role_holder(fund_request_imprest_role_for_status($status), $staff_id)) {
                    $awaiting_statuses[] = $status;
                }
            }

            if (empty($awaiting_statuses)) {
                return [];
            }
        }

        $this->db->select('imp.*, s.firstname, s.lastname')
            ->from(db_prefix() . $this->table . ' imp')
            ->join(db_prefix() . 'staff s', 's.staffid = imp.requested_by', 'left')
            ->order_by('imp.date_created', 'DESC');

        if (!$can_view_all) {
            $this->db->where('imp.requested_by', $staff_id);
        }

        if (!empty($filters['mine'])) {
            $this->db->where('imp.requested_by', $staff_id);
        }

        if ($awaiting_statuses !== null) {
            $this->db->where_in('imp.status', $awaiting_statuses)->where('imp.requested_by !=', $staff_id);
        }

        $this->_apply_search($filters);

        return $this->db->get()->result();
    }

    /**
     * Search box and filters on the imprest list. Every word typed must be found somewhere
     * (reference, title, note, who asked, account details, disbursement reference, an item
     * description or retirement note, the reference or title of a bundled fund request, or the amount).
     */
    protected function _apply_search($f)
    {
        $db = $this->db;
        $p  = db_prefix();

        $terms = preg_split('/\s+/', trim((string) ($f['find'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice($terms, 0, 6) as $term) {
            $like  = $db->escape_like_str($term);
            $parts = [];
            foreach (['imp.reference_no', 'imp.title', 'imp.note', 'imp.account_name', 'imp.account_number', 'imp.bank_name', 'imp.disbursement_reference'] as $col) {
                $parts[] = "$col LIKE '%$like%'";
            }
            $parts[] = "CONCAT_WS(' ', s.firstname, s.lastname) LIKE '%$like%'";
            $parts[] = "EXISTS (SELECT 1 FROM {$p}{$this->items_table} ii LEFT JOIN {$p}fund_requests fr ON fr.id = ii.fund_request_id
                WHERE ii.imprest_id = imp.id AND (ii.description LIKE '%$like%' OR ii.retirement_note LIKE '%$like%' OR fr.reference_no LIKE '%$like%' OR fr.title LIKE '%$like%'))";
            $number = str_replace(',', '', $term);
            if (is_numeric($number)) {
                $parts[] = 'imp.total_amount = ' . (float) $number;
            }
            $db->where('(' . implode(' OR ', $parts) . ')', null, false);
        }

        $status = (string) ($f['status'] ?? '');
        if ($status === 'part_accounted') {
            $db->where('imp.status', 'disbursed')->where('imp.amount_accounted >', 0);
        } elseif ($status !== '') {
            $db->where('imp.status', $status);
        }
        if (!empty($f['requested_by'])) {
            $db->where('imp.requested_by', (int) $f['requested_by']);
        }
        if (!empty($f['date_from'])) {
            $db->where('imp.date_created >=', $f['date_from'] . ' 00:00:00');
        }
        if (!empty($f['date_to'])) {
            $db->where('imp.date_created <=', $f['date_to'] . ' 23:59:59');
        }
        if (isset($f['min_amount']) && $f['min_amount'] !== '') {
            $db->where('imp.total_amount >=', (float) $f['min_amount']);
        }
        if (isset($f['max_amount']) && $f['max_amount'] !== '') {
            $db->where('imp.total_amount <=', (float) $f['max_amount']);
        }
    }

    /** People who have sent at least one imprest: for the "Requested by" filter. */
    public function get_requesters()
    {
        return $this->db->query('SELECT DISTINCT s.staffid, s.firstname, s.lastname FROM ' . db_prefix() . $this->table . ' imp JOIN ' . db_prefix() . 'staff s ON s.staffid = imp.requested_by ORDER BY s.firstname, s.lastname')->result();
    }

    public function count_awaiting_my_action($staff_id = null)
    {
        $staff_id = $staff_id ?: get_staff_user_id();
        $count = 0;

        foreach (fund_request_imprest_pending_statuses() as $status) {
            if (!fund_request_is_role_holder(fund_request_imprest_role_for_status($status), $staff_id)) {
                continue;
            }

            $count += (int) $this->db->where('status', $status)
                ->where('requested_by !=', $staff_id)
                ->count_all_results(db_prefix() . $this->table);
        }

        return $count;
    }

    /* =====================================================================
     * WRITES
     * =================================================================== */

    /**
     * $linked_fund_request_ids: raw posted ids from the picker - re-checked
     * server-side against BOTH conditions (still pending_disbursement, not
     * already locked into another active imprest) rather than trusting the
     * form, since a genuine race between two Accountants bundling the same
     * request is possible. $misc_items: raw posted [[description,amount],...].
     */
    public function create($data, $linked_fund_request_ids, $misc_items, $account = [], $attachments_index = 'attachments')
    {
        if (!fund_request_imprest_can_create()) {
            return false;
        }

        $linked_fund_request_ids = array_values(array_unique(array_filter(array_map('intval', (array) $linked_fund_request_ids))));
        $misc_items = $this->_sanitize_misc_items($misc_items);

        $linked_requests = [];
        foreach ($linked_fund_request_ids as $fr_id) {
            $fr = $this->fund_requests_model->get($fr_id);
            if ($fr && $fr->status === 'pending_disbursement' && (float) $fr->amount_paid <= 0 && !fund_request_is_linked_to_active_imprest($fr_id)) {
                $linked_requests[] = $fr;
            }
        }

        if (empty($linked_requests) && empty($misc_items)) {
            return false;
        }

        $total = 0.0;
        foreach ($linked_requests as $fr) {
            $total += (float) $fr->total_amount;
        }
        foreach ($misc_items as $item) {
            $total += (float) $item['amount'];
        }

        $staff_id = get_staff_user_id();

        $this->db->trans_start();

        $this->db->insert(db_prefix() . $this->table, [
            'reference_no'     => 'PENDING',
            'title'            => trim((string) $data['title']),
            'note'             => trim((string) ($data['note'] ?? '')),
            'total_amount'     => $total,
            'amount_accounted' => 0,
            'currency'         => get_base_currency()->id,
            'status'           => 'pending_authorization',
            'requested_by'     => $staff_id,
            'account_name'     => trim((string) ($account['account_name'] ?? '')),
            'account_number'   => trim((string) ($account['account_number'] ?? '')),
            'bank_name'        => trim((string) ($account['bank_name'] ?? '')),
            'bank_code'        => trim((string) ($account['bank_code'] ?? '')),
            'date_created'     => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $this->db->insert_id();
        $reference_no = null;

        if ($id) {
            $reference_no = $this->_generate_reference_no($id);
            $this->db->where('id', $id)->update(db_prefix() . $this->table, ['reference_no' => $reference_no]);

            $order = 0;
            foreach ($linked_requests as $fr) {
                $this->db->insert(db_prefix() . $this->items_table, [
                    'imprest_id'      => $id,
                    'item_type'       => 'linked',
                    'fund_request_id' => $fr->id,
                    'description'     => $fr->title,
                    'amount'          => $fr->total_amount,
                    'item_order'      => $order++,
                    'retired'         => 0,
                    'date_created'    => date('Y-m-d H:i:s'),
                ]);
            }
            foreach ($misc_items as $item) {
                $this->db->insert(db_prefix() . $this->items_table, [
                    'imprest_id'   => $id,
                    'item_type'    => 'misc',
                    'description'  => $item['description'],
                    'amount'       => $item['amount'],
                    'item_order'   => $order++,
                    'retired'      => 0,
                    'date_created' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $this->db->trans_complete();

        if (!$id || !$this->db->trans_status()) {
            return false;
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index);
        }

        $this->_log($id, 'submitted', 'authorization', $reference_no . ' ' . _l('fund_request_imprest_created_success'));

        $imprest = $this->get($id);
        try {
            fund_request_imprest_notify_transition($imprest);
        } catch (\Throwable $th) {
            log_message('error', 'fund_imprest_model::create notify: ' . $th->getMessage());
        }

        return $id;
    }

    public function authorize($id)
    {
        return $this->_transition($id, 'pending_authorization', 'authorized', 'authorization');
    }

    public function disburse($id, $reference, $note = '')
    {
        $imprest = $this->get($id);
        if (!$imprest || !fund_request_imprest_can_act_on($imprest) || $imprest->status !== 'pending_disbursement') {
            return false;
        }

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', 'pending_disbursement')->update(db_prefix() . $this->table, [
            'status'                 => 'disbursed',
            'disbursement_reference' => trim((string) $reference),
            'disbursement_note'      => trim((string) $note),
            'disbursed_at'           => date('Y-m-d H:i:s'),
            'date_updated'           => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'disbursed', 'disbursement', _l('fund_request_status_disbursed'), json_encode([
                'amount'    => (float) $imprest->total_amount,
                'reference' => trim((string) $reference),
            ]));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            fund_request_imprest_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_imprest_model::disburse notify: ' . $th->getMessage());
        }

        return true;
    }

    public function reject($id, $reason)
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            return false;
        }

        $imprest = $this->get($id);
        if (!$imprest || !fund_request_imprest_can_act_on($imprest)) {
            return false;
        }

        $stage = fund_request_imprest_stage_for_status($imprest->status);

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', $imprest->status)->update(db_prefix() . $this->table, [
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

        try {
            fund_request_imprest_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_imprest_model::reject notify: ' . $th->getMessage());
        }

        return true;
    }

    public function cancel($id)
    {
        $imprest = $this->get($id);
        if (!$imprest || !fund_request_imprest_can_cancel($imprest)) {
            return false;
        }

        $this->db->where('id', $id)->where('status', $imprest->status)->update(db_prefix() . $this->table, [
            'status'       => 'cancelled',
            'date_updated' => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'cancelled', fund_request_imprest_stage_for_status($imprest->status), _l('fund_request_cancelled_success'));
        }

        return $affected === 1;
    }

    /**
     * The core new logic. For a 'linked' item this calls straight into
     * Fund_requests_model::disburse() (unmodified) so the underlying fund
     * request's own activity log, PDF signature block and disbursed
     * notification to its original requester all keep working exactly as
     * they do for a directly-disbursed request. For a 'misc' item there is
     * no underlying request to disburse - a mandatory note (there's nothing
     * else to prove the spend) plus an optional receipt is all that's
     * required. amount_accounted is always recomputed from the DB after a
     * successful retirement, never incremented in place, so it can never
     * drift out of sync with the actual retired rows.
     *
     * @param array{note?:string, disbursement_reference?:string} $data
     * @return bool
     */
    public function retire_item($imprest_id, $item_id, $data = [])
    {
        $imprest = $this->get($imprest_id);
        $item = $this->get_item($item_id);

        if (!$imprest || !$item || (int) $item->imprest_id !== (int) $imprest->id || !fund_request_imprest_can_retire_item($imprest, $item)) {
            return false;
        }

        $note = trim((string) ($data['note'] ?? ''));

        if ($item->item_type === 'linked') {
            $reference = trim((string) ($data['disbursement_reference'] ?? ''));
            $disbursement_note = 'Retired via Imprest ' . $imprest->reference_no . ($note !== '' ? ' - ' . $note : '');

            // disburse_via_imprest(), not disburse(): the latter's own
            // fund_request_can_act_on() gate deliberately refuses a request
            // still locked into an active imprest - see that method's
            // docblock in Fund_requests_model.php.
            $ok = $this->fund_requests_model->disburse_via_imprest(
                $item->fund_request_id,
                $reference !== '' ? $reference : $imprest->reference_no,
                $disbursement_note
            );
            if (!$ok) {
                return false;
            }
        } else {
            if ($note === '') {
                return false;
            }
            if (!empty($_FILES['retirement_receipt']['name'])) {
                $this->_store_item_attachment($imprest_id, $item_id, 'retirement_receipt');
            }
        }

        $this->db->where('id', $item_id)->where('retired', 0)->update(db_prefix() . $this->items_table, [
            'retired'         => 1,
            'retired_at'      => date('Y-m-d H:i:s'),
            'retired_by'      => get_staff_user_id(),
            'retirement_note' => $note !== '' ? $note : null,
        ]);
        $affected = $this->db->affected_rows();

        if ($affected !== 1) {
            return false;
        }

        $this->_log($imprest_id, 'item_retired', 'retirement', _l('fund_request_imprest_activity_item_retired') . ': ' . $item->description);

        $this->_recompute_amount_accounted($imprest_id);
        $this->_maybe_close($imprest_id);

        return true;
    }

    /* =====================================================================
     * INTERNALS
     * =================================================================== */

    protected function _transition($id, $expected_status, $action, $stage)
    {
        $imprest = $this->get($id);
        if (!$imprest || !fund_request_imprest_can_act_on($imprest) || $imprest->status !== $expected_status) {
            return false;
        }

        $next_status = fund_request_imprest_next_status($imprest->status);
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
            $this->_log($id, $action, $stage, fund_request_imprest_action_label($action));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            fund_request_imprest_notify_transition($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'fund_imprest_model::_transition notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Always recomputed as SUM(amount) WHERE retired=1 - never incremented
     * in place - so amount_accounted can never drift from the actual set of
     * retired items even under a retry/race.
     */
    protected function _recompute_amount_accounted($imprest_id)
    {
        $row = $this->db->select_sum('amount')
            ->where('imprest_id', (int) $imprest_id)
            ->where('retired', 1)
            ->get(db_prefix() . $this->items_table)->row();

        $accounted = $row && $row->amount !== null ? (float) $row->amount : 0.0;

        $this->db->where('id', (int) $imprest_id)->update(db_prefix() . $this->table, ['amount_accounted' => $accounted]);

        return $accounted;
    }

    /**
     * Closes the imprest once every item is retired - checked by counting
     * remaining unretired rows, not by comparing amount_accounted to
     * total_amount, so it can never close early on a coincidental sum match
     * while an item is still outstanding.
     */
    protected function _maybe_close($imprest_id)
    {
        $remaining = (int) $this->db->where('imprest_id', (int) $imprest_id)->where('retired', 0)->count_all_results(db_prefix() . $this->items_table);
        if ($remaining > 0) {
            return false;
        }

        $imprest = $this->get($imprest_id);
        if (!$imprest || $imprest->status !== 'disbursed') {
            return false;
        }

        $this->db->where('id', $imprest_id)->where('status', 'disbursed')->update(db_prefix() . $this->table, [
            'status'       => 'closed',
            'closed_at'    => date('Y-m-d H:i:s'),
            'date_updated' => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($imprest_id, 'closed', null, _l('fund_request_imprest_status_closed'));

            try {
                fund_request_imprest_notify_closed($this->get($imprest_id));
            } catch (\Throwable $th) {
                log_message('error', 'fund_imprest_model::_maybe_close notify: ' . $th->getMessage());
            }
        }

        return $affected === 1;
    }

    protected function _log($imprest_id, $action, $stage, $description, $additional_data = null)
    {
        $staff_id = get_staff_user_id();

        $this->db->insert(db_prefix() . $this->log_table, [
            'imprest_id'        => $imprest_id,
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

    protected function _staff_designation($staff_id)
    {
        $row = $this->db->select('roles.name')
            ->from(db_prefix() . 'staff s')
            ->join(db_prefix() . 'roles roles', 'roles.roleid = s.role', 'left')
            ->where('s.staffid', $staff_id)
            ->get()->row();

        return $row && $row->name ? $row->name : '';
    }

    protected function _sanitize_misc_items($items)
    {
        $clean = [];
        foreach ((array) $items as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            $raw_amount = str_replace(',', '', (string) ($item['amount'] ?? ''));
            $amount = is_numeric($raw_amount) ? (float) $raw_amount : null;
            if ($description === '' || $amount === null || $amount <= 0) {
                continue;
            }

            $clean[] = ['description' => $description, 'amount' => $amount];
        }

        return $clean;
    }

    protected function _store_attachments($imprest_id, $index_name, $category = 'general')
    {
        $uploaded = fund_request_imprest_handle_attachments($imprest_id, $index_name);
        if (!$uploaded) {
            return;
        }

        $staff_id = get_staff_user_id();
        foreach ($uploaded as $file) {
            $this->db->insert(db_prefix() . $this->attachments_table, [
                'imprest_id'      => $imprest_id,
                'imprest_item_id' => null,
                'file_name'       => $file['file_name'],
                'filetype'        => $file['filetype'],
                'filesize'        => $file['filesize'] ?? null,
                'category'        => $category,
                'uploaded_by'     => $staff_id,
                'date_added'      => date('Y-m-d H:i:s'),
            ]);
        }
    }

    protected function _store_item_attachment($imprest_id, $item_id, $index_name)
    {
        $uploaded = fund_request_imprest_handle_attachments($imprest_id, $index_name);
        if (!$uploaded) {
            return;
        }

        $staff_id = get_staff_user_id();
        foreach ($uploaded as $file) {
            $this->db->insert(db_prefix() . $this->attachments_table, [
                'imprest_id'      => $imprest_id,
                'imprest_item_id' => $item_id,
                'file_name'       => $file['file_name'],
                'filetype'        => $file['filetype'],
                'filesize'        => $file['filesize'] ?? null,
                'category'        => 'retirement',
                'uploaded_by'     => $staff_id,
                'date_added'      => date('Y-m-d H:i:s'),
            ]);
        }
    }

    protected function _generate_reference_no($id)
    {
        return 'IMP-' . date('Y') . '-' . str_pad($id, 5, '0', STR_PAD_LEFT);
    }
}
