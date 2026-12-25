<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Use POST for API requests.']);
}

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function success(array $data = []): never
{
    respond(200, ['ok' => true, 'data' => $data]);
}

function fail(int $status, string $message): never
{
    respond($status, ['ok' => false, 'error' => $message]);
}

function input(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) fail(400, 'Request body must be valid JSON.');
    return $data;
}

function normalized_question(string $question): string
{
    $question = trim(preg_replace('/\s+/u', ' ', $question) ?? $question);
    return function_exists('mb_strtolower') ? mb_strtolower($question, 'UTF-8') : strtolower($question);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $config = require __DIR__ . '/config.php';
    foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $key) {
        if (empty($config[$key])) throw new RuntimeException('Database credentials are not configured.');
    }
    $dsn = 'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    ensure_schema($pdo);
    return $pdo;
}

function ensure_schema(PDO $pdo): void
{
    $requiredTables = ['users', 'auth_sessions', 'auth_rate_limits', 'couples', 'couple_members', 'tasks', 'focus_sessions'];
    $tableCount = static function () use ($pdo, $requiredTables): int {
        $marks = implode(',', array_fill(0, count($requiredTables), '?'));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (' . $marks . ')');
        $stmt->execute($requiredTables);
        return (int)$stmt->fetchColumn();
    };
    if ($tableCount() === count($requiredTables)) return;

    $lockName = 'forus_schema_' . substr(hash('sha256', (string)$pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 15)');
    $lockStmt->execute([$lockName]);
    if ((int)$lockStmt->fetchColumn() !== 1) {
        throw new RuntimeException('Schema initialization lock could not be acquired.');
    }

    try {
        if ($tableCount() === count($requiredTables)) return;
        $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'SCHEMA.sql';
        if (!is_readable($schemaPath)) throw new RuntimeException('SCHEMA.sql is missing from the project root.');
        $sql = file_get_contents($schemaPath);
        if ($sql === false || trim($sql) === '') throw new RuntimeException('SCHEMA.sql is empty or unreadable.');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') $pdo->exec($statement);
        }
        if ($tableCount() !== count($requiredTables)) {
            throw new RuntimeException('Schema initialization did not create all required tables.');
        }
    } finally {
        try {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        } catch (Throwable $ignored) {
            // The connection releases the advisory lock when it closes.
        }
    }
}

function public_error(Throwable $error): string
{
    if ($error instanceof RuntimeException && $error->getMessage() === 'Database credentials are not configured.') {
        return 'Database setup is incomplete. Add the InfinityFree credentials to backend/config.local.php.';
    }
    if ($error instanceof RuntimeException && str_contains($error->getMessage(), 'SCHEMA.sql')) {
        return 'The database schema could not be initialized. Make sure SCHEMA.sql was uploaded beside index.html and the database user can create tables.';
    }
    if ($error instanceof RuntimeException && str_contains($error->getMessage(), 'Schema initialization lock')) {
        return 'The database is busy initializing forUs. Wait a few seconds and try again.';
    }
    if ($error instanceof PDOException) {
        $info = is_array($error->errorInfo ?? null) ? $error->errorInfo : [];
        $driverCode = (int)($info[1] ?? 0);
        $state = (string)($info[0] ?? $error->getCode());
        return match ($driverCode) {
            1044, 1045 => 'Database access was rejected. Check the database username, password, and permissions in backend/config.local.php.',
            1049 => 'The configured database name was not found. Check the database name in backend/config.local.php.',
            2002, 2003, 2005 => 'The database server could not be reached. Check the MySQL host shown in InfinityFree.',
            1054, 1146 => 'The existing database schema is out of date. Back up the database, then import the current SCHEMA.sql in phpMyAdmin.',
            default => 'A database operation failed (SQLSTATE ' . preg_replace('/[^A-Z0-9]/i', '', $state) . ', code ' . $driverCode . '). Check backend/config.local.php and the imported schema.',
        };
    }
    return 'The PHP backend encountered an internal error (' . get_class($error) . '). Check the hosting PHP error log.';
}

