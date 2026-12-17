# Implemented scope

The portal provides two account types, client and internal. Clients have individual or shared accounts, and internal users have administrator, manager, or developer roles. Managers manage their assigned projects and membership. Developers can change ticket priority when enabled by a manager. Shared accounts have exactly one project and can optionally enter a display name without changing the actor recorded in audit entries.

The client dashboard offers project and status filtering, a problem report form, evidence uploads and previews, confirmation with a request number, public replies, progress tracking, and resolution confirmation or reopening. The form collects reproduction steps or known conditions, observed and expected behavior, and optional context and evidence. The team dashboard includes workload counts and recent activity. Staff can search and filter tickets, update status and priority, assign developers, add private notes and evidence, edit internal fields, and link related or duplicate tickets within the same project. Administrators manage organizations, projects, users, invitations, and upload settings.

Both interfaces use Spanish by default. Individual and internal accounts persist their language on the account. Shared users store their language per browser and receive emails at the shared mailbox in the account's configured language. Ticket content stays in the language in which it was written.

Email content contains the event, the ticket number where relevant, and a link. The recipient's session and project membership control what the link opens. The initial release excludes video attachments and the future enhancements listed in the handoff.

The local implementation has been built and tested. Production acceptance still depends on the target Hostinger account's PHP and document-root configuration, SMTP credentials and delivery, and scheduled-job execution. See the [deployment guide](deployment.md).
