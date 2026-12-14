# PitoVault: Trustworthy Whistleblowing Infrastructure

> An open-source, cryptographically secure, and tamper-evident whistleblowing platform designed for low-bandwidth environments.

📚 **Documentation:** user guides and FAQ for reporters, case handlers, administrators and IT staff at [dmasikondo.github.io/pito-vault26](https://dmasikondo.github.io/pito-vault26/).

---

## 📖 About the Project

Across Sub-Saharan Africa, traditional corruption reporting mechanisms—such as physical suggestion boxes and analogue hotlines—remain vulnerable to interference and lack independent verifiability. 

This repository contains the source code for the prototype typical for trsustworthy whistleblowing infrastructure. Built using Design Science Research Methodology (DSRM), this platform provides a categorically different reporting ecosystem: one that is simultaneously anonymous, secure, institutionally integrated, and independently auditable.

## 🎯 Six-Requirement Evaluation Framework

The architecture of this platform is engineered to explicitly fulfill six critical requirements for public trust and safety in jurisdictions lacking statutory whistleblower protection:

1. **Network Anonymity:** Integration with Tor hidden service routing.
2. **Evidentiary Integrity:** Military-grade payload encryption.
3. **Accessibility:** Progressive Web Application (PWA) architecture optimized for low-bandwidth regions.
4. **Institutional Workflow Integration:** Seamless backend management for investigating bodies.
5. **Tamper-Evident Auditability:** Blockchain-inspired data structures.
6. **Open-Source Sustainability:** Fully verifiable, open-source codebase preventing "black-box" security flaws.

---

## 🛠️ Technology Stack

This system is built for long-term sustainability, leveraging the **TALL Stack** and robust relational data management:

* **Framework:** [Laravel 13](https://laravel.com/) (PHP)
* **Frontend:** [Tailwind CSS](https://tailwindcss.com/) & [Alpine.js](https://alpinejs.dev/)
* **Reactivity:** [Laravel Livewire](https://livewire.laravel.com/)
* **Database:** [PostgreSQL](https://www.postgresql.org/) (Chosen for strict data integrity and advanced JSONB support for encrypted payloads)

### Key Cryptographic Features
* **Encryption at rest (implemented):** Report text, reporter contact details, staff case notes and evidence files are encrypted with AES-256 (Laravel's AES-256-CBC with an HMAC-SHA256 signature) using a dedicated key, `PITOVAULT_ENCRYPTION_KEY`, kept separate from `APP_KEY`.
* **Evidence protection (implemented):** Photos are re-encoded on upload to remove hidden metadata (GPS location, device model, capture time). Every evidence file gets a SHA-256 fingerprint and is stored under a random name; original filenames are never kept.
* **SHA-256 Chained-Hash Audit Log (implemented):** Every report submission, evidence file and case activity (status change, assignment, priority change, note) is sealed as it is written. Each seal holds an HMAC-SHA256 fingerprint of the record's content (keyed from `PITOVAULT_ENCRYPTION_KEY`) and the SHA-256 hash of the seal before it, so changing, deleting or inserting any record or seal outside the application breaks the chain.
  * Admins can run a check from the **Integrity** page in the staff sidebar, with an option to include evidence files. The page shows the latest result (from the page, the command line or the daily schedule), any problems with links to the affected cases, and the latest seal.
  * `php artisan pitovault:verify-integrity` checks the whole chain (`--files` also re-checks every evidence file; `--notify` emails admins). It is scheduled daily at 06:00 with `--notify`, so the server needs the Laravel scheduler running (`php artisan schedule:run` every minute).
  * The daily email includes the latest seal's hash. Kept in admins' inboxes, these hashes are a record outside the database: anyone who rewrote the chain to hide a change would produce hashes that no longer match.
  * Reporters receive a receipt code (the start of their submission's seal hash) on the confirmation page; the tracking page shows the same code and whether the report still matches its seal.
  * Records that existed before the chain was introduced are sealed by the migration, so for those the chain proves they are unchanged since that date.

---

## 🚀 Getting Started

### Prerequisites
* PHP 8.3 or higher
* PostgreSQL 15 or higher
* Composer & NPM
* Git

### Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/dmasikondo/pito-vault26.git
   cd pito-vault26
   ```

2. **Install dependencies**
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
   This writes `PITOVAULT_ENCRYPTION_KEY` to `.env`. Report content and evidence files are encrypted with it.

   > ⚠️ **Back this key up somewhere safe, away from the server.** If it is lost, every report and evidence file becomes permanently unreadable. The command refuses to replace a key that is already set.

5. **Configure the database and mail** in `.env`
   ```dotenv
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=pitovault
   DB_USERNAME=your_user
   DB_PASSWORD=your_password

   # Staff invitations are sent by email
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.example.com
   MAIL_PORT=587
   MAIL_USERNAME=you@example.com
   MAIL_PASSWORD=your_app_password
   MAIL_FROM_ADDRESS=you@example.com
   ```

6. **Run the migrations and seeders**
   ```bash
   php artisan migrate --seed
   ```
   This creates the tables and seeds the staff roles, the default superadmin account and the institution's departments. The encryption key from step 4 must be set first, because one migration encrypts any existing report data.

   > ⚠️ The superadmin account uses `PITOVAULT_ADMIN_EMAIL` and `PITOVAULT_ADMIN_PASSWORD` from `.env`. Set the email to your own address before seeding. If the password is left empty, a random one is generated and printed once in the seeder output, so copy it then. Re-running the seeder never changes an existing account's password.

7. **Build the frontend and start the app**
   ```bash
   npm run build
   php artisan serve
   ```
   For development with hot reloading, queue worker and logs, use `composer run dev` instead.

8. **Run the tests** (optional)
   ```bash
   php artisan test
   ```

### Updating an existing installation

```bash
git pull
composer install
npm install && npm run build
php artisan migrate
php artisan db:seed --class=DepartmentSeeder
```
The department seeder is safe to run repeatedly; it only adds departments that are missing. Edit `database/seeders/DepartmentSeeder.php` to adapt the list to another institution.

### Moving to another server

When moving an existing database to a new server, **copy the original `PITOVAULT_ENCRYPTION_KEY`** into the new `.env`. Do **not** run `php artisan pitovault:key` there: a newly generated key cannot decrypt data encrypted with the old one. Also copy the contents of `storage/app/private/reports`, where the encrypted evidence files are kept.

### Optional settings

| Variable | Purpose |
| --- | --- |
| `PITOVAULT_ONION_URL` | The Tor hidden-service address, shown on the homepage when set. |
