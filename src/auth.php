<?php
declare(strict_types=1);

const IDLE_SECONDS = 20 * 60;

function start_session(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) IDLE_SECONDS);
    session_name('ironclad');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        'path' => '/',
    ]);
    session_start();
    if (isset($_SESSION['uid']) && time() - ($_SESSION['seen'] ?? 0) > IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        // A suspended account is signed out on its next request.
        $user = isset($_SESSION['uid']) ? (query('SELECT id,callsign,username,server_id FROM users WHERE id=? AND NOT EXISTS(SELECT 1 FROM suspensions s WHERE s.user_id=users.id)', [$_SESSION['uid']])->fetch() ?: null) : null;
    }
    return $user;
}

function sign_in(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => $userId, 'seen' => time()];
}

function sign_out(): void
{
    $_SESSION = [];
    session_destroy();
}

function ip_hash(): string
{
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    // Behind your own reverse proxy every player arrives from the proxy, which appends the real address last.
    if (env('TRUST_PROXY', '0') === '1' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $address = trim(end($parts));
    }
    return hash_hmac('sha256', $address, env('APP_SECRET', 'change-me'));
}

/** Accounts each connection address may register; 0 means no limit. */
function accounts_per_ip(): int
{
    // ONE_ACCOUNT_PER_IP=0 in an older compose file still switches the limit off.
    return env('ONE_ACCOUNT_PER_IP', '1') === '0' ? 0 : max(0, (int) env('ACCOUNTS_PER_IP', '5'));
}

function register_account(array $body): void
{
    $username = is_string($body['username'] ?? null) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{2,17}$/D', $body['username']) ? strtolower($body['username'])
        : throw new ApiError('Username must be 3–18 letters, numbers, _ or -, beginning with a letter.');
    $email = is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new ApiError('Enter a valid email address.');
    }
    $password = $body['password'] ?? null;
    if (!is_string($password) || mb_strlen($password) < 15 || mb_strlen($password) > 128) {
        throw new ApiError('Use a password of 15–128 characters.');
    }
    $limit = accounts_per_ip();
    $ip = $limit ? ip_hash() : null;
    // One registration at a time per address, so parallel requests cannot pass the limit.
    $lock = $ip ? 'register_' . substr($ip, 0, 40) : null;
    if ($lock && !query('SELECT GET_LOCK(?, 10)', [$lock])->fetchColumn()) {
        throw new ApiError('Registration is busy. Try again.', 409);
    }
    $callsign = strtoupper($username);
    try {
        if ($ip && query('SELECT COUNT(*) FROM users WHERE ip_hash=?', [$ip])->fetchColumn() >= $limit) {
            throw new ApiError("Only $limit game accounts can be registered from this IP address.", 409);
        }
        query('INSERT INTO users(callsign,username,email,password_hash,ip_hash,created_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())',
            [$callsign, $username, $email, password_hash($password, PASSWORD_ARGON2ID), $ip]);
        $userId = (int) db()->lastInsertId();
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            throw new ApiError('That username or email is already registered.', 409);
        }
        throw $error;
    } finally {
        if ($lock) {
            query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
    sign_in($userId);
    record_activity((int) $_SESSION['uid'], 'account', 'Pilot account registered', "$callsign entered IRONCLAD");
}

function login(array $body): void
{
    $identifier = strtolower(trim(is_string($body['identifier'] ?? null) ? $body['identifier'] : ''));
    $password = is_string($body['password'] ?? null) ? $body['password'] : '';
    if ($identifier === '' || strlen($identifier) > 254 || strlen($password) > 512) {
        throw new ApiError('Invalid username/email or password.');
    }
    $key = hash_hmac('sha256', ip_hash() . ':' . $identifier, env('APP_SECRET', 'change-me'));
    if (query('SELECT COUNT(*) FROM login_attempts WHERE attempt_key=? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE', [$key])->fetchColumn() >= 8) {
        throw new ApiError('Too many attempts. Try again in 15 minutes.', 429);
    }
    $row = query('SELECT id,password_hash FROM users WHERE username=? OR email=?', [$identifier, $identifier])->fetch();
    // Verify against a dummy hash for unknown names so timing does not reveal accounts.
    $valid = password_verify($password, $row['password_hash'] ?? password_hash('unused-password', PASSWORD_ARGON2ID));
    if (!$row || !$valid) {
        query('INSERT INTO login_attempts VALUES (?, UTC_TIMESTAMP())', [$key]);
        throw new ApiError('Invalid username/email or password.', 401);
    }
    query('DELETE FROM login_attempts WHERE attempt_key=?', [$key]);
    // Only said once the password is right, so it reveals nothing about other people's accounts.
    if ($held = suspension((int) $row['id'])) {
        throw new ApiError('This account is suspended: ' . $held['reason'], 403);
    }
    sign_in((int) $row['id']);
}

/** Owner accounts, by username. ADMIN_USERS (comma separated) replaces the default. */
function is_admin(?array $user): bool
{
    return $user !== null && in_array($user['username'], array_map('trim', explode(',', strtolower(env('ADMIN_USERS', 'kingdru')))), true);
}
