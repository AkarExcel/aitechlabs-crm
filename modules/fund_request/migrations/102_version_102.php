<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_102 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();

        require_once(__DIR__ . '/../helpers/fund_request_helper.php');

        $CI->load->model('emails_model');

        $template = fund_request_status_update_email_template();
        create_email_template($template['subject'], $template['message'], $template['type'], $template['name'], $template['slug']);
    }
}
