<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** 1.0.4: "added by" filter on My To-Do (no database change; the shared schema file only adds what is missing). */
class Migration_Version_104 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_101.php');
    }
}
