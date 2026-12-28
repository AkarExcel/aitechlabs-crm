<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Sop_merge_fields extends App_merge_fields
{
    /**
     * Declares which keys are offered in the "insert merge field" picker
     * in Setup > Email Templates for the 4 sop_* templates - purely a UI
     * convenience for the template editor. Substitution itself (format(),
     * below) works regardless of what's listed here.
     */
    public function build()
    {
        $templates = ['sop_submitted_for_review', 'sop_published', 'sop_acknowledgment_required', 'sop_rejected'];

        $keys = [
            '{sop_title}', '{sop_department}', '{sop_category}', '{sop_status}',
            '{sop_version}', '{sop_author}', '{sop_link}', '{sop_rejection_reason}',
        ];

        $fields = [];
        foreach ($keys as $key) {
            $fields[] = [
                'name'      => ucfirst(trim(str_replace(['{', '}', '_'], ' ', $key))),
                'key'       => $key,
                'available' => [],
                'templates' => $templates,
            ];
        }

        return $fields;
    }

    /**
     * @param int $sop_document_id
     * @return array<string, string>
     */
    public function format($sop_document_id)
    {
        $CI = &get_instance();
        $CI->load->model('sop/sop_documents_model');
        $CI->load->model('departments_model');

        $document = $CI->sop_documents_model->get($sop_document_id);
        if (!$document) {
            return [];
        }

        $category = $CI->sop_documents_model->get_category($document->category_id);
        $department = $CI->departments_model->get($document->department_id);

        return [
            '{sop_title}'             => $document->title,
            '{sop_department}'        => $department ? $department->name : '',
            '{sop_category}'          => $category ? $category->name : '',
            '{sop_status}'            => sop_status_label($document->status),
            '{sop_version}'           => (string) $document->version_number,
            '{sop_author}'            => get_staff_full_name($document->author_id),
            '{sop_link}'              => admin_url('sop/view/' . $document->id),
            '{sop_rejection_reason}'  => (string) $document->rejection_reason,
        ];
    }
}
