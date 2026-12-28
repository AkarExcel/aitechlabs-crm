<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 1.1.2: search on the Imprest list too; the search text is now sent as "find", because Perfex reads ?q= as its own top search. No database change.
 */
class Migration_Version_112 extends App_module_migration
{
    public function up()
    {
        // nothing to change in the database
    }
}
