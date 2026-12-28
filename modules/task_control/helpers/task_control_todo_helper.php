<?php

defined('BASEPATH') or exit('No direct script access allowed');

/* ======================================================================
 * To-Do upgrade: due dates, priority, labels, steps, items given by managers, history
 * Items stay in the CRM's own to-do table (tbltodos); the extra details live in task_control_todo_* tables.
 * ==================================================================== */

function task_control_todo_priorities()
{
    return [1 => _l('task_control_todo_p_low'), 2 => _l('task_control_todo_p_normal'), 3 => _l('task_control_todo_p_urgent')];
}

function task_control_todo_assigner_ids()
{
    return array_values(array_filter(array_map('intval', explode(',', (string) get_option('task_control_todo_assigners')))));
}

function task_control_todo_can_assign($staff_id = null)
{
    $staff_id = (int) ($staff_id ?: get_staff_user_id());

    return $staff_id && in_array($staff_id, task_control_todo_assigner_ids(), true);
}

/** The text of an item for display: older items hold line-break tags from the CRM's own page. */
function task_control_todo_text($description)
{
    $t = preg_replace('#<br\s*/?>#i', "\n", (string) $description);

    return trim(strip_tags($t));
}

function task_control_todo_labels($str)
{
    $out = [];
    foreach (explode(',', (string) $str) as $l) {
        $l = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N} _-]/u', '', $l)));
        if ($l !== '' && mb_strlen($l) <= 20 && !in_array($l, $out, true)) {
            $out[] = $l;
        }
    }

    return array_slice($out, 0, 5);
}

function task_control_todo_log($todo_id, $action, $text, $staff_id = null)
{
    $sid = $staff_id === null ? (int) get_staff_user_id() : (int) $staff_id;
    get_instance()->db->insert(db_prefix() . 'task_control_todo_log', [
        'todoid' => (int) $todo_id, 'staff_id' => $sid ?: null, 'action' => $action, 'description' => mb_substr((string) $text, 0, 1000), 'date_added' => date('Y-m-d H:i:s'),
    ]);
}

function task_control_todo_meta_set($todo_id, array $data)
{
    $CI = &get_instance();
    $t  = db_prefix() . 'task_control_todo_meta';
    if ($CI->db->where('todoid', (int) $todo_id)->count_all_results($t) > 0) {
        $CI->db->where('todoid', (int) $todo_id)->update($t, $data);
    } else {
        $data['todoid'] = (int) $todo_id;
        $CI->db->insert($t, $data);
    }
}

/** Web addresses in a text become links (opened in a new tab); everything else is escaped. */
function task_control_todo_linkify($text)
{
    $parts = preg_split('~((?:https?://|www\.)[^\s<>"\']+)~iu', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return nl2br(html_escape((string) $text));
    }
    $out = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $out .= html_escape($part);
            continue;
        }
        // punctuation that ends a sentence is not part of the address
        $url  = rtrim($part, '.,;:!?)]}');
        $rest = substr($part, strlen($url));
        $href = stripos($url, 'www.') === 0 ? 'https://' . $url : $url;
        $out .= '<a href="' . html_escape($href) . '" target="_blank" rel="noopener noreferrer" class="td-link">' . html_escape($url) . '</a>' . html_escape($rest);
    }

    return nl2br($out);
}

/* ---------------- comments ---------------- */

/** False until "Upgrade Database" has been run for 1.0.5, so nothing breaks in between. */
function task_control_todo_has_comments()
{
    static $has = null;
    if ($has === null) {
        $has = get_instance()->db->table_exists(db_prefix() . 'task_control_todo_comments');
    }

    return $has;
}

/** The database cannot hold 4-byte characters (most emoji): they are stored as &#NNNNN; and turned back when shown. */
function task_control_todo_pack($text)
{
    return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) {
        return '&#' . mb_ord($m[0], 'UTF-8') . ';';
    }, (string) $text);
}

function task_control_todo_unpack($text)
{
    return preg_replace_callback('/&#(\d{5,7});/', function ($m) {
        $c = mb_chr((int) $m[1], 'UTF-8');

        return $c === false ? $m[0] : $c;
    }, (string) $text);
}

