<?php

defined('BASEPATH') or exit('No direct script access allowed');

// Perfex reads a module's routes only when the address starts with the module name. Order matters: the catch-all is last.
$v1 = 'muse_connector/api/v1/';

$route[$v1 . 'health']                   = 'api_v1/health';
$route[$v1 . 'clients']                  = 'api_v1/clients';
$route[$v1 . 'clients/due-for-contact']  = 'api_v1/due_for_contact';
$route[$v1 . 'clients/follow-ups']       = 'api_v1/follow_ups';
$route[$v1 . 'clients/birthdays']        = 'api_v1/birthdays';
$route[$v1 . 'clients/([0-9]+)']         = 'api_v1/client/$1';
$route[$v1 . 'clients/([0-9]+)/activity'] = 'api_v1/activity/$1';

$route[$v1 . 'summary']                  = 'api_v1_business/summary';
$route[$v1 . 'tasks']                    = 'api_v1_business/tasks';
$route[$v1 . 'tasks/([0-9]+)']           = 'api_v1_business/task/$1';
$route[$v1 . 'leads']                    = 'api_v1_business/leads';
$route[$v1 . 'leads/([0-9]+)']           = 'api_v1_business/lead/$1';
$route[$v1 . 'staff']                    = 'api_v1_business/staff';
$route[$v1 . 'properties']               = 'api_v1_business/properties';
$route[$v1 . 'sales']                    = 'api_v1_business/sales';
$route[$v1 . 'projects']                 = 'api_v1_business/projects';
$route[$v1 . 'subscriptions']            = 'api_v1_business/subscriptions';
$route[$v1 . 'courses']                  = 'api_v1_business/courses';
$route[$v1 . 'enrolments']               = 'api_v1_business/enrolments';
$route[$v1 . 'approvals/pending']        = 'api_v1_business/approvals';

$route[$v1 . 'finance/fund-requests']    = 'api_v1_finance/fund_requests';
$route[$v1 . 'finance/payments']         = 'api_v1_finance/payments';
$route[$v1 . 'finance/invoices']         = 'api_v1_finance/invoices';
$route[$v1 . 'finance/payroll']          = 'api_v1_finance/payroll';

$route['muse_connector/api/(:any)']      = 'api_v1/not_found';
