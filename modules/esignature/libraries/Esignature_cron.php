<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Esignature_cron
{
    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ci->load->model('esignature/esignature_model');
        $this->ci->load->library('esignature/esignature_mailer');
    }

    public function run($manually = false): void
    {
        $tableDocs    = db_prefix() . 'esignature_documents';
        $tableSigners = db_prefix() . 'esignature_signers';

        if (!$this->ci->db->table_exists($tableDocs)) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        // 1. Expire documents past expires_at
        $expiredDocs = $this->ci->db
            ->where_in('status', ['sent', 'in_progress'])
            ->where('expires_at IS NOT NULL', null, false)
            ->where('expires_at <=', $now)
            ->get($tableDocs)
            ->result();

        foreach ($expiredDocs as $doc) {
            $this->ci->db->where('id', $doc->id)->update($tableDocs, [
                'status'     => 'expired',
                'updated_at' => $now,
            ]);
            $this->ci->db->where('document_id', $doc->id)
                ->where_in('status', ['waiting', 'pending', 'opened'])
                ->update($tableSigners, [
                    'token_hash'      => null,
                    'token_encrypted' => null,
                ]);
            $this->ci->esignature_model->log_event((int) $doc->id, null, 'expired', 'cron', null, 'Cron Job');
        }

        // 2. Send automatic N-day reminders
        $reminderDocs = $this->ci->db
            ->where_in('status', ['sent', 'in_progress'])
            ->where('reminder_interval_days >', 0)
            ->get($tableDocs)
            ->result();

        foreach ($reminderDocs as $doc) {
            $intervalSec = (int) $doc->reminder_interval_days * 86400;
            $baseline = $doc->last_reminder_at ?: $doc->sent_at;
            if (!$baseline || (strtotime($baseline) + $intervalSec) > time()) {
                continue;
            }

            $signers = $this->ci->db
                ->where('document_id', $doc->id)
                ->where_in('status', ['pending', 'opened'])
                ->where('is_locked', 0)
                ->get($tableSigners)
                ->result_array();

            $sentAny = false;
            foreach ($signers as $signer) {
                if ($this->ci->esignature_mailer->send_reminder($doc, $signer)) {
                    $sentAny = true;
                    $this->ci->esignature_model->log_event(
                        (int) $doc->id,
                        (int) $signer['id'],
                        'reminded',
                        'cron',
                        null,
                        'Cron Job',
                        $signer['email']
                    );
                }
            }

            if ($sentAny) {
                $this->ci->db->where('id', $doc->id)->update($tableDocs, [
                    'last_reminder_at' => $now,
                    'updated_at'       => $now,
                ]);
            }
        }
    }
}
