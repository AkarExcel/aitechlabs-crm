<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_mailer
{
    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ci->load->model('esignature/esignature_model');
    }

    public function send_sign_request($doc, $signer, ?string $rawToken = null): bool
    {
        $signerArr = is_object($signer) ? (array) $signer : $signer;
        $token = $rawToken ?: $this->ci->esignature_model->decrypt_token($signerArr['token_encrypted'] ?? null);
        if (!$token) {
            return false;
        }
        return (bool) send_mail_template('esignature_sign_request', ESIGNATURE_MODULE_NAME, $doc, $signerArr, $token);
    }

    public function send_reminder($doc, $signer): bool
    {
        $signerArr = is_object($signer) ? (array) $signer : $signer;
        $token = $this->ci->esignature_model->decrypt_token($signerArr['token_encrypted'] ?? null);
        if (!$token) {
            return false;
        }
        return (bool) send_mail_template('esignature_reminder', ESIGNATURE_MODULE_NAME, $doc, $signerArr, $token);
    }

    public function send_access_code($doc, $signer, string $code): bool
    {
        return (bool) send_mail_template('esignature_access_code', ESIGNATURE_MODULE_NAME, $doc, $signer, $code);
    }

    public function send_declined_notice($doc, $signer, string $reason): bool
    {
        $this->ci->load->model('staff_model');
        $sender = $this->ci->staff_model->get($doc->created_by);
        if (!$sender || empty($sender->email)) {
            return false;
        }
        return (bool) send_mail_template('esignature_declined', ESIGNATURE_MODULE_NAME, $doc, $signer, $sender->email, $reason);
    }

    public function send_completed_copies($doc, array $signers, string $signedPdfPath): void
    {
        $sentEmails = [];

        foreach ($signers as $s) {
            $email = strtolower(trim((string) $s['email']));
            if ($email === '' || isset($sentEmails[$email])) {
                continue;
            }
            $sentEmails[$email] = true;
            send_mail_template('esignature_completed', ESIGNATURE_MODULE_NAME, $doc, $s['email'], $s['name'], $signedPdfPath);
        }

        $this->ci->load->model('staff_model');
        $sender = $this->ci->staff_model->get($doc->created_by);
        if ($sender && !empty($sender->email)) {
            $senderEmail = strtolower(trim($sender->email));
            if (!isset($sentEmails[$senderEmail])) {
                send_mail_template(
                    'esignature_completed',
                    ESIGNATURE_MODULE_NAME,
                    $doc,
                    $sender->email,
                    trim($sender->firstname . ' ' . $sender->lastname),
                    $signedPdfPath
                );
            }
        }
    }
}
