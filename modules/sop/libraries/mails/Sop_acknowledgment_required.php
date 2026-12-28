<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Sop_acknowledgment_required extends App_mail_template
{
    public $rel_type = 'staff';

    protected $for = 'staff';

    public $slug = 'sop_acknowledgment_required';

    protected $staff_email;
    protected $sop_document_id;

    public function __construct($staff_email, $sop_document_id)
    {
        parent::__construct();

        $this->staff_email     = $staff_email;
        $this->sop_document_id = $sop_document_id;
    }

    public function build()
    {
        sop_load_merge_fields_library();

        $this->to($this->staff_email)
            ->set_rel_id($this->sop_document_id)
            ->set_merge_fields('sop_merge_fields', $this->sop_document_id);
    }
}
