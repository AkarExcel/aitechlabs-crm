<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_merge_fields extends App_merge_fields
{
    public function build()
    {
        $avail = ['esignature'];
        return [
            ['name' => 'Document Title', 'key' => '{esignature_document_title}', 'available' => $avail],
            ['name' => 'Document Message', 'key' => '{esignature_document_message}', 'available' => $avail],
            ['name' => 'Sender Name', 'key' => '{esignature_sender_name}', 'available' => $avail],
            ['name' => 'Signer Name', 'key' => '{esignature_signer_name}', 'available' => $avail],
            ['name' => 'Signer Email', 'key' => '{esignature_signer_email}', 'available' => $avail],
            ['name' => 'Recipient Name', 'key' => '{esignature_recipient_name}', 'available' => $avail],
            ['name' => 'Signing Link', 'key' => '{esignature_link}', 'available' => $avail],
            ['name' => 'Expiry Note', 'key' => '{esignature_expiry_note}', 'available' => $avail],
            ['name' => 'Access Code', 'key' => '{esignature_access_code}', 'available' => $avail],
            ['name' => 'Decline Reason', 'key' => '{esignature_decline_reason}', 'available' => $avail],
            ['name' => 'Admin Link', 'key' => '{esignature_admin_link}', 'available' => $avail],
            ['name' => 'Document SHA-256', 'key' => '{esignature_document_hash}', 'available' => $avail],
        ];
    }

    public function format($doc, $signer = null, array $extra = [])
    {
        $this->ci->load->model('staff_model');
        $sender = !empty($doc->created_by) ? $this->ci->staff_model->get($doc->created_by) : null;
        $senderName = $sender ? trim($sender->firstname . ' ' . $sender->lastname) : (string) get_option('companyname');

        $signerArr = is_object($signer) ? (array) $signer : (is_array($signer) ? $signer : []);
        $expiryNote = '';
        if (!empty($doc->expires_at)) {
            $expiryNote = 'This link expires on ' . _dt($doc->expires_at) . '.';
        }

        $rawToken = $extra['raw_token'] ?? '';
        $signLink = $rawToken !== '' ? site_url('esignature/sign/' . $rawToken) : '';

        return [
            '{esignature_document_title}'   => e($doc->title),
            '{esignature_document_message}' => nl2br(e((string) ($doc->message ?? ''))),
            '{esignature_sender_name}'      => e($senderName),
            '{esignature_signer_name}'      => e($signerArr['name'] ?? ''),
            '{esignature_signer_email}'     => e($signerArr['email'] ?? ''),
            '{esignature_recipient_name}'   => e($extra['recipient_name'] ?? ($signerArr['name'] ?? '')),
            '{esignature_link}'             => $signLink,
            '{esignature_expiry_note}'      => e($expiryNote),
            '{esignature_access_code}'      => e($extra['access_code'] ?? ''),
            '{esignature_decline_reason}'   => e($extra['decline_reason'] ?? ($signerArr['decline_reason'] ?? '')),
            '{esignature_admin_link}'       => admin_url('esignature/view/' . (int) $doc->id),
            '{esignature_document_hash}'    => e((string) ($doc->signed_sha256 ?: $doc->original_sha256)),
        ];
    }
}
