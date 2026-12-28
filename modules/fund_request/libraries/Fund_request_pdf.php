<?php

defined('BASEPATH') or exit('No direct script access allowed');

include_once(APPPATH . 'libraries/pdf/App_pdf.php');

/**
 * Renders the fund request as a PDF mimicking the company's paper "Funds
 * Requisition Form" - same 4 numbered sections, itemized cost table, and
 * 5-column signature block. Modeled on modules/hrm/libraries/Payslip_pdf.php,
 * the proven recipe for a brand-new module PDF that doesn't extend any of
 * Perfex's 5 core document PDF classes.
 */
class Fund_request_pdf extends App_pdf
{
    protected $request;
    protected $items;
    protected $signatures;

    public function __construct($request, $items, $signatures, $tag = '')
    {
        parent::__construct();

        $this->tag        = $tag;
        $this->request     = $request;
        $this->items       = $items;
        $this->signatures  = $signatures;
    }

    public function prepare()
    {
        $this->SetTitle(_l('fund_request_form_title') . ' - ' . $this->request->reference_no);

        $this->set_view_vars([
            'request'    => $this->request,
            'items'      => $this->items,
            'signatures' => $this->signatures,
            'currency'   => get_currency($this->request->currency),
        ]);

        return $this->build();
    }

    protected function type()
    {
        return 'fund_request';
    }

    protected function file_path()
    {
        return __DIR__ . '/../views/pdf/fund_request_pdf.php';
    }
}
