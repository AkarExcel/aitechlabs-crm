<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Fund_request_comment_added extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'fund_request_comment_added';

    protected $staff_email;
    protected $fund_request_id;
    protected $comment_text;
    protected $commenter_name;

    public function __construct($staff_email, $fund_request_id, $comment_text, $commenter_name)
    {
        parent::__construct();

        $this->staff_email     = $staff_email;
        $this->fund_request_id = $fund_request_id;
        $this->comment_text    = $comment_text;
        $this->commenter_name  = $commenter_name;
    }

    public function build()
    {
        fund_request_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->fund_request_id)
            ->set_merge_fields('fund_request_merge_fields', $this->fund_request_id, '', $this->comment_text, $this->commenter_name);
    }
}
