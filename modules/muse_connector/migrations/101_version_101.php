<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_101 extends App_module_migration
{
    public function up()
    {
        // safe to run again: creates anything missing and switches on the new read-only endpoint groups
        require_once __DIR__ . '/../install.php';
    }
}
