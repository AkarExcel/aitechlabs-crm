<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/../core/Muse_api_controller.php';

/** /muse_connector/api/v1/finance: read only, and only with finance:read. */
class Api_v1_finance extends Muse_api_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('muse_connector/muse_finance_model');
    }

    protected function rules()
    {
        $read = ['group' => 'finance', 'verbs' => ['GET' => 'finance:read']];

        return ['fund_requests' => $read, 'payments' => $read, 'invoices' => $read, 'payroll' => $read];
    }

    private function invoice_status()
    {
        $names  = [1 => 'unpaid', 2 => 'paid', 3 => 'partially_paid', 4 => 'overdue', 5 => 'cancelled', 6 => 'draft'];
        $status = $this->choice_param('status', array_values($names), null);

        return $status === null ? null : array_search($status, $names, true);
    }

    protected function fund_requests()
    {
        $this->need_module('fund_request', 'fund_requests', 'fund requests');
        list($page, $per_page) = $this->paging();
        $status = $this->choice_param('status', array_merge(['pending'], Muse_finance_model::FUND_STATUSES), null);
        $result = $this->muse_finance_model->fund_requests($status, $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function payments()
    {
        list($page, $per_page) = $this->paging();
        $result = $this->muse_finance_model->payments($this->date_param('since'), $this->invoice_status(), $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function invoices()
    {
        list($page, $per_page) = $this->paging();
        $result = $this->muse_finance_model->invoices($this->invoice_status(), $this->int_param('client_id', 0, 1, PHP_INT_MAX), $this->date_param('since'), $page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }

    protected function payroll()
    {
        $this->need_module('hrm', 'hrm_payroll_run', 'payroll');
        list($page, $per_page) = $this->paging();
        $result = $this->muse_finance_model->payroll($page, $per_page);
        $this->paginated($result['rows'], $result['total'], $page, $per_page);
    }
}
