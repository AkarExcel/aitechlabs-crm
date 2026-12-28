<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Deliberately a no-op. This module's tables are a financial ledger -
 * deactivating (or even removing) the module must never delete fund
 * request records, line items, the activity/audit log, or attachments.
 * If the module is ever reactivated, install.php's guarded CREATE TABLE
 * statements pick the existing tables straight back up.
 */
