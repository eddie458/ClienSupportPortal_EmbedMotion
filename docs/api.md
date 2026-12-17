# REST API

All paths below are relative to `/api/v1`. Requests accept JSON and should send `Accept: application/json`. First request `GET /auth/session` to receive a CSRF token and session cookie. Send the cookie and `X-CSRF-TOKEN` on subsequent mutations. Login returns a refreshed token. Use multipart form data for endpoints with `files[]`. For public requests and shared sessions, `X-Portal-Locale: en` selects English. Signed-in individual and internal accounts use their saved locale.

| Method | Resource | Purpose |
|---|---|---|
| GET | `/auth/session`, `/auth/me` | Initialize CSRF or inspect the current account |
| POST | `/auth/login`, `/auth/logout`, `/auth/recovery`, `/auth/reset`, `/auth/invitations/accept` | Session and account lifecycle |
| PATCH | `/auth/locale` | Set the current account's locale |
| GET | `/projects`, `/dashboard` | Visible projects and internal workload |
| GET, POST | `/tickets` | List or create visible tickets |
| GET, PATCH | `/tickets/{id}` | View details or edit internal fields |
| GET, POST | `/tickets/{id}/comments` | Read or add a comment with optional attachments |
| POST | `/tickets/{id}/attachments`, `/tickets/{id}/status`, `/tickets/{id}/assignments` | Add evidence, change status or assign a developer |
| GET | `/tickets/{id}/history`, `/attachments/{id}/download` | View activity or download an authorized file |
| GET, POST | `/notifications`, `/notifications/{id}/read` | List notices and mark one as read |
| GET, POST, PATCH | `/admin/organizations`, `/admin/organizations/{id}` | List, create and edit organizations |
| POST, PATCH | `/admin/projects`, `/admin/projects/{id}` | Create projects or update managed projects |
| GET, PUT | `/admin/projects/{id}/members`, `/admin/projects/{id}/members/{username}` | List or change membership |
| GET, POST, PATCH | `/admin/users`, `/admin/users/{id}` | List or invite accounts and update accounts |
| POST | `/admin/users/{id}/invitation` | Reissue a pending invitation |
| GET, PATCH | `/admin/settings` | Read or update upload limits |

`GET /tickets` returns `items`, `total`, `page`, and `last_page`. Filters include `project`, `status`, `q`, and `page`. Staff can also filter by `priority`, `category`, `from`, and `to` (ISO dates).

`POST /tickets` creates a problem report in `submitted`. Send `project_id`, `title`, `description`, `actual_result`, `expected_result`, and `steps_to_reproduce`. If the steps are unknown, send `reproduction_unknown` as `true` in JSON or `1` in form data, provide `reproduction_conditions`, and omit `steps_to_reproduce`. The only accepted `request_type`, if supplied, is `problem`.

Optional fields include `reproduction_conditions`, `frequency` (`always`, `sometimes`, or `once`), `affected_area`, `affected_version`, `reported_environment`, `impact`, `reporter_display_name`, `screen`, `module_id`, `version_id`, and `files[]`. Ticket details return the structured reproduction and context fields in `additional_details`. Existing `question` and `change` tickets and their original details remain readable.

A reply takes `body` and optional files. Use `visibility: internal` for staff-only comments or evidence. A status change takes `status` and optional `explanation`. An assignment takes `user_id`, with `null` clearing the current assignment.
