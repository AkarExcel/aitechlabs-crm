<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Sign extends ClientsController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper(ESIGNATURE_MODULE_NAME . '/esignature');
        $this->load->model('esignature/esignature_model');
        $this->load->library('esignature/esignature_pdf_service');
        $this->load->library('esignature/esignature_mailer');
        $this->load->library('esignature/esignature_attachment_sync');

        $this->disableNavigation()->disableSubMenu();
        no_index_customers_area();
    }

    private function access_session_key($doc, $signer): string
    {
        return 'esign_otp_' . (int) $doc->id . '_' . (int) $signer->id . '_' . substr((string) $signer->token_hash, 0, 16);
    }

    private function is_otp_verified($doc, $signer): bool
    {
        if ((int) $doc->require_access_code !== 1) {
            return true;
        }
        return $this->session->userdata($this->access_session_key($doc, $signer)) === true;
    }

    private function resolve_context(string $rawToken, bool $allowCompleted = false): array
    {
        $signer = $this->esignature_model->get_signer_by_token($rawToken);
        if (!$signer) {
            return ['state' => 'invalid'];
        }

        $doc = $this->esignature_model->get_document((int) $signer->document_id);
        if (!$doc) {
            return ['state' => 'invalid'];
        }

        // Enforce expiry on access
        if (in_array($doc->status, ['sent', 'in_progress'], true) && !empty($doc->expires_at) && strtotime($doc->expires_at) <= time()) {
            $this->esignature_model->update_document_meta((int) $doc->id, ['status' => 'expired']);
            $this->esignature_model->log_event((int) $doc->id, null, 'expired', 'system');
            $doc->status = 'expired';
        }

        if ($doc->status === 'completed' && $allowCompleted && $signer->status === 'signed') {
            return ['state' => 'completed', 'doc' => $doc, 'signer' => $signer];
        }

        if ($doc->status === 'completed' && $signer->status === 'signed') {
            return ['state' => 'completed', 'doc' => $doc, 'signer' => $signer];
        }

        if (!in_array($doc->status, ['sent', 'in_progress'], true)) {
            return ['state' => 'inactive', 'doc' => $doc, 'signer' => $signer];
        }

        if ($signer->status === 'signed') {
            return ['state' => 'already_signed', 'doc' => $doc, 'signer' => $signer];
        }

        if ($signer->status === 'declined') {
            return ['state' => 'inactive', 'doc' => $doc, 'signer' => $signer];
        }

        if ($signer->status === 'waiting') {
            return ['state' => 'waiting_turn', 'doc' => $doc, 'signer' => $signer];
        }

        if ((int) $signer->is_locked === 1) {
            return ['state' => 'locked', 'doc' => $doc, 'signer' => $signer];
        }

        return ['state' => 'active', 'doc' => $doc, 'signer' => $signer];
    }

    public function index($rawToken = '')
    {
        $ctx = $this->resolve_context((string) $rawToken, true);

        if ($ctx['state'] === 'invalid' || $ctx['state'] === 'inactive') {
            $this->render_public('public/status_message', [
                'title'   => _l('esignature_public_title'),
                'heading' => 'Link Unavailable',
                'message' => _l('esignature_err_link_invalid'),
                'type'    => 'danger',
            ]);
            return;
        }

        $doc    = $ctx['doc'];
        $signer = $ctx['signer'];

        if ($ctx['state'] === 'waiting_turn') {
            $this->render_public('public/status_message', [
                'title'   => $doc->title,
                'heading' => 'Waiting for Previous Signer',
                'message' => _l('esignature_err_wait_turn'),
                'type'    => 'info',
            ]);
            return;
        }

        if ($ctx['state'] === 'locked') {
            $this->render_public('public/status_message', [
                'title'   => $doc->title,
                'heading' => 'Link Locked',
                'message' => _l('esignature_err_locked'),
                'type'    => 'danger',
            ]);
            return;
        }

        if ($ctx['state'] === 'already_signed' || $ctx['state'] === 'completed') {
            $downloadUrl = ($doc->status === 'completed' && !empty($doc->signed_file))
                ? site_url('esignature/sign/' . $rawToken . '/download')
                : null;
            $this->render_public('public/status_message', [
                'title'       => $doc->title,
                'heading'     => _l('esignature_msg_signed_done'),
                'message'     => $downloadUrl ? 'All signers have finished. You can download the final signed PDF with the audit certificate below.' : 'Your signature has been saved. You will receive the completed PDF by email once all other signers finish.',
                'type'        => 'success',
                'downloadUrl' => $downloadUrl,
            ]);
            return;
        }

        if (!$this->is_otp_verified($doc, $signer)) {
            $this->render_public('public/access_code', [
                'title'     => $doc->title,
                'document'  => $doc,
                'signer'    => $signer,
                'rawToken'  => $rawToken,
                'attempts'  => (int) $signer->access_code_attempts,
                'codeSent'  => !empty($signer->access_code_sent_at),
            ]);
            return;
        }

        $this->esignature_model->record_signer_opened($doc, $signer);

        $allFields = $this->esignature_model->get_fields((int) $doc->id);
        $signers   = $this->esignature_model->get_signers((int) $doc->id);
        $signerStatusMap = [];
        foreach ($signers as $s) {
            $signerStatusMap[(int) $s['id']] = $s['status'];
        }

        $visibleFields = [];
        foreach ($allFields as $f) {
            $fSid = (int) $f['signer_id'];
            if ($fSid === (int) $signer->id) {
                $f['is_mine'] = true;
                $visibleFields[] = $f;
            } elseif (($signerStatusMap[$fSid] ?? '') === 'signed') {
                $f['is_mine'] = false;
                $visibleFields[] = $f;
            }
        }

        $this->app_scripts->theme('signature-pad', 'assets/plugins/signature-pad/signature_pad.min.js');
        if ($doc->render_mode !== 'raster_images') {
            $this->app_scripts->theme('esignature-pdfjs', module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/vendor/pdfjs/pdf.min.js'));
        }
        $this->app_scripts->theme('esignature-signer', module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/js/signer.js'));

        $this->render_public('public/sign', [
            'title'     => $doc->title,
            'document'  => $doc,
            'signer'    => $signer,
            'rawToken'  => $rawToken,
            'fields'    => $visibleFields,
            'pdfUrl'    => site_url('esignature/sign/' . $rawToken . '/pdf'),
            'pageBase'  => site_url('esignature/sign/' . $rawToken . '/page'),
            'todayDate' => _d(date('Y-m-d')),
        ]);
    }

    public function send_code($rawToken = '')
    {
        if (!$this->input->post()) {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active') {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $doc    = $ctx['doc'];
        $signer = $ctx['signer'];

        // 30-second resend cooldown
        if (!empty($signer->access_code_sent_at) && (time() - strtotime($signer->access_code_sent_at)) < 30) {
            set_alert('warning', 'A code was just sent. Please wait 30 seconds before requesting another.');
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $code = (string) random_int(100000, 999999);
        $this->db->where('id', $signer->id)->update(db_prefix() . 'esignature_signers', [
            'access_code_hash'    => password_hash($code, PASSWORD_DEFAULT),
            'access_code_sent_at' => date('Y-m-d H:i:s'),
        ]);

        $this->esignature_mailer->send_access_code($doc, $signer, $code);
        $this->esignature_model->log_event((int) $doc->id, (int) $signer->id, 'access_code_sent', 'signer', (int) $signer->id, $signer->name, $signer->email);

        set_alert('success', 'A 6-digit access code has been sent to ' . e($signer->email));
        redirect(site_url('esignature/sign/' . $rawToken));
    }

    public function verify_code($rawToken = '')
    {
        if (!$this->input->post()) {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active') {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $doc    = $ctx['doc'];
        $signer = $ctx['signer'];
        $code   = trim((string) $this->input->post('access_code'));

        if (!empty($signer->access_code_hash) && password_verify($code, (string) $signer->access_code_hash)) {
            $this->db->where('id', $signer->id)->update(db_prefix() . 'esignature_signers', [
                'access_code_hash'     => null,
                'access_code_attempts' => 0,
            ]);
            $this->session->set_userdata($this->access_session_key($doc, $signer), true);
            $this->esignature_model->log_event((int) $doc->id, (int) $signer->id, 'access_code_verified', 'signer', (int) $signer->id, $signer->name, $signer->email);
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $attempts = (int) $signer->access_code_attempts + 1;
        $locked   = $attempts >= 5 ? 1 : 0;

        $this->db->where('id', $signer->id)->update(db_prefix() . 'esignature_signers', [
            'access_code_attempts' => $attempts,
            'is_locked'            => $locked,
        ]);

        $this->esignature_model->log_event(
            (int) $doc->id,
            (int) $signer->id,
            $locked ? 'access_code_locked' : 'access_code_failed',
            'signer',
            (int) $signer->id,
            $signer->name,
            $signer->email,
            ['attempts' => $attempts]
        );

        set_alert('danger', $locked ? _l('esignature_err_locked') : 'Incorrect access code. Attempt ' . $attempts . ' of 5.');
        redirect(site_url('esignature/sign/' . $rawToken));
    }

    public function pdf($rawToken = '')
    {
        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active' || !$this->is_otp_verified($ctx['doc'], $ctx['signer'])) {
            show_404();
        }
        $doc = $ctx['doc'];
        $docDir = esignature_doc_dir((int) $doc->id);
        $safePath = esignature_safe_realpath($docDir . $doc->original_file, $docDir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($safePath));
        readfile($safePath);
        exit;
    }

    public function page($rawToken = '', $pageNumber = 1)
    {
        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active' || !$this->is_otp_verified($ctx['doc'], $ctx['signer'])) {
            show_404();
        }
        $doc = $ctx['doc'];
        $docDir = esignature_doc_dir((int) $doc->id);
        $safePath = esignature_safe_realpath($docDir . 'pages/page_' . (int) $pageNumber . '.png', $docDir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($safePath));
        readfile($safePath);
        exit;
    }

    public function download($rawToken = '')
    {
        $ctx = $this->resolve_context((string) $rawToken, true);
        if ($ctx['state'] !== 'completed') {
            show_404();
        }
        $doc = $ctx['doc'];
        $docDir = esignature_doc_dir((int) $doc->id);
        $safePath = esignature_safe_realpath($docDir . $doc->signed_file, $docDir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }
        $this->load->helper('download');
        force_download(slug_it($doc->title) . '-signed.pdf', file_get_contents($safePath));
    }

    public function submit($rawToken = '')
    {
        if (!$this->input->post()) {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active' || !$this->is_otp_verified($ctx['doc'], $ctx['signer'])) {
            set_alert('danger', _l('esignature_err_link_invalid'));
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $doc    = $ctx['doc'];
        $signer = $ctx['signer'];

        if ((int) $doc->require_esign_consent === 1 && $this->input->post('agree_electronic') !== '1') {
            set_alert('danger', 'Please tick the electronic signature agreement checkbox before finishing.');
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $fieldsInput = (array) $this->input->post('fields', false);
        $myFields    = $this->esignature_model->get_fields((int) $doc->id, (int) $signer->id);

        $docDir = esignature_doc_dir((int) $doc->id);
        $sigDir = $docDir . 'signatures/';
        if (!is_dir($sigDir)) {
            @mkdir($sigDir, 0755, true);
        }

        $now = date('Y-m-d H:i:s');
        $todayFormatted = _d(date('Y-m-d'));
        $fieldUpdates = [];
        $primarySigRel = null;

        foreach ($myFields as $f) {
            $fid  = (int) $f['id'];
            $type = $f['field_type'];
            $rawVal = $fieldsInput[$fid] ?? '';

            if ($type === 'date') {
                $fieldUpdates[$fid] = $todayFormatted;
                continue;
            }

            if ($type === 'checkbox') {
                $checked = ($rawVal === '1' || $rawVal === 'on' || $rawVal === 'true');
                if ((int) $f['required'] === 1 && !$checked) {
                    set_alert('danger', 'Please check all required checkboxes.');
                    redirect(site_url('esignature/sign/' . $rawToken));
                }
                $fieldUpdates[$fid] = $checked ? '1' : '0';
                continue;
            }

            if ($type === 'signature' || $type === 'initials') {
                $rawStr = trim((string) $rawVal);
                if ($rawStr === '') {
                    if ((int) $f['required'] === 1) {
                        set_alert('danger', 'Please complete all required signature and initials fields.');
                        redirect(site_url('esignature/sign/' . $rawToken));
                    }
                    continue;
                }
                $relPath = $this->save_sanitized_signature_png($rawStr, $sigDir, 'sig_' . $signer->id . '_' . $fid . '.png');
                if (!$relPath) {
                    set_alert('danger', 'Invalid signature image submitted.');
                    redirect(site_url('esignature/sign/' . $rawToken));
                }
                $fieldUpdates[$fid] = 'signatures/' . $relPath;
                if ($primarySigRel === null || $type === 'signature') {
                    $primarySigRel = 'signatures/' . $relPath;
                }
                continue;
            }

            // name / text
            $textVal = trim(strip_tags((string) $rawVal));
            if ((int) $f['required'] === 1 && $textVal === '') {
                set_alert('danger', 'Please fill in all required text and name fields.');
                redirect(site_url('esignature/sign/' . $rawToken));
            }
            $fieldUpdates[$fid] = mb_substr($textVal, 0, 500);
        }

        $ip = $this->input->ip_address();
        $ua = mb_substr((string) $this->input->user_agent(), 0, 512);

        $this->db->trans_start();
        foreach ($fieldUpdates as $fid => $val) {
            $this->db->where('id', $fid)->where('signer_id', $signer->id)->update(db_prefix() . 'esignature_fields', [
                'value'     => $val,
                'filled_at' => $now,
            ]);
        }

        $this->db->where('id', $signer->id)->update(db_prefix() . 'esignature_signers', [
            'status'               => 'signed',
            'signed_at'            => $now,
            'consent_agreed_at'    => (int) $doc->require_esign_consent === 1 ? $now : null,
            'ip_address'           => $ip,
            'user_agent'           => $ua,
            'signature_image_path' => $primarySigRel,
        ]);

        $this->esignature_model->log_event((int) $doc->id, (int) $signer->id, 'signed', 'signer', (int) $signer->id, $signer->name, $signer->email);
        $transition = $this->esignature_model->advance_or_complete((int) $doc->id);
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            set_alert('danger', 'Could not save signature. Please try again.');
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        if (!empty($transition['next_signer'])) {
            $freshDoc = $this->esignature_model->get_document((int) $doc->id);
            $this->esignature_mailer->send_sign_request($freshDoc, $transition['next_signer']);
        }

        if (!empty($transition['completed'])) {
            $freshDoc   = $this->esignature_model->get_document((int) $doc->id);
            $allSigners = $this->esignature_model->get_signers((int) $doc->id);
            $allFields  = $this->esignature_model->get_fields((int) $doc->id);
            $this->esignature_model->log_event((int) $doc->id, null, 'completed', 'system');
            $allEvents  = $this->esignature_model->get_events((int) $doc->id);

            $pdfRes = $this->esignature_pdf_service->generate_signed_pdf($freshDoc, $allSigners, $allFields, $allEvents);
            $this->esignature_model->update_document_meta((int) $doc->id, [
                'signed_file'   => $pdfRes['signed_file'],
                'signed_sha256' => $pdfRes['signed_sha256'],
            ]);
            $freshDoc->signed_file   = $pdfRes['signed_file'];
            $freshDoc->signed_sha256 = $pdfRes['signed_sha256'];

            $this->esignature_mailer->send_completed_copies($freshDoc, $allSigners, $pdfRes['signed_path']);

            $relFileId = $this->esignature_attachment_sync->copy_signed_pdf_to_relation($freshDoc, $pdfRes['signed_path']);
            if ($relFileId) {
                $this->esignature_model->update_document_meta((int) $doc->id, ['rel_file_id' => $relFileId]);
                $this->esignature_model->log_event((int) $doc->id, null, 'copied_to_rel', 'system', null, null, null, ['rel_type' => $freshDoc->rel_type, 'rel_id' => $freshDoc->rel_id, 'file_id' => $relFileId]);
            }
        }

        redirect(site_url('esignature/sign/' . $rawToken));
    }

    public function decline($rawToken = '')
    {
        if (!$this->input->post()) {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $ctx = $this->resolve_context((string) $rawToken);
        if ($ctx['state'] !== 'active' || !$this->is_otp_verified($ctx['doc'], $ctx['signer'])) {
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $reason = trim(strip_tags((string) $this->input->post('decline_reason')));
        if ($reason === '') {
            set_alert('danger', 'Please provide a reason for declining.');
            redirect(site_url('esignature/sign/' . $rawToken));
        }

        $doc    = $ctx['doc'];
        $signer = $ctx['signer'];
        $this->esignature_model->mark_declined((int) $doc->id, $signer, mb_substr($reason, 0, 1000));
        $this->esignature_mailer->send_declined_notice($doc, $signer, $reason);

        $this->render_public('public/status_message', [
            'title'   => $doc->title,
            'heading' => _l('esignature_msg_declined_done'),
            'message' => 'The sender has been notified of your decision.',
            'type'    => 'warning',
        ]);
    }

    private function save_sanitized_signature_png(string $dataUrlOrBase64, string $sigDir, string $filename): ?string
    {
        $b64 = strpos($dataUrlOrBase64, 'base64,') !== false
            ? explode('base64,', $dataUrlOrBase64, 2)[1]
            : $dataUrlOrBase64;
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) > 2 * 1024 * 1024) {
            return null;
        }
        $info = @getimagesizefromstring($bin);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return null;
        }
        $src = @imagecreatefromstring($bin);
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
        imagefilledrectangle($dst, 0, 0, $w, $h, $transparent);
        imagealphablending($dst, true);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);

        $targetPath = $sigDir . $filename;
        $ok = imagepng($dst, $targetPath, 6);
        imagedestroy($src);
        imagedestroy($dst);

        return $ok ? $filename : null;
    }

    private function render_public(string $view, array $data): void
    {
        $this->app_css->theme('esignature-css', module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/css/esignature.css'));
        $this->data($data);
        $this->title($data['title'] ?? _l('esignature'));
        $this->view($view);
        $this->layout();
    }
}
