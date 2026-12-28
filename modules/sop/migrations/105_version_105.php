<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.0.5 - system-generated SOP numbers, last reviewed / next review dates with reminders.
 */
class Migration_Version_105 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_105.php');
    }
}
