<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.0.3 - CRM User Guides tab (no database change). The how-to guides live in categories whose name starts with
 * "CRM User Guide" and are listed on their own tab instead of in the main SOP list.
 */
class Migration_Version_103 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