function task_control_todo_comments($todo_id)
{
    if (!task_control_todo_has_comments()) {
        return [];
    }
    $rows = get_instance()->db->where('todoid', (int) $todo_id)->order_by('id')->get(db_prefix() . 'task_control_todo_comments')->result();
    foreach ($rows as $r) {
        $r->comment = task_control_todo_unpack($r->comment);
    }

    return $rows;
}

/**
 * A comment by the owner of the to-do or by the person who gave it. The other person is told (notification, phone, email);
 * a note on your own to-do tells nobody. @return true, or a sentence saying why not
 */
function task_control_todo_comment_add($todo_id, $text)
{
    $row = task_control_todo_get($todo_id);
    $me  = (int) get_staff_user_id();
    if (!$row || !task_control_todo_has_comments() || ((int) $row->staffid !== $me && (int) $row->assigned_by !== $me)) {
        return _l('task_control_todo_not_yours');
    }
    $text = mb_substr(trim(strip_tags((string) $text)), 0, 3000);
    if ($text === '') {
        return _l('task_control_todo_comment_required');
    }
    $CI = &get_instance();
    $CI->db->insert(db_prefix() . 'task_control_todo_comments', ['todoid' => (int) $todo_id, 'staff_id' => $me, 'comment' => task_control_todo_pack($text), 'date_added' => date('Y-m-d H:i:s')]);

    $owner = (int) $row->staffid;
    $other = $me === $owner ? (int) $row->assigned_by : $owner;
    if ($other && $other !== $me) {
        $who  = task_control_staff_name($me);
        $item = mb_substr(task_control_todo_text($row->description), 0, 80);
        $link = 'task_control/mytodo' . ($other === $owner ? '' : '/assigned') . '?item=' . (int) $todo_id;
        task_control_todo_notify($other, 'not_task_control_todo_comment', [$who, $item], _l('task_control_todo_mail_comment_subject'),
            _l('task_control_todo_mail_comment_body', [html_escape($who), html_escape($item)]) . '</p><p>' . task_control_todo_linkify($text), $link);
    }

    return true;
}

/** People delete only their own comments; the history keeps a note. @return the to-do id, or false */
function task_control_todo_comment_remove($comment_id)
{
    if (!task_control_todo_has_comments()) {
        return false;
    }
    $CI = &get_instance();
    $c  = $CI->db->where('id', (int) $comment_id)->get(db_prefix() . 'task_control_todo_comments')->row();
    if (!$c || (int) $c->staff_id !== (int) get_staff_user_id()) {
        return false;
    }
    $CI->db->where('id', (int) $c->id)->delete(db_prefix() . 'task_control_todo_comments');
    task_control_todo_log($c->todoid, 'comment', 'deleted a comment');

    return (int) $c->todoid;
}

function task_control_todo_comments_delete($todo_id)
{
    if (task_control_todo_has_comments()) {
        get_instance()->db->where('todoid', (int) $todo_id)->delete(db_prefix() . 'task_control_todo_comments');
    }
}

