<?php

defined('BASEPATH') or exit('No direct script access allowed');

/** 1.0.5: comments on to-dos and clickable web links. */
class Migration_Version_105 extends App_module_migration
{
    public function up()
    {
        require_once(__DIR__ . '/../schema_105.php');
    }
}
