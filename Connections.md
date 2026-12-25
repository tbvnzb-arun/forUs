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

1. In the InfinityFree control panel, create a MySQL database and copy its host, database name, username, and password. The API creates the tables automatically on the first request. The database itself must exist first.
2. Put the database values in `backend/config.local.php` using the same array keys shown by `backend/config.php`. Keep this file private; it is ignored by git and `backend/.htaccess` denies direct reads.
3. Upload the entire project contents into `htdocs`, preserving `SCHEMA.sql` beside `index.html` and the `backend`, `scripts`, and `styles` folders. Include `backend/config.local.php` when uploading manually; Git ignores it.
4. Visit the site's HTTPS address. The frontend is configured to call `./backend/api.php`.
5. Open Settings and choose **Install forUs**, or use the browser's install/add-to-home-screen command. The service worker caches the app shell for offline opening; API changes still need a connection, and authenticated API responses are never cached.

Use the same site origin for the frontend and API. The API does not enable cross-origin access by default. PWAs and service workers require HTTPS (localhost is allowed for development).

## Troubleshooting

- The API automatically creates missing tables from `SCHEMA.sql` at first connection. The database account needs permission to create tables. The app shows a persistent error banner with a safe database diagnosis for common sign-in failures. If it says the existing schema is out of date, back up the database before importing the current `SCHEMA.sql`. If it says database access was rejected, check `backend/config.local.php` against the MySQL values shown in the hosting panel.
- If the browser says `sw.js` has MIME type `text/html`, open the exact `/sw.js` URL in that browser. It should show the JavaScript source. The root `.htaccess` declares the JavaScript MIME type; if the response body is an InfinityFree security-check or error page, a MIME declaration cannot change that response. InfinityFree forum reports describe this security check interfering with service worker requests; a custom domain proxied through Cloudflare has been reported as a workaround, but depends on the hosting setup. [InfinityFree service worker discussion](https://forum.infinityfree.com/t/sw-js-affected-by-security-system/99678).
