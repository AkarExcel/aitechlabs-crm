<?php

defined('BASEPATH') or exit('No direct script access allowed');

// 1.1.4: a request raised from a loan can start at "Pending MD approval". No database change.
class Migration_Version_114 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
