<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** Client portal side: /feedback/feedback_client. A contact sees only what that contact sent. */
class Feedback_client extends ClientsController
{
    public function __construct()
    {
        parent::__construct();
        if (!is_client_logged_in()) {
            redirect_after_login_to_current_url();
            redirect(site_url('authentication/login'));
        }
        $this->load->model('feedback/feedback_model');
    }

    protected function me()
    {
        return ['type' => 'contact', 'id' => (int) get_contact_user_id()];
    }

    protected function own_or_404($id)
    {
        $item = $this->feedback_model->get($id);
        if (!$this->feedback_model->is_own($item, $this->me())) {
            show_404();
        }

        return $item;
    }

    public function index()
    {
        $this->use_submenu = true;
        $this->data(['title' => _l('feedback'), 'items' => $this->feedback_model->items([], $this->me())]);
        $this->view('feedback/client/list');
        $this->layout();
    }

    public function create()
    {
        $old = [];
        if ($this->input->post()) {
            $old = ['type' => $this->input->post('type'), 'title' => $this->input->post('title', false), 'body' => $this->input->post('body', false), 'area' => $this->input->post('area', false)];
            list($id, $error) = $this->feedback_model->create($this->me(), $old, get_client_user_id());
            if ($id) {
                feedback_notify_new($this->feedback_model->get($id), $this->me());
                set_alert('success', _l('feedback_sent_ok'));
                redirect(site_url('feedback/feedback_client/show/' . $id));
            }
            set_alert('warning', $error);
        }
        $this->use_submenu = true;
        $this->data(['title' => _l('feedback_new'), 'old' => $old]);
        $this->view('feedback/client/new');
        $this->layout();
    }

    /** (Not called view: that name belongs to the portal base class.) */
    public function show($id = 0)
    {
        $item = $this->own_or_404($id);
        $this->use_submenu = true;
        $this->data(['title' => Feedback_model::unpack($item->title), 'item' => $item, 'comments' => $this->feedback_model->comments($item->id), 'files' => $this->feedback_model->files($item->id)]);
        $this->view('feedback/client/show');
        $this->layout();
    }

    public function comment($id = 0)
    {
        if (!$this->input->post()) {
            show_404();
        }
        $item = $this->own_or_404($id);
        list($cid, $error) = $this->feedback_model->comment($item, $this->me(), $this->input->post('body', false));
        if ($cid) {
            feedback_notify_comment($item, $this->me());
            set_alert('success', _l('feedback_reply_ok'));
        } else {
            set_alert('warning', $error);
        }
        redirect(site_url('feedback/feedback_client/show/' . (int) $item->id));
    }

    public function file($id = 0)
    {
        $file = $this->feedback_model->file($id);
        if (!$file) {
            show_404();
        }
        $this->own_or_404($file->item_id);
        feedback_send_file($file);
    }
}
