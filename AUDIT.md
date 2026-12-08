# Codebase Quality & Security Audit

**What this repo does:** This is a multi-user CRM web application (Perfex CRM on CodeIgniter 3 + PHP 8.1, with Vue 3/Tailwind and CodeMirror asset builds) covering invoicing, online payments, subscriptions, support tickets, contracts, proposals, e-invoicing, and OpenAI ticket helpers. This audit assumes normal multi-tenant/multi-staff production load with concurrent staff users, customer portal visitors, payment webhooks, and scheduled cron jobs.

---

## Must fix

1. **Unauthenticated path traversal and file leak in media previews** ([`application/controllers/Download.php#L13-L91`](application/controllers/Download.php#L13-L91))
   - **What this is:** Public endpoints (`preview_video()` and `preview_image()`) that stream video and image previews from a `path` query parameter.
   - **Problem:** They append `$_GET['path']` directly to `FCPATH` with no login or ownership check and no check that the resolved path stays inside `uploads/`, and pass `$_GET['type']` straight into the `Content-Type` header.
   - **Fix:** Resolve the path with `realpath()`, reject anything outside `realpath(FCPATH . 'uploads')`, verify the caller is allowed to view that record, and derive `Content-Type` from the file extension instead of the query string.
   - **If we skip it:** Any unauthenticated visitor can download private customer, staff, or ticket images and videos by path.

2. **Broken ownership checks on attachment downloads** ([`application/controllers/Download.php#L148-L229`](application/controllers/Download.php#L148-L229))
   - **What this is:** `Download::file()`, which serves task, client, lead, and estimate-request attachments.
   - **Problem:** `lead_attachment` and `estimate_request_attachment` grant access whenever the `HTTP_REFERER` header contains `forms/l/` (easily spoofed), `client` lets any logged-in customer (`is_client_logged_in()`) download files without checking `$attachment->rel_id` matches their company, and `taskattachment` only checks `is_logged_in()`.
   - **Fix:** Remove the `HTTP_REFERER` check, require the logged-in client to own `$attachment->rel_id` (and the task's project), and require staff permissions for lead/estimate-request files.
   - **If we skip it:** One logged-in customer can download another customer's files, and anyone can fetch lead attachments with a forged `Referer` header.

3. **Unauthenticated endpoint can wipe and recreate Stripe iDEAL webhooks** ([`modules/ideal/controllers/Ideal.php#L157-L183`](modules/ideal/controllers/Ideal.php#L157-L183))
   - **What this is:** The controller endpoint that deletes and recreates Stripe webhooks for the iDEAL payment module.
   - **Problem:** `Ideal` extends `App_Controller` (no staff login required), and `create_webhook()` has no permission check—unlike `enable_webhook()` right below it. Any visitor hitting `/ideal/create_webhook?recreate=1` deletes matching Stripe webhooks and clears the saved signing secret.
   - **Fix:** Require `staff_can('edit', 'settings')` (or `access_denied('settings')`) at the start of `create_webhook()`.
   - **If we skip it:** Anyone on the internet can break iDEAL webhook delivery and stop payments from being recorded.

4. **Unauthenticated database upgrade trigger and SQL-injectable migration tool** ([`application/core/AdminController.php#L11-L19`](application/core/AdminController.php#L11-L19), [`application/controllers/Migration.php#L7-L223`](application/controllers/Migration.php#L7-L223))
   - **What this is:** The admin DB upgrader check and the `migration/make` URL-replacement helper.
   - **Problem:** `AdminController` runs `upgrade_database()` on `POST upgrade_database` before checking `is_staff_logged_in()`. `Migration::make()` has no authentication check at all and interpolates `$_GET['old_base_url']` directly into raw `UPDATE` SQL across 45 tables (currently mitigated only because `$config['migration_enabled']` is `false` in [`application/config/migration.php#L15`](application/config/migration.php#L15)).
   - **Fix:** Require an authenticated admin (`is_admin()`) before running `upgrade_database()` or `Migration::make()`, and bind `$old_url` and `$new_url` as query parameters.
   - **If we skip it:** Unauthenticated visitors can trigger pending upgrades, and briefly enabling `migration_enabled` exposes full SQL injection across core tables.

5. **Deactivated users keep logging in via "remember me" cookies** ([`application/models/Authentication_model.php#L220-L276`](application/models/Authentication_model.php#L220-L276), [`application/config/config.php#L440-L441`](application/config/config.php#L440-L441))
   - **What this is:** `Authentication_model::autologin()`, which logs users in automatically from the `autologin` cookie on every request.
   - **Problem:** `autologin()` never checks `$user->active == 1`, and for contacts reads `$contact->userid` without checking if `$contact` exists. Also `cookie_httponly` and `cookie_secure` default to `false`, leaving `autologin` readable by browser JavaScript.
   - **Fix:** Reject autologin when `$user->active == 0` or `!$contact`, and set `httponly => true` (and `secure` on HTTPS) in `create_autologin()`.
   - **If we skip it:** Disabled staff or customer contacts stay logged in for up to two months, and any XSS (script injection) steals persistent login cookies.

6. **Staff users can overwrite and reorder other staff members' private todos** ([`application/models/Todo_model.php#L87-L117`](application/models/Todo_model.php#L87-L117))
   - **What this is:** `Todo_model::update()` and `update_todo_items_order()`.
   - **Problem:** Unlike `get()` and `delete_todo_item()`, neither method filters by `staffid = get_staff_user_id()`, updating solely by `todoid`.
   - **Fix:** Add `$this->db->where('staffid', get_staff_user_id());` in both `update()` and `update_todo_items_order()`.
   - **If we skip it:** Any logged-in staff member can modify or mark completed another staff user's private todo items.

7. **Missing permission checks on admin updates, SMTP OAuth, payments, and e-invoices** ([`application/controllers/admin/Auto_update.php#L5-L47`](application/controllers/admin/Auto_update.php#L5-L47), [`application/controllers/admin/Smtp_oauth_google.php#L12-L84`](application/controllers/admin/Smtp_oauth_google.php#L12-L84), [`application/controllers/admin/Smtp_oauth_microsoft.php#L12-L105`](application/controllers/admin/Smtp_oauth_microsoft.php#L12-L105), [`application/controllers/admin/Payments.php#L17-L24`](application/controllers/admin/Payments.php#L17-L24), [`modules/einvoice/controllers/Einvoice.php#L196-L247`](modules/einvoice/controllers/Einvoice.php#L196-L247))
   - **What this is:** Admin endpoints for core updates, mail OAuth tokens, batch payments, payment PDFs/emails, and e-invoice downloads.
   - **Problem:** `Auto_update` and both `Smtp_oauth_*` controllers never check `is_admin()` or settings permissions; `Payments::batch_payment_modal()` has no permission check (and runs invalid SQL `WHERE userid IN ()` when no unpaid invoices exist); `Payments::pdf()` and `send_to_email()` use `&&` before `!user_can_view_invoice()` so `view_own` invoice staff can access any payment; and `Einvoice::output()` skips view-permission checks and crashes if `$model` is `false`.
   - **Fix:** Enforce `is_admin()` on `Auto_update`, `staff_can('edit', 'settings')` on SMTP OAuth, `staff_can('create', 'payments')` plus an empty-list guard in `batch_payment_modal()`, proper permission grouping in `Payments::pdf()` / `send_to_email()`, and `staff_can` + 404 checks in `Einvoice::output()`.
   - **If we skip it:** Any low-privilege staff user can trigger core updates, overwrite mail OAuth credentials, or view restricted invoices and payments.

8. **Contract sign-reminder cron overwrites reminder timestamps on every contract** ([`application/models/Cron_model.php#L410-L461`](application/models/Cron_model.php#L410-L461))
   - **What this is:** `contracts_sign_reminder_check()`, the daily cron job that reminds clients to sign pending contracts.
   - **Problem:** Line 459 executes `$this->db->update(db_prefix() . 'contracts', ['last_sign_reminder_at' => date('c')])` with no `WHERE` clause, updating every row in `tblcontracts` whenever one reminder fires.
   - **Fix:** Add `$this->db->where('id', $contract['id']);` before the `update()` call.
   - **If we skip it:** Every other unsigned contract has its reminder clock reset and misses scheduled follow-ups.

9. **IMAP ticket import deletes emails before saving the ticket** ([`application/models/Cron_model.php#L1784-L1798`](application/models/Cron_model.php#L1784-L1798))
   - **What this is:** `auto_import_imap_tickets()`, which polls support mailboxes and creates tickets.
   - **Problem:** When `delete_after_import` is enabled, it deletes and expunges the IMAP message before calling `$this->tickets_model->insert_piped_ticket($data)`.
   - **Fix:** Move `$message->delete()` and `$connection->expunge()` after `insert_piped_ticket($data)` succeeds (or only `markAsSeen()` if it fails).
   - **If we skip it:** Any database or attachment error while creating a ticket permanently deletes the customer's email.

10. **Batch payments skip payment-mode validation; payment deletion logs the wrong invoice** ([`application/models/Payments_model.php#L430-L520`](application/models/Payments_model.php#L430-L520))
    - **What this is:** `Payments_model::add_batch_payment()` and `Payments_model::delete()`.
    - **Problem:** Line 469 checks `empty('paymentmode')` (a literal string, always `false`) instead of `empty($data['paymentmode'])`; `delete()` logs `format_invoice_number($current->id)` where `$current->id` is the joined payment-mode ID (or `NULL`), not `$current->invoiceid`, and crashes if `$current` is `false`. Also `add()` and `add_batch_payment()` update payment records, draft invoice numbers, and invoice status without a database transaction.
    - **Fix:** Check `empty($data['paymentmode'])`, guard `if (!$current) return false;`, log `$current->invoiceid`, and wrap payment writes + status updates in `$this->db->trans_start()` / `trans_complete()`.
    - **If we skip it:** Batch payments save broken rows, deletion audit logs show wrong invoice IDs, and partial failures leave invoice statuses out of sync.

11. **Public proposal item toggle can alter any item in the database** ([`application/controllers/Proposal.php#L84-L112`](application/controllers/Proposal.php#L84-L112), [`application/helpers/sales_helper.php#L778-L818`](application/helpers/sales_helper.php#L778-L818))
    - **What this is:** The `item_selection_changed` POST handler on public proposal pages.
    - **Problem:** It passes `$_POST['item_id']` directly to `update_sales_item_post()`, which updates `tblitemable` `WHERE id = $item_id` without checking `rel_id = $id` and `rel_type = 'proposal'`, or whether the proposal is already accepted/declined.
    - **Fix:** Filter the update by `rel_id = $id` and `rel_type = 'proposal'`, and block item edits once a proposal is accepted or declined.
    - **If we skip it:** Anyone with one proposal link can toggle line items on other proposals or invoices, or alter totals on an accepted proposal.

12. **Invoice status calculator skips Overdue for unpaid invoices and uses float sums** ([`application/helpers/invoices_helper.php#L335-L369`](application/helpers/invoices_helper.php#L335-L369))
    - **What this is:** `update_invoice_status()`, which sets invoice status from payments and credits.
    - **Problem:** When `$totalPayments == 0`, line 354 returns `STATUS_UNPAID` before reaching the `duedate < today` check on line 362 (`STATUS_OVERDUE` is unreachable). It also totals amounts with PHP float `array_sum()`, risking rounding errors before `bccomp()`.
    - **Fix:** Check `$invoice->duedate` when `$totalPayments == 0` so past-due unpaid invoices become `STATUS_OVERDUE`, and accumulate payments with `bcadd()`.
    - **If we skip it:** Deleting a payment on an overdue invoice flips it back to Unpaid, and decimal rounding can misclassify paid invoices as partial.

13. **Security hook downloads GitHub blocklists on every request without caching** ([`application/hooks/EnhanceSecurity.php#L11-L129`](application/hooks/EnhanceSecurity.php#L11-L129))
    - **What this is:** The `pre_system` hook that checks bad bots, referrers, and IPs when `APP_ENHANCE_SECURITY` is enabled.
    - **Problem:** `retrieveBadData()` fetches 3 lists from GitHub over HTTP when cache is missing/expired but never calls `cacheResults()`, making 3 synchronous GitHub requests on every single hit. It also trusts spoofable `HTTP_CLIENT_IP` / `HTTP_X_FORWARDED_FOR` headers and reads `$_SERVER['HTTP_USER_AGENT']` without checking it is set.
    - **Fix:** Call `$this->cacheResults($results, $filename)` after fetching, use `$_SERVER['REMOTE_ADDR']` (or trusted proxy IPs), and guard missing `HTTP_USER_AGENT`.
    - **If we skip it:** Enabling `APP_ENHANCE_SECURITY` stalls every page load behind external GitHub calls and breaks under GitHub rate limits.

14. **"Last Year" CSV export only exports one month; empty unbilled-tasks list breaks cron SQL** ([`modules/exports/libraries/Exports_module.php#L114-L119`](modules/exports/libraries/Exports_module.php#L114-L119), [`application/models/Cron_model.php#L146-L151`](application/models/Cron_model.php#L146-L151))
    - **What this is:** The admin CSV export `'last_year'` date preset and the cron reminder for completed unbilled tasks.
    - **Problem:** `getDatesFromPeriod()` calls `startOfMonth()`/`endOfMonth()` instead of `startOfYear()`/`endOfYear()` for `'last_year'`. `non_billed_tasks_notification()` passes `$staffToNotify` into `where_in('staffid', $staffToNotify)` even when empty/null, producing invalid SQL `IN ()`.
    - **Fix:** Use `startOfYear()`/`endOfYear()` for `'last_year'`, and return early if `!is_array($staffToNotify) || empty($staffToNotify)`.
    - **If we skip it:** "Last Year" CSV exports silently omit 11 months of data, and cron errors out when no staff are configured for unbilled-task alerts.

---

## Should fix

15. **No automated tests anywhere in the repository**
    - **What this is:** Test coverage for billing math, auth, webhooks, downloads, and cron jobs.
    - **Problem:** The repo has `0` test files (`PHPUnit` or JS), so changes to invoice totals, payment gateways, or access rules cannot be checked automatically.
    - **Fix:** Add a minimal PHPUnit suite covering `get_invoice_total_left_to_pay()`, `update_invoice_status()`, `Authentication_model::autologin()`, and `Download` path/auth guards.
    - **If we skip it:** Every code change or Perfex upgrade risks silent billing or security regressions.

16. **Weak random token generator and unvalidated base64 signatures** ([`application/helpers/general_helper.php#L876-L879`](application/helpers/general_helper.php#L876-L879), [`application/helpers/misc_helper.php#L71-L96`](application/helpers/misc_helper.php#L71-L96))
    - **What this is:** `app_generate_hash()` (used for password reset keys and payment references) and `process_digital_signature_image()`.
    - **Problem:** `app_generate_hash()` uses `md5(rand() . microtime() . time() . uniqid())` instead of cryptographic randomness; `process_digital_signature_image()` writes any decoded base64 bytes to `signature.png` without checking `base64_decode(..., true)`, PNG validity, or `fopen()` failure.
    - **Fix:** Return `bin2hex(random_bytes(32))` from `app_generate_hash()`, validate PNG bytes via `getimagesizefromstring()` in `process_digital_signature_image()`, and check `$fp !== false`.
    - **If we skip it:** Password reset tokens are weaker than `random_bytes()`, and malformed signature uploads can crash or write arbitrary bytes to disk.

17. **AI controllers fail with fatal errors when no AI provider is configured** ([`application/controllers/admin/Ai.php#L12-L39`](application/controllers/admin/Ai.php#L12-L39), [`application/controllers/admin/Ai_tickets.php#L17-L40`](application/controllers/admin/Ai_tickets.php#L17-L40))
    - **What this is:** Admin endpoints for AI text enhancement, ticket summaries, and reply suggestions.
    - **Problem:** `Ai::__construct()` calls `AiProviderRegistry::getProvider()` without `try/catch`, while `Ai_tickets::__construct()` catches the exception, echoes JSON, and returns instead of exiting—leaving `$this->aiTicket` uninitialized so the action hits a PHP Fatal Error on typed property access.
    - **Fix:** `exit;` after echoing the 400 JSON error in `Ai_tickets::__construct()`, and add the same `try/catch` + `exit;` in `Ai::__construct()`.
    - **If we skip it:** Hitting AI actions before configuring a provider returns broken JSON and PHP fatal errors.

18. **Upload error key bug, wrong Stripe city field, and full-string CSV buffering** ([`application/libraries/App_module_installer.php#L22-L27`](application/libraries/App_module_installer.php#L22-L27), [`application/controllers/Subscription.php#L182-L188`](application/controllers/Subscription.php#L182-L188), [`modules/exports/services/CSVExport.php#L47-L89`](modules/exports/services/CSVExport.php#L47-L89))
    - **What this is:** Module ZIP upload validation, Stripe customer address sync, and CSV export streaming.
    - **Problem:** `from_upload()` checks `$_FILES['module']['error']` then reads `$_FILES['file']['error']`; `Subscription::complete_setup()` sends `$client->billing_zip` as `'city'`; and `CSVExport::getCSVData()` buffers the entire CSV string in RAM and runs one extra query when `$totalRows < $limit`.
    - **Fix:** Read `$_FILES['module']['error']`, pass `$client->billing_city` for `'city'`, and write rows straight to `php://output`, stopping when `$totalRows < $limit`.
    - **If we skip it:** Failed module uploads lose the error message, Stripe stores ZIP codes as city names, and large CSV exports hit memory limits.

19. **Assignment typo in 2FA check, duplicate Stripe fetch, OAuth duplication, and build dependency placement** ([`application/controllers/admin/Authentication.php#L109-L123`](application/controllers/admin/Authentication.php#L109-L123), [`application/controllers/gateways/Stripe.php#L183-L187`](application/controllers/gateways/Stripe.php#L183-L187), [`application/controllers/admin/Smtp_oauth_google.php#L14-L84`](application/controllers/admin/Smtp_oauth_google.php#L14-L84), [`application/controllers/admin/Smtp_oauth_microsoft.php#L14-L105`](application/controllers/admin/Smtp_oauth_microsoft.php#L14-L105), [`package.json#L16-L43`](package.json#L16-L43), [`modules/einvoice/webpack.mix.js#L13`](modules/einvoice/webpack.mix.js#L13))
    - **What this is:** Two-factor type checks, Stripe subscription webhook handler, SMTP OAuth controllers, and npm dependency config.
    - **Problem:** `two_factor()` writes `&& $type = 'email'` / `&& $type = 'app'` (assignment instead of `===`); `customerSubscriptionCreatedEvent()` calls `get_subscription()` twice; Google and Microsoft SMTP OAuth duplicate the entire token flow; and all 8 `@codemirror/*` packages sit in root `package.json` `dependencies` (only used by `modules/einvoice/assets/codemirror.js` at build time), while `modules/einvoice/webpack.mix.js` requires `cssnano` which is missing from `package.json`.
    - **Fix:** Use `===` in `two_factor()`, delete the second `get_subscription()` call, extract one shared OAuth2 helper for SMTP, and move `@codemirror/*` + `cssnano` into `devDependencies` (since PHP serves prebuilt `assets/builds/`).
    - **If we skip it:** Every subscription webhook pays an extra Stripe round-trip, OAuth changes must be made twice, and clean `npm run build` installs miss `cssnano`.

*(6 smaller issues—including an uninitialized `$insert_to_db` in [`application/controllers/Forms.php#L171`](application/controllers/Forms.php#L171), missing re-sign guard in [`application/controllers/Contract.php#L29-L37`](application/controllers/Contract.php#L29-L37), duplicate `media_path_slug` on matching staff names in [`application/controllers/admin/Utilities.php#L219-L227`](application/controllers/admin/Utilities.php#L219-L227), N+1 mail/notification loops in [`application/models/Cron_model.php#L240-L264`](application/models/Cron_model.php#L240-L264), HTTP 200 on missing Stripe signature in [`application/controllers/gateways/Stripe.php#L78-L80`](application/controllers/gateways/Stripe.php#L78-L80), and missing CSV formula escaping in [`modules/exports/services/CSVExport.php#L76`](modules/exports/services/CSVExport.php#L76)—were omitted to stay within the 20-finding cap.)*

---

**Verdict:** Fix the unauthenticated file leaks (`Download.php`), unprotected `Ideal::create_webhook()`, `autologin()` active-user bypass, and `Cron_model` data-loss/timestamp bugs (`contracts_sign_reminder_check` and `auto_import_imap_tickets`) first.  
**Lean:** -150 lines, -8 runtime npm dependencies possible (moving `@codemirror/*` to `devDependencies` and deduplicating SMTP OAuth).  
**Not checked:** Live execution/tests (no test suite exists and the shell workspace `c:\Users\E10\coderabbit\crm` does not exist so `php -l`/runtime checks could not run), `application/views/`, `system/`, `vendor/`, `pipe.php` downstream `Tickets_model`, and `modules/goals/`, `modules/menu_setup/`, `modules/theme_style/`, `modules/surveys/` internals.
