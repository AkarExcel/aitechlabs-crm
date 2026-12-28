<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Class file name and class name must match the email template slug
 * exactly - see Fund_request_imprest_action_required.php's docblock.
 */
class Fund_request_imprest_disbursed extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'fund_request_imprest_disbursed';

    protected $staff_email;
    protected $imprest_id;

    public function __construct($staff_email, $imprest_id)
    {
        parent::__construct();

        $this->staff_email = $staff_email;
        $this->imprest_id  = $imprest_id;
    }

    public function build()
    {
        fund_request_imprest_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->imprest_id)
            ->set_merge_fields('fund_imprest_merge_fields', $this->imprest_id);
    }
}
