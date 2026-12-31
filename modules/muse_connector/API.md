# CRM API for the assistant

**Base URL:** `https://<crm-domain>/muse_connector/api/v1` (include the folder if the CRM is in one: `https://<crm-domain>/<folder>/muse_connector/api/v1`)
**Auth:** `Authorization: Bearer <token>` on all calls but `/health`. If the host strips that header, send `X-Muse-Token: <token>`.
**Format:** JSON. Times ISO 8601; dates `YYYY-MM-DD`; missing values `null`. Lists take `page`, `per_page` (100, max 500) and return
`{"data":[...],"meta":{page,per_page,total,total_pages}}`. 60 requests a minute. HTTPS only.

## Clients (`clients:read`)
| Endpoint | Parameters |
|---|---|
| `GET /health` (no token) → `{status, app, version}` | |
| `GET /clients` | `search`, `status` (active/inactive/all), `updated_since` |
| `GET /clients/{id}` → client + `address`, `contacts`, `notes_summary`, `related` | money only with `finance:read` |
| `GET /clients/{id}/activity` → `type, summary, outcome, created_at, next_follow_up_at, source` | |
| `GET /clients/due-for-contact` (never contacted first) | `days`, `status` |
| `GET /clients/follow-ups` (follow-ups due or missed; adds `next_follow_up_at, overdue, about`) | `within_days` (0), `status` |
| `GET /clients/birthdays` (adds `next_birthday, days_until`) | `within_days` (14), `status` |
| `POST /clients/{id}/activity` — needs `clients:write-activity` | `type`* (call/whatsapp/email/meeting/note), `summary`*, `outcome`, `next_follow_up_at` |

Client: `id, name, phone, whatsapp, email, company_or_type, status, date_of_birth, created_at, last_contacted_at, tags`

## Business (`business:read`)
| Endpoint | Parameters | Fields |
|---|---|---|
| `GET /summary` | | `clients{total,active,due_for_contact,follow_ups_due,birthdays_this_week}, tasks{total_open,total_overdue,mine_open,mine_overdue,awaiting_confirmation}, leads{new_this_week}, approvals_pending_on_me` |
| `GET /approvals/pending` | | `type, id, title, requested_by, created_at, age_days`, `amount` (finance) |
| `GET /tasks` | `status` (open, not_started, in_progress, testing, awaiting_feedback, awaiting_confirmation, complete), `assignee_id`, `due_before`, `overdue=1`, `waiting_confirmation=1`, `search` | `id, title, status, priority, assignee, assignees, due_at, overdue, created_at, completed_at, related_client_id` |
| `GET /leads` | `status` (name, id, lost, junk), `source`, `created_since`, `search` | `id, name, phone, email, company, interest, notes, status, source, assigned_to, converted, created_at, last_activity_at` |
| `GET /staff` | | `id, name, role, email, phone` |
| `GET /properties` | | `name, location, type, status, price_from, price_to, units{total,available,reserved,sold}, units_available` |
| `GET /sales` | `client_id`, `with_balance=1` | one per client and invoice: `client, property, units, date, invoice, next_payment_due, overdue`; `amount, paid, balance` (finance) |
| `GET /projects` | | `id, name, status, client, start_date, deadline` |
| `GET /subscriptions` | | `id, name, client, status, next_billing_date, ends_at` |
| `GET /courses`, `GET /enrolments` (staff training) | | course or enrolment with staff and session dates |

## Finance (`finance:read`)
| Endpoint | Parameters | Fields |
|---|---|---|
| `GET /finance/fund-requests` | `status` (pending, pending_authorization, pending_approval, pending_md_approval, pending_disbursement, disbursed, rejected, cancelled) | `id, reference, title, requested_by, amount, amount_paid, currency, status, on_hold, created_at` |
| `GET /finance/payments` | `since`, `status` (of the invoice) | `id, client, amount, method, status, paid_at, reference, invoice` |
| `GET /finance/invoices` | `status`, `client_id`, `since` | `id, number, client, date, due_date, total, paid, balance, status` |
| `GET /finance/payroll` | | `month, status` (draft/waiting_for_md/approved), `staff_count, submitted_at, approved_at` |

## Changes (`business:write`, only when switched on in the CRM)
Ask the user to confirm before any of these.

| Endpoint | Body |
|---|---|
| `POST /clients` | `name`*, `phone` or `email`*, `company`, `address`, `city`, `state`. A match on phone, email or name gives **409** with `existing` |
| `POST /tasks` | `title`*, `description`, `assignee_ids` [staff ids], `due_date`, `start_date`, `priority` (low/medium/high/urgent), `related_client_id`. The CRM may require some of these |
| `PATCH /tasks/{id}` (or POST) | `status` (not_started/in_progress/testing/awaiting_feedback/complete), `comment`. No reassigning. A task waiting for confirmation cannot be changed |
| `PATCH /leads/{id}` (or POST) | `status`, `note`. Converting to a client is done in the CRM |

There is no way to delete, approve, pay, change prices, staff, permissions or settings, or send bulk messages.

## Errors
`{"error":{"code","message","fields"}}`: 401 `unauthenticated`; 403 `missing_scope`, `human_only`, `forbidden`, `https_required`; 404 `not_found`;
405; 409 `duplicate`; 422 `validation_failed`, `blocked`; 429 `rate_limited` (`Retry-After`); 501 `not_available`; 500 `server_error`.
Repeating a POST records it twice.
