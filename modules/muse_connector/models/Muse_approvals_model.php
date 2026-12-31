<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Everything waiting on one person's decision, asked of each module using that module's own rules. Read only: nothing
 * can be approved through the API. Grievances are confidential and are deliberately left out.
 */
class Muse_approvals_model extends App_Model
{
    private $me = 0;
    private $items = [];
    private $skipped = [];

    private function t($name)
    {
        return db_prefix() . $name;
    }

    private function add($type, $id, $title, $requested_by, $created_at, $amount = null, $with_money = false)
    {
        $item = [
            'type'         => $type,
            'id'           => (int) $id,
            'title'        => $title,
            'requested_by' => muse_connector_person($requested_by),
            'created_at'   => muse_connector_iso($created_at),
            'age_days'     => $created_at ? max(0, (int) floor((time() - strtotime($created_at)) / 86400)) : null,
        ];
        if ($with_money && $amount !== null) {
            $item['amount'] = (float) $amount;
        }
        $this->items[] = $item;
    }

    private function rows($table, $where = '1=1', array $binds = [])
    {
        return $this->db->table_exists($this->t($table)) ? $this->db->query('SELECT * FROM ' . $this->t($table) . " WHERE $where", $binds)->result() : [];
    }

    private function name($id)
    {
        return muse_connector_staff_names()[(int) $id] ?? '';
    }

    /** @return array ['items' => oldest first, 'skipped' => parts that could not be read] */
    public function pending($staff_id, $with_money)
    {
        $this->me      = (int) $staff_id;
        $this->items   = [];
        $this->skipped = [];
        foreach (['fund_request' => 'fund_requests', 'task_control' => 'tasks', 'hrm' => 'hr', 'project_register' => 'projects'] as $module => $part) {
            if (!$this->app_modules->is_active($module)) {
                continue;
            }
            // one module that fails must not hide the others
            try {
                $this->{'from_' . $part}($with_money);
            } catch (\Throwable $e) {
                log_message('error', "muse_connector approvals ($module): " . $e->getMessage());
                $this->skipped[] = $part;
            }
        }
        usort($this->items, function ($a, $b) {
            return ($b['age_days'] ?? 0) <=> ($a['age_days'] ?? 0);
        });

        return ['items' => $this->items, 'skipped' => $this->skipped];
    }

    private function from_fund_requests($money)
    {
        foreach ($this->rows('fund_requests', "status IN ('pending_authorization', 'pending_approval', 'pending_md_approval', 'pending_disbursement')") as $r) {
            // paying out is the Accountant's job; the MD/CEO may also do it but is not who it waits for
            if ($r->status === 'pending_disbursement' && !fund_request_is_role_holder('accountant', $this->me)) {
                continue;
            }
            if (fund_request_can_act_on($r, $this->me)) {
                $this->add($r->status === 'pending_disbursement' ? 'fund_request_payment' : 'fund_request', $r->id, $r->reference_no . ' ' . $r->title, $r->requested_by, $r->date_created,
                    (float) $r->total_amount - (float) $r->amount_paid, $money);
            }
        }
        if (function_exists('fund_request_imprest_can_act_on')) {
            foreach ($this->rows('fund_imprests') as $r) {
                if (fund_request_imprest_can_act_on($r, $this->me)) {
                    $this->add('imprest', $r->id, $r->reference_no . ' ' . $r->title, $r->requested_by, $r->date_created, $r->total_amount, $money);
                }
            }
        }
    }

    private function from_tasks($money)
    {
        foreach ($this->db->query('SELECT t.id, t.name, t.dateadded, m.completed_by, m.completed_at FROM ' . $this->t('tasks') . ' t LEFT JOIN ' . $this->t('task_control_meta') . ' m ON m.task_id = t.id WHERE t.status = 6')->result() as $r) {
            $task = task_control_task($r->id);
            if (task_control_can_confirm($task, $this->me)) {
                $this->add('task_confirmation', $r->id, $r->name, $r->completed_by, $r->completed_at ?: $r->dateadded);
            }
        }
    }

    private function from_projects($money)
    {
        if (!function_exists('pr_can_approve') || !pr_can_approve($this->me)) {
            return;
        }
        foreach ($this->rows('project_register', "status = 'requested'") as $r) {
            if ((int) $r->requested_by !== $this->me) {
                $this->add('project_register', $r->id, 'New project: ' . $r->full_name, $r->requested_by, $r->date_requested, $r->budget, $money);
            }
        }
    }

    /** HR's queue belongs to the named HR Manager; without one, to whoever has the permission. */
    private function is_hr($permission)
    {
        $role = $this->hrm_cos_model->role('hr');

        return $role ? $role === $this->me : staff_can($permission, 'hrm', $this->me);
    }

