<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.1.3: another module (the HRM loans) can raise a request for money that is already approved, and is told when it is paid, rejected or cancelled. No database change.
 */
class Migration_Version_113 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
