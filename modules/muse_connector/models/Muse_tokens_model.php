<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Tokens, the rate limit and the audit log. Only the SHA-256 of a token is ever stored. */
class Muse_tokens_model extends App_Model
{
    public static function hash($token)
    {
        return hash('sha256', (string) $token);
    }

    private function t($name)
    {
        return db_prefix() . $name;
    }

    /** @return string the token, which cannot be read again afterwards */
    public function create($name, array $scopes, $staff_id)
    {
        $token  = 'muse_' . bin2hex(random_bytes(32));
        $scopes = array_values(array_intersect(array_keys(muse_connector_scopes()), $scopes));
        $this->db->insert($this->t('muse_api_tokens'), [
            'name'       => mb_substr(trim($name) !== '' ? trim($name) : 'muse-agent', 0, 100),
            'token_hash' => self::hash($token),
            'scopes'     => implode(',', $scopes),
            'staff_id'   => (int) $staff_id,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    public function all()
    {
        return $this->db->query('SELECT id, name, scopes, staff_id, last_used_at, created_at, revoked_at FROM ' . $this->t('muse_api_tokens') . ' ORDER BY revoked_at IS NOT NULL, id DESC')->result();
    }

    public function get($id)
    {
        return $this->db->query('SELECT * FROM ' . $this->t('muse_api_tokens') . ' WHERE id = ?', [(int) $id])->row();
    }

    public function revoke($id)
    {
        $this->db->query('UPDATE ' . $this->t('muse_api_tokens') . ' SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [date('Y-m-d H:i:s'), (int) $id]);

        return $this->db->affected_rows() > 0;
    }

    /** Revokes a live token and issues a new one with the same name and scopes. */
    public function regenerate($id, $staff_id)
    {
        $old = $this->get($id);
        if (!$old || !$this->revoke($id)) {
            return null;
        }

        return $this->create($old->name, explode(',', $old->scopes), $staff_id);
    }

    /** The live token matching what was sent, as long as the person who issued it is still active staff. */
    public function find($token)
    {
        return $this->db->query('SELECT t.* FROM ' . $this->t('muse_api_tokens') . ' t JOIN ' . $this->t('staff') . ' s ON s.staffid = t.staff_id AND s.active = 1
            WHERE t.token_hash = ? AND t.revoked_at IS NULL', [self::hash($token)])->row();
    }

    public function used($id)
    {
        $this->db->query('UPDATE ' . $this->t('muse_api_tokens') . ' SET last_used_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $id]);
    }

    /** Counts this request. @return int how many this token has made in the current minute */
    public function hit($token_id)
    {
        $minute = (int) floor(time() / 60);
        $table  = $this->t('muse_rate_limits');
        $this->db->query("DELETE FROM $table WHERE minute < ?", [$minute - 5]);
        $this->db->query("INSERT INTO $table (token_id, minute, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1", [(int) $token_id, $minute]);

        return (int) $this->db->query("SELECT hits FROM $table WHERE token_id = ? AND minute = ?", [(int) $token_id, $minute])->row()->hits;
    }

    public function audit($token, $method, $endpoint, $payload, $status)
    {
        $this->db->insert($this->t('muse_api_audit_logs'), [
            'token_id'    => (int) $token->id,
            'token_name'  => $token->name,
            'method'      => mb_substr($method, 0, 10),
            'endpoint'    => mb_substr($endpoint, 0, 255),
            'payload'     => mb_substr((string) $payload, 0, 1000),
            'status_code' => (int) $status,
            'ip'          => (string) $this->input->ip_address(),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    public function audit_page($page, $per_page = 50)
    {
        $total = (int) $this->db->count_all($this->t('muse_api_audit_logs'));
        $rows  = $this->db->query('SELECT * FROM ' . $this->t('muse_api_audit_logs') . ' ORDER BY id DESC LIMIT ? OFFSET ?', [(int) $per_page, ($page - 1) * $per_page])->result();

        return ['rows' => $rows, 'total' => $total, 'pages' => max(1, (int) ceil($total / $per_page))];
    }
}