    private function from_hr($money)
    {
        $this->load->model('hrm/hrm_model');
        $this->load->model('hrm/hrm_cos_model');
        $cos = $this->hrm_cos_model;
        $me  = $this->me;
        $hr  = $cos->role('hr');

        foreach ($this->rows('hrm_leave_request', "status = 'pending'") as $r) {
            if ((int) $r->staff_id === $me) {
                continue;
            }
            $r->step = $r->step ?: 'hr';
            $actors  = $cos->step_actor_ids($r);
            // the HR step waits for the HR Manager, not for every administrator who could also press the button
            if ($r->step === 'hr' && $hr && $hr !== (int) $r->staff_id && in_array($hr, $actors, true)) {
                $actors = [$hr];
            }
            if (in_array($me, $actors, true)) {
                $this->add('leave_request', $r->id, 'Leave: ' . $this->name($r->staff_id) . ', ' . (float) $r->days . ' day(s) from ' . $r->start_date, $r->staff_id, $r->date_created);
            }
        }

        foreach ($this->rows('hrm_loan', "(status = 'pending' OR (status = 'approved' AND step = 'paid'))") as $r) {
            // a loan with a fund request is paid there, so it is not listed twice
            if (!$r->step || (int) $r->staff_id === $me || ($r->step === 'paid' && !empty($r->fund_request_id))) {
                continue;
            }
            if (in_array($me, $cos->loan_actor_ids($r), true)) {
                $this->add($r->step === 'paid' ? 'loan_payment' : 'loan', $r->id, ($r->loan_type === 'rent' ? 'Rent loan: ' : 'Salary advance: ') . $this->name($r->staff_id), $r->staff_id, $r->date_created, $r->amount, $money);
            }
        }

        if (in_array($me, $cos->md_ids(), true)) {
            foreach ($this->rows('hrm_payroll_run', "status = 'submitted'") as $r) {
                $this->add('payroll', $r->id, 'Payroll for ' . date('F Y', strtotime(strlen($r->month) === 7 ? $r->month . '-01' : $r->month)), $r->submitted_by, $r->submitted_at ?: $r->date_created);
            }
        }

        foreach ($this->rows('hrm_request', "status IN ('pending_manager', 'pending_hr')") as $r) {
            $mine = $r->status === 'pending_manager' ? (int) $r->manager_id === $me : $this->is_hr('manage_requests') && !($r->manager_decision === 'approved' && (int) $r->manager_id === $me);
            if ($mine && (int) $r->staff_id !== $me) {
                $this->add('hr_request', $r->id, 'HR request from ' . $this->name($r->staff_id), $r->staff_id, $r->date_created);
            }
        }

        foreach ($this->rows('hrm_promotion', "status = 'pending_hr'") as $r) {
            if ((int) $r->staff_id !== $me && (int) $r->recommended_by !== $me && $this->is_hr('manage_requests')) {
                $this->add('promotion', $r->id, 'Promotion: ' . $this->name($r->staff_id), $r->recommended_by, $r->date_created);
            }
        }

        foreach ($this->rows('hrm_training_enrolment', "status IN ('pending_manager', 'pending_hr')") as $r) {
            $mine = $r->status === 'pending_manager' ? (int) $r->manager_id === $me : $this->is_hr('manage_training');
            if ($mine && (int) $r->staff_id !== $me) {
                $this->add('training_enrolment', $r->id, 'Training request from ' . $this->name($r->staff_id), $r->staff_id, $r->date_created);
            }
        }

        foreach ($this->rows('hrm_attendance_correction', "status = 'pending'") as $r) {
            $boss = $cos->hod_of($r->staff_id);
            if ((int) $r->staff_id !== $me && ($boss ? $boss === $me : $this->is_hr('manage_attendance'))) {
                $this->add('attendance_correction', $r->id, 'Attendance correction: ' . $this->name($r->staff_id) . ', ' . $r->work_date, $r->staff_id, $r->date_created);
            }
        }

        if (staff_can('approve_job_descriptions', 'hrm', $me)) {
            foreach ($this->rows('hrm_job_description', "draft_state = 'submitted'") as $r) {
                if (!$this->hrm_model->job_description_wrote_pending($r, $me)) {
                    $this->add('job_description', $r->position_id, 'Job description: ' . ($r->draft_title ?: $r->title), $r->submitted_by, $r->submitted_at);
                }
            }
        }

        $pictures = $this->rows('hrm_picture_request', "status = 'pending'");
        if ($pictures && in_array($me, array_map('intval', array_column((array) $this->hrm_model->picture_approvers(), 'staffid')), true)) {
            foreach ($pictures as $r) {
                if ((int) $r->staff_id !== $me) {
                    $this->add('profile_picture', $r->id, 'Profile picture: ' . $this->name($r->staff_id), $r->requested_by ?: $r->staff_id, $r->date_requested);
                }
            }
        }
    }
}
