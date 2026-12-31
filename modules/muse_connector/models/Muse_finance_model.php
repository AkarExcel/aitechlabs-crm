<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Money, read only. Bank account details are never returned. */
class Muse_finance_model extends App_Model
{
    public const FUND_STATUSES = ['pending_authorization', 'pending_approval', 'pending_md_approval', 'pending_disbursement', 'disbursed', 'rejected', 'cancelled'];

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

    public function fund_requests($status, $page, $per_page)
    {
        $where = [];
        $binds = [];
        if ($status === 'pending') {
            $where[] = "status LIKE 'pending%'";
        } elseif ($status !== null) {
            $where[] = 'status = ?';
            $binds[] = $status;
        }
        $result = $this->page('id, reference_no, title, requested_by, total_amount, amount_paid, currency, status, blocked, date_created', $this->t('fund_requests'), $where, $binds, 'date_created DESC, id DESC', $page, $per_page);
        $result['rows'] = array_map(function ($r) {
            return ['id' => (int) $r->id, 'reference' => $r->reference_no, 'title' => $r->title, 'requested_by' => muse_connector_person($r->requested_by),
                'amount' => (float) $r->total_amount, 'amount_paid' => (float) $r->amount_paid, 'currency' => $r->currency ?: null, 'status' => $r->status,
                'on_hold' => (bool) $r->blocked, 'created_at' => muse_connector_iso($r->date_created)];
        }, $result['rows']);

        return $result;
    }

    /** Payments received on invoices. The CRM keeps no status on a payment, so "status" is that of its invoice. */
    public function payments($since, $status, $page, $per_page)
    {
        $where = [];
        $binds = [];
        if ($since) {
            $where[] = 'p.date >= ?';
            $binds[] = substr($since, 0, 10);
        }
        if ($status !== null) {
            $where[] = 'i.status = ?';
            $binds[] = $status;
        }
        $result = $this->page('p.id, p.amount, p.date, p.paymentmode, p.paymentmethod, p.transactionid, i.clientid, i.status, i.formatted_number, i.prefix, i.number, m.name AS mode_name',
            $this->t('invoicepaymentrecords') . ' p JOIN ' . $this->t('invoices') . ' i ON i.id = p.invoiceid LEFT JOIN ' . $this->t('payment_modes') . " m ON m.id = p.paymentmode AND p.paymentmode REGEXP '^[0-9]+$'",
            $where, $binds, 'p.date DESC, p.id DESC', $page, $per_page);
        $names = muse_connector_client_names(array_map(function ($r) { return (int) $r->clientid; }, $result['rows']));
        $result['rows'] = array_map(function ($r) use ($names) {
            return ['id' => (int) $r->id, 'client' => muse_connector_person($r->clientid, $names), 'amount' => (float) $r->amount,
                'method' => $r->mode_name ?: ($r->paymentmethod ?: ($r->paymentmode ?: null)), 'status' => muse_connector_invoice_status($r->status),
                'paid_at' => $r->date, 'reference' => $r->transactionid ?: null, 'invoice' => $r->formatted_number ?: $r->prefix . $r->number];
        }, $result['rows']);

        return $result;
    }

    public function invoices($status, $client_id, $since, $page, $per_page)
    {
        $where = [];
        $binds = [];
        if ($status !== null) {
            $where[] = 'status = ?';
            $binds[] = $status;
        }
        if ($client_id) {
            $where[] = 'clientid = ?';
            $binds[] = $client_id;
        }
        if ($since) {
            $where[] = 'date >= ?';
            $binds[] = substr($since, 0, 10);
        }
        $result = $this->page('id, formatted_number, prefix, number, clientid, date, duedate, total, status', $this->t('invoices'), $where, $binds, 'date DESC, id DESC', $page, $per_page);
        $paid   = muse_connector_paid(array_map(function ($r) { return (int) $r->id; }, $result['rows']));
        $names  = muse_connector_client_names(array_map(function ($r) { return (int) $r->clientid; }, $result['rows']));
        $result['rows'] = array_map(function ($r) use ($paid, $names) {
            $done = round($paid[(int) $r->id] ?? 0, 2);

            return ['id' => (int) $r->id, 'number' => $r->formatted_number ?: $r->prefix . $r->number, 'client' => muse_connector_person($r->clientid, $names),
                'date' => $r->date, 'due_date' => $r->duedate, 'total' => (float) $r->total, 'paid' => $done,
                'balance' => in_array((int) $r->status, [2, 5], true) ? 0.0 : round(max(0, (float) $r->total - $done), 2), 'status' => muse_connector_invoice_status($r->status)];
        }, $result['rows']);

        return $result;
    }

    /** Where each month's payroll stands. No salaries and no amounts. */
    public function payroll($page, $per_page)
    {
        $result = $this->page('r.*, (SELECT COUNT(*) FROM ' . $this->t('hrm_payroll_run_item') . ' i WHERE i.run_id = r.id) AS people', $this->t('hrm_payroll_run') . ' r', [], [], 'r.month DESC, r.id DESC', $page, $per_page);
        $result['rows'] = array_map(function ($r) {
            $status = $r->status === 'finalized' ? 'approved' : ($r->status === 'submitted' ? 'waiting_for_md' : 'draft');

            return ['id' => (int) $r->id, 'month' => substr((string) $r->month, 0, 7), 'status' => $status, 'staff_count' => (int) $r->people,
                'submitted_at' => muse_connector_iso($r->submitted_at ?? null), 'approved_at' => muse_connector_iso($r->date_finalized)];
        }, $result['rows']);

        return $result;
    }
}
