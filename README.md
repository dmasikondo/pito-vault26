# PitoVault

> An open-source, encrypted and tamper-evident whistleblowing platform, designed for institutions in low-bandwidth environments.

PitoVault lets anyone report wrongdoing **without an account and without giving their name**, and gives the institution a structured, accountable way to investigate. Reports and evidence are encrypted, and every record is sealed in a blockchain-inspired hash chain, so changes made behind the application's back can be detected.

📚 **User guides and FAQ:** [dmasikondo.github.io/pito-vault26](https://dmasikondo.github.io/pito-vault26/) for reporters, case handlers, administrators and IT staff. Each installation also serves the same guides at `/help` and links them as a backup copy, for networks that block GitHub Pages. The reporter guide is also available in chiShona, isiNdebele, French and Portuguese.

| Reporting | Handling a case |
| --- | --- |
| ![Step 1 of the report form: choosing a category](docs/assets/screenshots/report-step1.png) | ![The staff case page, with demo data](docs/assets/screenshots/staff-case-page.png) |

**Contents:** [About](#about-the-project) · [How it works](#how-it-works) · [Features](#features) · [Security](#security-and-privacy) · [Technology](#technology) · [Getting started](#-getting-started) · [Production](#running-in-production) · [Settings](#settings) · [Commands](#commands) · [Updating](#updating) · [Backups and moving servers](#backups-and-moving-servers) · [Troubleshooting](#troubleshooting) · [Contributing](#contributing) · [Licence](#licence)

---

## About the project

Across Sub-Saharan Africa, traditional ways of reporting corruption, such as suggestion boxes and telephone hotlines, remain vulnerable to interference and cannot be independently verified. PitoVault is a research prototype, built using Design Science Research Methodology (DSRM), that explores what a trustworthy alternative looks like where statutory whistleblower protection is weak or missing.

It is designed around six requirements:

| Requirement | How PitoVault addresses it |
| --- | --- |
| **Network anonymity** | No reporter accounts or names. The site can be served as a Tor hidden service, which [you set up on the server](#tor-hidden-service-optional); PitoVault then shows the address on its home page. |
| **Evidentiary integrity** | Reports and evidence are encrypted, and each evidence file has a SHA-256 fingerprint. |
| **Accessibility** | Browsers save the design files for faster repeat visits, and an offline page and home page copy for when the connection drops. |
| **Institutional workflow** | Roles, teams, assignment, case stages, notifications and metrics for the investigating body. |
| **Tamper-evident auditability** | Every report, evidence file, message and case log entry is sealed in a blockchain-inspired hash chain that is checked daily. |
| **Open-source sustainability** | The code can be inspected by anyone, so nobody has to trust a "black box". |

The default departments and report categories suit a polytechnic (Harare Polytechnic). See [Adapting it to your institution](#adapting-it-to-your-institution).

## How it works

1. **Report.** Someone opens the site, picks a category, describes what happened and optionally attaches evidence.
2. **Save the codes.** They receive a **tracking token**, the only way to check on the report, and a **receipt code**, which helps prove it was not changed later.
3. **Assign.** The report goes to an investigator outside the department it concerns, automatically or by an administrator's choice.
4. **Investigate.** Staff move the case through its stages, and every step is logged:
   **Submitted → Received → Under Review → Investigating → Resolved**. An open case can also be **Closed** without resolution, and finished cases can be reopened.
5. **Follow up.** The reporter uses the token to see the status, check that the report still matches its seal, and exchange messages with the people handling it. Staff names and notes are never shown.

## Features

**For reporters**
- Three-step form with 12 categories and a review before sending
- Up to 2 evidence files of 2 MB each (JPG, PNG, WEBP or PDF)
- A warning, worked out only in the browser, when the text seems to contain identifying details
- Asks only for an approximate month and year, never an exact date
- Two-way anonymous messages: answer questions and add evidence later using only the tracking token
- **Quick exit** button that leaves the page and removes it from the Back button's path
- Optional link to your whistleblower policy and an independent outside contact

**For staff**
- Case list with search and filters, encrypted notes, priorities and a full case log
- Messages with the reporter, who never learns the staff member's name
- Automatic assignment to the eligible investigator with the fewest open cases. Sexual harassment reports are always assigned by hand.
- Conflict-of-interest rule: assigning someone from the department concerned requires a recorded reason
- Supervisor teams with workload balance and comparison
- Metrics with CSV export
- In-app and email notifications, plus optional browser push that carries no case details
- Required two-step sign-in: every staff member needs an authenticator app or a passkey
- Integrity page for checking every sealed record

**Optional AI help assistant.** Off by default. It answers questions about using PitoVault from the guides in `docs/`. Questions go to the AI provider you choose; reports, evidence and case notes are never sent.

### Staff roles

| | Investigator | Supervisor | Administrator | Super administrator |
| --- | --- | --- | --- | --- |
| Sees cases | Own | Own and team's | All | All |
| Moves cases forward, adds notes | ✅ | ✅ | ✅ | ✅ |
| Closes, reopens, assigns, changes priority | ❌ | Team's cases | All cases | All cases |
| Adds staff | ❌ | ❌ | Supervisors and investigators | Any role |
| Manages teams, automatic assignment, integrity checks | ❌ | ❌ | ✅ | ✅ |

There is no public sign-up. Staff are invited by email and set their own password.

## Security and privacy

- **Encryption at rest.** Report text, reporter contact details, case notes and evidence files use AES-256-CBC with an HMAC-SHA256 signature. The key, `PITOVAULT_ENCRYPTION_KEY`, is separate from Laravel's `APP_KEY`.
- **Evidence.** Photos are re-encoded to remove hidden metadata such as GPS location and phone model. Files are stored under random names and original filenames are not kept. **PDFs are not changed**, so they may still contain an author's name.
- **Blockchain-inspired hash chain.** Each seal holds a keyed fingerprint (HMAC-SHA256) of the record and the SHA-256 hash of the seal before it. Changing, deleting or inserting a record outside the application breaks the chain. The idea of linking each record to the one before it is borrowed from blockchain, but PitoVault does not use a blockchain: there is no distributed network, mining or cryptocurrency, and the chain is kept in your own database.
- **Outside record.** Administrators are emailed the latest seal code every day. Someone who rewrote the whole chain would produce codes that no longer match those emails.

**What it does not protect against**
- Encryption protects a stolen database or backup. It does not hide reports from authorised staff, or from someone who controls the server and its key.
- The chain shows *that* something changed. It does not prevent the change or restore the record.
- PitoVault doesn't save visitors' internet addresses, but the web server still receives them and may write them to its own logs, next to page addresses that can contain a tracking token. [Turn those logs off](docs/operations.md#web-server-logs). Tor is the strongest protection for reporters.

More in the [privacy and security FAQ](docs/privacy-security.md). To report a vulnerability, please use the repository's private security advisory page, not a public issue.

## Technology

| Part | Used |
| --- | --- |
| Backend | PHP 8.3+, [Laravel 13](https://laravel.com/), Laravel Fortify (sign-in) |
| Interface | [Livewire 4](https://livewire.laravel.com/), [Flux UI](https://fluxui.dev/) free edition, [Alpine.js](https://alpinejs.dev/), [Tailwind CSS 4](https://tailwindcss.com/) |
| Build | Vite 8 |
| Database | [PostgreSQL](https://www.postgresql.org/) |
| Tests | [Pest 4](https://pestphp.com/) |

---

## 🚀 Getting Started

These steps set up a copy on your own computer. For a live server, read [Running in production](#running-in-production) as well **before you start**.

### Prerequisites

- **PHP 8.3 or higher** with the extensions `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`, `gd` (with JPEG, PNG and WebP support), `exif`, `intl`, `curl`, `dom` and `xml`. The tests also need `pdo_sqlite`. Run `php -m` to list what you have.
- **Composer 2**
- **Node.js 20.19+, or 22.12 or higher**, with npm
- **PostgreSQL 15 or higher**
- **Git**

### Installation

> Follow the steps in order. Don't use `composer run setup`: it skips the report encryption key and the first administrator account.

1. **Get the code**

   ```bash
   git clone https://github.com/dmasikondo/pito-vault26.git
   cd pito-vault26
   ```

2. **Install the dependencies**

   ```bash
   composer install
   npm install
   ```

3. **Create the environment file and application key**

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Generate the report encryption key**

   ```bash
   php artisan pitovault:key
   ```

   This writes `PITOVAULT_ENCRYPTION_KEY` to `.env`.

   > ⚠️ **Back this key up somewhere safe, away from the server.** If it is lost, every report and evidence file is permanently unreadable. The command refuses to replace a key that is already set.

5. **Create the database**, for example in `psql` as the `postgres` user:

   ```sql
   CREATE USER pitovault WITH PASSWORD 'choose-a-strong-password';
   CREATE DATABASE pitovault OWNER pitovault;
   ```

6. **Edit `.env`.** It starts out set to SQLite, so replace the `DB_` lines:

   ```dotenv
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=pitovault
   DB_USERNAME=pitovault
   DB_PASSWORD=choose-a-strong-password

   # The first super administrator. Use your own address.
   PITOVAULT_ADMIN_EMAIL=you@example.com
   PITOVAULT_ADMIN_PASSWORD=
   ```

   Email can wait on your own computer: with `MAIL_MAILER=log`, messages are written to `storage/logs/laravel.log`.

7. **Create the tables and first accounts**

   ```bash
   php artisan migrate --seed
   ```

   This adds the staff roles, the super administrator and the departments. If you left the admin password empty, a random one is printed **once**, so copy it now.

   > ⚠️ While `APP_ENV=local`, this also creates 14 demo staff accounts with the password `password`. **On a live server, set `APP_ENV=production` before this step.**

8. **Build the front end and start the app**

   ```bash
   npm run build
   php artisan serve
   ```

   Open <http://localhost:8000>. Staff sign in at `/login`.

### Working on the code

```bash
composer run dev
```

This starts the web server, queue worker, log viewer and Vite together. Stop it with **Ctrl+C**: closing the terminal can leave a `public/hot` file behind that breaks the page's styles.

- **Demo cases:** with no reports in the database, `php artisan db:seed --class=DemoReportSeeder` adds two teams and eight invented cases. It only runs in the `local` and `testing` environments.
- **Tests:** `composer test:fast` runs the whole suite. It uses an in-memory SQLite database, so your own data isn't touched.

---

## Running in production

Follow the installation steps with the differences below. The [operations guide](docs/operations.md) has more detail.

### 1. Set the environment before seeding

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://report.example.org
LOG_LEVEL=warning
```

`APP_DEBUG=true` on a live site can show settings and report details on error pages.

Then install, migrate and build:

```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan migrate --seed --force
php artisan optimize
```

Run `php artisan optimize` again after every change to `.env`.

### 2. Set up the web server

Point the document root at `public/`, **never** at the project folder, which contains `.env`. The web server's user needs to write to `storage/` and `bootstrap/cache/`:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
```

An example for Nginx with PHP-FPM; adjust the paths and PHP version:

```nginx
server {
    listen 80;
    server_name report.example.org;
    root /var/www/pito-vault26/public;

    index index.php;
    charset utf-8;
    client_max_body_size 8M;

    # Access logs would record reporters' internet addresses and tracking tokens.
    access_log off;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

**Add HTTPS**, for example with Certbot. Reports should never travel unencrypted, and the offline page, passkeys and push notifications need it. In PHP, `upload_max_filesize` must be at least `2M` and `post_max_size` at least `8M`.

### 3. Set up email

Staff invitations, notifications and the daily integrity result are sent by email.

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=you@example.com
MAIL_PASSWORD=your_app_password
MAIL_FROM_ADDRESS=you@example.com
```

Gmail needs an app password. See [Mail](docs/operations.md#mail).

### 4. Keep two background processes running

| Process | Without it |
| --- | --- |
| **Queue worker:** `php artisan queue:work` | Notification emails and push notifications are never sent |
| **Scheduler:** `php artisan schedule:run`, every minute | The daily 06:00 integrity check never runs, and expired report-limit counts aren't deleted |

The scheduler is one cron entry (`sudo crontab -e -u www-data`):

```cron
* * * * * cd /var/www/pito-vault26 && php artisan schedule:run >> /dev/null 2>&1
```

Keep the queue worker alive with Supervisor, or a service wrapper on Windows. There is a ready-made configuration in the [operations guide](docs/operations.md#queue-worker-and-scheduler).

### 5. Turn on push notifications (optional)

```bash
php artisan pitovault:push-keys
php artisan optimize
```

Back these keys up too. Changing them turns push off on every device.

### Tor hidden service (optional)

PitoVault does not run Tor itself. Install Tor on the server and add this to `/etc/tor/torrc`:

```
HiddenServiceDir /var/lib/tor/pitovault/
HiddenServicePort 80 127.0.0.1:80
```

Restart Tor, then read your address from `/var/lib/tor/pitovault/hostname`. Add it to `server_name` in the web server's configuration, and make sure that address isn't redirected to your public HTTPS site. Finally, show it on the home page:

```dotenv
PITOVAULT_ONION_URL=http://your-address.onion
```

Tor visitors share one, larger limit on reports. See [protecting the Tor address from flooding](docs/operations.md#protecting-the-tor-address-from-flooding).

Back up the `HiddenServiceDir` folder privately: whoever holds its key controls the address.

### First sign-in checklist

- [ ] Sign in, set up an authenticator app or passkey when asked, and change the super administrator's password (**Settings → Security**)
- [ ] Add a second super administrator, so one can reset the other's sign-in
- [ ] Add staff, then build teams (**Staff**, **Teams**)
- [ ] Choose whether reports are assigned automatically (**Settings → Case assignment**)
- [ ] Submit a test report, track it, and check the notification email arrives. Reports can't be deleted in the app, so do this before going live and label it clearly as a test.
- [ ] Run a check on the **Integrity** page
- [ ] Confirm the encryption key is backed up away from the server

### Adapting it to your institution

- **Departments:** edit `database/seeders/DepartmentSeeder.php` before seeding. Running it again only adds missing departments; it doesn't remove or rename any.
- **Categories:** these are defined in `app/Enums/ReportCategoryEnum.php`.
- **Your details:** `docs/organisation.md` is a template for your policy, legal protections and outside contacts. If you publish your own copy of the guides, set `PITOVAULT_DOCS_URL`.

---

## Settings

The main PitoVault settings in `.env`. The [operations guide](docs/operations.md#settings) lists them all.

| Variable | Purpose | Default |
| --- | --- | --- |
| `PITOVAULT_ENCRYPTION_KEY` | Encrypts reports and evidence. **Required.** | none |
| `PITOVAULT_ADMIN_EMAIL`, `PITOVAULT_ADMIN_PASSWORD` | First super administrator, used when seeding | `admin@example.com`, random password |
| `PITOVAULT_REQUIRE_SECOND_FACTOR` | Staff must set up an authenticator app or passkey | on, except when `APP_ENV=local` |
| `PITOVAULT_REPORTS_PER_HOUR` | Reports one internet connection can send in an hour | `20` |
| `PITOVAULT_WRONG_TOKENS` | Wrong tracking tokens one connection can enter in 10 minutes | `20` |
| `TRUSTED_PROXIES` | Your proxy's addresses. **Required behind Cloudflare or a load balancer**, or all visitors share one limit. | none |
| `PITOVAULT_ONION_URL` | Tor address shown on the home page | hidden |
| `PITOVAULT_POLICY_URL` | Whistleblower policy link on the report form | hidden |
| `PITOVAULT_OUTSIDE_CONTACT` | Independent body shown to reporters | hidden |
| `PITOVAULT_QUICK_EXIT_URL` | Where **Quick exit** goes | Google |
| `PITOVAULT_STALE_CASE_DAYS` | Days without a status change before a case is marked stale | `14` |
| `PITOVAULT_DOCS_URL` | Help site linked from the app | this project's help site, with the app's own copy at `/help` linked as a backup |
| `PITOVAULT_PUSH_PUBLIC_KEY`, `PITOVAULT_PUSH_PRIVATE_KEY` | Staff push notifications | off |
| `PITOVAULT_AI_HELP_ENABLED` | AI help assistant. Also needs a provider key, such as `GROQ_API_KEY`. | `false` |

## Commands

| Command | What it does |
| --- | --- |
| `php artisan pitovault:key` | Creates the report encryption key. Never replaces an existing one. |
| `php artisan pitovault:reset-sign-in {email}` | Removes a locked-out person's authenticator app and passkeys, and emails a set-password link. |
| `php artisan pitovault:push-keys` | Creates the push notification keys. Never replaces existing ones. |
| `php artisan pitovault:prune-cache` | Deletes expired cache entries, including report-limit counts. Runs every hour. |
| `php artisan pitovault:verify-integrity` | Checks the whole chain. `--files` also checks every evidence file, and `--notify` emails administrators. |

## Updating

Back up first, then:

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

On a development copy, leave out `--no-dev` and `php artisan optimize`.

## Backups and moving servers

Back up these together, and keep the keys apart from the data:

1. The **database**
2. **`storage/app/private/reports`**, the encrypted evidence files
3. **`.env`**, above all `PITOVAULT_ENCRYPTION_KEY`

To move to another server, copy all three. **Don't** run `pitovault:key` or `key:generate` there: a new report key can't open existing reports, and a new `APP_KEY` breaks staff two-factor sign-in. Run `php artisan pitovault:verify-integrity --files` afterwards to confirm everything arrived intact.

## Troubleshooting

| Problem | Likely cause |
| --- | --- |
| Page has no styling, or huge icons | If no dev server is running, delete `public/hot`, then refresh with Ctrl+F5 |
| "Unable to locate file in Vite manifest" | Run `npm run build` |
| `PITOVAULT_ENCRYPTION_KEY is not set` | Run `php artisan pitovault:key` on a **new** installation. On an existing one, restore the original key from your backup. |
| Changes to `.env` have no effect | Run `php artisan config:clear`, or `php artisan optimize` in production |
| Notices appear in the app but no emails arrive | The queue worker isn't running, or the mail settings are wrong |

More in the [operations guide](docs/operations.md#troubleshooting). Errors are logged in `storage/logs/laravel.log`.

## Contributing

Contributions are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md) first: changes to what users see must update the matching page in `docs/`.

## Licence

Copyright (C) 2026 Dingani Masikondo

PitoVault is free software: you can redistribute it and/or modify it under the terms of the **GNU Affero General Public License**, as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. It is distributed in the hope that it will be useful, but **without any warranty**; without even the implied warranty of merchantability or fitness for a particular purpose. See [LICENSE](LICENSE) for the full terms.

In short, you may use, study, change and share PitoVault. If you change it and let others use your version, including over a network, you must offer those users its source code under the same licence. This summary does not replace the licence.

**Additional permission under section 7 of the GNU AGPL version 3:** if you modify PitoVault, or any covered work, by linking or combining it with [Flux UI](https://fluxui.dev/) (`livewire/flux`), or a modified version of that library, the copyright holder grants you additional permission to convey the resulting work. You do not have to provide the source code of Flux UI itself.

Third-party packages keep their own licences. Flux UI is proprietary software with its own terms.
