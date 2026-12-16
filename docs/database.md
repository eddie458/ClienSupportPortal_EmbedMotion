# Data model

The initial migration supports MariaDB and MySQL in production and SQLite for local development and feature tests.

| Tables | Purpose |
|---|---|
| `users`, `organizations`, `organization_members`, `projects`, `project_members` | Tenant boundaries, account type and mode, internal role, locale, project configuration and membership |
| `project_modules`, `project_versions`, `ticket_categories` | Optional classification records scoped to a project |
| `tickets`, `ticket_comments`, `ticket_attachments`, `ticket_history`, `ticket_assignments` | Ticket lifecycle, replies and private notes, private evidence metadata and audit history |
| `tags`, `ticket_tags` | Project-scoped labels |
| `notifications`, `jobs`, `failed_jobs` | In-app and queued email delivery |
| `user_invitations`, `password_reset_tokens`, `sessions`, `audit_logs`, `settings`, `cache`, `cache_locks` | Account lifecycle, security events, site configuration and scheduling locks |

Each project owns a sequence. Ticket creation locks the project, increments the sequence, and writes the ticket and initial activity in one database transaction. Unique indexes protect the sequence and ticket number per project. Prefixes and project identifiers are globally unique and fixed after project creation so existing numbers stay recognizable.

Project access for clients requires both the project's explicit membership and the corresponding organization membership. A shared client account is provisioned with one project and regular membership changes cannot remove or add a second project to it. Staff can see their assigned projects. Administrators have global access. The ticket reporter and message author reference the actual account, and optional shared-account names are stored separately.

Database backups must be paired with a copy of `storage/app/private` and a securely stored copy of the application's key. Attachment records store randomized paths and will not restore file contents by themselves. The deployment guide includes a restore drill.
