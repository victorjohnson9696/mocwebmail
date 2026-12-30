# Company Webmail

A secure, self-hosted company webmail system built with **PHP 8.2+, MySQL, Bootstrap 5, PHPMailer (SMTP), and IMAP**. Staff sign in to send/receive real email from authorized company addresses such as `info@mycompany.com`, `support@mycompany.com`, or `sales@mycompany.com`, with full mailbox permissions, roles, audit logs, and a modern dark UI.

> This is a real mail client, not a simulation. Outgoing mail is delivered through each mailbox's configured SMTP server and incoming mail is retrieved from its IMAP mailbox.

---

## 1. Features

**Mail**
- Send, reply, forward, save drafts, schedule sends
- Rich-text HTML editor + plain-text alternative
- Multiple attachments with MIME type validation, size limit (10 MB/file by default) and safe storage outside the web root
- Inbox, Sent, Drafts, Starred, Archive, Spam, Trash folders with counts
- Read/unread state, star/unstar, archive, spam, move to any folder, move to trash/permanent delete
- Bulk select: mark read/unread, archive, spam, delete, move to folder
- Search by sender, recipient, subject or keyword; filter by date and unread-only
- Safe reading panel: incoming HTML is sanitized with a DOM allowlist (scripts, styles, frames, forms, event handlers, unsafe URL schemes and dangerous CSS removed); plain-text fallback
- Attachment download/inline preview through an authenticated route (files never exposed directly)
- IMAP sync via AJAX (Sync button) and automatic background polling (every 60s), plus a CLI cron for all mailboxes
- Scheduled email dispatch via CLI cron

**Accounts & permissions**
- Roles: **Super Admin**, **Administrator**, **Staff/User**
- Per-user mailbox permissions: Read, Send, Manage
- Admin user management (create, edit, suspend, delete, password reset)
- Multiple mailboxes per user, with an active-mailbox switcher
- Per-mailbox SMTP and IMAP configuration, display name, signature, active flag
- Admin SMTP/IMAP connection tests
- Activity log / audit trail
- Company branding: name, logo initials, accent color

**Security**
- Passwords hashed with `password_hash()` (bcrypt/argon via `PASSWORD_DEFAULT`)
- Secure sessions (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS), session fixation protection (`session_regenerate_id(true)`), and the session is re-validated against the database on every request so suspending/deleting a user or changing their role takes effect immediately
- CSRF protection on all state-changing POST requests (per-session token + `hash_equals`)
- SQL injection protection: PDO prepared statements with native prepares
- XSS protection: output escaping through `e()`; email HTML, signatures and outgoing HTML pass through a DOMDocument allowlist sanitizer (`MailController::sanitizeEmailHtml()`) that removes scripts, styles, frames, forms, event handlers, `javascript:`/`vbscript:`/non-image `data:` URLs and dangerous CSS, with a regex fallback when ext-dom is unavailable
- Local-only redirects (`redirectBack()` validates host/scheme/path of the Referer; external referers fall back to the inbox)
- SMTP/IMAP passwords encrypted at rest with AES-256-CBC + HMAC using `APP_KEY` or `storage/.appkey` (auto-generated, 0600)
- Credentials never rendered in HTML/JS; stored in DB encrypted, and database config lives outside `public/`
- Attachment upload validation: extension allowlist, per-file size cap, random stored names, storage outside public web root, authorized download route
- Rate limiting on sending (per user, per minute/hour) via `rate_limits` table
- Authentication + authorization checks on every route and mailbox action
- Password reset: random token stored hashed with a 1-hour expiry, one-time use, emailed as a link (never displayed in the browser); the request form returns the same generic message for existing and non-existing accounts
- Security headers in `public/.htaccess` and `Options -Indexes`
- Sensitive directories denied by `.htaccess` (`app`, `config`, `database`, `resources`, `routes`, `storage`, `vendor`, `cron`)
- Audit logging of logins, sends, failures, syncs, admin changes

**Admin dashboard**
- Received, Sent, Unread, Drafts, Mailbox counts
- Recent activity list
- Mailbox folder breakdown bars

---

## 2. Requirements

- **PHP 8.2+** with extensions: `pdo_mysql`, `openssl`, `mbstring`, `imap` (required for receiving mail), `fileinfo`, `json`, `session`
- **MySQL 8.0+** or **MariaDB 10.5+**
- Web server: Apache (`.htaccess`), Nginx, or any PHP/MySQL host (cPanel, VPS, shared hosting)
- **PHPMailer** — bundled in `vendor/phpmailer/phpmailer` (6.9.3) and loaded by the bundled `vendor/autoload.php`, so Composer is optional. If you run `composer install`, Composer generates its own autoloader.
- A **real company mailbox** with SMTP + IMAP access (see section 5 for provider settings)

