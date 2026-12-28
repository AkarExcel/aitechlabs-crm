<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** 1.0.2: the new report settings (option rows). The shared schema file only adds what is missing, so it is safe to run again. */
class Migration_Version_102 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_101.php');
    }
}
