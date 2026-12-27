<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_access_code extends App_mail_template
{
    protected $for = 'customer';
    public $slug = 'esignature-access-code';
    public $rel_type = 'esignature';

    protected $doc;
    protected $signer;
    protected $code;

    public function __construct($doc, $signer, string $code)
    {
        parent::__construct();
        $this->doc    = $doc;
        $this->signer = is_object($signer) ? (array) $signer : $signer;
        $this->code   = $code;
    }

    public function build()
    {
        $this->to($this->signer['email'])
            ->set_rel_id($this->doc->id)
            ->set_merge_fields('esignature_merge_fields', $this->doc, $this->signer, ['access_code' => $this->code]);
    }
}
