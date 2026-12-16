# Client Support Portal

A Spanish-first support portal for clients and development teams. Clients can create and follow requests for their assigned projects. Staff can triage requests, assign developers, reply publicly, keep private notes, and administer the projects they manage.

## Run locally

Install PHP 8.3 or newer with Laravel's [required PHP extensions](https://laravel.com/docs/13.x/deployment#server-requirements), Composer 2, and a Node version supported by [Vite 7](https://v7.vite.dev/guide/). Enable `pdo_sqlite` for the local setup below and `pdo_mysql` for MySQL or MariaDB. On Windows, run `php --ini` to find your active PHP configuration.

From the repository root in PowerShell:

```powershell
Copy-Item backend/.env.example backend/.env
New-Item -ItemType File backend/database/database.sqlite
composer --working-dir=backend install
php backend/artisan key:generate
php backend/artisan migrate
npm.cmd --prefix frontend ci
npm.cmd --prefix frontend run build
php backend/artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). Outside PowerShell, use `cp`, `touch`, and `npm` in place of `Copy-Item`, `New-Item`, and `npm.cmd`. For frontend development, keep Laravel running and use `npm --prefix frontend run dev` to open Vite's development URL with its same-origin API proxy.

Create your first administrator with a prompted password:

```text
php backend/artisan portal:admin support@example.com support-admin --name="Support Administrator"
```

For a separate local preview database, `php backend/artisan portal:demo` prompts for a demo password and creates `ana.demo` (individual client), `equipo.demo` (shared client), `soporte.demo` (project manager), `dev.demo` (developer), and `admin.demo` (administrator). Running the seeder again preserves existing credentials. From the admin account, create organizations, create projects, and invite users with project assignments.

With the local `log` mailer, process the email queue to write demo messages and invitation links to the local Laravel log:

```text
php backend/artisan queue:work database --queue=emails --stop-when-empty
```

## Verify

```text
composer --working-dir=backend test
npm --prefix frontend run build
```

The automated tests exercise session authentication, password recovery, invitations, role and tenant isolation, private notes and files, ticket numbering and resolution, and recipient-localized email.

SQLite is the default for local development. To use the optional MariaDB service in `docker-compose.yml`, set `PORTAL_DB_PASSWORD` and `PORTAL_DB_ROOT_PASSWORD` in your shell, then run `docker compose up -d database`. Update the backend environment to use the MySQL driver, database `support_portal`, user `portal`, and the password you chose.

## Documentation

- [Product scope](docs/requirements.md)
- [Architecture and phases](docs/architecture.md)
- [Data model](docs/database.md)
- [REST API](docs/api.md)
- [Hostinger deployment and backup](docs/deployment.md)
