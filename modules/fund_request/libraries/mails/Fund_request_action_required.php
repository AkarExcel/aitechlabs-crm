<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Reused for all 4 forward-stage transitions (submitted -> awaits
 * Operations Manager; authorized -> awaits appointed manager; approved ->
 * awaits MD or Accountant; md_approved -> awaits Accountant) via the
 * {fund_request_stage_label} merge field, rather than 4 near-duplicate
 * mail classes/templates.
 */
class Fund_request_action_required extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'fund_request_action_required';

    protected $staff_email;
    protected $fund_request_id;
    protected $stage_label;

    // NOTE: no $staff_id property here, even though the constructor takes
    // one - App_mail_template already declares a PUBLIC $staff_id (with
    // set_staff_id()/get_staff_id() accessors). Redeclaring it here as
    // protected is a real PHP fatal error ("access level must be public,
    // as in class App_mail_template"), caught during testing - it crashed
    // every single action-required send. Just reuse the inherited one via
    // set_staff_id() below instead of shadowing it.

    public function __construct($staff_email, $staff_id, $fund_request_id, $stage_label)
    {
        parent::__construct();

        $this->staff_email     = $staff_email;
        $this->fund_request_id = $fund_request_id;
        $this->stage_label     = $stage_label;

        $this->set_staff_id($staff_id);
    }

    public function build()
    {
        fund_request_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->fund_request_id)
            ->set_merge_fields('staff_merge_fields', $this->get_staff_id())
            ->set_merge_fields('fund_request_merge_fields', $this->fund_request_id, $this->stage_label);
    }
}
