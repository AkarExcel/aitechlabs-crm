<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI->db->where('type', 'esignature');
$CI->db->delete(db_prefix() . 'emailtemplates');
