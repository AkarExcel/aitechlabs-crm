<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A general "the status changed" FYI notification, sent to everyone with
 * a stake in the request (the requester plus every staff member across
 * all 4 approval roles) who ISN'T already getting a more specific email
 * for the same event - the requester on reject/disburse still gets the
 * more detailed Fund_request_rejected/Fund_request_disbursed instead, and
 * whoever's turn it currently is still gets the more actionable
 * Fund_request_action_required instead. This one exists purely to keep
 * everyone else in the loop, matching the business requirement that the
 * whole chain (requester + operations manager + appointed manager + MD +
 * accountant) should hear about every status change, not just whoever
 * needs to act next.
 */
class Fund_request_status_update extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'fund_request_status_update';

    protected $staff_email;
    protected $fund_request_id;

    public function __construct($staff_email, $fund_request_id)
    {
        parent::__construct();

        $this->staff_email     = $staff_email;
        $this->fund_request_id = $fund_request_id;
    }

    public function build()
    {
        fund_request_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->fund_request_id)
            ->set_merge_fields('fund_request_merge_fields', $this->fund_request_id);
    }
}
