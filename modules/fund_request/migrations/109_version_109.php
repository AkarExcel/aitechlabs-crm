<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.0.9 changes the approval route only (no schema change): requests above the threshold skip the Appointed Manager.
 */
class Migration_Version_109 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
