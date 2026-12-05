# Miner Manager – Laravel practical task

A small Laravel 12 app where a logged-in user manages their own mining machines.

* **Part 1:** the app itself. The table below shows where each requirement is implemented.
* **Part 2:** the code review is in [CODE_REVIEW.md](CODE_REVIEW.md).
* **Part 3:** deployment and backups are [at the end of this file](#part-3--deployment--backups).

## Run it

Requirements: PHP 8.2+ with `gd`, `fileinfo`, `pdo_sqlite`; Composer. Node is not needed, because the views use plain CSS.

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan serve            # http://127.0.0.1:8000
php artisan test             # 42 feature tests
```

## Where each requirement is implemented

| Requirement | Implementation |
|---|---|
| Register / log in | [Laravel Fortify](https://laravel.com/docs/fortify), with Blade views in `resources/views/auth`. Login is limited to 5 attempts/min per email+IP. |
| **2FA (TOTP)** | Fortify two-factor authentication ([config/fortify.php](config/fortify.php)). Turn it on in **Profile**: scan the QR code, then confirm with a code before 2FA is enforced. Recovery codes are shown once. Enabling or disabling 2FA requires the password again. The TOTP secret and recovery codes are encrypted with `APP_KEY`. The challenge is limited to 5 attempts/min. |
| Add a miner | [MinerController@store](app/Http/Controllers/MinerController.php) and [StoreMinerRequest](app/Http/Requests/StoreMinerRequest.php). `user_id` is not mass-assignable; ownership is always set through `$user->miners()->create()`. |
| Change the pool on **own** miners only | [MinerPolicy](app/Policies/MinerPolicy.php), checked in [UpdatePoolRequest::authorize()](app/Http/Requests/UpdatePoolRequest.php). It runs *before* validation, so other users get a plain 403. |
| Pool URL validation | [StratumUrl rule](app/Rules/StratumUrl.php): only `stratum+tcp://` or `stratum+ssl://`, a valid host or IP, and a port from 1 to 65535. Credentials, paths, query strings and control characters are rejected. |
| Rate limiting | `throttle:pool-updates` allows 10/min per user and 30/min per IP ([AppServiceProvider](app/Providers/AppServiceProvider.php)). Miner creation and avatar uploads are also throttled. |
| Audit log | [PoolChanger](app/Services/PoolChanger.php) writes the pool change and a `pool_change_audits` row (user, time, old value, new value, IP, user agent) in **one transaction, with a row lock**. [PoolChangeAudit](app/Models/PoolChangeAudit.php) refuses updates and deletes. The foreign keys are `nullOnDelete`, so history outlives deleted users or miners. The last 20 changes are shown on the miner page. |
| Safe profile picture | See the next section. |
| Feature tests | [MinerPoolTest](tests/Feature/MinerPoolTest.php), [AvatarUploadTest](tests/Feature/AvatarUploadTest.php), [TwoFactorLoginTest](tests/Feature/TwoFactorLoginTest.php) |

### Why a PHP file renamed to `.jpg` can never run

Several independent layers stop it:

1. **Validation** ([UpdateAvatarRequest](app/Http/Requests/UpdateAvatarRequest.php)) checks the extension allow-list, sniffs the MIME type from the file *content* (the browser's `Content-Type` is ignored), requires that `getimagesize()` can parse the file, and caps size and pixel dimensions. SVG is not allowed. A PHP script called `x.jpg` fails here.
2. **Re-encoding** ([AvatarProcessor](app/Services/AvatarProcessor.php)) means the uploaded bytes are never stored. GD decodes the file to pixels and a new JPEG is written from them. A *real* JPEG that also hides `<?php … ?>` in a comment block or after the image data passes step 1. The payload is lost here because only pixels are copied.
3. **Storage**: the file gets a server-generated `uuid.jpg` name and goes on the **private** disk (`storage/app/private/avatars`), outside the web root. The client's file name is never used.
4. **Serving**: [ProfileController@avatar](app/Http/Controllers/ProfileController.php) streams it with `Content-Type: image/jpeg`, `X-Content-Type-Options: nosniff` and a sandboxing CSP.
5. **Web server**: nginx passes only `public/index.php` to PHP-FPM (see below), so no other `.php` file can ever run.

The tests cover each layer: a PHP file renamed `.jpg`, a spoofed `Content-Type`, a real image named `shell.php`, SVG with script, and a polyglot JPEG with PHP in a comment segment plus PHP appended at the end. For the polyglot, the test checks that the stored file has no `<?php` and is a clean JPEG.

---

## Part 3 – Deployment & backups

**Server (Ubuntu 24.04).** Create a sudo user and disable root and password SSH login (`PermitRootLogin no`, `PasswordAuthentication no`). Enable `unattended-upgrades` and `fail2ban`. Firewall: `ufw default deny incoming`, `ufw allow 22/tcp` (ideally only from a VPN or office IP), `ufw allow 80,443/tcp`, `ufw enable`. MySQL/PostgreSQL and Redis listen only on `127.0.0.1`.

**Stack.** nginx, `php8.3-fpm` (+ `mbstring xml curl zip gd intl bcmath mysql redis`), MySQL 8, Redis, Composer, and Supervisor for `queue:work`. The scheduler runs from cron: `* * * * * php artisan schedule:run`. Set `expose_php=Off` and `cgi.fix_pathinfo=0` in php.ini.

**App.** A `deploy` user owns the code in `/var/www/mining/releases/<timestamp>`, with a `current` symlink pointing at the live release (zero-downtime switch). PHP-FPM runs as `www-data`, which can **read** the code but write only to `storage/` and `bootstrap/cache/`. `.env` is mode `640` (`deploy:www-data`) with `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and `TRUSTED_PROXIES` set if the app sits behind a load balancer. Each deploy runs `composer install --no-dev -o`, `php artisan migrate --force`, `config:cache route:cache view:cache`, then reloads PHP-FPM.

**nginx.** `root /var/www/mining/current/public;` and `client_max_body_size 4m;`. Only the front controller is executable:

```nginx
location /            { try_files $uri $uri/ /index.php?$query_string; }
location = /index.php { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
                        fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
location ~ \.php$     { return 404; }      # no other PHP file can ever execute
location ~ /\.(?!well-known) { deny all; }
```

**SSL.** Run `certbot --nginx -d example.com` (Let's Encrypt; the systemd timer renews automatically). Redirect HTTP to HTTPS, allow only TLS 1.2/1.3, and send HSTS.

**Backups an attacker on the web server cannot read or delete.** Assume the web server is fully compromised, root included.

* **Encrypt with a public key only.** A nightly systemd timer runs `mysqldump --single-transaction | zstd | age -r <PUBLIC key>` and also tars `storage/app/private`. The private key lives offline or in a vault, never on the server, so old backups cannot be decrypted from the web server.
* **The web server cannot delete backups.** Either:
  * **Pull (preferred):** a separate backup host, in a different account with different credentials, SSHes in with a key restricted in `authorized_keys` (`command="/usr/local/bin/backup-dump",from="<backup-ip>",no-pty,no-port-forwarding`). It pulls the encrypted file into a restic/borg repository. The web server holds **no** credentials for the backup storage at all.
  * **Or push:** upload to S3 or B2 in a *separate account*, with Versioning plus **Object Lock in compliance mode** (e.g. 35 days). The web server's key may only `s3:PutObject` on that prefix: no `Get`, `List` or `Delete`. Even with the key, locked versions cannot be overwritten or removed before retention ends.
* **Keep `.env` / `APP_KEY` separately** in a password manager. Without it, restored 2FA secrets and encrypted columns are unusable.
* **Monitor and test.** Alert (e.g. healthchecks.io) if no new backup arrives within 26 h, and do a monthly test restore to a scratch server.
