<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Sop_documents_model extends App_Model
{
    protected $table = 'sop_documents';
    protected $categories_table = 'sop_categories';
    protected $versions_table = 'sop_document_versions';
    protected $approvers_table = 'sop_department_approvers';
    protected $acknowledgments_table = 'sop_acknowledgments';
    protected $log_table = 'sop_activity_log';
    protected $attachments_table = 'sop_attachments';

    public function __construct()
    {
        parent::__construct();
    }

    /* =====================================================================
     * READS
     * =================================================================== */

    public function get($id)
    {
        return $this->db->where('id', (int) $id)->get(db_prefix() . $this->table)->row();
    }

    /**
     * Returns arrays (result_array()), not objects - render_select()
     * (application/helpers/fields_helper.php) accesses each option via
     * $option[$key], which fatals on a stdClass. Every call site either
     * feeds this straight into render_select() or was written against
     * this same array shape - see views/settings.php.
     */
    public function get_categories($department_id = null, $active_only = true)
    {
        $this->db->order_by('name', 'ASC');
        if ($department_id !== null) {
            $this->db->where('department_id', (int) $department_id);
        }
        if ($active_only) {
            $this->db->where('is_active', 1);
        }

        return $this->db->get(db_prefix() . $this->categories_table)->result_array();
    }

    public function get_category($id)
    {
        return $this->db->where('id', (int) $id)->get(db_prefix() . $this->categories_table)->row();
    }

    public function get_versions($sop_document_id)
    {
        return $this->db->where('sop_document_id', (int) $sop_document_id)
            ->order_by('version_number', 'DESC')
            ->get(db_prefix() . $this->versions_table)->result();
    }

    public function get_version($sop_document_id, $version_number)
    {
        return $this->db->where('sop_document_id', (int) $sop_document_id)
            ->where('version_number', (int) $version_number)
            ->get(db_prefix() . $this->versions_table)->row();
    }

    public function get_activity_log($sop_document_id)
    {
        return $this->db->where('sop_document_id', (int) $sop_document_id)
            ->order_by('date', 'ASC')
            ->order_by('id', 'ASC')
            ->get(db_prefix() . $this->log_table)->result();
    }

    public function get_attachments($sop_document_id)
    {
        return $this->db->where('sop_document_id', (int) $sop_document_id)
            ->order_by('date_added', 'ASC')
            ->get(db_prefix() . $this->attachments_table)->result();
    }

    public function get_attachment($attachment_id)
    {
        return $this->db->where('id', (int) $attachment_id)->get(db_prefix() . $this->attachments_table)->row();
    }

    /**
     * Grouped by department_id, for the settings page.
     *
     * @return array<int, array>
     */
    public function get_department_approvers_grouped()
    {
        $rows = $this->db->select('a.department_id, s.staffid, s.firstname, s.lastname, s.active, a.assigned_by, a.date_assigned')
            ->from(db_prefix() . $this->approvers_table . ' a')
            ->join(db_prefix() . 'staff s', 's.staffid = a.staff_id')
            ->order_by('a.department_id', 'ASC')
            ->get()->result_array();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['department_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * The list page's data source - the ONE place this query is built.
     *
     * IMPORTANT: every permission-check call below runs its OWN, separate
     * DB query. CodeIgniter's query builder holds exactly one
     * pending-clause state per connection, so every such nested query
     * MUST be fully resolved to a plain PHP value here, before the
     * select/from/join chain starts - interleaving them corrupts the
     * builder (the exact bug fund_request's own get_list() documents
     * having caught during testing).
     *
     * @param array{mine?:bool, pending?:bool, department_id?:int, category_id?:int, status?:string} $filters
     * @return array
     */
    public function get_list($filters = [])
    {
        $staff_id = get_staff_user_id();

        $can_view_all = sop_can_view_all($staff_id);
        $approver_department_ids = $can_view_all ? [] : sop_approver_department_ids($staff_id);
        $own_department_ids = $can_view_all ? [] : sop_authorable_department_ids($staff_id);

        $pending_department_ids = null;
        if (!empty($filters['pending'])) {
            if ($can_view_all) {
                $pending_department_ids = array_map('intval', array_column(
                    $this->db->select('department_id')->get(db_prefix() . $this->approvers_table)->result_array(),
                    'department_id'
                ));
            } else {
                $pending_department_ids = $approver_department_ids;
            }

            if (empty($pending_department_ids)) {
                return [];
            }
        }

        $this->db->select('d.*, c.name as category_name, dept.name as department_name, s.firstname, s.lastname')
            ->from(db_prefix() . $this->table . ' d')
            ->join(db_prefix() . $this->categories_table . ' c', 'c.id = d.category_id', 'left')
            ->join(db_prefix() . 'departments dept', 'dept.departmentid = d.department_id', 'left')
            ->join(db_prefix() . 'staff s', 's.staffid = d.author_id', 'left')
            ->order_by('d.date_updated', 'DESC')
            ->order_by('d.date_created', 'DESC');

        if (!$can_view_all) {
            $this->db->group_start()->where('d.author_id', $staff_id);

            if (!empty($approver_department_ids)) {
                $this->db->or_where_in('d.department_id', $approver_department_ids);
            }

            $this->db->or_group_start()->where('d.status', 'published')->group_start()->where('d.applies_to_all_staff', 1);
            if (!empty($own_department_ids)) {
                $this->db->or_where_in('d.department_id', $own_department_ids);
            }
            $this->db->group_end()->group_end();

            $this->db->group_end();
        }

        if (!empty($filters['mine'])) {
            $this->db->where('d.author_id', $staff_id);
        }

        if ($pending_department_ids !== null) {
            $this->db->where('d.status', 'pending_review')->where_in('d.department_id', $pending_department_ids);
        }

        if (!empty($filters['department_id'])) {
            $this->db->where('d.department_id', (int) $filters['department_id']);
        }
        if (!empty($filters['category_id'])) {
            $this->db->where('d.category_id', (int) $filters['category_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('d.status', $filters['status']);
        }

        if (!empty($filters['review_due'])) {
            $this->db->where('d.status', 'published')->where('d.next_review_date IS NOT NULL', null, false)->where('d.next_review_date <=', date('Y-m-d', strtotime('+30 days')));
            $guide_ids = sop_guide_category_ids();
            if (!empty($guide_ids)) {
                $this->db->group_start()->where('d.category_id IS NULL', null, false)->or_where_not_in('d.category_id', $guide_ids)->group_end();
            }
            $guide_prefix = trim((string) get_option('sop_number_prefix_guide')) ?: 'TCRE-UG';
            $this->db->group_start()->where('d.sop_number IS NULL', null, false)->or_not_like('d.sop_number', $guide_prefix . '-', 'after')->group_end();
        }

        if (!empty($filters['guides'])) {
            $guide_ids = sop_guide_category_ids();
            if ($filters['guides'] === 'only') {
                if (empty($guide_ids)) {
                    return [];
                }
                $this->db->where_in('d.category_id', $guide_ids);
            } elseif ($filters['guides'] === 'exclude' && !empty($guide_ids)) {
                $this->db->group_start()->where('d.category_id IS NULL', null, false)->or_where_not_in('d.category_id', $guide_ids)->group_end();
            }
        }

        if (!empty($filters['search'])) {
            $this->db->group_start()
                ->like('d.title', $filters['search'])
                ->or_like('d.content', $filters['search'])
                ->group_end();
        }

        return $this->db->get()->result();
    }

    /* =====================================================================
     * WRITES
     * =================================================================== */

    public function create($data, $attachments_index = 'attachments')
    {
        $title = trim((string) ($data['title'] ?? ''));
        $department_id = (int) ($data['department_id'] ?? 0);
        // Category is optional - a document can belong to a department with
        // no category at all. An empty/zero post value is stored as NULL,
        // never 0 (0 is not a valid tblsop_categories.id).
        $category_id = !empty($data['category_id']) ? (int) $data['category_id'] : null;
        if ($title === '' || !$department_id) {
            return false;
        }

        $staff_id = get_staff_user_id();

        $this->db->insert(db_prefix() . $this->table, [
            'department_id'           => $department_id,
            'category_id'             => $category_id,
            'title'                   => $title,
            'content'                 => sop_purify_content($data['content'] ?? ''),
            'status'                  => 'draft',
            'version_number'          => 0,
            'requires_acknowledgment' => !empty($data['requires_acknowledgment']) ? 1 : 0,
            'applies_to_all_staff'    => !empty($data['applies_to_all_staff']) ? 1 : 0,
            'author_id'               => $staff_id,
            'proposed_review_date'    => $this->_valid_date($data['proposed_review_date'] ?? ''),
            'date_created'            => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $this->db->insert_id();
        if (!$id) {
            return false;
        }

        // The system gives every document its own number (TCRE-SOP-001 / TCRE-UG-001...), which is never reused.
        $number = sop_next_number(sop_is_guide_doc((object) ['category_id' => $category_id, 'title' => $title], false) ? 'guide' : 'sop');
        if ($number) {
            $this->db->where('id', $id)->update(db_prefix() . $this->table, ['sop_number' => $number]);
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index);
        }

        $this->_log($id, 'created', 'draft', _l('sop_created_success'));

        return $id;
    }

    /**
     * Handles both first-edit (draft/rejected - status untouched, nobody
     * else can see this document anyway) and revision-of-published. For
     * a currently-published document there is no separate "draft" copy
     * of the content to hold changes in - the `content` column IS the
     * live, published copy everyone reads - so the moment it's touched
     * here it MUST leave 'published' status in the same call, otherwise
     * an in-progress edit would leak straight into what staff are
     * currently viewing. This is the concrete mechanism behind the
     * "editing a published SOP starts a revision" rule.
     */
    public function update($id, $data, $attachments_index = 'attachments')
    {
        $document = $this->get($id);
        if (!$document || !sop_can_edit($document)) {
            return false;
        }

        $title = trim((string) ($data['title'] ?? ''));
        $department_id = (int) ($data['department_id'] ?? 0);
        $category_id = !empty($data['category_id']) ? (int) $data['category_id'] : null;
        if ($title === '' || !$department_id) {
            return false;
        }

        $was_published = $document->status === 'published';

        $update = [
            'department_id'           => $department_id,
            'category_id'             => $category_id,
            'title'                   => $title,
            'content'                 => sop_purify_content($data['content'] ?? ''),
            'requires_acknowledgment' => !empty($data['requires_acknowledgment']) ? 1 : 0,
            'applies_to_all_staff'    => !empty($data['applies_to_all_staff']) ? 1 : 0,
            'proposed_review_date'    => $this->_valid_date($data['proposed_review_date'] ?? ''),
            'date_updated'            => date('Y-m-d H:i:s'),
            'last_edited_by'          => get_staff_user_id(),
        ];
        // Only an administrator may change a number (for example to keep a number an SOP already had on paper).
        if (is_admin() && isset($data['sop_number'])) {
            $wanted = strtoupper(trim((string) $data['sop_number']));
            if ($wanted !== '' && $wanted !== (string) $document->sop_number && preg_match('/^[A-Z0-9][A-Z0-9\-]{1,38}$/', $wanted)
                && !$this->db->where('sop_number', $wanted)->where('id !=', (int) $id)->count_all_results(db_prefix() . $this->table)) {
                $update['sop_number'] = $wanted;
            }
        }

        if ($was_published) {
            $update['status'] = 'pending_review';
            $update['rejection_reason'] = null;
            $update['rejected_by'] = null;
        }

        $this->db->where('id', $id)->where('status', $document->status)->update(db_prefix() . $this->table, $update);
        $ok = $this->db->affected_rows() >= 0; // 0 affected is fine (identical values)

        if (!$ok) {
            return false;
        }

        if (!empty($_FILES[$attachments_index]['name'])) {
            $this->_store_attachments($id, $attachments_index);
        }

        if ($was_published) {
            $this->_log($id, 'revision_started', 'pending_review', _l('sop_revision_started_log'));

            try {
                sop_notify_submitted($this->get($id));
            } catch (\Throwable $th) {
                log_message('error', 'Sop_documents_model::update notify: ' . $th->getMessage());
            }
        } else {
            $this->_log($id, 'edited', $document->status, _l('sop_updated_success'));
        }

        return true;
    }

    /**
     * The explicit "make my draft visible to approvers" action. Only
     * ever moves FROM draft/rejected - a revision of an already-published
     * document is submitted as part of update() itself (see above), not
     * through this method.
     */
    public function submit_for_review($id)
    {
        $document = $this->get($id);
        if (!$document || !sop_can_edit($document)) {
            return false;
        }
        if (!in_array($document->status, ['draft', 'rejected'], true)) {
            return false;
        }

        $this->db->where('id', $id)->where('status', $document->status)->update(db_prefix() . $this->table, [
            'status'           => 'pending_review',
            'rejection_reason' => null,
            'rejected_by'      => null,
            'date_updated'     => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $this->_log($id, 'submitted', 'pending_review', _l('sop_submitted_for_review_log'));
        }

        if ($affected !== 1) {
            return false;
        }

        try {
            sop_notify_submitted($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'Sop_documents_model::submit_for_review notify: ' . $th->getMessage());
        }

        return true;
    }

    public function approve($id)
    {
        $document = $this->get($id);
        if (!$document || !sop_can_approve($document)) {
            return false;
        }

        $next_version = (int) $document->version_number + 1;
        $staff_id = get_staff_user_id();

        $this->db->trans_start();

        $this->db->where('id', $id)->where('status', 'pending_review')->update(db_prefix() . $this->table, [
            'status'            => 'published',
            'version_number'    => $next_version,
            'rejection_reason'  => null,
            'rejected_by'       => null,
            'last_published_at' => date('Y-m-d H:i:s'),
            'last_published_by' => $staff_id,
            'date_updated'      => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();

        if ($affected === 1 && !sop_is_guide_doc($document)) {
            // Approval counts as a review: last reviewed = today, next review as chosen by the author (default a year on).
            $next = $document->proposed_review_date ?: date('Y-m-d', strtotime('+12 months'));
            $this->db->where('id', $id)->update(db_prefix() . $this->table, ['last_reviewed_at' => date('Y-m-d'), 'next_review_date' => $next, 'proposed_review_date' => null, 'review_reminder_stage' => 0, 'last_review_reminder' => null]);
            $this->db->insert(db_prefix() . 'sop_reviews', ['sop_document_id' => $id, 'version_number' => $next_version, 'reviewed_by' => $staff_id, 'reviewed_at' => date('Y-m-d H:i:s'), 'outcome' => 'approved', 'note' => 'Version ' . $next_version . ' approved', 'next_review_date' => $next]);
        }

        if ($affected === 1) {
            $this->db->insert(db_prefix() . $this->versions_table, [
                'sop_document_id' => $id,
                'version_number'  => $next_version,
                'title'           => $document->title,
                'content'         => $document->content,
                'published_by'    => $staff_id,
                'published_at'    => date('Y-m-d H:i:s'),
            ]);

            $this->_log($id, 'approved', 'published', _l('sop_status_published') . ' (v' . $next_version . ')');
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            sop_notify_published($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'Sop_documents_model::approve notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Branches per the plan's §0 fix: rejecting a revision to an
     * already-published document (version_number > 0) RESTORES the last
     * approved title/content and returns status to 'published' - staff
     * never lose access to a procedure they previously had, just because
     * someone's edit needed more work. Only a true first-ever submission
     * (version_number === 0, nothing was ever published) goes to a plain
     * 'rejected' state - there's nothing to restore to.
     */
    public function reject($id, $reason)
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            return false;
        }

        $document = $this->get($id);
        if (!$document || !sop_can_reject($document)) {
            return false;
        }

        $restore = sop_has_prior_published_version($document);
        $staff_id = get_staff_user_id();

        $this->db->trans_start();

        if ($restore) {
            $latest_version = $this->get_version($id, (int) $document->version_number);

            $this->db->where('id', $id)->where('status', 'pending_review')->update(db_prefix() . $this->table, [
                'title'            => $latest_version ? $latest_version->title : $document->title,
                'content'          => $latest_version ? $latest_version->content : $document->content,
                'status'           => 'published',
                'rejection_reason' => $reason,
                'rejected_by'      => $staff_id,
                'date_updated'     => date('Y-m-d H:i:s'),
            ]);
        } else {
            $this->db->where('id', $id)->where('status', 'pending_review')->update(db_prefix() . $this->table, [
                'status'           => 'rejected',
                'rejection_reason' => $reason,
                'rejected_by'      => $staff_id,
                'date_updated'     => date('Y-m-d H:i:s'),
            ]);
        }
        $affected = $this->db->affected_rows();

        if ($affected === 1) {
            $action = $restore ? 'reverted_to_published' : 'rejected';
            $description = ($restore ? _l('sop_reverted_to_published_log') : _l('sop_status_rejected')) . ': ' . $reason;
            $this->_log($id, $action, $restore ? 'published' : 'rejected', $description, json_encode(['reason' => $reason]));
        }

        $this->db->trans_complete();

        if ($affected !== 1 || !$this->db->trans_status()) {
            return false;
        }

        try {
            sop_notify_rejected($this->get($id));
        } catch (\Throwable $th) {
            log_message('error', 'Sop_documents_model::reject notify: ' . $th->getMessage());
        }

        return true;
    }

    /**
     * Only ever a draft that was NEVER published (version_number === 0)
     * - a document with any approval history must never be deleted, only
     * a later revision rejected.
     */
    public function delete($id)
    {
        $document = $this->get($id);
        if (!$document || !sop_can_delete($document)) {
            return false;
        }

        $upload_path = sop_upload_path($id);
        if (is_dir($upload_path)) {
            array_map('unlink', glob($upload_path . '*.*') ?: []);
            @rmdir($upload_path);
        }

        return (bool) $this->db->where('id', $id)->delete(db_prefix() . $this->table);
    }

    public function acknowledge($id)
    {
        $document = $this->get($id);
        if (!$document || !sop_can_acknowledge($document)) {
            return false;
        }

        $this->db->insert(db_prefix() . $this->acknowledgments_table, [
            'sop_document_id'   => $id,
            'version_number'    => $document->version_number,
            'staff_id'          => get_staff_user_id(),
            'date_acknowledged' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /* =====================================================================
     * ATTACHMENTS
     * =================================================================== */

    /**
     * Gated by the controller: uploader or author, only while the parent
     * document is still draft/rejected (never a published/pending_review
     * document, where evidentiary attachments matter to whoever's
     * reviewing).
     */
    public function delete_attachment($attachment_id)
    {
        $attachment = $this->get_attachment($attachment_id);
        if (!$attachment) {
            return false;
        }

        $path = sop_upload_path($attachment->sop_document_id) . $attachment->file_name;
        if (is_file($path)) {
            @unlink($path);
        }

        $deleted = (bool) $this->db->where('id', $attachment_id)->delete(db_prefix() . $this->attachments_table);

        if ($deleted) {
            $this->_log($attachment->sop_document_id, 'attachment_deleted', null, _l('sop_attachments') . ': ' . $attachment->file_name);
        }

        return $deleted;
    }

    /* =====================================================================
     * CATEGORIES (admin settings page)
     * =================================================================== */

    public function create_category($data)
    {
        $name = trim((string) ($data['name'] ?? ''));
        $department_id = (int) ($data['department_id'] ?? 0);
        if ($name === '' || !$department_id) {
            return false;
        }

        $this->db->insert(db_prefix() . $this->categories_table, [
            'department_id' => $department_id,
            'name'          => $name,
            'description'   => trim((string) ($data['description'] ?? '')),
            'is_active'     => 1,
            'created_by'    => get_staff_user_id(),
            'date_created'  => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insert_id();
    }

    public function update_category($id, $data)
    {
        $update = [];
        if (isset($data['name'])) {
            $name = trim((string) $data['name']);
            if ($name === '') {
                return false;
            }
            $update['name'] = $name;
        }
        if (isset($data['description'])) {
            $update['description'] = trim((string) $data['description']);
        }
        if (isset($data['is_active'])) {
            $update['is_active'] = !empty($data['is_active']) ? 1 : 0;
        }

        if (empty($update)) {
            return false;
        }

        return (bool) $this->db->where('id', (int) $id)->update(db_prefix() . $this->categories_table, $update);
    }

    /**
     * Blocked at the application level if any document still references
     * this category - the FK is RESTRICT, but checking here first gives
     * a clean failure instead of a raw DB error bubbling up.
     */
    public function delete_category($id)
    {
        $id = (int) $id;
        $in_use = (int) $this->db->where('category_id', $id)->count_all_results(db_prefix() . $this->table);
        if ($in_use > 0) {
            return false;
        }

        return (bool) $this->db->where('id', $id)->delete(db_prefix() . $this->categories_table);
    }

    /* =====================================================================
     * DEPARTMENT APPROVERS (admin settings page)
     * =================================================================== */

    /**
     * $staff_ids: array of staff ids for ONE department. Diff-and-sync,
     * patterned on Fund_requests_model::save_role_assignments() - deletes
     * removed rows, inserts new ones, leaves unchanged ones alone. Every
     * staff_id is validated (active) before use.
     */
    public function save_department_approvers($department_id, $staff_ids)
    {
        $department_id = (int) $department_id;

        $CI = &get_instance();
        $CI->load->model('staff_model');
        $active_staff_ids = array_column($CI->staff_model->get('', ['active' => 1]), 'staffid');

        $incoming = is_array($staff_ids) ? $staff_ids : [];
        $incoming = array_values(array_unique(array_filter(array_map('intval', $incoming))));
        $incoming = array_values(array_intersect($incoming, $active_staff_ids));

        $existing = array_column(
            $this->db->select('staff_id')->where('department_id', $department_id)->get(db_prefix() . $this->approvers_table)->result_array(),
            'staff_id'
        );

        foreach (array_diff($existing, $incoming) as $remove_id) {
            $this->db->where(['department_id' => $department_id, 'staff_id' => $remove_id])->delete(db_prefix() . $this->approvers_table);
        }

        foreach (array_diff($incoming, $existing) as $add_id) {
            $this->db->insert(db_prefix() . $this->approvers_table, [
                'department_id' => $department_id,
                'staff_id'      => $add_id,
                'assigned_by'   => get_staff_user_id(),
                'date_assigned' => date('Y-m-d H:i:s'),
            ]);
        }

        log_activity('SOP: department approvers updated for department #' . $department_id . ' by ' . get_staff_full_name(get_staff_user_id()));

        return true;
    }

    /* =====================================================================
     * INTERNALS
     * =================================================================== */

    protected function _log($sop_document_id, $action, $status, $description, $additional_data = null)
    {
        $staff_id = get_staff_user_id();

        $this->db->insert(db_prefix() . $this->log_table, [
            'sop_document_id'   => $sop_document_id,
            'action'            => $action,
            'status'            => $status,
            'staff_id'          => $staff_id ?: null,
            'staff_name'        => $staff_id ? get_staff_full_name($staff_id) : 'System',
            'staff_designation' => $staff_id ? $this->_staff_designation($staff_id) : null,
            'description'       => $description,
            'additional_data'   => $additional_data,
            'date'              => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Perfex has no dedicated "job title" field distinct from the
     * permission role - the staff member's role name (Setup > Roles) is
     * the closest equivalent, same convention as fund_request's own log.
     */
    protected function _staff_designation($staff_id)
    {
        $row = $this->db->select('roles.name')
            ->from(db_prefix() . 'staff s')
            ->join(db_prefix() . 'roles roles', 'roles.roleid = s.role', 'left')
            ->where('s.staffid', $staff_id)
            ->get()->row();

        return $row && $row->name ? $row->name : '';
    }

    protected function _store_attachments($sop_document_id, $index_name)
    {
        $uploaded = sop_handle_attachments($sop_document_id, $index_name);
        if (!$uploaded) {
            return;
        }

        $staff_id = get_staff_user_id();
        foreach ($uploaded as $file) {
            $this->db->insert(db_prefix() . $this->attachments_table, [
                'sop_document_id' => $sop_document_id,
                'file_name'       => $file['file_name'],
                'filetype'        => $file['filetype'],
                'filesize'        => $file['filesize'] ?? null,
                'uploaded_by'     => $staff_id,
                'date_added'      => date('Y-m-d H:i:s'),
            ]);
        }

        $this->_log($sop_document_id, 'attachment_added', null, count($uploaded) . ' attachment(s) added');
    }

    protected function _valid_date($d)
    {
        $d = trim((string) $d);

        return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false) ? $d : null;
    }

    /** Records that a published SOP was reviewed and needs no change; moves the review date on. @return array ['next'=>date] or ['error'=>key] */
    public function record_review($id, $note, $next_date)
    {
        $document = $this->get($id);
        $note = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $note)), 0, 255);
        if (!$document || !sop_can_record_review($document)) {
            return ['error' => 'not_allowed'];
        }
        if (mb_strlen($note) < 5) {
            return ['error' => 'note_required'];
        }
        $next = $this->_valid_date($next_date) ?: date('Y-m-d', strtotime('+12 months'));
        if (strtotime($next) <= strtotime(date('Y-m-d'))) {
            return ['error' => 'date_past'];
        }
        $this->db->where('id', $id)->update(db_prefix() . $this->table, ['last_reviewed_at' => date('Y-m-d'), 'next_review_date' => $next, 'review_reminder_stage' => 0, 'last_review_reminder' => null]);
        $this->db->insert(db_prefix() . 'sop_reviews', ['sop_document_id' => (int) $id, 'version_number' => (int) $document->version_number, 'reviewed_by' => get_staff_user_id(), 'reviewed_at' => date('Y-m-d H:i:s'), 'outcome' => 'no_change', 'note' => $note, 'next_review_date' => $next]);
        $this->_log($id, 'reviewed', 'published', _l('sop_review_logged') . ': ' . $note);

        return ['next' => $next];
    }

    public function get_review_log($id)
    {
        return $this->db->where('sop_document_id', (int) $id)->order_by('id', 'desc')->limit(10)->get(db_prefix() . 'sop_reviews')->result_array();
    }
}
