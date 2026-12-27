<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_declined extends App_mail_template
{
    protected $for = 'staff';
    public $slug = 'esignature-declined';
    public $rel_type = 'esignature';

    protected $doc;
    protected $signer;
    protected $senderEmail;
    protected $reason;

    public function __construct($doc, $signer, string $senderEmail, string $reason)
    {
        parent::__construct();
        $this->doc         = $doc;
        $this->signer      = is_object($signer) ? (array) $signer : $signer;
        $this->senderEmail = $senderEmail;
        $this->reason      = $reason;
    }

    public function build()
    {
        $this->to($this->senderEmail)
            ->set_rel_id($this->doc->id)
            ->set_merge_fields('esignature_merge_fields', $this->doc, $this->signer, ['decline_reason' => $this->reason]);
    }
}