function current_user(PDO $pdo, array $request): array
{
    $token = (string)($request['accessToken'] ?? '');
    if (strlen($token) !== 64 || !ctype_xdigit($token)) fail(401, 'Please sign in again.');
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare('SELECT u.id, u.email, u.display_name, u.device_name FROM auth_sessions s JOIN users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP() LIMIT 1');
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    if (!$user) fail(401, 'Your session expired. Please sign in again.');
    $pdo->prepare('UPDATE auth_sessions SET last_used_at = UTC_TIMESTAMP() WHERE token_hash = ?')->execute([$hash]);
    $user['id'] = (int)$user['id'];
    $user['access_token_hash'] = $hash;
    return $user;
}

function couple_info(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT c.id, c.invite_code, c.created_by_user_id, c.connected_at, COUNT(cm.user_id) AS member_count FROM couple_members mine JOIN couples c ON c.id = mine.couple_id JOIN couple_members cm ON cm.couple_id = c.id WHERE mine.user_id = ? GROUP BY c.id LIMIT 1');
    $stmt->execute([$userId]);
    $couple = $stmt->fetch();
    if (!$couple) return null;
    $partnerStmt = $pdo->prepare('SELECT u.id, u.display_name FROM couple_members cm JOIN users u ON u.id = cm.user_id WHERE cm.couple_id = ? AND cm.user_id <> ? LIMIT 1');
    $partnerStmt->execute([(int)$couple['id'], $userId]);
    $partner = $partnerStmt->fetch();
    return [
        'id' => (int)$couple['id'],
        'connected' => (bool)$partner,
        'partnerId' => $partner ? (int)$partner['id'] : null,
        'partnerName' => $partner['display_name'] ?? null,
        'code' => ((int)$couple['created_by_user_id'] === $userId && !(bool)$partner) ? $couple['invite_code'] : null,
    ];
}

function profile_data(array $user): array
{
    return ['name' => $user['display_name'], 'email' => $user['email'], 'device' => $user['device_name']];
}

function list_tasks(PDO $pdo, array $user): array
{
    $couple = couple_info($pdo, (int)$user['id']);
    $sql = 'SELECT t.*, c.display_name AS creator_name FROM tasks t JOIN users c ON c.id = t.created_by_user_id WHERE (t.couple_id IS NULL AND t.created_by_user_id = :uid)';
    $params = [':uid' => (int)$user['id']];
    if ($couple) {
        $sql .= ' OR (t.couple_id = :cid AND (t.created_by_user_id = :uid2 OR t.assigned_to_user_id = :uid3 OR t.assigned_to_user_id IS NULL))';
        $params[':cid'] = $couple['id'];
        $params[':uid2'] = (int)$user['id'];
        $params[':uid3'] = (int)$user['id'];
    }
    $sql .= ' ORDER BY t.is_done ASC, t.due_date IS NULL ASC, t.due_date ASC, t.created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row = [
            'id' => (string)$row['id'],
            'title' => $row['title'],
            'owner' => $row['assigned_to_user_id'] === null ? 'Us' : ((int)$row['assigned_to_user_id'] === (int)$user['id'] ? 'Me' : 'Person'),
            'dueDate' => $row['due_date'],
            'done' => (bool)$row['is_done'],
            'createdAt' => str_replace(' ', 'T', $row['created_at']) . 'Z',
            'creatorName' => $row['creator_name'],
        ];
    }
    unset($row);
    return $rows;
}

