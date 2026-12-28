<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** 1.0.3: the to-do upgrade (due dates, priority, labels, steps, manager-assigned items, history). Safe to run again. */
class Migration_Version_103 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_101.php');
    }
}
