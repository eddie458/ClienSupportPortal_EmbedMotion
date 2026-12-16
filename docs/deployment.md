# Deploy to Hostinger

## Verify the target hosting account

Use hPanel PHP Info to confirm that web PHP and the PHP executable used by Cron are both on PHP 8.3 or newer. Check Laravel's required extensions, including OpenSSL, cURL, Fileinfo, Mbstring, and XML, plus `pdo_mysql` for the database. Check `upload_max_filesize`, `post_max_size` and `max_file_uploads`. To accept five 10 MiB files in one request, use `upload_max_filesize` of at least `10M`, `post_max_size` above `50M` (for example, `56M`), and `max_file_uploads` of at least `5`. The portal adjusts its per-file limit to fit the effective request budget. [View PHP details in hPanel](https://www.hostinger.com/support/1583467-how-to-check-the-php-information-of-your-website-in-hostinger/) · [Laravel PHP requirements](https://laravel.com/docs/13.x/deployment#server-requirements)

## Build and publish

1. Run `npm ci` and `npm run build` in `frontend` on your development machine or CI runner. Copy the resulting `backend/public/portal` directory with the deployment.
2. Upload Laravel outside the web-accessible directory. When hPanel can configure a document root, point it at Laravel's `public` directory. With a fixed document root, place Laravel in `portal-backend` beside `public_html`, copy the contents of `backend/public` into `public_html`, and set `PORTAL_PUBLIC_PATH` to the absolute path of `public_html`. The supplied `index.php` supports both layouts. Preserve the public `.htaccess` routing file.
3. Install production PHP dependencies with `composer install --no-dev --prefer-dist --optimize-autoloader`. If Composer is unavailable in the account's shell, deploy `vendor` from a build environment with compatible PHP.
4. Set the production environment variables and generate `APP_KEY` for a new installation with `php artisan key:generate`. Keep the same key on subsequent releases. Give PHP write access to `storage` and `bootstrap/cache`.
5. Run `php artisan migrate --force`, create the first administrator with `php artisan portal:admin`, and run `php artisan optimize`.
6. Install the domain's SSL certificate and enable Force HTTPS in hPanel. Load the site over HTTPS and check that both the SPA and `/api/v1/auth/session` work on the same origin. Verify that the web document root contains only the public files and access through the app still requires an authenticated session. [Hostinger Laravel deployment guide](https://www.hostinger.com/support/6152127-how-to-deploy-laravel-at-hostinger/)

### Production environment

| Variable | Production value |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE` | HTTPS support domain, `es`, `es` |
| `APP_KEY` | Securely retained application key |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mysql` and values supplied by hPanel |
| `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE` | `database`, `true`, `true`, `lax` |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `database` |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | `smtp` and the provider's SMTP values. Use `smtps` for implicit TLS or `smtp` for STARTTLS as directed by the mail provider. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Authorized sender and display name |
| `PORTAL_UPLOAD_MAX_KB`, `PORTAL_UPLOAD_MAX_FILES` | Defaults `10240` KB and `5` |
| `PORTAL_PUBLIC_PATH` | Absolute public document root for the split layout |

### Cron and delivery

Schedule this command every minute using the Hostinger account's actual PHP path and private Laravel path:

```cron
* * * * * /path/to/php /path/to/portal-backend/artisan schedule:run >> /path/to/portal-backend/storage/logs/scheduler.log 2>&1
```

The scheduler launches a database queue worker for the `emails` queue. It exits when the queue is empty or its time budget is reached. Confirm with `php artisan schedule:list`. Use `php artisan queue:failed` to inspect failed jobs and `php artisan queue:retry <id>` after correcting a delivery issue. Verify the production path with a controlled test mailbox and an invitation, a ticket submission, and a ticket status update. The local mail fixture verifies SMTP protocol use and message content without relying on production credentials.

## Backup and restore

Back up the database, the private evidence directory, and the application configuration including `APP_KEY` to protected storage. During a migration or restore drill, create a separate MariaDB database, restore the SQL dump there, restore the matching evidence tree, and point a staging instance at both. Compare ticket counts and sample ticket history, download a restored attachment through the portal, and verify the recipient links use the staging URL. Keep staging SMTP isolated from real clients. The local MariaDB validation restored the demo database and confirmed all five seeded tickets were present.
