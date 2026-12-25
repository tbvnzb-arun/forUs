# forUs API connections

The frontend currently runs in local demo mode. Set `apiUrl` and `apiCode` in `scripts/config.js` to connect a deployed Google Apps Script web app. The frontend uses JSON POST requests with `action` and `apiCode` fields. The API code is also saved in browser storage when entered through setup; do not commit a real code or deployment secret.

## Request and response envelope

Requests: `POST { "action": "...", "apiCode": "...", ... }` with `Content-Type: text/plain;charset=utf-8` to avoid a cross-origin preflight.

Success response: `{ "ok": true, "data": ... }`.

Error response: `{ "ok": false, "error": "Readable error message" }`.

The frontend can fall back to local demo data while no endpoint is configured. Configure Apps Script to allow the frontend origin and return JSON from `doPost(e)`.

## Actions

| Action | Parameters | Success data |
| --- | --- | --- |
| `auth.login` | `email`, `deviceId`, `name`, `device`, `sharedQuestion`, `sharedAnswer` | `{ profile, couple?, tasks?, sessions? }` |
| `profile.get` | `email`, `deviceId` | `{ profile, couple, tasks, sessions }` |
| `profile.save` | `email`, `deviceId`, `name` | `{ profile }` |
| `couple.create` | `email`, `deviceId`, `name` | `{ code }` (six alphanumeric chars) |
| `couple.join` | `email`, `deviceId`, `code` | `{ couple }` |
| `tasks.list` | `email`, `deviceId` | `{ tasks: Task[] }` |
| `tasks.add` | `email`, `deviceId`, `task` | `{ task }` |
| `tasks.update` | `email`, `deviceId`, `taskId`, `patch` | `{ task }` |
| `tasks.delete` | `email`, `deviceId`, `taskId` | `{ deleted: true }` |
| `sessions.start` | `email`, `deviceId`, `session` | `{ session }` |
| `sessions.stop` | `email`, `deviceId`, `sessionId`, `endedAt` | `{ session }` |
| `sessions.list` | `email`, `deviceId`, `from`, `to` | `{ sessions: Session[] }` |
| `data.export` | `email`, `deviceId` | `{ profile, couple, tasks, sessions }` |
| `data.import` | `email`, `deviceId`, `data` | `{ imported: true }` |
| `data.reset` | `email`, `deviceId` | `{ reset: true }` |

`Task`: `{ id, title, owner, dueDate, done, createdAt }`. `Session`: `{ id, taskId, taskTitle, note, startedAt, endedAt, durationSeconds }`.

All actions should validate `apiCode` and the caller identity. The code above describes the frontend contract; Apps Script implementation and deployment URL are not included yet.
