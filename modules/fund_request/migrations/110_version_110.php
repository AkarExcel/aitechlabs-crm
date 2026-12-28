<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.1.0: attachments no longer download when the name is clicked; each file has a View (eye) icon, for images and PDFs, and a Download icon. No database change.
 */
class Migration_Version_110 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