---

## 3. Project Structure

```
company-webmail/
├── app/
│   ├── bootstrap.php
│   ├── Controllers/        AuthController, DashboardController, MailController,
│   │                       AdminController, MailboxController, SettingsController, InstallController
│   ├── Models/             User, Role, Mailbox, MailboxPermission, Message, EmailLog, Setting
│   ├── Services/           Auth, Csrf, Config, Crypto, Database, ImapService, Logger,
│   │                       Mailer, RateLimiter, View
│   └── Middleware/         (reserved for future middleware)
├── config/
│   ├── app.php             app settings
│   ├── database.php        reads env or database.local.php
│   ├── mail.php            optional system defaults / rate limits
│   └── database.local.php  created by the installer (NOT committed)
├── cron/
│   ├── sync.php            IMAP sync for all active mailboxes
│   └── process_scheduled.php  dispatch due scheduled emails
├── database/
│   └── schema.sql          complete schema + seed roles
├── public/                 ← WEB ROOT (point Apache/Nginx here)
│   ├── index.php           front controller / router
│   ├── .htaccess
│   └── assets/             css/app.css, js/app.js
├── resources/
│   └── views/              Blade-like PHP templates (layouts, auth, mail, admin, dashboard, settings, install)
├── routes/
│   └── web.php             GET/POST route map
├── storage/
│   ├── uploads/            attachments & imported IMAP attachments (outside web root)
│   ├── logs/               app.log
│   └── .appkey             auto-generated encryption key (0600)
├── vendor/                 PHPMailer + fallback autoloader + deny .htaccess
├── index.php               convenience redirect to public/index.php
├── composer.json
├── .env.example            optional environment overrides (copy to .env)
├── .gitignore              excludes .env, database.local.php, storage secrets/uploads/logs
└── README.md
```

The app loads an optional `.env` file (simple `KEY=VALUE` parser in `app/bootstrap.php`, real environment variables take precedence). `.env`, `config/database.local.php`, `storage/.appkey`, uploads and logs are git-ignored and should never be committed or served.

All non-public directories contain an `.htaccess` denying direct web access, and the uploads/logs/config data live outside `public/`.

---

## 4. Installation

### Option A — Web installer (recommended)

1. Upload the `company-webmail` folder to your server. Set the web root to the **`public/`** directory (recommended), or upload the whole project and use `index.php` at the project root as a redirect.
2. Make `config/` and `storage/` writable by PHP (`chmod 775`, owner = web server user).
3. Open `https://your-domain/company-webmail/public/index.php?route=install` (adjust path).
   While the app is not installed (no `config/database.local.php` and no `DB_DATABASE` environment value), every route redirects to the installer.
4. The installer checks requirements, then asks for:
   - **Database**: host, port, database name, user, password. It creates the database if missing, imports `database/schema.sql`, and writes `config/database.local.php`.
   - **Company + Super Admin**: company name, admin name, admin email and password (8+ chars).
   - **First company mailbox (optional)**: address, name, SMTP and IMAP settings. You can also add mailboxes later in the admin UI.
5. After success you are redirected to the login page. Sign in with the Super Admin credentials you created.
6. Delete or restrict access to the installer by keeping `config/database.local.php` in place (the installer refuses to run again while it exists).

If `storage/.appkey` is created automatically, keep it safe. To rotate, delete it and re-enter mailbox passwords (or set a fixed `APP_KEY` in `.env` before installing).

### Option B — Manual installation

1. Create a MySQL database and import `database/schema.sql`:
   ```sql
   CREATE DATABASE company_webmail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   mysql -u USER -p company_webmail < database/schema.sql
   ```
2. Copy `config/database.php` logic: create `config/database.local.php`:
   ```php
   <?php
   return [
       'host' => '127.0.0.1',
       'port' => '3306',
       'database' => 'company_webmail',
       'username' => 'db_user',
       'password' => 'db_password',
   ];
   ```
   (Alternatively set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `.env`.)
