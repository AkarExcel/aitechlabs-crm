<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A person is [type => 'staff'|'contact', id => N]. Everyone sees only what they sent; handlers (admins and
 * staff with "Manage feedback") see everything. Text is stored as typed and escaped when shown.
 */
class Feedback_model extends App_Model
{
    const TYPES     = ['idea', 'error', 'improvement', 'feature'];
    const STATUSES  = ['new', 'reviewing', 'planned', 'done', 'declined'];
    const MAX_FILES = 5;
    const MAX_BYTES = 5242880;
    const EXT       = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

    protected function t($name)
    {
        return db_prefix() . 'feedback_' . $name;
    }

    /* the CRM database stores 3-byte text, so emoji are kept as &#NNNNN; and turned back when shown */
    public static function pack($s)
    {
        return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) {
            return '&#' . mb_ord($m[0], 'UTF-8') . ';';
        }, (string) $s);
    }

    public static function unpack($s)
    {
        return preg_replace_callback('/&#(\d{5,7});/', function ($m) {
            return mb_chr((int) $m[1], 'UTF-8');
        }, (string) $s);
    }

    public function get($id)
    {
        return $this->db->where('id', (int) $id)->get($this->t('items'))->row();
    }

    public function is_own($item, $me)
    {
        return $item && $item->author_type === $me['type'] && (int) $item->author_id === (int) $me['id'];
    }

    /** "Ada Obi" or "John Doe (Acme Ltd)". */
    public function person_name($type, $id)
    {
        if ($type === 'staff') {
            $s = $this->db->select('firstname, lastname')->where('staffid', (int) $id)->get(db_prefix() . 'staff')->row();

            return $s ? trim($s->firstname . ' ' . $s->lastname) : _l('feedback_unknown');
        }
        $c = $this->db->query('SELECT c.firstname, c.lastname, cl.company FROM ' . db_prefix() . 'contacts c LEFT JOIN ' . db_prefix() . 'clients cl ON cl.userid = c.userid WHERE c.id = ?', [(int) $id])->row();

        return $c ? trim($c->firstname . ' ' . $c->lastname) . ($c->company ? ' (' . $c->company . ')' : '') : _l('feedback_unknown');
    }

    public function person_email($type, $id)
    {
        $row = $type === 'staff'
            ? $this->db->select('email')->where('staffid', (int) $id)->where('active', 1)->get(db_prefix() . 'staff')->row()
            : $this->db->select('email')->where('id', (int) $id)->where('active', 1)->get(db_prefix() . 'contacts')->row();

        return $row ? (string) $row->email : '';
    }

    /** Active administrators and staff with the "Manage feedback" permission. */
    public function handler_ids()
    {
        $out = [];
        foreach ($this->db->select('staffid, admin')->where('active', 1)->get(db_prefix() . 'staff')->result() as $s) {
            if ((int) $s->admin === 1 || staff_can('manage', 'feedback', (int) $s->staffid)) {
                $out[] = (int) $s->staffid;
            }
        }

        return $out;
    }

    /** Newest activity first. $f: type, status, from (staff|contact), q. $me given = only that person's own. */
    public function items($f = [], $me = null)
    {
        if ($me) {
            $this->db->where('author_type', $me['type'])->where('author_id', (int) $me['id']);
        }
        if (!empty($f['type']) && in_array($f['type'], self::TYPES, true)) {
            $this->db->where('type', $f['type']);
        }
        if (!empty($f['status']) && in_array($f['status'], self::STATUSES, true)) {
            $this->db->where('status', $f['status']);
        }
        if (!empty($f['from']) && in_array($f['from'], ['staff', 'contact'], true)) {
            $this->db->where('author_type', $f['from']);
        }
        if (!empty($f['q'])) {
            $q = self::pack(mb_substr(trim($f['q']), 0, 100));
            $this->db->group_start()->like('title', $q)->or_like('body', $q)->or_like('area', $q)->group_end();
        }

        return $this->db->order_by('updated_at', 'DESC')->order_by('id', 'DESC')->limit(500)->get($this->t('items'))->result();
    }

    public function count_new()
    {
        return $this->db->table_exists($this->t('items')) ? (int) $this->db->where('status', 'new')->count_all_results($this->t('items')) : 0;
    }

    public function comments($item_id)
    {
        return $this->db->where('item_id', (int) $item_id)->order_by('id', 'ASC')->get($this->t('comments'))->result();
    }

    public function files($item_id)
    {
        return $this->db->where('item_id', (int) $item_id)->order_by('id', 'ASC')->get($this->t('files'))->result();
    }

    public function file($id)
    {
        return $this->db->where('id', (int) $id)->get($this->t('files'))->row();
    }

    /** @return array [id, error] */
    public function create($me, array $in, $client_id = null)
    {
        $type  = (string) ($in['type'] ?? '');
        $title = trim((string) ($in['title'] ?? ''));
        $body  = trim(str_replace(["\r\n", "\r"], "\n", (string) ($in['body'] ?? '')));
        $area  = trim((string) ($in['area'] ?? ''));
        if (!in_array($type, self::TYPES, true)) {
            return [null, _l('feedback_err_type')];
        }
        if (mb_strlen($title) < 5) {
            return [null, _l('feedback_err_title')];
        }
        if (mb_strlen($body) < 10) {
            return [null, _l('feedback_err_body')];
        }
        if ($this->recent('items', $me) >= 10) {
            return [null, _l('feedback_err_slow')];
        }
        list($uploads, $error) = $this->check_uploads();
        if ($error) {
            return [null, $error];
        }
        $now = date('Y-m-d H:i:s');
        $this->db->insert($this->t('items'), [
            'type' => $type, 'title' => self::pack(mb_substr($title, 0, 150)), 'body' => self::pack(mb_substr($body, 0, 5000)), 'area' => $area === '' ? null : self::pack(mb_substr($area, 0, 120)),
            'status' => 'new', 'author_type' => $me['type'], 'author_id' => (int) $me['id'], 'client_id' => $client_id ? (int) $client_id : null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = (int) $this->db->insert_id();
        if (!$id) {
            return [null, _l('feedback_err_failed')];
        }
        $this->store_uploads($uploads, $id, null);

        return [$id, null];
    }

    /** A reply (with or without files). Returns [comment_id, error]. */
    public function comment($item, $me, $body)
    {
        $body = trim(str_replace(["\r\n", "\r"], "\n", (string) $body));
        list($uploads, $error) = $this->check_uploads();
        if ($error) {
            return [null, $error];
        }
        if ($body === '' && !$uploads) {
            return [null, _l('feedback_err_empty')];
        }
        if ($this->recent('comments', $me) >= 30) {
            return [null, _l('feedback_err_slow')];
        }
        $now = date('Y-m-d H:i:s');
        $this->db->insert($this->t('comments'), ['item_id' => (int) $item->id, 'author_type' => $me['type'], 'author_id' => (int) $me['id'], 'body' => $body === '' ? null : self::pack(mb_substr($body, 0, 3000)), 'created_at' => $now]);
        $cid = (int) $this->db->insert_id();
        $this->store_uploads($uploads, (int) $item->id, $cid);
        $this->db->where('id', (int) $item->id)->update($this->t('items'), ['updated_at' => $now]);

        return [$cid, null];
    }

    /** A handler moves the item. Declining needs a reason. @return string|null error */
    public function set_status($item, $staff_id, $status, $note)
    {
        $note = trim((string) $note);
        if (!in_array($status, self::STATUSES, true)) {
            return _l('feedback_err_failed');
        }
        if ($status === $item->status) {
            return _l('feedback_err_same_status');
        }
        if ($status === 'declined' && mb_strlen($note) < 5) {
            return _l('feedback_err_reason');
        }
        $now = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $item->id)->update($this->t('items'), ['status' => $status, 'updated_at' => $now]);
        $this->db->insert($this->t('comments'), ['item_id' => (int) $item->id, 'author_type' => 'staff', 'author_id' => (int) $staff_id, 'body' => $note === '' ? null : self::pack(mb_substr($note, 0, 1000)), 'status_to' => $status, 'created_at' => $now]);

        return null;
    }

    protected function recent($table, $me)
    {
        return (int) $this->db->where('author_type', $me['type'])->where('author_id', (int) $me['id'])->where('created_at >', date('Y-m-d H:i:s', time() - 3600))->count_all_results($this->t($table));
    }

    /* ---------------- files ---------------- */

    /** Checks every file sent in "files[]" before anything is saved. @return array [list, error] */
    protected function check_uploads()
    {
        $f = $_FILES['files'] ?? null;
        if (!$f || !is_array($f['name'])) {
            return [[], null];
        }
        $out = [];
        foreach ($f['name'] as $i => $name) {
            if ($name === '' || $f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $tmp = $f['tmp_name'][$i];
            if ($f['error'][$i] !== UPLOAD_ERR_OK || (int) $f['size'][$i] > self::MAX_BYTES) {
                return [[], _l('feedback_err_file_size')];
            }
            if (!in_array($ext, self::EXT, true) || !is_uploaded_file($tmp)) {
                return [[], _l('feedback_err_file_type')];
            }
            $real = $ext === 'pdf' ? (string) file_get_contents($tmp, false, null, 0, 5) === '%PDF-' : (bool) @getimagesize($tmp);
            if (!$real) {
                return [[], _l('feedback_err_file_type')];
            }
            $out[] = ['tmp' => $tmp, 'name' => mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename($name)), -150), 'ext' => $ext, 'size' => (int) $f['size'][$i]];
        }
        if (count($out) > self::MAX_FILES) {
            return [[], _l('feedback_err_file_count')];
        }

        return [$out, null];
    }

    protected function store_uploads(array $uploads, $item_id, $comment_id)
    {
        if (!$uploads) {
            return;
        }
        $dir = feedback_upload_dir($item_id);
        foreach ($uploads as $u) {
            $stored = bin2hex(random_bytes(16)) . '.' . $u['ext'];
            if (move_uploaded_file($u['tmp'], $dir . $stored)) {
                $this->db->insert($this->t('files'), ['item_id' => (int) $item_id, 'comment_id' => $comment_id, 'stored' => $stored, 'name' => self::pack($u['name']), 'size' => $u['size'], 'created_at' => date('Y-m-d H:i:s')]);
            }
        }
    }
}
