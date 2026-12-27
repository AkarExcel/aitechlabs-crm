# Namecheap cPanel & GitHub CI/CD Deployment Guide

This repository (`AkarExcel/aitechlabs-crm`) deploys automatically from GitHub (`main`) to Namecheap cPanel over **SSH + `rsync`** using [`.github/workflows/ci-cd.yml`](.github/workflows/ci-cd.yml) and [`.deployignore`](.deployignore).

---

## How the Pipeline Works

1. **Pull Requests & Pushes to `main` (`ci` job):**
   - Verifies no live `application/config/app-config.php`, `.env`, or private keys were committed.
   - Verifies `.deployignore` protects live customer data (`uploads/`, `media/`, `temp/`, `application/cache/`, `app-config.php`, `.htaccess`).
   - Runs **PHP 8.2 syntax lint** (`php -l`) matching `server240`'s active CloudLinux PHP 8.2 runtime on all project PHP files (`application/` excluding `vendor/`, `modules/`, root `.php` files).
   - Runs **JavaScript syntax checks** (`node --check`) on custom JS files under `assets/js/`.
2. **Deploy to Namecheap (`deploy` job on `main` push or manual `workflow_dispatch`):**
   - Runs **only after `ci` passes**.
   - Uses checksum-based `rsync --delete` with `D755,F644` permissions over SSH (defaulting to Namecheap Shared Hosting port **`21098`**).
   - Syncs changed code only, while preserving live server `app-config.php`, `.htaccess`, server-only `modules/hrm/`, `uploads/`, `media/`, `temp/`, `application/cache/`, `application/logs/`, and `.well-known/`.

---

## One-Time Namecheap cPanel Setup

### 1. Enable SSH Access in Namecheap (Required — currently `noshell`)
Live inspection of `server240.web-hosting.com` showed shell access for `aiteukst` is currently `/usr/local/cpanel/bin/noshell` and `/home/aiteukst/.ssh` does not exist yet:
1. Log in to **Namecheap Dashboard → Hosting List → Manage → Advanced → Manage Shell** (or cPanel **Security → SSH Access**) and turn **SSH Access ON**.
2. Namecheap Shared Hosting uses SSH port **`21098`** (and `rsync 3.1.3` is already available on `server240.web-hosting.com`).

### 2. PHP Version Verified (`8.2`)
CloudLinux PHP Selector on `server240.web-hosting.com` is configured for **`PHP 8.2`** (`8.2.37` CLI).
- `.htaccess` is excluded in `.deployignore`, so LiteSpeed/Apache rewrite rules and AutoSSL files under `.well-known/` stay untouched.

### 3. Generate a Dedicated Deploy SSH Key
Generate a new Ed25519 key pair (no passphrase) on your local machine (PowerShell) or inside cPanel **Terminal**:

```powershell
ssh-keygen -t ed25519 -C "github-actions-aitechlabs-crm" -f "$env:USERPROFILE\.ssh\namecheap_deploy" -N '""'
```

1. Copy the **public key** (`namecheap_deploy.pub`) into cPanel:
   - In cPanel → **Security → SSH Access → Manage SSH Keys → Import Key** (paste public key, then click **Manage → Authorize**), **or**
   - Append the `.pub` line to `/home/aiteukst/.ssh/authorized_keys` (folder `700`, file `600`).
2. Keep the **private key** (`namecheap_deploy`) for GitHub Secrets in the next step (never commit it to Git).

### 4. Production Directory Already Verified
`/home/aiteukst/crm.aitechlabsglobal.com` (`https://crm.aitechlabsglobal.com/`) already has:
- `application/config/app-config.php`
- `.htaccess`
- Server-only module `modules/hrm/` (protected in `.deployignore` so `rsync --delete` will not remove it)

---

## One-Time GitHub Repository Setup

Go to **GitHub → `AkarExcel/aitechlabs-crm` → Settings → Secrets and variables → Actions** (or configure under an Environment named **`production`**):

| Secret Name | Required | Verified Value for This Server | Notes |
| --- | --- | --- | --- |
| `CPANEL_SSH_HOST` | Yes | `server240.web-hosting.com` | Verified cPanel host |
| `CPANEL_SSH_USER` | Yes | `aiteukst` | Verified cPanel username |
| `CPANEL_SSH_KEY` | Yes | Full contents of `namecheap_deploy` private key | Keep passphrase empty for CI |
| `CPANEL_DEPLOY_PATH` | Yes | `/home/aiteukst/crm.aitechlabsglobal.com` | Verified `crm.aitechlabsglobal.com` document root |
| `CPANEL_SSH_PORT` | No | `21098` | Defaults to `21098` if omitted |
| `CPANEL_SSH_KNOWN_HOSTS` | No | Output of `ssh-keyscan -p 21098 -H server240.web-hosting.com` | Optional pinned host key; auto-scanned if omitted |
| `APP_HEALTHCHECK_URL` | No | `https://crm.aitechlabsglobal.com/` | Optional HTTP check after deploy (`>= 500` fails workflow) |

---

## Testing Safely with Dry Run

Before your first live deployment:
1. Open **GitHub → Actions → CI & Deploy to Namecheap cPanel → Run workflow**.
2. Check **`Preview rsync changes without modifying the Namecheap server` (`dry_run: true`)**.
3. Click **Run workflow** and review the `rsync` itemized diff in the `Deploy to Namecheap cPanel` log to confirm only intended files will sync and `uploads/`, `app-config.php`, and `.htaccess` stay untouched.
4. Re-run with `dry_run: false` (or push to `main`) for live deployment.
