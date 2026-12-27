<?php

defined('BASEPATH') or exit('No direct script access allowed');

$route['esignature/sign/(:any)/pdf']         = 'sign/pdf/$1';
$route['esignature/sign/(:any)/page/(:num)'] = 'sign/page/$1/$2';
$route['esignature/sign/(:any)/send-code']   = 'sign/send_code/$1';
$route['esignature/sign/(:any)/verify-code'] = 'sign/verify_code/$1';
$route['esignature/sign/(:any)/submit']      = 'sign/submit/$1';
$route['esignature/sign/(:any)/decline']     = 'sign/decline/$1';
$route['esignature/sign/(:any)/download']    = 'sign/download/$1';
$route['esignature/sign/(:any)']             = 'sign/index/$1';
