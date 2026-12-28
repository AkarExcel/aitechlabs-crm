<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Class file name and class name must match the email template slug
 * exactly (Perfex's send_mail_template() derives the mail class from the
 * slug, capitalized) - confirmed the hard way: naming this file/class
 * Fund_imprest_action_required.php (dropping "_request") threw "Mail Class
 * Does Not Exists" the first time an imprest was submitted, in local
 * testing.
 */
class Fund_request_imprest_action_required extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'fund_request_imprest_action_required';

    protected $staff_email;
    protected $imprest_id;
    protected $stage_label;

    // NOTE: no $staff_id property here - App_mail_template already declares
    // a PUBLIC $staff_id with set_staff_id()/get_staff_id() accessors.
    // Redeclaring it as protected is a PHP fatal error (see
    // Fund_request_action_required.php's identical comment, confirmed
    // during that module's own testing).
    public function __construct($staff_email, $staff_id, $imprest_id, $stage_label)
    {
        parent::__construct();

        $this->staff_email = $staff_email;
        $this->imprest_id  = $imprest_id;
        $this->stage_label = $stage_label;

        $this->set_staff_id($staff_id);
    }

    public function build()
    {
        fund_request_imprest_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->imprest_id)
            ->set_merge_fields('staff_merge_fields', $this->get_staff_id())
            ->set_merge_fields('fund_imprest_merge_fields', $this->imprest_id, $this->stage_label);
    }
}
