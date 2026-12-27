<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_completed extends App_mail_template
{
    protected $for = 'customer';
    public $slug = 'esignature-completed';
    public $rel_type = 'esignature';

    protected $doc;
    protected $recipientEmail;
    protected $recipientName;
    protected $signedPdfPath;

    public function __construct($doc, string $recipientEmail, string $recipientName, string $signedPdfPath)
    {
        parent::__construct();
        $this->doc            = $doc;
        $this->recipientEmail = $recipientEmail;
        $this->recipientName  = $recipientName;
        $this->signedPdfPath  = $signedPdfPath;
    }

    public function build()
    {
        if (is_file($this->signedPdfPath)) {
            $safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '-', slug_it($this->doc->title ?: 'signed-document'));
            $this->add_attachment([
                'attachment' => $this->signedPdfPath,
                'filename'   => trim($safeName, '-') . '-signed.pdf',
                'type'       => 'application/pdf',
                'read'       => true,
            ]);
        }

        $this->to($this->recipientEmail)
            ->set_rel_id($this->doc->id)
            ->set_merge_fields('esignature_merge_fields', $this->doc, null, ['recipient_name' => $this->recipientName]);
    }
}