function list_sessions(PDO $pdo, array $user, string $from = '', string $to = ''): array
{
    $couple = couple_info($pdo, (int)$user['id']);
    $where = '(s.couple_id IS NULL AND s.user_id = :uid)';
    $params = [':uid' => (int)$user['id']];
    if ($couple) {
        $where .= ' OR s.couple_id = :cid';
        $params[':cid'] = $couple['id'];
    }
    if ($from !== '') {
        $where = '(' . $where . ') AND s.started_at >= :from_date';
        $params[':from_date'] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $where = '(' . $where . ') AND s.started_at <= :to_date';
        $params[':to_date'] = $to . ' 23:59:59';
    }
    $stmt = $pdo->prepare('SELECT s.* FROM focus_sessions s WHERE ' . $where . ' ORDER BY s.started_at DESC LIMIT 1000');
    $stmt->execute($params);
    $sessions = [];
    foreach ($stmt->fetchAll() as $row) {
        $sessions[] = [
            'id' => (string)$row['id'],
            'taskId' => $row['task_id'] === null ? null : (string)$row['task_id'],
            'taskTitle' => $row['task_title'],
            'note' => $row['note'],
            'startedAt' => str_replace(' ', 'T', $row['started_at']) . 'Z',
            'endedAt' => $row['ended_at'] ? str_replace(' ', 'T', $row['ended_at']) . 'Z' : null,
            'durationSeconds' => (int)$row['duration_seconds'],
        ];
    }
    return $sessions;
}

function account_snapshot(PDO $pdo, array $user): array
{
    return ['profile' => profile_data($user), 'couple' => couple_info($pdo, (int)$user['id']), 'tasks' => list_tasks($pdo, $user), 'sessions' => list_sessions($pdo, $user)];
}

function add_task(PDO $pdo, array $user, array $task): array
{
    $title = trim((string)($task['title'] ?? ''));
    if ($title === '' || strlen($title) > 640) fail(422, 'Plan title must be between 1 and 160 characters.');
    $due = trim((string)($task['dueDate'] ?? ''));
    if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) fail(422, 'Choose a valid due date.');
    $couple = couple_info($pdo, (int)$user['id']);
    $owner = (string)($task['owner'] ?? 'Us');
    $assignee = null;
    if ($owner === 'Me') $assignee = (int)$user['id'];
    elseif ($owner === 'Person') {
        if (!$couple || !$couple['partnerId']) fail(422, 'Connect with your person before assigning their plan.');
        $assignee = $couple['partnerId'];
    } elseif ($owner !== 'Us') fail(422, 'Choose who this plan is for.');
    if (!$couple && $assignee === null) $assignee = (int)$user['id'];
    $stmt = $pdo->prepare('INSERT INTO tasks (couple_id, created_by_user_id, assigned_to_user_id, title, due_date) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$couple['id'] ?? null, (int)$user['id'], $assignee, $title, $due !== '' ? $due : null]);
    $ownerLabel = $assignee === null ? 'Us' : ($assignee === (int)$user['id'] ? 'Me' : 'Person');
    return ['id' => (string)$pdo->lastInsertId(), 'title' => $title, 'owner' => $ownerLabel, 'dueDate' => $due ?: null, 'done' => false, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z')];
}

function task_row_for_user(PDO $pdo, array $user, string $id): ?array
{
    if (!ctype_digit($id)) return null;
    $couple = couple_info($pdo, (int)$user['id']);
    $sql = 'SELECT * FROM tasks WHERE id = ? AND (created_by_user_id = ?';
    $params = [(int)$id, (int)$user['id']];
    if ($couple) {
        $sql .= ' OR (couple_id = ? AND (assigned_to_user_id = ? OR assigned_to_user_id IS NULL))';
        $params[] = $couple['id'];
        $params[] = (int)$user['id'];
    }
    $sql .= ') LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

function create_couple_code(PDO $pdo, int $userId): array
{
    if (couple_info($pdo, $userId)) fail(409, 'You already have a couple space.');
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO couples (invite_code, created_by_user_id) VALUES (?, ?)');
            $stmt->execute([$code, $userId]);
            $coupleId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO couple_members (couple_id, user_id) VALUES (?, ?)')->execute([$coupleId, $userId]);
            $pdo->commit();
            return ['id' => $coupleId, 'code' => $code, 'connected' => false, 'partnerId' => null, 'partnerName' => null];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ((string)$e->getCode() !== '23000') throw $e;
        }
    }
    fail(500, 'Could not create a code. Please try again.');
}