3. Insert the Super Admin user (hash generated by PHP):
   ```php
   php -r "echo password_hash('YourStrongPassword', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   ```sql
   INSERT INTO users (role_id, name, email, password_hash, status)
   VALUES ((SELECT id FROM roles WHERE name='Super Admin'), 'Super Admin', 'admin@mycompany.com', '<hash>', 'active');
   ```
4. Create the first mailbox from **Mailboxes → Add mailbox** in the admin UI.
5. Sign in at `public/index.php?route=login`.

---

## 5. Email Configuration (SMTP & IMAP)

Configure each company address under **Mailboxes → Add/Edit**. No credentials are hard-coded anywhere.

| Provider | SMTP host / port / encryption | IMAP host / port / encryption | Notes |
|---|---|---|---|
| cPanel / company hosting | `mail.mycompany.com` · 587 · STARTTLS (or 465 · SSL) | `mail.mycompany.com` · 993 · SSL | Use the full email address as username and mailbox password |
| Microsoft 365 / Outlook | `smtp.office365.com` · 587 · STARTTLS | `outlook.office365.com` · 993 · SSL | Modern auth/app passwords may be required; SMTP AUTH must be enabled for the mailbox |
| Google Workspace / Gmail | `smtp.gmail.com` · 587 · STARTTLS (or 465 · SSL) | `imap.gmail.com` · 993 · SSL | Requires 2-Step Verification + an **App Password**; username is the full address |
| Generic SMTP/IMAP | per provider | per provider | Use SSL on 993/465 or STARTTLS on 143/587 |

**What you need before going live**
- A real company email address whose mailbox accepts SMTP + IMAP logins
- That mailbox's password (or provider app password)
- Provider SMTP/IMAP hostnames and ports
- The sender address must match the mailbox: the app always uses the mailbox's own `email_address` as `From` (no spoofing). `Reply-To` defaults to the same address.

IMAP encryption and certificate verification: the included IMAP client connects with `/ssl` or `/tls` and `novalidate-cert` for compatibility with shared hosting certificates. If your server has valid certificates you may remove `novalidate-cert` in `app/Services/ImapService.php`.

Use **Mailboxes** page test buttons (paper-plane / cloud icons) to verify SMTP and IMAP connectivity from the server; PHP must have the `imap` extension for IMAP tests and sync.

---

## 6. Sending & Receiving

- **Send**: Composer → Send. The app validates recipients, applies the per-user rate limit (20/minute and 200/hour by default; change in `config/mail.php`), sends via PHPMailer using the mailbox's SMTP settings, and stores the message in Sent on success. On failure the message is kept in Drafts (with the error shown + logged) so it can be fixed and resent.
- **Schedule**: Pick a UTC datetime in the composer ("Schedule send (UTC, optional)"). The message is stored as a scheduled draft (`is_draft = 1`, `scheduled_at`); run `cron/process_scheduled.php` every minute to dispatch due messages. Each due message is claimed atomically before sending so overlapping cron runs cannot double-send. On success it moves to Sent with `scheduled_at` cleared; on failure it stays in Drafts with `scheduled_at` cleared and an `scheduled_email_failed` audit entry, so it is not retried every minute.
- **Receive**: Click **Sync** in the mail list (AJAX) or let the page's 60-second polling call `index.php?route=sync`. This connects to the active mailbox's IMAP inbox, fetches the most recent 30 messages, stores new UIDs, parses headers, HTML/plain bodies and attachments, and records them. Messages already fetched are skipped by UID. Inbound HTML is sanitized on display; attachments fetched over IMAP are stored outside the web root with randomized names.
- **Cron (recommended for reliable incoming mail)**:
  ```cron
  */2 * * * * /usr/bin/php /path/to/company-webmail/cron/sync.php >> /path/to/company-webmail/storage/logs/cron.log 2>&1
  * * * * *   /usr/bin/php /path/to/company-webmail/cron/process_scheduled.php >> /path/to/company-webmail/storage/logs/cron.log 2>&1
  ```
  On cPanel use the full PHP path (e.g. `/usr/local/bin/php` or `/opt/cpanel/ea-php82/root/usr/bin/php`), and schedule via **Cron Jobs**.

---

## 7. Roles & Permissions

| Role | Capabilities |
|---|---|
| **Super Admin** | Everything, including creating/editing/deleting Super Admins, all mailboxes, all settings |
| **Administrator** | Users (except Super Admin escalation), mailboxes, branding, logs, all mailboxes |
| **Staff/User** | Only mailboxes assigned to them (Read / Send), own signature, own password, compose and organize mail |

Admins implicitly access all mailboxes. Staff permissions are stored in `mailbox_permissions`; a user with Read but not Send can read mail and download attachments from that mailbox, but cannot compose, send, save drafts, edit the signature, or organize mail (archive/spam/move/delete/bulk actions). For read-only users the UI hides the Compose button, bulk toolbar, row checkboxes and message action buttons, and every action re-checks `can_send` server-side (direct POSTs return 403). The Compose links are hidden for users who have no mailbox with send permission; opening `compose` directly then shows a "No mailbox available" state.

---

## 8. Testing Checklist

All 54 PHP files ship lint-clean (`php -l` on PHP 8.3; the installer-generated `config/database.local.php` is not part of the package). The flows below were integration-tested on a local harness (portable PHP 8.3 built-in server + MariaDB 11.4 + a local SMTP sink capturing delivered `.eml` files + a seeded database), with these results:

- **Verified end-to-end locally**: web installer (requirements, DB creation, schema import, admin/mailbox creation, write `config/database.local.php`, re-run refused); login/logout; suspended users and live sessions invalidated; role changes applied to live sessions; admin user create/edit/delete/suspend and permission matrix; admin mailbox create/edit/test SMTP/test IMAP/delete with encrypted secrets kept when password fields are left blank; branding update and invalid color fallback; real SMTP delivery to the local sink with To/Cc/Bcc, HTML + plain text, two attachments (stored outside the web root with randomized names, script markup stripped from outgoing HTML); upload allowlist (`.php` rejected, >10 MB rejected, rejections logged); drafts save/edit/prefill; reply/forward prefill (incl. signature and quoted body); scheduled send via cron (atomic claim, delivered once, failure left in Drafts with `scheduled_at` cleared and `scheduled_email_failed` audit log, not retried); IMAP sync endpoint and `cron/sync.php` failing gracefully with JSON/log output when the IMAP server is unreachable; search by keyword/sender/email/recipient/subject plus date and unread filters; star/read/unread; single and bulk move/archive/spam/trash/permanent delete; attachment download with auth and mailbox permission checks; read-only staff UI gating and server-side 403s (`can_send` required for send, save draft, signature, organize and bulk actions); admin-page 403s for staff; CSRF 419 on invalid token; open-redirect-safe `redirectBack()`; send and login rate limits; password reset (generic response, emailed one-time link, token validation on GET and POST, reuse rejected, old password invalid); password change (old password rejected, new accepted, wrong current/short/mismatch rejected); sanitizer test matrix (script/iframe/svg/form/style/event handlers/`javascript:`/`vbscript:`/`data:`/CSS expression and obfuscated variants stripped, benign formatting kept).
- **Not verified here (needs real credentials)**: delivery to an external provider (Gmail/Microsoft 365/cPanel) and fetching real inbound mail over IMAP. Use the checklist below with your real mailbox after deployment.

Manual/pre-production checklist:

1. **Install** — open `index.php?route=install`, complete it, confirm redirect to login and that `config/database.local.php` exists and is blocked from web access.
2. **Login/logout** — wrong password shows error; valid login reaches Dashboard; logout destroys session; suspended users cannot log in.
3. **Admin users** — create a Staff user, assign a mailbox with Read+Send, edit, suspend, delete.
4. **Admin mailboxes** — add a mailbox, test SMTP and IMAP buttons, edit, disable.
5. **Send email** — compose to a real external address (e.g. Gmail), with CC/BCC, HTML formatting, and multiple attachments (image + PDF). Confirm delivery in the recipient inbox and in Sent.
6. **Failure path** — enter a wrong SMTP password and send; confirm the message is saved to Drafts and the error is logged.
7. **Draft** — save a draft, reopen it, send it; confirm it disappears from Drafts and appears in Sent.
8. **Reply / Forward** — verify quoting, recipients and attachments.
9. **Receive** — send an email from an external account to the mailbox, click Sync, confirm it appears with sender name, subject, preview, date, safe HTML/plain body, and downloadable attachments.
10. **Search & filters** — search by sender, recipient, subject and keyword; filter by date and unread.
11. **Organization** — star, unread toggle, archive, spam, trash, permanent delete from trash, bulk actions.
12. **Scheduled send** — schedule for +2 minutes, run `cron/process_scheduled.php`, confirm it moves to Sent and is delivered.
13. **Multiple mailboxes** — assign two mailboxes to a user, switch in the sidebar, confirm permissions are enforced (a user without access gets 403 on message/attachment routes).
14. **Security** — submit a POST without `_csrf` (expect 419), inject `<script>` into a received HTML email (expect it stripped), try to upload `.php` (rejected), try `../` paths in attachment download.
15. **Responsive UI** — test at desktop, tablet and narrow phone widths; sidebar toggles via hamburger, list/search/toolbars remain usable.
16. **Password reset** — request reset; confirm the page shows only the generic message (no link/token). Receive the emailed one-time link (configure system SMTP or rely on the first active mailbox with SMTP, or PHP `mail()`), open it, set a new password, sign in. Confirm an invalid/expired/reused link is rejected.
17. **System email for reset links** — set `SMTP_*` in `.env` (or `config/mail.php` defaults) so reset emails come from a deliverable address; otherwise the app falls back to the first active mailbox that has SMTP configured, then to PHP `mail()`.

---

## 9. Deployment Notes

### cPanel / shared hosting
- Upload the project outside `public_html` if possible, e.g. `/home/USER/company-webmail`, and point the domain/subdomain's document root to `/home/USER/company-webmail/public`.
- If you must place it inside `public_html`, upload as `public_html/company-webmail` and visit `https://domain/company-webmail/public/`. Sensitive directories are protected by `.htaccess`; also ensure `AllowOverride All` is active so those rules apply. Better: make the docroot `public/` via a subdomain.
- Enable `pdo_mysql`, `openssl`, `mbstring`, `imap`, `fileinfo` in **Select PHP Version → Extensions**.
- Set `config/` and `storage/` to 775 and ensure PHP can write.
- Add the two cron jobs with the account's PHP binary path.

