# Architecture and implementation phases

React and TypeScript provide the browser interface. Vite builds static files under `backend/public/portal`, and Laravel sends the SPA entry point for application routes. The browser and Laravel API use one origin. Tailwind provides CSS utilities and the UI uses local shadcn-style component code with Radix Slot for links rendered as buttons. Node is a build dependency.

Laravel serves session-authenticated REST endpoints under `/api/v1`. The SPA obtains a CSRF token with a session request and uses it on mutations. Laravel's policies and project scope apply to list, detail, activity, comment, and download routes. Client responses explicitly select public fields. Internal edits and notes update internal activity timestamps, while a separate public timestamp drives client sorting and dates.

Ticket writes use database transactions. Creation serializes sequence allocation on the project row. Evidence is stored on the private filesystem and removed on transaction failure. The MariaDB production database stores persistence, session, cache, and queue state. In-app notices and localized mail jobs are recorded when a ticket event occurs. The email job rechecks the recipient's access before sending.

## Phase summary

| Phase | Files and implementation | Data and verification |
|---|---|---|
| 1 — Foundation | `backend/bootstrap/`, `routes/web.php`, access and administration controllers, model and policy files | Initial migration creates users, organizations, project memberships, and invitation and audit records. Authentication, invitations, and scoped access verified by feature tests. |
| 2 — Language | `frontend/src/i18n.ts`, `locales/`, `backend/lang/`, session middleware | Account locale stored in users, shared browser preferences kept locally. Tests cover account persistence and recipient locale. |
| 3 — Client portal | `frontend/src/pages/AuthPage.tsx`, `TicketList.tsx`, `NewRequest.tsx`, `TicketDetail.tsx`, `FilePicker.tsx` | Ticket, public comment, sequence, public activity, and evidence metadata persisted. Feature tests cover submission, comments, and resolution. |
| 4 — Internal portal | Team dashboard and administration pages, `TicketController`, `SupportController`, `TicketActivity`, `TicketView` | Ticket status history, assignments, categories, app metadata, tags, priority and resolution details. Role and isolation tests cover protected operations. |
| 5 — Notifications and files | `SendPortalMail`, `TicketNotifications`, `TicketEvidence`, `routes/console.php` | Notifications, jobs, failed jobs and upload settings. Tests cover sanitized downloads, MIME validation, mail localization and recipient restrictions. |
| 6 — Verification and deployment | `backend/tests/`, `frontend/vite.config.ts`, `backend/public/`, deployment instructions | TypeScript and production build, Laravel feature tests, browser walkthrough at phone, tablet and desktop widths, MariaDB migration and database restore drill. Laravel's scheduled worker delivered 11 local SMTP messages with no failed jobs. Hostinger deployment, external SMTP delivery and hPanel Cron still require target account access. |

Follow the [README](../README.md) to run and verify each phase locally.
