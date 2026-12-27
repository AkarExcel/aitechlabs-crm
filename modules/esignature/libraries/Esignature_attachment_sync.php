<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_attachment_sync
{
    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
    }

    public function copy_signed_pdf_to_relation($document, string $signedPdfPath): ?int
    {
        if (empty($document->rel_type) || empty($document->rel_id) || !is_file($signedPdfPath)) {
            return null;
        }

        $relType = $document->rel_type;
        $relId   = (int) $document->rel_id;
        $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', slug_it($document->title ?: 'signed-document'));
        $targetOriginalName = trim($safeBase, '-') . '-signed.pdf';

        if ($relType === 'customer') {
            $destDir = get_upload_path_by_type('customer') . $relId . '/';
            _maybe_create_upload_path($destDir);
            $filename = unique_filename($destDir, $targetOriginalName);
            if (!@copy($signedPdfPath, $destDir . $filename)) {
                return null;
            }
            $this->ci->load->model('misc_model');
            $fileId = $this->ci->misc_model->add_attachment_to_database($relId, 'customer', [[
                'file_name' => $filename,
                'filetype'  => 'application/pdf',
                'staffid'   => (int) $document->created_by,
            ]]);
            return $fileId ? (int) $fileId : null;
        }

        if ($relType === 'lead') {
            $destDir = get_upload_path_by_type('lead') . $relId . '/';
            _maybe_create_upload_path($destDir);
            $filename = unique_filename($destDir, $targetOriginalName);
            if (!@copy($signedPdfPath, $destDir . $filename)) {
                return null;
            }
            $this->ci->load->model('leads_model');
            $this->ci->leads_model->add_attachment_to_database($relId, [[
                'file_name' => $filename,
                'filetype'  => 'application/pdf',
                'staffid'   => (int) $document->created_by,
            ]]);
            return (int) $this->ci->db->insert_id() ?: null;
        }

        if ($relType === 'project') {
            $destDir = get_upload_path_by_type('project') . $relId . '/';
            _maybe_create_upload_path($destDir);
            $originalName = unique_filename($destDir, $targetOriginalName);
            $hashedName = app_generate_hash() . '.pdf';
            if (!@copy($signedPdfPath, $destDir . $hashedName)) {
                return null;
            }
            $this->ci->db->insert(db_prefix() . 'project_files', [
                'project_id'          => $relId,
                'file_name'           => $hashedName,
                'original_file_name'  => $originalName,
                'filetype'            => 'application/pdf',
                'dateadded'           => date('Y-m-d H:i:s'),
                'staffid'             => (int) $document->created_by,
                'contact_id'          => 0,
                'subject'             => $originalName,
                'visible_to_customer' => 1,
            ]);
            return (int) $this->ci->db->insert_id() ?: null;
        }

        return null;
    }
}