### Apache
- Set `DocumentRoot /path/to/company-webmail/public`.
- `AllowOverride All` for that directory so `.htaccess` applies.
- Ensure `mod_headers` for security headers.

### VPS (Nginx example)
```nginx
server {
    listen 443 ssl;
    server_name mail.mycompany.com;
    root /var/www/company-webmail/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
    location ~ /\. { deny all; }
}
```
- Nginx ignores `.htaccess`, so never expose the project root; only `public/` should be the web root.
- `chown -R www-data:www-data config storage`; `chmod -R 775 config storage`.

### First-run security hygiene
- Delete/disable the installer (leaving `config/database.local.php` disables it; optionally remove the install route).
- Use strong unique passwords and HTTPS only.
- Consider restricting `APP_DEBUG` (set `'debug' => false` in `config/app.php`); errors are logged to `storage/logs/app.log`.
- Back up the database, `storage/`, and `.appkey`.

---

## 10. Configuration Reference

- `config/app.php` — name, timezone (`UTC`), session name, upload max bytes (10 MB), allowed extensions, storage paths
- `config/database.php` + `config/database.local.php` — DB connection
- `config/mail.php` — optional system defaults + rate limits (`rate_limit.max_per_minute`, `rate_limit.max_per_hour`)
- `.env` (optional, loaded by `app/bootstrap.php`; real environment variables override it) — `APP_URL`, `APP_KEY`, `DB_*`, `SMTP_*` (also used for password-reset emails), `IMAP_*`
- Per-mailbox SMTP/IMAP and signatures are in the database and managed only by admins (mailboxes) or users with send permission (signatures). Signatures are sanitized with the same DOM allowlist as email HTML before saving and before being embedded in the composer.

