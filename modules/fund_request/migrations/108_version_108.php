<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.0.8 - part payments against an approved fund request, an optional payment schedule, MD close of an unpaid balance
 * and stale-balance reminders.
 */
class Migration_Version_108 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_108.php');
    }
}
