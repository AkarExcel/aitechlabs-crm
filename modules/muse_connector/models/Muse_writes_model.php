<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The few changes the assistant may make, done with the CRM's own functions so notifications, logs and the rules of
 * other modules apply. The controller has already validated the input and is acting as the token's administrator.
 */
class Muse_writes_model extends App_Model
{
    public function __construct()
    {
        parent::__construct();
        foreach (['tasks_model', 'projects_model', 'staff_model', 'misc_model', 'leads_model'] as $model) {
            $this->load->model($model);
        }
    }

    /** @return int new task id, or 0 */
    public function create_task(array $in)
    {
        $data = [
            'name'        => $in['title'],
            'description' => nl2br(html_escape($in['description'])),
            'startdate'   => $in['start_date'],
            'duedate'     => $in['due_date'],
            'priority'    => $in['priority'],
            'assignees'   => $in['assignees'],
            'rel_type'    => $in['client_id'] ? 'customer' : '',
            'rel_id'      => $in['client_id'] ?: '',
        ];

        return (int) $this->tasks_model->add($data);
    }

    /** Same outcome as the "mark as" button on screen, including Task Control's confirmation step. */
    public function set_task_status($task, $status)
    {
        if ((int) $task->status === $status) {
            return;
        }
        if ($status === 5 && $this->app_modules->is_active('task_control') && !task_control_can_confirm($task, get_staff_user_id())) {
            // someone else has to confirm it
            $this->db->where('end_time IS NULL')->where('task_id', (int) $task->id)->update(db_prefix() . 'taskstimers', ['end_time' => time()]);
            task_control_mark_awaiting($task->id, get_staff_user_id(), date('Y-m-d H:i:s'));

            return;
        }
        $this->tasks_model->mark_as($status, $task->id);
    }

    public function add_task_comment($task_id, $text)
    {
        return (bool) $this->tasks_model->add_task_comment(['taskid' => (int) $task_id, 'content' => nl2br(html_escape($text))]);
    }

    /** @param int|string|null $status a status id, 'lost', 'junk', or null to leave it */
    public function update_lead($lead, $status, $note)
    {
        $id = (int) $lead->id;
        if ($status === 'lost' || $status === 'junk') {
            if ((int) $lead->$status !== 1) {
                $status === 'lost' ? $this->leads_model->mark_as_lost($id) : $this->leads_model->mark_as_junk($id);
            }
        } elseif ($status !== null) {
            if ((int) $lead->lost === 1) {
                $this->leads_model->unmark_as_lost($id);
            }
            if ((int) $lead->junk === 1) {
                $this->leads_model->unmark_as_junk($id);
            }
            $this->leads_model->update_lead_status(['leadid' => $id, 'status' => $status]);
        }
        if ($note !== '') {
            return (bool) $this->misc_model->add_note(['description' => html_escape($note)], 'lead', $id);
        }

        return true;
    }
}