/** One item with its details, or null. */
function task_control_todo_get($id)
{
    $p = db_prefix();

    return get_instance()->db->query("SELECT t.*, COALESCE(m.priority, 2) AS priority, m.due_date, m.labels, m.assigned_by, m.assigned_at
        FROM {$p}todos t LEFT JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid WHERE t.todoid = " . (int) $id)->row();
}

function task_control_todo_steps($todo_id)
{
    return get_instance()->db->where('todoid', (int) $todo_id)->order_by('sort_order')->order_by('id')->get(db_prefix() . 'task_control_todo_steps')->result();
}

function task_control_todo_history($todo_id, $limit = 30)
{
    return get_instance()->db->where('todoid', (int) $todo_id)->order_by('id', 'DESC')->limit($limit)->get(db_prefix() . 'task_control_todo_log')->result();
}

/** Creates an item for $owner. Returns the new id. */
function task_control_todo_create($owner, $text, $due, $priority, $labels, $assigned_by = 0, array $steps = [])
{
    $CI  = &get_instance();
    $now = date('Y-m-d H:i:s');
    $CI->db->insert(db_prefix() . 'todos', ['description' => mb_substr(trim(strip_tags($text)), 0, 2000), 'staffid' => (int) $owner, 'dateadded' => $now, 'finished' => 0, 'item_order' => 0]);
    $id = (int) $CI->db->insert_id();
    if (!$id) {
        return 0;
    }
    $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $due) ? $due : null;
    task_control_todo_meta_set($id, [
        'due_date' => $due, 'priority' => in_array((int) $priority, [1, 2, 3], true) ? (int) $priority : 2, 'labels' => implode(',', task_control_todo_labels($labels)) ?: null,
        'assigned_by' => $assigned_by ?: null, 'assigned_at' => $assigned_by ? $now : null,
    ]);
    foreach (array_values($steps) as $i => $st) {
        $st = mb_substr(trim((string) $st), 0, 255);
        if ($st !== '') {
            $CI->db->insert(db_prefix() . 'task_control_todo_steps', ['todoid' => $id, 'description' => $st, 'sort_order' => $i]);
        }
    }
    task_control_todo_log($id, 'created', $assigned_by ? 'was given this to-do by ' . task_control_staff_name($assigned_by) : 'created the to-do');

    return $id;
}

/**
 * Items for one person. $opts: filter (open|today|overdue|week|nodate|managers|done), label, q, offset, limit.
 * Open items: soonest due date first (no date last), then urgent first. Done items: most recent first.
 */
function task_control_todo_list($staff_id, array $opts = [])
{
    $CI     = &get_instance();
    $p      = db_prefix();
    $filter = $opts['filter'] ?? 'open';
    $w      = ['t.staffid = ' . (int) $staff_id];
    $order  = 'CASE WHEN m.due_date IS NULL THEN 1 ELSE 0 END, m.due_date ASC, COALESCE(m.priority, 2) DESC, t.todoid DESC';
    switch ($filter) {
        case 'done':
            $w[]   = 't.finished = 1';
            $order = 't.datefinished DESC, t.todoid DESC';
            break;
        case 'today':
            $w[] = 't.finished = 0 AND m.due_date = CURDATE()';
            break;
        case 'overdue':
            $w[] = 't.finished = 0 AND m.due_date < CURDATE()';
            break;
        case 'week':
            $w[] = 't.finished = 0 AND m.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
            break;
        case 'nodate':
            $w[] = 't.finished = 0 AND m.due_date IS NULL';
            break;
        case 'managers':
            $w[] = 't.finished = 0 AND m.assigned_by IS NOT NULL';
            break;
        default:
            $w[] = 't.finished = 0';
    }
    // who added the item: 'self' = I did, a number = that staff member gave it to me
    $from = (string) ($opts['from'] ?? '');
    if ($from === 'self') {
        $w[] = 'm.assigned_by IS NULL';
    } elseif (ctype_digit($from) && (int) $from > 0) {
        $w[] = 'm.assigned_by = ' . (int) $from;
    }
    if (!empty($opts['label'])) {
        $w[] = 'FIND_IN_SET(' . $CI->db->escape(mb_strtolower((string) $opts['label'])) . ', m.labels)';
    }
    if (!empty($opts['q'])) {
        $w[] = 't.description LIKE ' . $CI->db->escape('%' . $CI->db->escape_like_str((string) $opts['q']) . '%');
    }
    $limit  = max(1, min(100, (int) ($opts['limit'] ?? 40)));
    $offset = max(0, (int) ($opts['offset'] ?? 0));
    $comments = task_control_todo_has_comments() ? "(SELECT COUNT(*) FROM {$p}task_control_todo_comments c WHERE c.todoid = t.todoid)" : '0';
    $rows   = $CI->db->query("SELECT t.todoid, t.description, t.finished, t.dateadded, t.datefinished, COALESCE(m.priority, 2) AS priority, m.due_date, m.labels, m.assigned_by, m.assigned_at,
        {$comments} AS comments_total,
        (SELECT COUNT(*) FROM {$p}task_control_todo_steps s WHERE s.todoid = t.todoid) AS steps_total,
        (SELECT COUNT(*) FROM {$p}task_control_todo_steps s WHERE s.todoid = t.todoid AND s.finished = 1) AS steps_done
        FROM {$p}todos t LEFT JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid WHERE " . implode(' AND ', $w) . " ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}")->result();

    return $rows;
}