function join_couple(PDO $pdo, int $userId, string $code): array
{
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z0-9]{6}$/', $code)) fail(422, 'Enter a valid six character code.');
    if (couple_info($pdo, $userId)) fail(409, 'You already have a couple space.');
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, created_by_user_id FROM couples WHERE invite_code = ? FOR UPDATE');
        $stmt->execute([$code]);
        $couple = $stmt->fetch();
        if (!$couple) {
            $pdo->rollBack();
            fail(404, 'That couple code was not found.');
        }
        if ((int)$couple['created_by_user_id'] === $userId) {
            $pdo->rollBack();
            fail(422, 'You cannot connect your own code.');
        }
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM couple_members WHERE couple_id = ?');
        $countStmt->execute([(int)$couple['id']]);
        if ((int)$countStmt->fetchColumn() >= 2) {
            $pdo->rollBack();
            fail(409, 'That couple code has already been used.');
        }
        $pdo->prepare('INSERT INTO couple_members (couple_id, user_id) VALUES (?, ?)')->execute([(int)$couple['id'], $userId]);
        $pdo->prepare('UPDATE couples SET connected_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int)$couple['id']]);
        $pdo->commit();
        return couple_info($pdo, $userId) ?? [];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') fail(409, 'You already have a couple space.');
        throw $e;
    }
}

