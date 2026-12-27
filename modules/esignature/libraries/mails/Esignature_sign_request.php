<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_sign_request extends App_mail_template
{
    protected $for = 'customer';
    public $slug = 'esignature-sign-request';
    public $rel_type = 'esignature';

    protected $doc;
    protected $signer;
    protected $rawToken;

    public function __construct($doc, $signer, string $rawToken)
    {
        parent::__construct();
        $this->doc      = $doc;
        $this->signer   = is_object($signer) ? (array) $signer : $signer;
        $this->rawToken = $rawToken;
    }

    public function build()
    {
        $this->to($this->signer['email'])
            ->set_rel_id($this->doc->id)
            ->set_merge_fields('esignature_merge_fields', $this->doc, $this->signer, ['raw_token' => $this->rawToken]);
    }
}
