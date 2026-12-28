<?php

defined('BASEPATH') or exit('No direct script access allowed');

// 1.1.5: the note on requests raised by another module no longer says "loan" (payroll raises them too). No database change.
class Migration_Version_115 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