try {
    $pdo = db();
    $request = input();
    $action = (string)($request['action'] ?? '');

    if ($action === 'auth.login') {
        $email = strtolower(trim((string)($request['email'] ?? '')));
        $name = trim((string)($request['name'] ?? ''));
        $device = trim((string)($request['device'] ?? ''));
        $question = trim((string)($request['sharedQuestion'] ?? ''));
        $answer = trim((string)($request['sharedAnswer'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) fail(422, 'Enter a valid email address.');
        if ($name === '' || strlen($name) > 80 || $device === '' || strlen($device) > 80) fail(422, 'Add your name and device name.');
        if ($question === '' || strlen($question) > 160 || $answer === '' || strlen($answer) > 200) fail(422, 'Add your shared question and answer.');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $throttleKey = hash('sha256', $email . '|' . $ip);
        $limit = $pdo->prepare('SELECT failures, blocked_until FROM auth_rate_limits WHERE throttle_key = ?');
        $limit->execute([$throttleKey]);
        $rate = $limit->fetch();
        if ($rate && $rate['blocked_until'] && strtotime($rate['blocked_until'] . ' UTC') > time()) fail(429, 'Too many sign-in attempts. Please wait 15 minutes and try again.');
        $stmt = $pdo->prepare('SELECT id, email, display_name, device_name, shared_question, shared_answer_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            $questionMatches = hash_equals(normalized_question((string)$user['shared_question']), normalized_question($question));
            if (!$questionMatches || !password_verify($answer, (string)$user['shared_answer_hash'])) {
                $pdo->prepare('INSERT INTO auth_rate_limits (throttle_key, failures, window_started_at, blocked_until) VALUES (?, 1, UTC_TIMESTAMP(), NULL) ON DUPLICATE KEY UPDATE failures = IF(window_started_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE, 1, failures + 1), window_started_at = IF(window_started_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE, UTC_TIMESTAMP(), window_started_at), blocked_until = IF(failures >= 4, UTC_TIMESTAMP() + INTERVAL 15 MINUTE, blocked_until)')->execute([$throttleKey]);
                fail(401, 'The email, question, or answer did not match.');
            }
            $pdo->prepare('UPDATE users SET display_name = ?, device_name = ? WHERE id = ?')->execute([$name, $device, (int)$user['id']]);
            $user['display_name'] = $name;
            $user['device_name'] = $device;
        } else {
            $stmt = $pdo->prepare('INSERT INTO users (email, display_name, device_name, shared_question, shared_answer_hash) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$email, $name, $device, $question, password_hash($answer, PASSWORD_DEFAULT)]);
            $user = ['id' => (int)$pdo->lastInsertId(), 'email' => $email, 'display_name' => $name, 'device_name' => $device];
        }
        $pdo->prepare('DELETE FROM auth_rate_limits WHERE throttle_key = ?')->execute([$throttleKey]);
        $plainToken = bin2hex(random_bytes(32));
        $config = require __DIR__ . '/config.php';
        $days = max(1, min(90, (int)$config['session_days']));
        $sessionSql = 'INSERT INTO auth_sessions (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . $days . ' DAY))';
        $pdo->prepare($sessionSql)->execute([(int)$user['id'], hash('sha256', $plainToken)]);
        $snapshot = account_snapshot($pdo, $user);
        success($snapshot + ['accessToken' => $plainToken]);
    }

    $user = current_user($pdo, $request);
    switch ($action) {
        case 'auth.logout':
            $pdo->prepare('DELETE FROM auth_sessions WHERE token_hash = ?')->execute([$user['access_token_hash']]);
            success(['loggedOut' => true]);
        case 'profile.get':
            success(account_snapshot($pdo, $user));
        case 'profile.save':
            $name = trim((string)($request['name'] ?? ''));
            if ($name === '' || strlen($name) > 80) fail(422, 'Name must be between 1 and 80 characters.');
            $pdo->prepare('UPDATE users SET display_name = ? WHERE id = ?')->execute([$name, (int)$user['id']]);
            $user['display_name'] = $name;
            success(['profile' => profile_data($user)]);
        case 'couple.create':
            success(['couple' => create_couple_code($pdo, (int)$user['id'])]);
        case 'couple.join':
            success(['couple' => join_couple($pdo, (int)$user['id'], (string)($request['code'] ?? ''))]);
        case 'tasks.list':
            success(['tasks' => list_tasks($pdo, $user)]);
        case 'tasks.add':
            $task = $request['task'] ?? null;
            if (!is_array($task)) fail(422, 'Plan details are missing.');
            success(['task' => add_task($pdo, $user, $task)]);
        case 'tasks.update':
            $id = (string)($request['taskId'] ?? '');
            $task = task_row_for_user($pdo, $user, $id);
            if (!$task) fail(404, 'Plan not found.');
            if ((int)$task['created_by_user_id'] !== (int)$user['id'] && (int)($task['assigned_to_user_id'] ?? 0) !== (int)$user['id']) fail(403, 'You cannot update this plan.');
            $patch = $request['patch'] ?? [];
            if (!is_array($patch) || !array_key_exists('done', $patch)) fail(422, 'Nothing to update.');
            $done = filter_var($patch['done'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($done === null) fail(422, 'Plan status is invalid.');
            $pdo->prepare('UPDATE tasks SET is_done = ? WHERE id = ?')->execute([$done ? 1 : 0, (int)$id]);
            success(['task' => ['id' => $id, 'done' => $done]]);
        case 'tasks.delete':
            $id = (string)($request['taskId'] ?? '');
            $task = task_row_for_user($pdo, $user, $id);
            if (!$task) fail(404, 'Plan not found.');
            if ((int)$task['created_by_user_id'] !== (int)$user['id']) fail(403, 'Only the person who added this plan can delete it.');
            $pdo->prepare('DELETE FROM tasks WHERE id = ? AND created_by_user_id = ?')->execute([(int)$id, (int)$user['id']]);
            success(['deleted' => true]);
        case 'sessions.start':
            $session = $request['session'] ?? [];
            if (!is_array($session)) fail(422, 'Session details are missing.');
            $taskId = isset($session['taskId']) && ctype_digit((string)$session['taskId']) ? (int)$session['taskId'] : null;
            $taskTitle = trim((string)($session['taskTitle'] ?? 'Just being here'));
            if ($taskId !== null) {
                $task = task_row_for_user($pdo, $user, (string)$taskId);
                if (!$task) fail(404, 'That plan is not available in your space.');
                $taskTitle = $task['title'];
            }
            $taskTitle = substr($taskTitle ?: 'Just being here', 0, 160);
            $note = substr(trim((string)($session['note'] ?? '')), 0, 200);
            $couple = couple_info($pdo, (int)$user['id']);
            $pdo->prepare('INSERT INTO focus_sessions (couple_id, user_id, task_id, task_title, note, started_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())')->execute([$couple['id'] ?? null, (int)$user['id'], $taskId, $taskTitle, $note]);
            $id = (string)$pdo->lastInsertId();
            success(['session' => ['id' => $id, 'taskId' => $taskId === null ? null : (string)$taskId, 'taskTitle' => $taskTitle, 'note' => $note, 'startedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'endedAt' => null, 'durationSeconds' => 0]]);
        case 'sessions.stop':
            $id = (string)($request['sessionId'] ?? '');
            if (!ctype_digit($id)) fail(422, 'Session id is invalid.');
            $stmt = $pdo->prepare('UPDATE focus_sessions SET ended_at = UTC_TIMESTAMP(), duration_seconds = TIMESTAMPDIFF(SECOND, started_at, UTC_TIMESTAMP()) WHERE id = ? AND user_id = ? AND ended_at IS NULL');
            $stmt->execute([(int)$id, (int)$user['id']]);
            if ($stmt->rowCount() === 0) {
                $check = $pdo->prepare('SELECT id FROM focus_sessions WHERE id = ? AND user_id = ?');
                $check->execute([(int)$id, (int)$user['id']]);
                if (!$check->fetch()) fail(404, 'Session not found.');
            }
            success(['sessionId' => $id, 'stopped' => true]);
        case 'sessions.list':
            success(['sessions' => list_sessions($pdo, $user, (string)($request['from'] ?? ''), (string)($request['to'] ?? ''))]);
        case 'data.export':
            success(account_snapshot($pdo, $user));
        case 'data.import':
            $data = $request['data'] ?? null;
            if (!is_array($data) || !is_array($data['tasks'] ?? null) || !is_array($data['sessions'] ?? null)) fail(422, 'This file is not a valid forUs export.');
            if (count($data['tasks']) > 500 || count($data['sessions']) > 2000) fail(413, 'This export is larger than the import limit.');
            $pdo->beginTransaction();
            try {
                foreach ($data['tasks'] as $task) if (is_array($task)) add_task($pdo, $user, $task);
                $couple = couple_info($pdo, (int)$user['id']);
                foreach ($data['sessions'] as $session) {
                    if (!is_array($session)) continue;
                    $title = substr(trim((string)($session['taskTitle'] ?? 'Just being here')), 0, 160);
                    $note = substr(trim((string)($session['note'] ?? '')), 0, 200);
                    $started = strtotime((string)($session['startedAt'] ?? ''));
                    $ended = strtotime((string)($session['endedAt'] ?? ''));
                    if (!$started || !$ended || $ended < $started) continue;
                    $pdo->prepare('INSERT INTO focus_sessions (couple_id, user_id, task_title, note, started_at, ended_at, duration_seconds) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$couple['id'] ?? null, (int)$user['id'], $title ?: 'Just being here', $note, gmdate('Y-m-d H:i:s', $started), gmdate('Y-m-d H:i:s', $ended), min(86400, $ended - $started)]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            success(['imported' => true]);
        case 'data.reset':
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM focus_sessions WHERE user_id = ?')->execute([(int)$user['id']]);
            $pdo->prepare('DELETE FROM tasks WHERE created_by_user_id = ?')->execute([(int)$user['id']]);
            $pdo->prepare('DELETE FROM auth_sessions WHERE user_id = ?')->execute([(int)$user['id']]);
            $pdo->commit();
            success(['reset' => true]);
        default:
            fail(404, 'Unknown API action.');
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    $reference = substr(bin2hex(random_bytes(8)), 0, 10);
    error_log('forUs API error [' . $reference . ']: ' . $e->getMessage());
    fail(500, public_error($e) . ' Reference: ' . $reference);
}
