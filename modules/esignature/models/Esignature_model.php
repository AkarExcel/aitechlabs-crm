<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_model extends App_Model
{
    private string $tableDocs;
    private string $tableSigners;
    private string $tableFields;
    private string $tableEvents;

    public function __construct()
    {
        parent::__construct();
        $this->tableDocs    = db_prefix() . 'esignature_documents';
        $this->tableSigners = db_prefix() . 'esignature_signers';
        $this->tableFields  = db_prefix() . 'esignature_fields';
        $this->tableEvents  = db_prefix() . 'esignature_events';
    }

    private function encryption_key(): string
    {
        $appKey = (string) $this->config->item('encryption_key');
        if ($appKey === '') {
            $appKey = APPPATH . FCPATH . 'esignature';
        }
        return hash('sha256', $appKey . '|esignature_token_v1', true);
    }

    public function encrypt_token(string $rawToken): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($rawToken, $nonce, $this->encryption_key());
        return base64_encode($nonce . $cipher);
    }

    public function decrypt_token(?string $encoded): ?string
    {
        if (empty($encoded)) {
            return null;
        }
        $bin = base64_decode($encoded, true);
        if ($bin === false || strlen($bin) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->encryption_key());
        return $plain === false ? null : $plain;
    }

    public function generate_token_pair(): array
    {
        $raw = bin2hex(random_bytes(32));
        return [
            'raw'       => $raw,
            'hash'      => hash('sha256', $raw),
            'encrypted' => $this->encrypt_token($raw),
        ];
    }

    public function get_document(int $id)
    {
        return $this->db->where('id', $id)->get($this->tableDocs)->row();
    }

    public function get_documents_by_relation(string $relType, int $relId): array
    {
        $this->db->where('rel_type', $relType);
        $this->db->where('rel_id', $relId);
        if (!staff_can('view', ESIGNATURE_MODULE_NAME) && !is_admin()) {
            $this->db->where('created_by', (int) get_staff_user_id());
        }
        $this->db->order_by('id', 'DESC');
        return $this->db->get($this->tableDocs)->result_array();
    }

    public function get_signers(int $documentId): array
    {
        return $this->db
            ->where('document_id', $documentId)
            ->order_by('signer_order', 'ASC')
            ->order_by('id', 'ASC')
            ->get($this->tableSigners)
            ->result_array();
    }

    public function get_signer(int $signerId)
    {
        return $this->db->where('id', $signerId)->get($this->tableSigners)->row();
    }

    public function get_signer_by_token(string $rawToken)
    {
        if ($rawToken === '' || !ctype_xdigit($rawToken)) {
            return null;
        }
        $hash = hash('sha256', $rawToken);
        return $this->db->where('token_hash', $hash)->get($this->tableSigners)->row();
    }

    public function get_fields(int $documentId, ?int $signerId = null): array
    {
        $this->db->where('document_id', $documentId);
        if ($signerId !== null) {
            $this->db->where('signer_id', $signerId);
        }
        $this->db->order_by('page_number', 'ASC')->order_by('id', 'ASC');
        return $this->db->get($this->tableFields)->result_array();
    }

    public function get_events(int $documentId): array
    {
        return $this->db
            ->where('document_id', $documentId)
            ->order_by('created_at', 'ASC')
            ->order_by('id', 'ASC')
            ->get($this->tableEvents)
            ->result_array();
    }

    public function create_document(array $docData, array $signersInput, array $preplacedFields = []): int
    {
        $this->db->trans_start();

        $now = date('Y-m-d H:i:s');
        $docInsert = [
            'title'                  => trim($docData['title']),
            'subject'                => trim($docData['subject'] ?: $docData['title']),
            'message'                => $docData['message'] ?? null,
            'status'                 => 'draft',
            'source_type'            => $docData['source_type'] ?? 'upload',
            'template_id'            => !empty($docData['template_id']) ? (int) $docData['template_id'] : null,
            'rel_type'               => !empty($docData['rel_type']) ? $docData['rel_type'] : null,
            'rel_id'                 => !empty($docData['rel_id']) ? (int) $docData['rel_id'] : null,
            'original_file'          => $docData['original_file'],
            'original_sha256'        => $docData['original_sha256'],
            'page_count'             => (int) ($docData['page_count'] ?? 1),
            'render_mode'            => $docData['render_mode'] ?? 'fpdi_vector',
            'signing_order_enabled'  => !empty($docData['signing_order_enabled']) ? 1 : 0,
            'require_access_code'    => !empty($docData['require_access_code']) ? 1 : 0,
            'require_esign_consent'  => !empty($docData['require_esign_consent']) ? 1 : 0,
            'expires_at'             => !empty($docData['expires_at']) ? $docData['expires_at'] : null,
            'reminder_interval_days' => !empty($docData['reminder_interval_days']) ? (int) $docData['reminder_interval_days'] : null,
            'created_by'             => (int) get_staff_user_id(),
            'created_at'             => $now,
            'updated_at'             => $now,
        ];

        $this->db->insert($this->tableDocs, $docInsert);
        $docId = (int) $this->db->insert_id();

        $slotToSignerId = [];
        $order = 1;
        foreach ($signersInput as $s) {
            if ($order > 10) {
                break;
            }
            $pair = $this->generate_token_pair();
            $this->db->insert($this->tableSigners, [
                'document_id'     => $docId,
                'signer_order'    => $order,
                'source_type'     => $s['source_type'] ?? 'custom',
                'contact_id'      => !empty($s['contact_id']) ? (int) $s['contact_id'] : null,
                'staff_id'        => !empty($s['staff_id']) ? (int) $s['staff_id'] : null,
                'name'            => trim($s['name']),
                'email'           => trim($s['email']),
                'status'          => 'waiting',
                'token_hash'      => $pair['hash'],
                'token_encrypted' => $pair['encrypted'],
            ]);
            $slotToSignerId[$order] = (int) $this->db->insert_id();
            $order++;
        }

        if (!empty($preplacedFields)) {
            foreach ($preplacedFields as $f) {
                $slot = (int) ($f['slot'] ?? 1);
                $signerId = $slotToSignerId[$slot] ?? reset($slotToSignerId);
                if (!$signerId) {
                    continue;
                }
                $this->db->insert($this->tableFields, [
                    'document_id' => $docId,
                    'signer_id'   => $signerId,
                    'field_type'  => $f['field_type'],
                    'page_number' => max(1, (int) $f['page_number']),
                    'x_pct'       => (float) $f['x_pct'],
                    'y_pct'       => (float) $f['y_pct'],
                    'w_pct'       => (float) $f['w_pct'],
                    'h_pct'       => (float) $f['h_pct'],
                    'required'    => !empty($f['required']) ? 1 : 0,
                    'label'       => $f['label'] ?? null,
                ]);
            }
        }

        $staff = get_staff();
        $this->log_event($docId, null, 'created', 'staff', get_staff_user_id(), $staff ? ($staff->firstname . ' ' . $staff->lastname) : 'Staff', $staff->email ?? null);

        $this->db->trans_complete();
        return $this->db->trans_status() ? $docId : 0;
    }

    public function update_document_meta(int $docId, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return (bool) $this->db->where('id', $docId)->update($this->tableDocs, $data);
    }

    public function save_fields(int $docId, array $fields): bool
    {
        $validTypes = ['signature', 'initials', 'date', 'name', 'text', 'checkbox'];
        $signers = $this->get_signers($docId);
        $validSignerIds = array_map('intval', array_column($signers, 'id'));

        $this->db->trans_start();
        $this->db->where('document_id', $docId)->delete($this->tableFields);

        foreach ($fields as $f) {
            $type = $f['field_type'] ?? '';
            $signerId = (int) ($f['signer_id'] ?? 0);
            if (!in_array($type, $validTypes, true) || !in_array($signerId, $validSignerIds, true)) {
                continue;
            }
            $x = max(0.0, min(99.0, (float) ($f['x_pct'] ?? 0)));
            $y = max(0.0, min(99.0, (float) ($f['y_pct'] ?? 0)));
            $w = max(2.0, min(100.0 - $x, (float) ($f['w_pct'] ?? 15)));
            $h = max(1.5, min(100.0 - $y, (float) ($f['h_pct'] ?? 5)));

            $this->db->insert($this->tableFields, [
                'document_id' => $docId,
                'signer_id'   => $signerId,
                'field_type'  => $type,
                'page_number' => max(1, (int) ($f['page_number'] ?? 1)),
                'x_pct'       => round($x, 4),
                'y_pct'       => round($y, 4),
                'w_pct'       => round($w, 4),
                'h_pct'       => round($h, 4),
                'required'    => !empty($f['required']) ? 1 : 0,
                'label'       => isset($f['label']) ? mb_substr(trim((string) $f['label']), 0, 120) : null,
            ]);
        }

        $this->update_document_meta($docId, []);
        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    public function activate_and_send(int $docId): array
    {
        $doc = $this->get_document($docId);
        if (!$doc || !in_array($doc->status, ['draft', 'sent'], true)) {
            return ['ok' => false, 'error' => 'Invalid document state.'];
        }

        $fields = $this->get_fields($docId);
        if (empty($fields)) {
            return ['ok' => false, 'error' => _l('esignature_err_no_fields')];
        }

        $signers = $this->get_signers($docId);
        if (empty($signers)) {
            return ['ok' => false, 'error' => _l('esignature_err_min_signers')];
        }

        $now = date('Y-m-d H:i:s');
        $toNotify = [];

        $this->db->trans_start();
        foreach ($signers as $idx => $s) {
            $activate = ((int) $doc->signing_order_enabled === 0) || ($idx === 0);
            if ($activate) {
                $this->db->where('id', $s['id'])->update($this->tableSigners, ['status' => 'pending']);
                $s['status'] = 'pending';
                $toNotify[] = $s;
            }
        }

        $this->db->where('id', $docId)->update($this->tableDocs, [
            'status'     => 'sent',
            'sent_at'    => $now,
            'updated_at' => $now,
        ]);

        $staff = get_staff();
        $this->log_event(
            $docId,
            null,
            'sent',
            'staff',
            get_staff_user_id(),
            $staff ? ($staff->firstname . ' ' . $staff->lastname) : 'Staff',
            $staff->email ?? null,
            ['signing_order' => (bool) $doc->signing_order_enabled, 'signer_count' => count($signers)]
        );
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return ['ok' => false, 'error' => 'Database error while sending.'];
        }

        return ['ok' => true, 'notify_signers' => $toNotify];
    }

    public function regenerate_signer_link(int $docId, int $signerId): ?array
    {
        $signer = $this->get_signer($signerId);
        if (!$signer || (int) $signer->document_id !== $docId || in_array($signer->status, ['signed', 'declined'], true)) {
            return null;
        }

        $pair = $this->generate_token_pair();
        $newStatus = $signer->status === 'waiting' ? 'waiting' : 'pending';

        $this->db->where('id', $signerId)->update($this->tableSigners, [
            'status'               => $newStatus,
            'token_hash'           => $pair['hash'],
            'token_encrypted'      => $pair['encrypted'],
            'access_code_hash'     => null,
            'access_code_sent_at'  => null,
            'access_code_attempts' => 0,
            'is_locked'            => 0,
        ]);

        $staff = get_staff();
        $this->log_event(
            $docId,
            $signerId,
            'link_regenerated',
            'staff',
            get_staff_user_id(),
            $staff ? ($staff->firstname . ' ' . $staff->lastname) : 'Staff',
            $staff->email ?? null,
            ['signer_email' => $signer->email]
        );

        return ['signer' => $this->get_signer($signerId), 'raw_token' => $pair['raw']];
    }

    public function cancel_document(int $docId): bool
    {
        $doc = $this->get_document($docId);
        if (!$doc || in_array($doc->status, ['completed', 'cancelled', 'declined'], true)) {
            return false;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->trans_start();
        $this->db->where('id', $docId)->update($this->tableDocs, [
            'status'       => 'cancelled',
            'cancelled_at' => $now,
            'updated_at'   => $now,
        ]);

        $this->db->where('document_id', $docId)
            ->where_in('status', ['waiting', 'pending', 'opened'])
            ->update($this->tableSigners, [
                'token_hash'      => null,
                'token_encrypted' => null,
            ]);

        $staff = get_staff();
        $this->log_event($docId, null, 'cancelled', 'staff', get_staff_user_id(), $staff ? ($staff->firstname . ' ' . $staff->lastname) : 'Staff', $staff->email ?? null);
        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    public function delete_document(int $docId): bool
    {
        $doc = $this->get_document($docId);
        if (!$doc) {
            return false;
        }

        $this->db->trans_start();
        $this->db->where('document_id', $docId)->delete($this->tableEvents);
        $this->db->where('document_id', $docId)->delete($this->tableFields);
        $this->db->where('document_id', $docId)->delete($this->tableSigners);
        $this->db->where('id', $docId)->delete($this->tableDocs);
        $this->db->trans_complete();

        if ($this->db->trans_status()) {
            $dir = esignature_doc_dir($docId);
            if (is_dir($dir)) {
                delete_dir($dir);
            }
            return true;
        }

        return false;
    }

    public function record_signer_opened($doc, $signer): void
    {
        if (!empty($signer->opened_at)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $update = ['opened_at' => $now];
        if ($signer->status === 'pending') {
            $update['status'] = 'opened';
        }
        $this->db->where('id', $signer->id)->update($this->tableSigners, $update);
        $this->log_event((int) $doc->id, (int) $signer->id, 'opened', 'signer', (int) $signer->id, $signer->name, $signer->email);
    }

    public function advance_or_complete(int $docId): array
    {
        $doc = $this->get_document($docId);
        $signers = $this->get_signers($docId);
        $now = date('Y-m-d H:i:s');

        $nextWaiting = null;
        $hasActive = false;

        foreach ($signers as $s) {
            if (in_array($s['status'], ['pending', 'opened'], true)) {
                $hasActive = true;
            } elseif ($s['status'] === 'waiting' && $nextWaiting === null) {
                $nextWaiting = $s;
            }
        }

        if ((int) $doc->signing_order_enabled === 1 && !$hasActive && $nextWaiting !== null) {
            $this->db->where('id', $nextWaiting['id'])->update($this->tableSigners, ['status' => 'pending']);
            $this->db->where('id', $docId)->update($this->tableDocs, [
                'status'     => 'in_progress',
                'updated_at' => $now,
            ]);
            $nextWaiting['status'] = 'pending';
            return ['completed' => false, 'next_signer' => $nextWaiting];
        }

        if ($hasActive || $nextWaiting !== null) {
            $this->db->where('id', $docId)->update($this->tableDocs, [
                'status'     => 'in_progress',
                'updated_at' => $now,
            ]);
            return ['completed' => false, 'next_signer' => null];
        }

        $this->db->where('id', $docId)->update($this->tableDocs, [
            'status'       => 'completed',
            'completed_at' => $now,
            'updated_at'   => $now,
        ]);

        return ['completed' => true, 'next_signer' => null];
    }

    public function mark_declined(int $docId, $signer, string $reason): bool
    {
        $now = date('Y-m-d H:i:s');
        $ip = $this->input ? $this->input->ip_address() : null;
        $ua = $this->input ? mb_substr((string) $this->input->user_agent(), 0, 512) : null;

        $this->db->trans_start();
        $this->db->where('id', $signer->id)->update($this->tableSigners, [
            'status'         => 'declined',
            'declined_at'    => $now,
            'decline_reason' => $reason,
            'ip_address'     => $ip,
            'user_agent'     => $ua,
        ]);

        $this->db->where('id', $docId)->update($this->tableDocs, [
            'status'     => 'declined',
            'updated_at' => $now,
        ]);

        $this->db->where('document_id', $docId)
            ->where_in('status', ['waiting', 'pending', 'opened'])
            ->update($this->tableSigners, [
                'token_hash'      => null,
                'token_encrypted' => null,
            ]);

        $this->log_event($docId, (int) $signer->id, 'declined', 'signer', (int) $signer->id, $signer->name, $signer->email, ['reason' => $reason]);
        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    public function verify_integrity($doc): array
    {
        $docDir = esignature_doc_dir((int) $doc->id);
        $origPath = $docDir . $doc->original_file;
        $origExists = is_file($origPath);
        $origOk = $origExists && hash_equals((string) $doc->original_sha256, hash_file('sha256', $origPath));

        $signedOk = null;
        $signedExists = null;
        if (!empty($doc->signed_file) && !empty($doc->signed_sha256)) {
            $signedPath = $docDir . $doc->signed_file;
            $signedExists = is_file($signedPath);
            $signedOk = $signedExists && hash_equals((string) $doc->signed_sha256, hash_file('sha256', $signedPath));
        }

        $tampered = (!$origOk) || ($signedOk === false);

        return [
            'original_exists' => $origExists,
            'original_ok'     => $origOk,
            'signed_exists'   => $signedExists,
            'signed_ok'       => $signedOk,
            'tampered'        => $tampered,
        ];
    }

    public function log_event(
        int $documentId,
        ?int $signerId,
        string $eventType,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $actorEmail = null,
        array $metadata = []
    ): void {
        $ip = $this->input ? $this->input->ip_address() : null;
        $ua = $this->input ? mb_substr((string) $this->input->user_agent(), 0, 512) : null;

        $this->db->insert($this->tableEvents, [
            'document_id'   => $documentId,
            'signer_id'     => $signerId,
            'event_type'    => $eventType,
            'actor_type'    => $actorType,
            'actor_id'      => $actorId,
            'actor_name'    => $actorName,
            'actor_email'   => $actorEmail,
            'ip_address'    => $ip ?: null,
            'user_agent'    => $ua ?: null,
            'metadata_json' => !empty($metadata) ? json_encode($metadata) : null,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }
}
