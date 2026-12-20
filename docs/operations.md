---
title: Installation and operations
---

[← Help home](index.md)

# Installation and operations

This guide is for the **IT staff** who install and run PitoVault. The [README](https://github.com/dmasikondo/pito-vault26#readme) has the full installation steps. This page covers what keeps a live installation healthy, and how to fix common problems.

**On this page:** [Requirements](#requirements) · [Installing](#installing) · [Encryption key](#back-up-the-encryption-key) · [Queue worker and scheduler](#queue-worker-and-scheduler) · [Mail](#mail) · [Web server logs](#web-server-logs) · [Settings](#settings) · [Updating](#updating) · [Moving servers](#moving-to-another-server) · [Troubleshooting](#troubleshooting)

## Requirements

- PHP 8.3 or higher, Composer, Node.js and npm
- PostgreSQL 15 or higher
- An SMTP mail account for staff invitations and notifications
- Optional: a Tor hidden service in front of the site, for reporters who want the strongest anonymity
- HTTPS for the offline page and faster repeat visits: `public/sw.js` (a service worker) must be served from the site root, which happens by default when the web server's document root is `public/`. Browsers only run it over HTTPS or on `localhost`; without it the site still works, just without these extras

## Installing

In short (see the [README](https://github.com/dmasikondo/pito-vault26#readme) for details):

```bash
git clone https://github.com/dmasikondo/pito-vault26.git
cd pito-vault26
composer install && npm install
cp .env.example .env
php artisan key:generate
php artisan pitovault:key        # report encryption key, back it up!
# edit .env: APP_ENV=production, APP_DEBUG=false, database, mail, PITOVAULT_ADMIN_EMAIL
php artisan migrate --seed        # roles, superadmin, departments
npm run build
```

> ⚠️ **Set `APP_ENV=production` before running the seeder on a live server.** With `APP_ENV=local`, the value in `.env.example`, it also creates demo staff accounts that all have the password `password`.

The seeder creates the first super administrator from `PITOVAULT_ADMIN_EMAIL` and `PITOVAULT_ADMIN_PASSWORD`. If no password is set, a random one is printed **once**, so copy it then.

## Back up the encryption key

`PITOVAULT_ENCRYPTION_KEY` in `.env` encrypts every report and evidence file.

- **Keep a copy away from the server,** for example in an offline password manager or a sealed envelope in a safe.
- If it is lost, every report and evidence file is **permanently unreadable**. Nobody can recover them.
- `php artisan pitovault:key` refuses to replace a key that is already set. Never work around this on a live system.
- Back up the database **and** `storage/app/private/reports` (the encrypted evidence files) together.

## Queue worker and scheduler

Production needs two background processes. Without them, things fail quietly.

| Process | What breaks without it |
| --- | --- |
| **Queue worker** (`php artisan queue:work`) | Notification **emails and push notifications** are never sent: case assigned, status changed, manual assignment needed, integrity results. In-app notifications still appear, but emails and pushes pile up in the `jobs` table. |
| **Scheduler** (`php artisan schedule:run` every minute) | The daily 06:00 integrity check and its email to administrators never run, and expired counts used for the report limits aren't deleted (`pitovault:prune-cache`, every hour). |

**Queue worker with Supervisor** (Linux), e.g. `/etc/supervisor/conf.d/pitovault-worker.conf`:

```ini
[program:pitovault-worker]
command=php /var/www/pito-vault26/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/www/pito-vault26/storage/logs/worker.log
```

**Scheduler with cron** (`crontab -e -u www-data`):

```cron
* * * * * cd /var/www/pito-vault26 && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, use Task Scheduler for `schedule:run` and a service wrapper such as NSSM for `queue:work`. For local development, `composer run dev` starts the web server, a queue listener, the log viewer and Vite together.

After every deployment, run `php artisan queue:restart` so the worker loads the new code.

## Mail

Set the `MAIL_*` values in `.env`. Staff invitations are sent straight away, and all other notification emails go through the queue.

**Gmail:** use `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, and an **app password** (Google Account → Security → App passwords; two-step verification must be on). Your normal Gmail password won't work. Errors such as `Unable to connect with STARTTLS` or `Connection closed unexpectedly` usually mean the wrong password, a blocked port, or Google refusing the sign-in.

Emails that fail are kept in the `failed_jobs` table:

```bash
php artisan queue:failed         # list them
php artisan queue:retry all      # send them again once mail works
php artisan queue:flush          # or discard them
```

## Web server logs

PitoVault doesn't save visitors' internet addresses, but web servers usually log the address of every visitor with the page they opened. The confirmation page's address contains the tracking token, so **a normal access log can link a reporter to their report**. Turn it off for this site.

- **Nginx:** add `access_log off;` to every `server` block that serves PitoVault, including the one Certbot creates for HTTPS, then reload Nginx.
- **Apache:** remove the site's `CustomLog` line, and check that no server-wide `CustomLog` applies to it.
- **Anything in front of the site,** such as Cloudflare, a load balancer or your hosting company, may keep its own logs. Check its settings too.

If the site was already running with access logs on, delete the old log files, including the rotated copies (such as `access.log.1` and `access.log.2.gz`), and remember any backups of them.

Error logs can also contain visitors' addresses. Keep them for as short a time as you can, and limit who can read them.

## Settings

| `.env` variable | Purpose |
| --- | --- |
| `PITOVAULT_ENCRYPTION_KEY` | Report encryption key (created by `php artisan pitovault:key`). |
| `PITOVAULT_ADMIN_EMAIL`, `PITOVAULT_ADMIN_PASSWORD` | The first super administrator, used by the seeder. |
| `PITOVAULT_REQUIRE_SECOND_FACTOR` | Whether staff must set up an authenticator app or passkey before they can open the staff area (default: on, except when `APP_ENV=local`). Keep it on for a live site. |
| `PITOVAULT_ONION_URL` | Tor address, shown on the home page when set. |
| `APP_LOCALE` | The default language (default `en`). The staff area and staff emails always use it. The reporting pages open in a visitor's browser language when it is one of English, chiShona, isiNdebele, Português, Français or Español (listed under `locales` in `config/pitovault.php`), and visitors can choose another from the language menu. |
| `PITOVAULT_REPORTS_PER_HOUR` | Reports one internet connection can send in an hour (default 20). Form mistakes don't count. Keep it generous, because an office or a mobile network can share one address. |
| `PITOVAULT_SHARED_REPORTS_PER_HOUR` | The same for everyone on the Tor address together, because the server can't tell them apart (default 100). |
| `PITOVAULT_WRONG_TOKENS` | Wrong tracking tokens one connection can enter in 10 minutes (default 20). Correct tokens never count. |
| `PITOVAULT_SHARED_WRONG_TOKENS` | The same for everyone on the Tor address together (default 100). |
| `PITOVAULT_MESSAGES_PER_HOUR` | Messages a reporter can send about one report in an hour (default 20). |
| `TRUSTED_PROXIES` | Addresses of proxies in front of the site, separated by commas. See [Behind a proxy](#behind-a-proxy-or-load-balancer). |
| `PITOVAULT_POLICY_URL` | Link to your whistleblower policy, shown at the foot of the report form when set. |
| `PITOVAULT_QUICK_EXIT_URL` | Where the report form's **Quick exit** button goes (default: Google). |
| `PITOVAULT_STALE_CASE_DAYS` | Days without a status change before a case is marked stale (default 14). |
| `PITOVAULT_OUTSIDE_CONTACT` | An independent body reporters can contact instead, shown on the report form and tracking page when set. See [Your organisation](organisation.md#reporting-outside-the-organisation). |
| `PITOVAULT_DOCS_URL` | Where the staff sidebar's **Documentation** link and the public footer's **Help** link go (default: this help site on GitHub Pages). A **backup copy** link to the same guides, served by the app at `/help`, is shown beside it for networks that block GitHub Pages. Set it to `/help` to link only the built-in copy. |
| `PITOVAULT_AI_HELP_ENABLED` | Set to `true` to turn on the **Ask a question** assistant at `/help/ask`, linked from the public footer and the staff sidebar (default: off). Visitors can ask 10 questions a minute, up to 500 characters each. |
| `PITOVAULT_AI_PROVIDER` | The AI service that answers: `groq` (default, has a free tier), `anthropic`, `gemini`, `mistral`, `openai` or `openrouter`. |
| `GROQ_API_KEY` | Free API key from console.groq.com, needed when the provider is `groq`. For another provider, set its key instead, e.g. `ANTHROPIC_API_KEY`. |
| `PITOVAULT_AI_MODEL` | The model to use (default `openai/gpt-oss-120b`, an open model on Groq). With Anthropic, use e.g. `claude-opus-5-5`. |
| `PITOVAULT_AI_WEB_SEARCH` | Set to `true` to let the assistant search the web for questions the help guides don't cover, such as who leads your organisation (default: off). It makes at most 2 searches per question, and marks answers from the web. Works with `groq` (only the `openai/gpt-oss` models), `anthropic`, `gemini`, `openai` and `openrouter`. |
| `PITOVAULT_PUSH_PUBLIC_KEY`, `PITOVAULT_PUSH_PRIVATE_KEY` | Keys for staff push notifications (created by `php artisan pitovault:push-keys`). Without them, push is off and staff get notices in PitoVault and by email only. Back them up: new keys turn push off on every device until staff turn it on again. Push needs HTTPS. |
| `PITOVAULT_PUSH_SUBJECT` | A contact address push services can use if something goes wrong, as `mailto:` (default: `mailto:` and `PITOVAULT_ADMIN_EMAIL`). |
| `PITOVAULT_AI_CONTEXT_CHARACTERS` | How much of the help guides is sent with each question, in characters (default 12000). Only the sections most relevant to the question are sent. |

### Behind a proxy or load balancer

If visitors reach the site through Cloudflare, a load balancer or another proxy, set `TRUSTED_PROXIES` to its addresses. Otherwise every visitor seems to come from the proxy, and one busy hour could block all reporters. Leave it empty when visitors connect straight to your web server. Don't use `*` unless the server can only be reached through the proxy, because visitors could then fake their address to get around the limits.

### Protecting the Tor address from flooding

Everyone on the Tor address shares one allowance, so one person could use it up and block other Tor reporters for up to an hour. Tor has its own protection, which makes heavy users do extra work. With Tor 0.4.8 or newer, add this below your `HiddenServicePort` line in `torrc`, then restart Tor:

```
HiddenServicePoWDefensesEnabled 1
```

Some Tor packages are built without this feature. If Tor refuses to start, remove the line.

### AI limits

Free AI tiers have per-minute and daily limits shared by everyone using the site. On Groq's free tier that is roughly one question a minute across all visitors. When the limit is reached, visitors see "The assistant isn't available right now" and can try again shortly. Questions that need a web search use several times more of the limit. A paid plan or another provider raises the limit.

Departments are seeded from `database/seeders/DepartmentSeeder.php`. Edit the list to suit your organisation, then run `php artisan db:seed --class=DepartmentSeeder`. It is safe to run again.

## Updating

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan migrate --force
php artisan db:seed --class=DepartmentSeeder --force
php artisan optimize
php artisan queue:restart
php artisan up
```

Updating from a version before December 2026 signs everyone out once, because it removes old sessions that held visitors' internet addresses. Backups made before the update still contain them. Also check your [web server logs](#web-server-logs).

Visitors' browsers pick up the new styles and scripts on their next visit. If you change `public/sw.js` itself in a way that should clear what browsers have saved, raise `CACHE_NAME` (for example `pitovault-v2`).

## Moving to another server

Copy the original `PITOVAULT_ENCRYPTION_KEY` into the new `.env`, along with the database and `storage/app/private/reports`. **Do not** run `php artisan pitovault:key` on the new server: a new key cannot decrypt the old data.

## Troubleshooting

### Reporters see "Something went wrong while submitting. Please try again."
Check `storage/logs/laravel.log`. The most common cause after an update is a **migration that hasn't been run**, e.g. `relation "integrity_chain_head" does not exist`. Run `php artisan migrate --force`. A missing or wrong `PITOVAULT_ENCRYPTION_KEY` also stops submissions.

### Staff see notifications in the app but get no emails
The queue worker isn't running, or mail is failing. Check that rows are piling up with `SELECT count(*) FROM jobs;`, start the worker (see [above](#queue-worker-and-scheduler)), and check `php artisan queue:failed`. When a worker first starts after a long gap, it sends every waiting email at once. Run `php artisan queue:clear` first if you'd rather discard old ones.

### Staff turned push notifications on but nothing arrives
Push notifications use the queue like emails, so check the queue worker first. The server must also be able to reach the browser push services over HTTPS (`fcm.googleapis.com`, `updates.push.services.mozilla.com` and `*.notify.windows.com`); a firewall that blocks them stops push silently, and `storage/logs/laravel.log` shows "Push service refused a notification" or "could not be sent". Ask the staff member to use **Send a test notification** under **Settings → Notifications**, which sends straight away without the queue.

### New staff never receive their invitation
Invitations don't use the queue, so the problem is the mail settings. Check `storage/logs/laravel.log` for the SMTP error, fix `.env`, run `php artisan config:clear`, then resend the invitation from the person's profile.

### A staff member lost their phone or passkey
An administrator selects **Reset sign-in** on their profile. If nobody can do that, for example because the only super administrator is locked out, run this on the server:

```bash
php artisan pitovault:reset-sign-in person@example.org
```

It removes their authenticator app and passkeys, signs them out and emails a set-password link, so the mail settings must work. The link expires after 60 minutes. Keep at least two super administrators, so one can always reset the other.

Sessions are ended at once only with `SESSION_DRIVER=database`, the default.

### Integrity check failed
Run the full check on the server:

```bash
php artisan pitovault:verify-integrity --files
```

It lists each problem: altered, missing, unlinked or unsealed records, and changed or deleted evidence files. Don't edit records to "fix" the chain. Instead:

1. Find out what changed and how: database access logs, backups, who had server access.
2. Compare the seal codes in administrators' daily integrity emails to narrow down when it happened.
3. Restore affected records from a backup taken before that time, if appropriate.

### "Unable to locate file in Vite manifest"
The front end hasn't been built. Run `npm run build`.

### Changes to `.env` have no effect
Configuration is cached. Run `php artisan config:clear`, or `php artisan optimize` in production, then `php artisan queue:restart`.

### The scheduled integrity email stopped arriving
Check that the cron entry exists and runs as the right user, run `php artisan schedule:list` to confirm the task, and make sure the queue worker is running, because the email itself goes through the queue.
