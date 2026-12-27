<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper(ESIGNATURE_MODULE_NAME . '/esignature');
        $this->load->model('esignature/esignature_model');
        $this->load->model('esignature/esignature_templates_model');
        $this->load->library('esignature/esignature_pdf_service');
        $this->load->library('esignature/esignature_mailer');
    }

    public function index()
    {
        if (!esignature_can_view_any()) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $data['title'] = _l('esignature_documents');
        $this->load->view('esignature/admin/list', $data);
    }

    public function table()
    {
        if (!esignature_can_view_any() || !$this->input->is_ajax_request()) {
            ajax_access_denied();
        }

        $this->app->get_table_data(module_views_path(ESIGNATURE_MODULE_NAME, 'tables/documents'));
    }

    public function create()
    {
        if (!staff_can('create', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $this->load->model('clients_model');
        $this->load->model('projects_model');
        $this->load->model('leads_model');
        $this->load->model('staff_model');

        $data['title']     = _l('esignature_new_document');
        $data['templates'] = $this->esignature_templates_model->get_all(true);
        $data['clients']   = $this->clients_model->get('', [db_prefix() . 'clients.active' => 1]);
        $data['projects']  = $this->db->select('id, name, clientid')->order_by('id', 'DESC')->get(db_prefix() . 'projects')->result_array();
        $data['leads']     = $this->db->select('id, name, company, email')->order_by('id', 'DESC')->get(db_prefix() . 'leads')->result_array();
        $data['staff']     = $this->staff_model->get('', ['active' => 1]);
        $data['prefill_rel_type'] = $this->input->get('rel_type');
        $data['prefill_rel_id']   = $this->input->get('rel_id');

        $this->load->view('esignature/admin/create', $data);
    }

    public function get_relation_contacts_ajax()
    {
        if (!staff_can('create', ESIGNATURE_MODULE_NAME) || !$this->input->is_ajax_request()) {
            ajax_access_denied();
        }

        $relType = $this->input->get('rel_type');
        $relId   = (int) $this->input->get('rel_id');
        $contacts = [];

        if ($relType === 'customer' && $relId > 0) {
            $this->load->model('clients_model');
            foreach ($this->clients_model->get_contacts($relId, ['active' => 1]) as $c) {
                $contacts[] = [
                    'source_type' => 'contact',
                    'contact_id'  => (int) $c['id'],
                    'name'        => trim($c['firstname'] . ' ' . $c['lastname']),
                    'email'       => $c['email'],
                ];
            }
        } elseif ($relType === 'project' && $relId > 0) {
            $this->load->model('projects_model');
            $this->load->model('clients_model');
            $project = $this->projects_model->get($relId);
            if ($project && !empty($project->clientid)) {
                foreach ($this->clients_model->get_contacts($project->clientid, ['active' => 1]) as $c) {
                    $contacts[] = [
                        'source_type' => 'contact',
                        'contact_id'  => (int) $c['id'],
                        'name'        => trim($c['firstname'] . ' ' . $c['lastname']),
                        'email'       => $c['email'],
                    ];
                }
            }
        } elseif ($relType === 'lead' && $relId > 0) {
            $this->load->model('leads_model');
            $lead = $this->leads_model->get($relId);
            if ($lead && !empty($lead->email)) {
                $contacts[] = [
                    'source_type' => 'custom',
                    'contact_id'  => null,
                    'name'        => $lead->name,
                    'email'       => $lead->email,
                ];
            }
        }

        echo json_encode(['contacts' => $contacts]);
    }

    public function store()
    {
        if (!staff_can('create', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if (!$this->input->post()) {
            redirect(admin_url('esignature/create'));
        }

        $title      = trim((string) $this->input->post('title'));
        $subject    = trim((string) $this->input->post('subject'));
        $message    = (string) $this->input->post('message', false);
        $sourceType = (string) $this->input->post('source_type');
        $relType    = $this->input->post('rel_type') ?: null;
        $relId      = $relType ? (int) $this->input->post('rel_id') : null;
        $templateId = (int) $this->input->post('template_id');

        if (!in_array($relType, ['customer', 'project', 'lead'], true) || !$relId) {
            $relType = null;
            $relId   = null;
        }

        // Parse & validate signers (1..10)
        $signerNames   = (array) $this->input->post('signer_name');
        $signerEmails  = (array) $this->input->post('signer_email');
        $signerSources = (array) $this->input->post('signer_source');
        $contactIds    = (array) $this->input->post('signer_contact_id');
        $staffIds      = (array) $this->input->post('signer_staff_id');

        $signers = [];
        for ($i = 0; $i < count($signerNames); $i++) {
            $name  = trim((string) ($signerNames[$i] ?? ''));
            $email = trim((string) ($signerEmails[$i] ?? ''));
            if ($name === '' && $email === '') {
                continue;
            }
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                set_alert('danger', _l('esignature_err_min_signers'));
                redirect(admin_url('esignature/create'));
            }
            $src = in_array($signerSources[$i] ?? 'custom', ['contact', 'staff', 'custom'], true) ? $signerSources[$i] : 'custom';
            $signers[] = [
                'name'        => $name,
                'email'       => $email,
                'source_type' => $src,
                'contact_id'  => $src === 'contact' ? (int) ($contactIds[$i] ?? 0) : null,
                'staff_id'    => $src === 'staff' ? (int) ($staffIds[$i] ?? 0) : null,
            ];
        }

        if (count($signers) < 1) {
            set_alert('danger', _l('esignature_err_min_signers'));
            redirect(admin_url('esignature/create'));
        }
        if (count($signers) > 10) {
            set_alert('danger', _l('esignature_err_max_signers'));
            redirect(admin_url('esignature/create'));
        }

        // Prepare source PDF in a temp path first
        $tmpPdf = TEMP_FOLDER . 'esign_' . bin2hex(random_bytes(8)) . '.pdf';
        $preplacedFields = [];
        $copyTemplatePagesFrom = null;

        if ($sourceType === 'html_template') {
            $tpl = $this->esignature_templates_model->get($templateId);
            if (!$tpl || $tpl->template_type !== 'html') {
                set_alert('danger', 'Selected HTML template was not found.');
                redirect(admin_url('esignature/create'));
            }
            $firstContactId = null;
            foreach ($signers as $s) {
                if (!empty($s['contact_id'])) {
                    $firstContactId = (int) $s['contact_id'];
                    break;
                }
            }
            $resolvedHtml = $this->esignature_templates_model->resolve_merge_fields((string) $tpl->html_content, $relType, $relId, $firstContactId);
            $inspect = $this->esignature_pdf_service->compile_html_to_pdf($resolvedHtml, $tmpPdf, $title ?: $tpl->name);
            if ($title === '') {
                $title = $tpl->name;
            }
        } elseif ($sourceType === 'pdf_template') {
            $tpl = $this->esignature_templates_model->get($templateId);
            $tplPath = $tpl ? esignature_template_dir((int) $tpl->id) . $tpl->pdf_file : '';
            if (!$tpl || $tpl->template_type !== 'pdf' || !is_file($tplPath)) {
                set_alert('danger', 'Selected PDF template was not found.');
                redirect(admin_url('esignature/create'));
            }
            copy($tplPath, $tmpPdf);
            $inspect = [
                'ok'          => true,
                'render_mode' => $tpl->render_mode,
                'page_count'  => (int) $tpl->page_count,
                'sha256'      => hash_file('sha256', $tmpPdf),
            ];
            if ($tpl->render_mode === 'raster_images') {
                $copyTemplatePagesFrom = esignature_template_dir((int) $tpl->id) . 'pages/';
            }
            if (!empty($tpl->fields_layout_json)) {
                $preplacedFields = json_decode($tpl->fields_layout_json, true) ?: [];
            }
            if ($title === '') {
                $title = $tpl->name;
            }
        } else {
            $sourceType = 'upload';
            if (empty($_FILES['pdf_file']['tmp_name']) || !empty($_FILES['pdf_file']['error'])) {
                set_alert('danger', _l('esignature_err_invalid_pdf'));
                redirect(admin_url('esignature/create'));
            }
            $ext = strtolower(pathinfo((string) $_FILES['pdf_file']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                set_alert('danger', _l('esignature_err_invalid_pdf'));
                redirect(admin_url('esignature/create'));
            }
            move_uploaded_file($_FILES['pdf_file']['tmp_name'], $tmpPdf);
            $inspect = $this->esignature_pdf_service->inspect_pdf($tmpPdf);
            if (empty($inspect['ok'])) {
                @unlink($tmpPdf);
                set_alert('danger', $inspect['error'] ?? _l('esignature_err_invalid_pdf'));
                redirect(admin_url('esignature/create'));
            }
            if ($title === '') {
                $title = pathinfo((string) $_FILES['pdf_file']['name'], PATHINFO_FILENAME);
            }
        }

        $expiresAt = trim((string) $this->input->post('expires_at'));
        $expiresSql = null;
        if ($expiresAt !== '') {
            $ts = strtotime(to_sql_date($expiresAt) . ' 23:59:59');
            if ($ts) {
                $expiresSql = date('Y-m-d H:i:s', $ts);
            }
        }

        $docId = $this->esignature_model->create_document([
            'title'                  => $title,
            'subject'                => $subject ?: $title,
            'message'                => $message,
            'source_type'            => $sourceType,
            'template_id'            => $templateId ?: null,
            'rel_type'               => $relType,
            'rel_id'                 => $relId,
            'original_file'          => 'original.pdf',
            'original_sha256'        => $inspect['sha256'],
            'page_count'             => $inspect['page_count'],
            'render_mode'            => $inspect['render_mode'],
            'signing_order_enabled'  => $this->input->post('signing_order_enabled') ? 1 : 0,
            'require_access_code'    => $this->input->post('require_access_code') ? 1 : 0,
            'require_esign_consent'  => $this->input->post('require_esign_consent') ? 1 : 0,
            'expires_at'             => $expiresSql,
            'reminder_interval_days' => (int) $this->input->post('reminder_interval_days'),
        ], $signers, $preplacedFields);

        if (!$docId) {
            @unlink($tmpPdf);
            set_alert('danger', 'Failed to create E-Signature document.');
            redirect(admin_url('esignature/create'));
        }

        $docDir = esignature_doc_dir($docId);
        @mkdir($docDir . 'signatures/', 0755, true);
        @mkdir($docDir . 'pages/', 0755, true);
        @file_put_contents($docDir . 'index.html', '');
        @rename($tmpPdf, $docDir . 'original.pdf');

        if ($copyTemplatePagesFrom && is_dir($copyTemplatePagesFrom)) {
            foreach (glob($copyTemplatePagesFrom . 'page_*.png') as $pg) {
                @copy($pg, $docDir . 'pages/' . basename($pg));
            }
        }

        redirect(admin_url('esignature/design/' . $docId));
    }

    public function design($id)
    {
        $doc = $this->esignature_model->get_document((int) $id);
        if (!$doc || !esignature_can_view_document($doc) || !staff_can('create', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if ($doc->status !== 'draft') {
            redirect(admin_url('esignature/view/' . $doc->id));
        }

        $pagesDir = esignature_doc_dir((int) $doc->id) . 'pages/';
        $needsClientRaster = ($doc->render_mode === 'raster_images' && !is_file($pagesDir . 'page_1.png'));

        $data['title']             = _l('esignature_design_fields') . ' - ' . $doc->title;
        $data['document']          = $doc;
        $data['signers']           = $this->esignature_model->get_signers((int) $doc->id);
        $data['fields']            = $this->esignature_model->get_fields((int) $doc->id);
        $data['colors']            = esignature_signer_colors();
        $data['needsClientRaster'] = $needsClientRaster;
        $data['pdfUrl']            = admin_url('esignature/stream_pdf/' . $doc->id . '/original');

        $this->load->view('esignature/admin/design', $data);
    }

    public function save_raster_page($id)
    {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }
        $doc = $this->esignature_model->get_document((int) $id);
        if (!$doc || !esignature_can_view_document($doc) || !staff_can('create', ESIGNATURE_MODULE_NAME)) {
            ajax_access_denied();
        }

        $pageNumber = (int) $this->input->post('page_number');
        $totalPages = (int) $this->input->post('total_pages');
        $dataUrl    = (string) $this->input->post('image_base64', false);

        if ($pageNumber < 1 || strpos($dataUrl, 'base64,') === false) {
            echo json_encode(['ok' => false, 'error' => 'Invalid page payload.']);
            return;
        }

        $rawB64 = explode('base64,', $dataUrl, 2)[1];
        $bin = base64_decode($rawB64, true);
        if ($bin === false || !@getimagesizefromstring($bin)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid image bytes.']);
            return;
        }

        $im = @imagecreatefromstring($bin);
        if (!$im) {
            echo json_encode(['ok' => false, 'error' => 'Could not parse PNG image.']);
            return;
        }

        $pagesDir = esignature_doc_dir((int) $doc->id) . 'pages/';
        if (!is_dir($pagesDir)) {
            @mkdir($pagesDir, 0755, true);
        }
        imagepng($im, $pagesDir . 'page_' . $pageNumber . '.png', 6);
        imagedestroy($im);

        if ($totalPages > 0 && $totalPages !== (int) $doc->page_count) {
            $this->esignature_model->update_document_meta((int) $doc->id, ['page_count' => $totalPages]);
        }

        echo json_encode(['ok' => true, 'page' => $pageNumber]);
    }

    public function save_design($id)
    {
        if (!$this->input->post()) {
            redirect(admin_url('esignature/design/' . (int) $id));
        }

        $doc = $this->esignature_model->get_document((int) $id);
        if (!$doc || !esignature_can_view_document($doc) || !staff_can('create', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if ($doc->status !== 'draft') {
            redirect(admin_url('esignature/view/' . $doc->id));
        }

        $fieldsJson = (string) $this->input->post('fields_json', false);
        $fields = json_decode($fieldsJson, true);
        if (!is_array($fields)) {
            $fields = [];
        }

        $this->esignature_model->save_fields((int) $doc->id, $fields);

        if ($this->input->post('submit_action') === 'send') {
            $res = $this->esignature_model->activate_and_send((int) $doc->id);
            if (empty($res['ok'])) {
                set_alert('danger', $res['error'] ?? 'Could not send document.');
                redirect(admin_url('esignature/design/' . $doc->id));
            }

            $freshDoc = $this->esignature_model->get_document((int) $doc->id);
            foreach ($res['notify_signers'] as $signer) {
                $this->esignature_mailer->send_sign_request($freshDoc, $signer);
            }

            set_alert('success', 'Document sent for signature.');
            redirect(admin_url('esignature/view/' . $doc->id));
        }

        set_alert('success', 'Draft saved.');
        redirect(admin_url('esignature/view/' . $doc->id));
    }

    public function view($id)
    {
        $doc = $this->esignature_model->get_document((int) $id);
        if (!$doc) {
            show_404();
        }
        if (!esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $signers = $this->esignature_model->get_signers((int) $doc->id);
        foreach ($signers as &$s) {
            $rawToken = $this->esignature_model->decrypt_token($s['token_encrypted'] ?? null);
            $s['signing_url'] = ($rawToken && in_array($s['status'], ['pending', 'opened', 'waiting'], true) && in_array($doc->status, ['sent', 'in_progress'], true))
                ? site_url('esignature/sign/' . $rawToken)
                : null;
        }
        unset($s);

        $data['title']     = $doc->title;
        $data['document']  = $doc;
        $data['signers']   = $signers;
        $data['fields']    = $this->esignature_model->get_fields((int) $doc->id);
        $data['events']    = $this->esignature_model->get_events((int) $doc->id);
        $data['integrity'] = $this->esignature_model->verify_integrity($doc);

        $this->load->view('esignature/admin/view', $data);
    }

    public function remind($docId, $signerId)
    {
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $signer = $this->esignature_model->get_signer((int) $signerId);
        if ($signer && (int) $signer->document_id === (int) $doc->id && in_array($signer->status, ['pending', 'opened'], true) && in_array($doc->status, ['sent', 'in_progress'], true)) {
            $this->esignature_mailer->send_reminder($doc, $signer);
            $staff = get_staff();
            $this->esignature_model->log_event((int) $doc->id, (int) $signer->id, 'reminded', 'staff', get_staff_user_id(), $staff ? ($staff->firstname . ' ' . $staff->lastname) : 'Staff', $staff->email ?? null, ['signer_email' => $signer->email]);
            set_alert('success', 'Reminder sent to ' . e($signer->email));
        }
        redirect(admin_url('esignature/view/' . (int) $docId));
    }

    public function resend_new_link($docId, $signerId)
    {
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if (in_array($doc->status, ['sent', 'in_progress'], true)) {
            $res = $this->esignature_model->regenerate_signer_link((int) $doc->id, (int) $signerId);
            if ($res) {
                $this->esignature_mailer->send_sign_request($doc, $res['signer'], $res['raw_token']);
                set_alert('success', 'A new signing link has been emailed to ' . e($res['signer']->email));
            }
        }
        redirect(admin_url('esignature/view/' . (int) $docId));
    }

    public function cancel($docId)
    {
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if ($this->esignature_model->cancel_document((int) $docId)) {
            set_alert('success', 'Document cancelled. All signing links have been deactivated.');
        }
        redirect(admin_url('esignature/view/' . (int) $docId));
    }

    public function delete($docId)
    {
        if (!staff_can('delete', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $this->esignature_model->delete_document((int) $docId);
        set_alert('success', _l('deleted', _l('esignature')));
        redirect(admin_url('esignature'));
    }

    public function download($docId, $type = 'signed')
    {
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $docDir = esignature_doc_dir((int) $doc->id);
        $target = ($type === 'signed' && !empty($doc->signed_file)) ? $doc->signed_file : $doc->original_file;
        $safePath = esignature_safe_realpath($docDir . $target, $docDir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }

        $this->load->helper('download');
        $downloadName = slug_it($doc->title) . ($type === 'signed' ? '-signed.pdf' : '.pdf');
        force_download($downloadName, file_get_contents($safePath));
    }

    public function stream_pdf($docId, $type = 'original')
    {
        $doc = $this->esignature_model->get_document((int) $docId);
        if (!$doc || !esignature_can_view_document($doc)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $docDir = esignature_doc_dir((int) $doc->id);
        $file = ($type === 'signed' && !empty($doc->signed_file)) ? $doc->signed_file : $doc->original_file;
        $safePath = esignature_safe_realpath($docDir . $file, $docDir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($safePath));
        readfile($safePath);
        exit;
    }

    // ---------------- Templates Management ----------------

    public function templates()
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $data['title']     = _l('esignature_templates');
        $data['templates'] = $this->esignature_templates_model->get_all();
        $this->load->view('esignature/admin/templates', $data);
    }

    public function template($id = null)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }

        $tpl = $id ? $this->esignature_templates_model->get((int) $id) : null;
        if ($id && !$tpl) {
            show_404();
        }

        $data['title']       = $tpl ? _l('esignature_edit_template') : _l('esignature_new_template');
        $data['template']    = $tpl;
        $data['mergeFields'] = $this->esignature_templates_model->available_merge_fields();
        $this->load->view('esignature/admin/template_form', $data);
    }

    public function save_template($id = null)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        if (!$this->input->post()) {
            redirect(admin_url('esignature/templates'));
        }

        $name        = trim((string) $this->input->post('name'));
        $description = (string) $this->input->post('description');
        $type        = $this->input->post('template_type') === 'pdf' ? 'pdf' : 'html';
        $htmlContent = (string) $this->input->post('html_content', false);
        $slotsRaw    = (string) $this->input->post('signer_slots_json', false);
        $slots       = json_decode($slotsRaw, true);
        if (!is_array($slots) || empty($slots)) {
            $slots = [['slot' => 1, 'role' => 'Signer 1']];
        }

        $payload = [
            'name'              => $name ?: 'Untitled Template',
            'description'       => $description,
            'template_type'     => $type,
            'html_content'      => $type === 'html' ? $htmlContent : null,
            'signer_slots_json' => json_encode(array_values($slots)),
            'is_active'         => $this->input->post('is_active') ? 1 : 0,
        ];

        $tplId = $id ? (int) $id : $this->esignature_templates_model->create($payload);
        if ($id) {
            $this->esignature_templates_model->update($tplId, $payload);
        }

        if ($type === 'pdf' && !empty($_FILES['pdf_file']['tmp_name']) && empty($_FILES['pdf_file']['error'])) {
            $tplDir = esignature_template_dir($tplId);
            @mkdir($tplDir . 'pages/', 0755, true);
            @file_put_contents($tplDir . 'index.html', '');
            $dest = $tplDir . 'template.pdf';
            move_uploaded_file($_FILES['pdf_file']['tmp_name'], $dest);
            $inspect = $this->esignature_pdf_service->inspect_pdf($dest);
            if (empty($inspect['ok'])) {
                @unlink($dest);
                set_alert('danger', $inspect['error'] ?? _l('esignature_err_invalid_pdf'));
                redirect(admin_url('esignature/template/' . $tplId));
            }
            $this->esignature_templates_model->update($tplId, [
                'pdf_file'    => 'template.pdf',
                'page_count'  => (int) $inspect['page_count'],
                'render_mode' => $inspect['render_mode'],
            ]);
            redirect(admin_url('esignature/template_design/' . $tplId));
        }

        set_alert('success', 'Template saved.');
        if ($type === 'pdf') {
            redirect(admin_url('esignature/template_design/' . $tplId));
        }
        redirect(admin_url('esignature/templates'));
    }

    public function template_design($id)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $tpl = $this->esignature_templates_model->get((int) $id);
        if (!$tpl || $tpl->template_type !== 'pdf' || empty($tpl->pdf_file)) {
            show_404();
        }

        $pagesDir = esignature_template_dir((int) $tpl->id) . 'pages/';
        $needsClientRaster = ($tpl->render_mode === 'raster_images' && !is_file($pagesDir . 'page_1.png'));
        $slots = json_decode((string) $tpl->signer_slots_json, true) ?: [['slot' => 1, 'role' => 'Signer 1']];
        $fields = json_decode((string) $tpl->fields_layout_json, true) ?: [];

        $data['title']             = 'Template Fields - ' . $tpl->name;
        $data['template']          = $tpl;
        $data['slots']             = $slots;
        $data['fields']            = $fields;
        $data['colors']            = esignature_signer_colors();
        $data['needsClientRaster'] = $needsClientRaster;
        $data['pdfUrl']            = admin_url('esignature/stream_template_pdf/' . $tpl->id);

        $this->load->view('esignature/admin/template_design', $data);
    }

    public function save_template_raster_page($id)
    {
        if (!$this->input->is_ajax_request() || !staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            ajax_access_denied();
        }
        $tpl = $this->esignature_templates_model->get((int) $id);
        if (!$tpl) {
            echo json_encode(['ok' => false]);
            return;
        }
        $pageNumber = (int) $this->input->post('page_number');
        $totalPages = (int) $this->input->post('total_pages');
        $dataUrl    = (string) $this->input->post('image_base64', false);
        if ($pageNumber < 1 || strpos($dataUrl, 'base64,') === false) {
            echo json_encode(['ok' => false]);
            return;
        }
        $bin = base64_decode(explode('base64,', $dataUrl, 2)[1], true);
        if ($bin === false || !@getimagesizefromstring($bin)) {
            echo json_encode(['ok' => false]);
            return;
        }
        $im = @imagecreatefromstring($bin);
        if (!$im) {
            echo json_encode(['ok' => false]);
            return;
        }
        $pagesDir = esignature_template_dir((int) $tpl->id) . 'pages/';
        @mkdir($pagesDir, 0755, true);
        imagepng($im, $pagesDir . 'page_' . $pageNumber . '.png', 6);
        imagedestroy($im);
        if ($totalPages > 0) {
            $this->esignature_templates_model->update((int) $tpl->id, ['page_count' => $totalPages]);
        }
        echo json_encode(['ok' => true]);
    }

    public function save_template_design($id)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $tpl = $this->esignature_templates_model->get((int) $id);
        if (!$tpl) {
            show_404();
        }
        $fields = json_decode((string) $this->input->post('fields_json', false), true);
        if (!is_array($fields)) {
            $fields = [];
        }
        $this->esignature_templates_model->update((int) $tpl->id, [
            'fields_layout_json' => json_encode($fields),
        ]);
        set_alert('success', 'Template fields saved.');
        redirect(admin_url('esignature/templates'));
    }

    public function stream_template_pdf($id)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME) && !staff_can('create', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $tpl = $this->esignature_templates_model->get((int) $id);
        if (!$tpl || empty($tpl->pdf_file)) {
            show_404();
        }
        $dir = esignature_template_dir((int) $tpl->id);
        $safePath = esignature_safe_realpath($dir . $tpl->pdf_file, $dir);
        if (!$safePath || !is_file($safePath)) {
            show_404();
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($safePath));
        readfile($safePath);
        exit;
    }

    public function delete_template($id)
    {
        if (!staff_can('templates', ESIGNATURE_MODULE_NAME)) {
            access_denied(ESIGNATURE_MODULE_NAME);
        }
        $this->esignature_templates_model->delete((int) $id);
        set_alert('success', _l('deleted', _l('esignature_templates')));
        redirect(admin_url('esignature/templates'));
    }
}
