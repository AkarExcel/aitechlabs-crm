# Muse Connector

A token-secured REST API over this CRM for an external AI assistant: clients, read-only business and finance views, and a few
safe changes. It changes no core CRM file.

## Install

1. In the CRM: **Setup > Modules**, upload `muse_connector.zip`, then **Activate**.
2. Open **Setup > Muse Connector**. Check the CRM name and the number of days before a client is due for contact.
3. Check it answers (replace the address with yours; add the folder if the CRM is in one):

```bash
curl https://your-crm.example.com/muse_connector/api/v1/health
```

Install it the same way on each CRM. Each has its own settings and tokens.

## Upgrade from 1.0.0

1. **Setup > Modules**, upload `muse_connector.zip` over the installed module.
2. Click **Upgrade Database** beside Muse Connector.

Your token keeps working with the permissions it had. To give the assistant more, create a new token with more permissions and
revoke the old one. Changes stay off until you switch them on.

## Switching things on

**Setup > Muse Connector > Settings > Endpoint groups.** Clients, business and finance are on; **Changes** is off. A group being
on does nothing by itself: the token must also have the permission (`business:read`, `finance:read`, `business:write`).
Turn on Changes only after you are satisfied with the read-only answers.

## Issue and revoke a token

**Setup > Muse Connector > Access tokens** (administrators only).

- Name it `muse-agent`, tick what it may do, click **Create token**. Copy it then: it is shown once and only its hash is kept.
- `clients:read` and `clients:write-activity` for calls and follow-ups; `business:read` for tasks, leads, sales and approvals;
  `finance:read` only if the assistant should see money; `business:write` to add clients and change tasks and leads.
- Changes can only be made with a token issued by an administrator, and are recorded under that person's name.
- To change what a token may do, issue a new one and revoke the old one.
- **Regenerate** replaces a token with the same name and scopes. **Revoke** stops it at once.
- A token stops working if the administrator who issued it is deactivated.

## Calls

```bash
export CRM=https://your-crm.example.com/muse_connector/api/v1
export TOKEN=paste-the-token-here
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients?search=ada&per_page=20"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients/12"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients/12/activity"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients/due-for-contact?days=30"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients/birthdays?within_days=14"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/clients/follow-ups"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/summary"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/approvals/pending"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/tasks?overdue=1"
```

```bash
curl -H "Authorization: Bearer $TOKEN" "$CRM/finance/fund-requests?status=pending"
```

```bash
curl -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"type":"call","summary":"Asked for the price list","outcome":"interested","next_follow_up_at":"2026-12-30"}' \
  "$CRM/clients/12/activity"
```

Response shapes and error codes are in `API.md`, which is the page to give the assistant.

## How the data is worked out

- **Client** = a CRM customer; name, phone and email come from the primary contact.
- **Date of birth / WhatsApp**: read from a customer or contact custom field (found by its name, or chosen in settings). Without
  one the value is `null`; without a date of birth field, birthdays replies 501.
- **Last contacted**: the latest of a contact logged through the API, the date on a customer's note ("I got in touch with this
  customer"), and the last contact of the lead the customer came from. Emails and calls not recorded in the CRM cannot be seen.
- Every logged activity, including type `note`, updates "last contacted". By default a copy also goes on the customer's Notes tab,
  under the name of whoever issued the token. This can be switched off.
- **updated_since**: the CRM keeps no "last edited" time for customers. It covers new clients, notes, contacts logged, and edits
  to the client or contact made after this module was installed.
- **tags** are the client's customer groups.

- **Follow-ups** are the dates saved when a contact was logged through the API. Logging the next contact clears the date.
- **Approvals** follow each module's own rules for who must act next. Grievances are confidential and are not listed.
- **Properties and sales** come from Project Register. One invoice can cover several units, so sales are listed per client and
  invoice. "Next payment due" is the payment plan's end date, or else the invoice due date.
- **Courses and enrolments** are staff training from HR.
- **interest** on a lead is filled only if there is a lead custom field with "interest" in its name; the lead's description is
  returned as `notes`.

## Changes made by the assistant

They go through the CRM's own functions, so people are notified as usual (a new task emails its assignees) and Task Control's
required fields and confirmation step apply. A new client gets no welcome email and no portal password, and, like a converted
lead, has email notifications switched off until you tick them.

## Uninstall

Deactivating switches the API off and keeps everything. Uninstalling also removes the module's own tables (tokens, audit log,
logged activity, follow-up dates) and settings. Notes already on customers stay.

## Tests

`tests/run.php` is for a **local copy** of the CRM only: it adds temporary tokens, clients, a task and a lead, and removes them
afterwards (notifications and activity log lines stay). It refuses any address that is not localhost.

```bash
php modules/muse_connector/tests/run.php --url=http://localhost:8090 --db=my_local_db
```
