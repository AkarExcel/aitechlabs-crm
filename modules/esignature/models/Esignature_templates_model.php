<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_templates_model extends App_Model
{
    private string $table;

    public function __construct()
    {
        parent::__construct();
        $this->table = db_prefix() . 'esignature_templates';
    }

    public function get_all(bool $activeOnly = false): array
    {
        if ($activeOnly) {
            $this->db->where('is_active', 1);
        }
        return $this->db->order_by('id', 'DESC')->get($this->table)->result_array();
    }

    public function get(int $id)
    {
        return $this->db->where('id', $id)->get($this->table)->row();
    }

    public function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $insert = [
            'name'               => trim($data['name']),
            'description'        => $data['description'] ?? null,
            'template_type'      => $data['template_type'] === 'pdf' ? 'pdf' : 'html',
            'html_content'       => $data['html_content'] ?? null,
            'pdf_file'           => $data['pdf_file'] ?? null,
            'page_count'         => (int) ($data['page_count'] ?? 0),
            'render_mode'        => $data['render_mode'] ?? 'fpdi_vector',
            'signer_slots_json'  => $data['signer_slots_json'] ?? null,
            'fields_layout_json' => $data['fields_layout_json'] ?? null,
            'is_active'          => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
            'created_by'         => (int) get_staff_user_id(),
            'created_at'         => $now,
            'updated_at'         => $now,
        ];

        $this->db->insert($this->table, $insert);
        return (int) $this->db->insert_id();
    }

    public function update(int $id, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return (bool) $this->db->where('id', $id)->update($this->table, $data);
    }

    public function delete(int $id): bool
    {
        $tpl = $this->get($id);
        if (!$tpl) {
            return false;
        }
        $ok = (bool) $this->db->where('id', $id)->delete($this->table);
        if ($ok) {
            $dir = esignature_template_dir($id);
            if (is_dir($dir)) {
                delete_dir($dir);
            }
        }
        return $ok;
    }

    public function available_merge_fields(): array
    {
        return [
            '{company}'           => 'Customer Company Name',
            '{contact_name}'      => 'Contact Full Name',
            '{contact_firstname}' => 'Contact First Name',
            '{contact_lastname}'  => 'Contact Last Name',
            '{contact_email}'     => 'Contact Email',
            '{contact_phone}'     => 'Contact Phone',
            '{client_address}'    => 'Customer Address',
            '{client_city}'       => 'Customer City',
            '{client_state}'      => 'Customer State',
            '{client_zip}'        => 'Customer Postal/ZIP',
            '{client_country}'    => 'Customer Country',
            '{client_vat}'        => 'Customer VAT Number',
            '{project_name}'      => 'Project Name',
            '{project_start}'     => 'Project Start Date',
            '{project_deadline}'  => 'Project Deadline',
            '{lead_name}'         => 'Lead Name',
            '{lead_company}'      => 'Lead Company',
            '{lead_email}'        => 'Lead Email',
            '{lead_phone}'        => 'Lead Phone',
            '{staff_name}'        => 'Sender Staff Full Name',
            '{staff_email}'       => 'Sender Staff Email',
            '{companyname}'       => 'Your CRM Company Name',
            '{today}'             => 'Today\'s Date (formatted)',
            '{current_year}'      => 'Current Year',
        ];
    }

    public function resolve_merge_fields(string $html, ?string $relType, ?int $relId, ?int $contactId = null): string
    {
        $map = [
            '{company}'           => '',
            '{contact_name}'      => '',
            '{contact_firstname}' => '',
            '{contact_lastname}'  => '',
            '{contact_email}'     => '',
            '{contact_phone}'     => '',
            '{client_address}'    => '',
            '{client_city}'       => '',
            '{client_state}'      => '',
            '{client_zip}'        => '',
            '{client_country}'    => '',
            '{client_vat}'        => '',
            '{project_name}'      => '',
            '{project_start}'     => '',
            '{project_deadline}'  => '',
            '{lead_name}'         => '',
            '{lead_company}'      => '',
            '{lead_email}'        => '',
            '{lead_phone}'        => '',
            '{staff_name}'        => '',
            '{staff_email}'       => '',
            '{companyname}'       => (string) get_option('companyname'),
            '{today}'             => _d(date('Y-m-d')),
            '{current_year}'      => date('Y'),
        ];

        $staff = get_staff();
        if ($staff) {
            $map['{staff_name}']  = trim($staff->firstname . ' ' . $staff->lastname);
            $map['{staff_email}'] = (string) $staff->email;
        }

        $clientId = null;
        if ($relType === 'customer' && $relId) {
            $clientId = $relId;
        } elseif ($relType === 'project' && $relId) {
            $this->load->model('projects_model');
            $project = $this->projects_model->get($relId);
            if ($project) {
                $map['{project_name}']     = (string) $project->name;
                $map['{project_start}']    = $project->start_date ? _d($project->start_date) : '';
                $map['{project_deadline}'] = $project->deadline ? _d($project->deadline) : '';
                $clientId = (int) $project->clientid;
            }
        } elseif ($relType === 'lead' && $relId) {
            $this->load->model('leads_model');
            $lead = $this->leads_model->get($relId);
            if ($lead) {
                $map['{lead_name}']    = (string) $lead->name;
                $map['{lead_company}'] = (string) ($lead->company ?? '');
                $map['{lead_email}']   = (string) ($lead->email ?? '');
                $map['{lead_phone}']   = (string) ($lead->phonenumber ?? '');
                $map['{company}']      = (string) ($lead->company ?: $lead->name);
                $map['{contact_name}'] = (string) $lead->name;
                $map['{contact_email}'] = (string) ($lead->email ?? '');
                $map['{contact_phone}'] = (string) ($lead->phonenumber ?? '');
            }
        }

        if ($clientId) {
            $this->load->model('clients_model');
            $client = $this->clients_model->get($clientId);
            if ($client) {
                $map['{company}']        = (string) $client->company;
                $map['{client_address}'] = (string) $client->address;
                $map['{client_city}']    = (string) $client->city;
                $map['{client_state}']   = (string) $client->state;
                $map['{client_zip}']     = (string) $client->zip;
                $map['{client_vat}']     = (string) ($client->vat ?? '');
                if (!empty($client->country)) {
                    $country = get_country($client->country);
                    $map['{client_country}'] = $country ? (string) $country->short_name : '';
                }

                $contact = null;
                if ($contactId) {
                    $contact = $this->clients_model->get_contact($contactId);
                }
                if (!$contact) {
                    $primaryId = get_primary_contact_user_id($clientId);
                    if ($primaryId) {
                        $contact = $this->clients_model->get_contact($primaryId);
                    }
                }
                if ($contact) {
                    $map['{contact_firstname}'] = (string) $contact->firstname;
                    $map['{contact_lastname}']  = (string) $contact->lastname;
                    $map['{contact_name}']      = trim($contact->firstname . ' ' . $contact->lastname);
                    $map['{contact_email}']     = (string) $contact->email;
                    $map['{contact_phone}']     = (string) ($contact->phonenumber ?? '');
                }
            }
        }

        $safeMap = array_map(static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'), $map);
        return strtr($html, $safeMap);
    }
}
