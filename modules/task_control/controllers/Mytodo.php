<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** The upgraded To-Do list: /admin/task_control/mytodo */
class Mytodo extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('staff_model');
    }

    protected function _json($success, $message = '', array $extra = [])
    {
        header('Content-Type: application/json');
        echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
        die;
    }

    protected function _post_only()
    {
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            show_404();
        }
    }

    /** My own item (or fail). */
    protected function _mine($id)
    {
        $row = task_control_todo_get($id);
        if (!$row || (int) $row->staffid !== (int) get_staff_user_id()) {
            $this->_json(false, _l('task_control_todo_not_yours'));
        }

        return $row;
    }

    /** An item I may manage: mine, or one I gave to someone. */
    protected function _manageable($id)
    {
        $row = task_control_todo_get($id);
        $me  = (int) get_staff_user_id();
        if (!$row || ((int) $row->staffid !== $me && (int) $row->assigned_by !== $me)) {
            $this->_json(false, _l('task_control_todo_not_yours'));
        }

        return $row;
    }

    protected function _clean_date($v)
    {
        $v = trim((string) $v);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    }

    protected function _rows_html($rows, $show_owner = false)
    {
        return $this->load->view(TASK_CONTROL_MODULE . '/_todo_rows', ['rows' => $rows, 'show_owner' => $show_owner], true);
    }

    /* ---------------- my list ---------------- */

    public function index()
    {
        $me   = (int) get_staff_user_id();
        $data = [
            'title'      => _l('task_control_todo_menu'),
            'counts'     => task_control_todo_counts($me),
            'labels'     => task_control_todo_user_labels($me),
            'givers'     => task_control_todo_givers($me),
            'from'       => (string) $this->input->get('from'),
            'can_assign' => task_control_todo_can_assign($me),
            'filter'     => in_array($this->input->get('filter'), ['open', 'today', 'overdue', 'week', 'nodate', 'managers', 'done'], true) ? $this->input->get('filter') : 'open',
        ];
        $this->load->view('mytodo', $data);
    }

    public function lst()
    {
        $me     = (int) get_staff_user_id();
        $filter = (string) $this->input->get('filter');
        $rows   = task_control_todo_list($me, ['filter' => $filter, 'label' => $this->input->get('label'), 'from' => $this->input->get('from'), 'q' => $this->input->get('q'), 'offset' => $this->input->get('offset'), 'limit' => 40]);
        header('Content-Type: application/json');
        echo json_encode(['html' => $this->_rows_html($rows), 'count' => count($rows), 'counts' => task_control_todo_counts($me), 'givers' => task_control_todo_givers($me)]);
        die;
    }

    public function detail($id)
    {
        $row = $this->_manageable($id);
        echo $this->load->view(TASK_CONTROL_MODULE . '/_todo_detail', [
            'row' => $row, 'steps' => task_control_todo_steps($id), 'history' => task_control_todo_history($id), 'comments' => task_control_todo_comments($id),
            'can_edit_steps' => true,
        ], true);
        die;
    }

    public function save()
    {
        $this->_post_only();
        $me   = (int) get_staff_user_id();
        $id   = (int) $this->input->post('todoid');
        $text = mb_substr(trim(strip_tags((string) $this->input->post('description'))), 0, 2000);
        $due  = $this->_clean_date($this->input->post('due_date'));
        $pri  = (int) $this->input->post('priority');
        $pri  = in_array($pri, [1, 2, 3], true) ? $pri : 2;
        $labs = implode(',', task_control_todo_labels($this->input->post('labels')));
        if ($id === 0) {
            if ($text === '') {
                $this->_json(false, _l('task_control_todo_text_required'));
            }
            $steps = preg_split('/\r\n|\r|\n/', (string) $this->input->post('steps'));
            $new   = task_control_todo_create($me, $text, $due, $pri, $labs, 0, array_filter(array_map('trim', (array) $steps)));
            $this->_json((bool) $new, $new ? _l('task_control_todo_added') : _l('task_control_todo_failed'));
        }
        $row = $this->_manageable($id);
        $mine_item = (int) $row->staffid === $me;
        $given     = !empty($row->assigned_by);
        if ($mine_item && $given) {
            // an item a manager gave me: I may only change the labels
            $before = (string) $row->labels;
            task_control_todo_meta_set($id, ['labels' => $labs ?: null]);
            if ($before !== $labs) {
                task_control_todo_log($id, 'edited', 'changed the labels');
            }
            $this->_json(true, _l('task_control_todo_saved'));
        }
        if (!$mine_item && (int) $row->finished === 1) {
            $this->_json(false, _l('task_control_todo_done_locked'));
        }
        if ($text === '') {
            $this->_json(false, _l('task_control_todo_text_required'));
        }
        $changes = [];
        if ($text !== task_control_todo_text($row->description)) {
            $changes[] = 'changed the text';
        }
        if ((string) $due !== (string) $row->due_date) {
            $changes[] = 'changed the due date from ' . ($row->due_date ? _d($row->due_date) : 'none') . ' to ' . ($due ? _d($due) : 'none');
        }
        if ($pri !== (int) $row->priority) {
            $changes[] = 'changed the priority to ' . task_control_todo_priorities()[$pri];
        }
        if ($labs !== (string) $row->labels) {
            $changes[] = 'changed the labels';
        }
        $this->db->where('todoid', $id)->update(db_prefix() . 'todos', ['description' => $text]);
        $meta = ['due_date' => $due, 'priority' => $pri, 'labels' => $labs ?: null];
        if ((string) $due !== (string) $row->due_date) {
            $meta['reminder_date'] = null; // a new date gets its own reminder
        }
        task_control_todo_meta_set($id, $meta);
        foreach ($changes as $c) {
            task_control_todo_log($id, 'edited', $c);
        }
        if (!$mine_item && !empty($changes)) {
            task_control_todo_notify($row->staffid, 'not_task_control_todo_changed', [mb_substr($text, 0, 80), task_control_staff_name($me)], _l('task_control_todo_mail_changed_subject'),
                _l('task_control_todo_mail_changed_body', [html_escape(task_control_staff_name($me)), html_escape(mb_substr($text, 0, 120))]));
        }
        $this->_json(true, _l('task_control_todo_saved'));
    }

    public function toggle($id)
    {
        $this->_post_only();
        $row = $this->_mine($id);
        $fin = $this->input->post('finished') ? 1 : 0;
        if ((int) $row->finished === $fin) {
            $this->_json(true);
        }
        $this->db->where('todoid', (int) $id)->update(db_prefix() . 'todos', ['finished' => $fin, 'datefinished' => $fin ? date('Y-m-d H:i:s') : null]);
        task_control_todo_log($id, $fin ? 'finished' : 'reopened', $fin ? 'ticked the to-do as done' : 'moved the to-do back to open');
        if ($fin && !empty($row->assigned_by)) {
            $who = task_control_staff_name(get_staff_user_id());
            $txt = mb_substr(task_control_todo_text($row->description), 0, 120);
            task_control_todo_notify($row->assigned_by, 'not_task_control_todo_done', [$txt, $who], _l('task_control_todo_mail_done_subject'),
                _l('task_control_todo_mail_done_body', [html_escape($who), html_escape($txt)]), 'task_control/mytodo/assigned');
        }
        $this->_json(true);
    }

    public function remove($id)
    {
        $this->_post_only();
        $row = $this->_manageable($id);
        $me  = (int) get_staff_user_id();
        if ((int) $row->staffid === $me && !empty($row->assigned_by)) {
            $this->_json(false, _l('task_control_todo_cannot_delete_given'));
        }
        if ((int) $row->staffid !== $me && (int) $row->finished === 1) {
            $this->_json(false, _l('task_control_todo_done_locked'));
        }
        if ((int) $row->staffid !== $me) {
            task_control_todo_notify($row->staffid, 'not_task_control_todo_removed', [mb_substr(task_control_todo_text($row->description), 0, 80), task_control_staff_name($me)],
                _l('task_control_todo_mail_removed_subject'), _l('task_control_todo_mail_removed_body', [html_escape(task_control_staff_name($me)), html_escape(mb_substr(task_control_todo_text($row->description), 0, 120))]));
        }
        $p = db_prefix();
        $this->db->where('todoid', (int) $id)->delete($p . 'todos');
        $this->db->where('todoid', (int) $id)->delete($p . 'task_control_todo_meta');
        $this->db->where('todoid', (int) $id)->delete($p . 'task_control_todo_steps');
        $this->db->where('todoid', (int) $id)->delete($p . 'task_control_todo_log');
        task_control_todo_comments_delete($id);
        $this->_json(true, _l('task_control_todo_deleted'));
    }

    /** One of my own to-dos on its own, whatever list it is in (opened from a notification). */
    public function one($id)
    {
        $me  = (int) get_staff_user_id();
        $row = task_control_todo_get($id);
        if (!$row || (int) $row->staffid !== $me) {
            $this->_json(false, _l('task_control_todo_not_yours'));
        }
        $count = function ($table, $extra = '') use ($row) {
            return (int) $this->db->query('SELECT COUNT(*) c FROM ' . db_prefix() . $table . ' WHERE todoid = ' . (int) $row->todoid . $extra)->row()->c;
        };
        $row->steps_total    = $count('task_control_todo_steps');
        $row->steps_done     = $count('task_control_todo_steps', ' AND finished = 1');
        $row->comments_total = count(task_control_todo_comments($row->todoid));
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'html' => $this->_rows_html([$row])]);
        die;
    }

    /* ---------------- comments ---------------- */

    public function comment_add($id)
    {
        $this->_post_only();
        // the text is stored as typed and escaped when shown, so the request filter must not rewrite web addresses
        $result = task_control_todo_comment_add($id, $this->input->post('comment', false));
        $this->_json($result === true, $result === true ? '' : $result);
    }

    public function comment_remove($comment_id)
    {
        $this->_post_only();
        $todo = task_control_todo_comment_remove($comment_id);
        $this->_json((bool) $todo, $todo ? '' : _l('task_control_todo_not_yours'));
    }

    /* ---------------- steps ---------------- */

    public function step_add($id)
    {
        $this->_post_only();
        $row  = $this->_manageable($id);
        $text = mb_substr(trim(strip_tags((string) $this->input->post('description'))), 0, 255);
        if ($text === '') {
            $this->_json(false, _l('task_control_todo_text_required'));
        }
        $n = (int) $this->db->where('todoid', (int) $id)->count_all_results(db_prefix() . 'task_control_todo_steps');
        $this->db->insert(db_prefix() . 'task_control_todo_steps', ['todoid' => (int) $id, 'description' => $text, 'sort_order' => $n]);
        task_control_todo_log($id, 'step', 'added the step "' . $text . '"');
        $this->_json(true);
    }

    protected function _step($step_id)
    {
        $s = $this->db->where('id', (int) $step_id)->get(db_prefix() . 'task_control_todo_steps')->row();
        if (!$s) {
            $this->_json(false, _l('task_control_todo_not_yours'));
        }
        $this->_manageable($s->todoid);

        return $s;
    }

    public function step_toggle($step_id)
    {
        $this->_post_only();
        $s   = $this->_step($step_id);
        $fin = $this->input->post('finished') ? 1 : 0;
        $this->db->where('id', (int) $step_id)->update(db_prefix() . 'task_control_todo_steps', ['finished' => $fin, 'finished_at' => $fin ? date('Y-m-d H:i:s') : null]);
        task_control_todo_log($s->todoid, 'step', ($fin ? 'ticked' : 'unticked') . ' the step "' . $s->description . '"');
        $this->_json(true);
    }

    public function step_remove($step_id)
    {
        $this->_post_only();
        $s = $this->_step($step_id);
        $this->db->where('id', (int) $step_id)->delete(db_prefix() . 'task_control_todo_steps');
        task_control_todo_log($s->todoid, 'step', 'deleted the step "' . $s->description . '"');
        $this->_json(true);
    }

    /* ---------------- items given to others ---------------- */

    public function assigned()
    {
        if (!task_control_todo_can_assign()) {
            access_denied('task_control');
        }
        $me     = (int) get_staff_user_id();
        $p      = db_prefix();
        $person = (int) $this->input->get('person');
        $status = (string) $this->input->get('status');
        $w      = ['m.assigned_by = ' . $me];
        if ($person) {
            $w[] = 't.staffid = ' . $person;
        }
        switch ($status) {
            case 'open':
                $w[] = 't.finished = 0';
                break;
            case 'overdue':
                $w[] = 't.finished = 0 AND m.due_date < CURDATE()';
                break;
            case 'done':
                $w[] = 't.finished = 1';
                break;
        }
        $rows = $this->db->query("SELECT t.todoid, t.staffid, t.description, t.finished, t.dateadded, t.datefinished, COALESCE(m.priority, 2) AS priority, m.due_date, m.labels, m.assigned_by, m.assigned_at,
            (SELECT COUNT(*) FROM {$p}task_control_todo_steps s WHERE s.todoid = t.todoid) AS steps_total, (SELECT COUNT(*) FROM {$p}task_control_todo_steps s WHERE s.todoid = t.todoid AND s.finished = 1) AS steps_done,
            " . (task_control_todo_has_comments() ? "(SELECT COUNT(*) FROM {$p}task_control_todo_comments c WHERE c.todoid = t.todoid)" : '0') . " AS comments_total,
            CONCAT(st.firstname, ' ', st.lastname) AS owner_name
            FROM {$p}todos t JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid JOIN {$p}staff st ON st.staffid = t.staffid WHERE " . implode(' AND ', $w)
            . ' ORDER BY t.finished ASC, CASE WHEN m.due_date IS NULL THEN 1 ELSE 0 END, m.due_date ASC, t.todoid DESC LIMIT 500')->result();
        $summary = $this->db->query("SELECT t.staffid, CONCAT(st.firstname, ' ', st.lastname) AS name, SUM(t.finished = 0) AS open_n, SUM(t.finished = 0 AND m.due_date < CURDATE()) AS overdue_n,
            SUM(t.finished = 1) AS done_n, SUM(t.finished = 1 AND (m.due_date IS NULL OR DATE(t.datefinished) <= m.due_date)) AS on_time_n
            FROM {$p}todos t JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid JOIN {$p}staff st ON st.staffid = t.staffid WHERE m.assigned_by = {$me} GROUP BY t.staffid, st.firstname, st.lastname ORDER BY st.firstname")->result();
        $data = [
            'title' => _l('task_control_todo_assigned_menu'), 'rows' => $rows, 'summary' => $summary, 'person' => $person, 'status' => $status,
            'members' => $this->staff_model->get('', ['active' => 1]), 'html' => $this->_rows_html($rows, true),
        ];
        $this->load->view('mytodo_assigned', $data);
    }

    public function assign()
    {
        $this->_post_only();
        if (!task_control_todo_can_assign()) {
            $this->_json(false, _l('access_denied'));
        }
        $me    = (int) get_staff_user_id();
        $to    = (int) $this->input->post('staff_id');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $this->input->post('items')))));
        if (!$to || !task_control_staff_active($to) || $to === $me) {
            $this->_json(false, _l('task_control_todo_pick_person'));
        }
        if (empty($lines)) {
            $this->_json(false, _l('task_control_todo_text_required'));
        }
        $due = $this->_clean_date($this->input->post('due_date'));
        $pri = (int) $this->input->post('priority');
        $n   = 0;
        $texts = [];
        foreach (array_slice($lines, 0, 30) as $line) {
            if (task_control_todo_create($to, $line, $due, $pri, $this->input->post('labels'), $me)) {
                $n++;
                $texts[] = mb_substr($line, 0, 120);
            }
        }
        $who  = task_control_staff_name($me);
        $list = '<ul><li>' . implode('</li><li>', array_map('html_escape', $texts)) . '</li></ul>' . ($due ? '<p>' . _l('task_control_due') . ': ' . _d($due) . '</p>' : '');
        task_control_todo_notify($to, 'not_task_control_todo_given', [$n, $who], _l('task_control_todo_mail_given_subject', $n), _l('task_control_todo_mail_given_body', [html_escape($who), $n]) . $list);
        $this->_json(true, _l('task_control_todo_given_ok', [$n, task_control_staff_name($to)]));
    }

    /** The person who gave an item can put a finished item back to open. */
    public function reopen($id)
    {
        $this->_post_only();
        $row = task_control_todo_get($id);
        if (!$row || (int) $row->assigned_by !== (int) get_staff_user_id() || (int) $row->finished !== 1) {
            $this->_json(false, _l('task_control_todo_not_yours'));
        }
        $this->db->where('todoid', (int) $id)->update(db_prefix() . 'todos', ['finished' => 0, 'datefinished' => null]);
        task_control_todo_log($id, 'reopened', 'reopened the to-do');
        $who = task_control_staff_name(get_staff_user_id());
        $txt = mb_substr(task_control_todo_text($row->description), 0, 120);
        task_control_todo_notify($row->staffid, 'not_task_control_todo_reopened', [$txt, $who], _l('task_control_todo_mail_reopened_subject'), _l('task_control_todo_mail_reopened_body', [html_escape($who), html_escape($txt)]));
        $this->_json(true, _l('task_control_todo_reopened_ok'));
    }
}
