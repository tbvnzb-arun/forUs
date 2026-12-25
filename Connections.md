# forUs PHP API

The frontend calls `backend/api.php` on the same origin. The PHP API uses PDO and the MySQL schema in `SCHEMA.sql`. Requests and responses are JSON.

## Request shape

All calls use `POST` with `Content-Type: application/json`.

```json
{ "action": "tasks.list", "accessToken": "session-token", "taskId": "42" }
```

Successful response: `{ "ok": true, "data": { ... } }`.

Error response: `{ "ok": false, "error": "Readable message" }` with an appropriate HTTP status.

## Actions

| Action | Auth | Parameters | Data returned |
| --- | --- | --- | --- |
| `auth.login` | No | `email`, `name`, `device`, `sharedQuestion`, `sharedAnswer` | `accessToken`, `profile`, `couple`, `tasks`, `sessions` |
| `auth.logout` | Yes | — | `loggedOut` |
| `profile.get` | Yes | — | `profile`, `couple`, `tasks`, `sessions` |
| `profile.save` | Yes | `name` | `profile` |
| `couple.create` | Yes | — | `couple` including the six-character invite `code` |
| `couple.join` | Yes | `code` | `couple` |
| `tasks.list` | Yes | — | `tasks[]` |
| `tasks.add` | Yes | `task: { title, owner, dueDate }` | `task` |
| `tasks.update` | Yes | `taskId`, `patch: { done }` | `task` |
| `tasks.delete` | Yes | `taskId` | `deleted` |
| `sessions.start` | Yes | `session: { taskId?, taskTitle?, note? }` | `session` |
| `sessions.stop` | Yes | `sessionId` | `sessionId`, `stopped` |
| `sessions.list` | Yes | optional `from`, `to` dates | `sessions[]` |
| `data.export` | Yes | — | `profile`, `couple`, `tasks`, `sessions` |
| `data.import` | Yes | `data: { tasks[], sessions[] }` | `imported` |
| `data.reset` | Yes | — | `reset` |

`Task` uses `{ id, title, owner, dueDate, done, createdAt }`. `Session` uses `{ id, taskId, taskTitle, note, startedAt, endedAt, durationSeconds }`.

## Tenant isolation

The browser receives a cryptographically random bearer token at login. PHP stores only its SHA-256 hash, expires sessions after the configured number of days, and resolves the user from that token on every authenticated request. The client never supplies an authoritative user or couple ID.

Tasks and focus sessions are queried by the authenticated user and, for shared records, that user's couple membership. Couple membership is unique per user, and a couple accepts at most two members. Task deletion is limited to its creator; task completion is limited to its creator or assignee. Login answers are stored with PHP's password hash and verified server-side. Login failures are rate limited by email and source IP.

The six-character couple code is an invite credential. It is one-use and should be shared privately. The shared question and answer are not sent in subsequent requests. The first successful login for an unused email creates that account; later logins must provide the same question and a matching answer.

## InfinityFree setup

1. In the InfinityFree control panel, create a MySQL database and copy its host, database name, username, and password.
2. Open phpMyAdmin for that database and import `SCHEMA.sql`.
3. Add the database values to `backend/config.php`. Keep this file private; `backend/.htaccess` denies direct reads.
4. Upload the entire project contents into `htdocs`, preserving the `backend`, `scripts`, and `styles` folders.
5. Visit the site's HTTPS address. The frontend is configured to call `./backend/api.php`.
6. Open Settings and choose **Install forUs**, or use the browser's install/add-to-home-screen command. The service worker caches the app shell for offline opening; API changes still need a connection, and authenticated API responses are never cached.

Use the same site origin for the frontend and API. The API does not enable cross-origin access by default. PWAs and service workers require HTTPS (localhost is allowed for development).
