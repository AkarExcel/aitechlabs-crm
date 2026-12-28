<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Deliberately a no-op. This module's tables are a compliance/audit
 * record - deactivating (or even removing) the module must never delete
 * SOP content, approval history, or staff acknowledgment records. If the
 * module is ever reactivated, install.php's guarded CREATE TABLE
 * statements pick the existing tables straight back up.
 */
