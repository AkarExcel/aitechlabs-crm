<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Staff side: /admin/feedback. Everyone sends and follows their own; handlers see and manage everything. */
class Feedback extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('feedback/feedback_model');
    }

    protected function me()
    {
        return ['type' => 'staff', 'id' => (int) get_staff_user_id()];
    }

    /** The item, only if it is mine or I handle feedback. */
    protected function item_or_deny($id)
    {
        $item = $this->feedback_model->get($id);
        if (!$item || (!$this->feedback_model->is_own($item, $this->me()) && !feedback_is_handler())) {
            show_404();
        }

        return $item;
    }

    public function index()
    {
        $handler = feedback_is_handler();
        $tab     = $handler && $this->input->get('tab') !== 'mine' ? 'all' : 'mine';
        // "find", not "q": Perfex uses ?q= for its own top search
        $f = ['type' => (string) $this->input->get('type'), 'status' => (string) $this->input->get('status'), 'from' => (string) $this->input->get('from'), 'q' => (string) $this->input->get('find')];
        $this->load->view('feedback/staff/index', [
            'title'   => _l('feedback'),
            'handler' => $handler,
            'tab'     => $tab,
            'f'       => $f,
            'items'   => $this->feedback_model->items($f, $tab === 'mine' ? $this->me() : null),
        ]);
    }

    public function create()
    {
        $old = [];
        if ($this->input->post()) {
            $old = ['type' => $this->input->post('type'), 'title' => $this->input->post('title', false), 'body' => $this->input->post('body', false), 'area' => $this->input->post('area', false)];
            list($id, $error) = $this->feedback_model->create($this->me(), $old);
            if ($id) {
                feedback_notify_new($this->feedback_model->get($id), $this->me());
                set_alert('success', _l('feedback_sent_ok'));
                redirect(admin_url('feedback/view/' . $id));
            }
            set_alert('warning', $error);
        }
        $this->load->view('feedback/staff/new', ['title' => _l('feedback_new'), 'old' => $old]);
    }

    public function view($id = 0)
    {
        $item = $this->item_or_deny($id);
        $this->load->view('feedback/staff/view', [
            'title'    => Feedback_model::unpack($item->title),
            'item'     => $item,
            'handler'  => feedback_is_handler(),
            'comments' => $this->feedback_model->comments($item->id),
            'files'    => $this->feedback_model->files($item->id),
        ]);
    }

    public function comment($id = 0)
    {
        if (!$this->input->post()) {
            show_404();
        }
        $item = $this->item_or_deny($id);
        list($cid, $error) = $this->feedback_model->comment($item, $this->me(), $this->input->post('body', false));
        if ($cid) {
            feedback_notify_comment($item, $this->me());
            set_alert('success', _l('feedback_reply_ok'));
        } else {
            set_alert('warning', $error);
        }
        redirect(admin_url('feedback/view/' . (int) $item->id));
    }

    public function status($id = 0)
    {
        if (!$this->input->post() || !feedback_is_handler()) {
            access_denied('feedback');
        }
        $item   = $this->item_or_deny($id);
        $status = (string) $this->input->post('status');
        $note   = (string) $this->input->post('note', false);
        $error  = $this->feedback_model->set_status($item, get_staff_user_id(), $status, $note);
        if ($error) {
            set_alert('warning', $error);
        } else {
            feedback_notify_status($item, $this->me(), $status, $note);
            set_alert('success', _l('feedback_status_ok'));
        }
        redirect(admin_url('feedback/view/' . (int) $item->id));
    }

    public function file($id = 0)
    {
        $file = $this->feedback_model->file($id);
        if (!$file) {
            show_404();
        }
        $this->item_or_deny($file->item_id);
        feedback_send_file($file);
    }
}