---

## 11. Known Limitations / Notes

- The build was verified against a local SMTP sink and MariaDB, not against a live external provider. Real delivery through Gmail/365/cPanel and live IMAP fetching use standard PHPMailer SMTP and PHP IMAP calls and must be verified with your real credentials using the checklist above. The test buttons and IMAP sync surface clear errors if the `imap` extension or credentials are missing.
- Incoming HTML emails are rendered inside the app as sanitized HTML rather than inside a fully sandboxed iframe; remote images are not proxied (only `https`/`http` images and base64 PNG/JPEG/GIF/WebP data URIs are allowed as `src`). If you need stricter isolation, wrap the sanitized body in a sandboxed iframe.
- The IMAP client fetches the newest 30 messages per sync (adjust `$limit` in `MailController::sync()` / cron). Deletions and read flags made in the web app are not pushed back to the IMAP server; the local database is the working copy after import. A future enhancement would two-way sync flags and deletions via IMAP.
- Password reset emails are sent through `Mailer::sendSystem()`: system SMTP from `.env`/`config/mail.php` first, then the first active mailbox with SMTP configured, then PHP `mail()`. If none of these can deliver, the user sees the same generic message but no email arrives; configure `SMTP_*` in `.env` (or at least one active mailbox with SMTP) for reliable reset delivery. The reset link is never rendered in the browser.
- Scheduled sending requires the `cron/process_scheduled.php` job to run every minute.
- Attachment upload limit is per file (10 MB by default in `config/app.php`); PHP's `upload_max_filesize` / `post_max_size` must be at least as large (e.g. `12M` / `14M`). Files rejected for size or extension are skipped and logged to `storage/logs/app.log` while the rest of the send proceeds.
- Remote CDN assets: Bootstrap 5.3 and Bootstrap Icons are loaded from jsDelivr; the app's own CSS/JS are local under `public/assets/`. For an air-gapped deployment, self-host those two CDN files.