function task_control_todo_counts($staff_id)
{
    $p = db_prefix();
    $r = get_instance()->db->query("SELECT COALESCE(SUM(t.finished = 0), 0) AS open_n, COALESCE(SUM(t.finished = 0 AND m.due_date = CURDATE()), 0) AS today_n, COALESCE(SUM(t.finished = 0 AND m.due_date < CURDATE()), 0) AS overdue_n,
        COALESCE(SUM(t.finished = 0 AND m.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)), 0) AS week_n, COALESCE(SUM(t.finished = 0 AND m.due_date IS NULL), 0) AS nodate_n,
        COALESCE(SUM(t.finished = 0 AND m.assigned_by IS NOT NULL), 0) AS managers_n, COALESCE(SUM(t.finished = 1), 0) AS done_n
        FROM {$p}todos t LEFT JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid WHERE t.staffid = " . (int) $staff_id)->row();

    return $r;
}

/** The people who put items on this person's list, with how many open items each gave (plus the items the person added themselves). */
function task_control_todo_givers($staff_id)
{
    $p    = db_prefix();
    $rows = get_instance()->db->query("SELECT m.assigned_by AS gid, COUNT(*) AS total, SUM(t.finished = 0) AS open_n FROM {$p}todos t LEFT JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid
        WHERE t.staffid = " . (int) $staff_id . ' GROUP BY m.assigned_by')->result();
    $self   = ['total' => 0, 'open' => 0];
    $givers = [];
    foreach ($rows as $r) {
        if (empty($r->gid)) {
            $self = ['total' => (int) $r->total, 'open' => (int) $r->open_n];
        } else {
            $givers[] = ['id' => (int) $r->gid, 'name' => task_control_staff_name($r->gid), 'total' => (int) $r->total, 'open' => (int) $r->open_n];
        }
    }
    usort($givers, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    return ['self' => $self, 'givers' => $givers];
}

function task_control_todo_user_labels($staff_id)
{
    $p    = db_prefix();
    $rows = get_instance()->db->query("SELECT m.labels FROM {$p}todos t JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid WHERE t.staffid = " . (int) $staff_id . ' AND m.labels IS NOT NULL')->result();
    $set  = [];
    foreach ($rows as $r) {
        foreach (explode(',', $r->labels) as $l) {
            $set[$l] = true;
        }
    }
    ksort($set);

    return array_keys($set);
}

/** The due date as a short phrase and a style class. */
function task_control_todo_due_info($due, $finished)
{
    if (!$due) {
        return ['', ''];
    }
    $days = (int) floor((strtotime($due) - strtotime(date('Y-m-d'))) / 86400);
    if ($finished) {
        return [_d($due), 'plain'];
    }
    if ($days < 0) {
        return [_l('task_control_todo_overdue_days', abs($days)), 'over'];
    }
    if ($days === 0) {
        return [_l('task_control_todo_today'), 'today'];
    }
    if ($days === 1) {
        return [_l('task_control_todo_tomorrow'), 'soon'];
    }

    return [_d($due), $days <= 7 ? 'soon' : 'plain'];
}

/* ---------------- notifications ---------------- */

function task_control_todo_notify($staff_id, $key, array $args, $subject, $body, $link = 'task_control/mytodo')
{
    $staff_id = (int) $staff_id;
    if (!$staff_id || $staff_id === (int) get_staff_user_id()) {
        return;
    }
    add_notification(['description' => $key, 'touserid' => $staff_id, 'fromuserid' => (int) get_staff_user_id(), 'link' => $link, 'additional_data' => serialize($args)]);
    try {
        task_control_send_email($staff_id, $subject, '<p>' . $body . '</p><p><a href="' . admin_url($link) . '">' . _l('task_control_todo_open_list') . '</a></p>');
    } catch (\Throwable $th) {
        log_message('error', 'task_control todo email: ' . $th->getMessage());
    }
    if (function_exists('pusher_trigger_notification')) {
        pusher_trigger_notification([$staff_id]);
    }
}

/** Items that fall due today: one bell notification each, once. Overdue items are listed in the morning email. */
function task_control_todo_run_reminders()
{
    $CI   = &get_instance();
    $p    = db_prefix();
    $rows = $CI->db->query("SELECT t.todoid, t.staffid, t.description FROM {$p}todos t JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid JOIN {$p}staff s ON s.staffid = t.staffid AND s.active = 1
        WHERE t.finished = 0 AND m.due_date = CURDATE() AND (m.reminder_date IS NULL OR m.reminder_date < CURDATE())")->result();
    foreach ($rows as $r) {
        add_notification(['description' => 'not_task_control_todo_due', 'touserid' => (int) $r->staffid, 'fromuserid' => 0, 'link' => 'task_control/mytodo?filter=today', 'additional_data' => serialize([mb_substr(task_control_todo_text($r->description), 0, 80)])]);
        task_control_todo_meta_set($r->todoid, ['reminder_date' => date('Y-m-d')]);
        task_control_todo_log($r->todoid, 'reminder', 'The to-do is due today. A reminder was sent', 0);
    }
}

/** For the morning email: per person, items due today or overdue, and items from managers still open. */
function task_control_todo_digest_data()
{
    $CI   = &get_instance();
    $p    = db_prefix();
    $rows = $CI->db->query("SELECT t.todoid, t.staffid, t.description, m.due_date, COALESCE(m.priority, 2) AS priority, m.assigned_by FROM {$p}todos t
        LEFT JOIN {$p}task_control_todo_meta m ON m.todoid = t.todoid JOIN {$p}staff s ON s.staffid = t.staffid AND s.active = 1
        WHERE t.finished = 0 AND ((m.due_date IS NOT NULL AND m.due_date <= CURDATE()) OR m.assigned_by IS NOT NULL) ORDER BY m.due_date")->result();
    $out = [];
    foreach ($rows as $r) {
        $item = ['text' => mb_substr(task_control_todo_text($r->description), 0, 120), 'due' => $r->due_date, 'from' => $r->assigned_by ? task_control_staff_name($r->assigned_by) : '', 'urgent' => (int) $r->priority === 3];
        if ($r->due_date && $r->due_date <= date('Y-m-d')) {
            $out[(int) $r->staffid]['due'][] = $item;
        } elseif ($r->assigned_by) {
            $out[(int) $r->staffid]['given'][] = $item;
        }
    }

    return $out;
}

function task_control_todo_digest_html($parts)
{
    $h = '';
    foreach (['due' => 'task_control_todo_digest_due', 'given' => 'task_control_todo_digest_given'] as $k => $lbl) {
        if (empty($parts[$k])) {
            continue;
        }
        $h .= '<p><strong>' . _l($lbl) . '</strong></p><table cellpadding="6" style="border-collapse:collapse;border:1px solid #ddd;font-size:13px;"><tr style="background:#f2f2f2;"><th align="left">' . _l('task_control_todo_item') . '</th><th align="left">' . _l('task_control_due') . '</th><th align="left">' . _l('task_control_todo_from') . '</th></tr>';
        foreach ($parts[$k] as $i) {
            $h .= '<tr><td style="border-top:1px solid #ddd;">' . ($i['urgent'] ? '<strong style="color:#b91c1c;">! </strong>' : '') . html_escape($i['text']) . '</td><td style="border-top:1px solid #ddd;">' . ($i['due'] ? _d($i['due']) : '-') . '</td><td style="border-top:1px solid #ddd;">' . html_escape($i['from']) . '</td></tr>';
        }
        $h .= '</table>';
    }

    return $h;
}

/* ---------------- dashboard ---------------- */

function task_control_todo_widgets($widgets)
{
    // the upgraded to-do box replaces the CRM's own
    foreach ($widgets as $k => $w) {
        if (($w['path'] ?? '') === 'admin/dashboard/widgets/todos') {
            unset($widgets[$k]);
        }
    }
    $widgets[] = ['path' => TASK_CONTROL_MODULE . '/widgets/todos', 'container' => 'right-4'];

    return array_values($widgets);
}
