<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/pages.php';

$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

try {
    ensure_schema();
    start_session();
    str_starts_with($path, '/api/') ? handle_api($path, $method) : handle_page($path, $method);
} catch (Throwable $error) {
    $known = $error instanceof ApiError || $error instanceof DomainException;
    $status = $error instanceof ApiError ? $error->status : ($known ? 400 : 500);
    if (!$known) {
        error_log((string) $error);
    }
    $message = $known ? $error->getMessage() : 'Something went wrong. Please try again.';
    http_response_code($status);
    if (str_starts_with($path, '/api/')) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $message] + ($error instanceof ApiError ? $error->extra : []));
    } else {
        notice_page('ACTION UNAVAILABLE', $message, '/', 'RETURN HOME');
    }
}

function handle_api(string $path, string $method): void
{
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    $body = [];
    if ($method !== 'GET') {
        // Same-origin JSON only; with the SameSite cookie this blocks cross-site writes.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $port = parse_url($origin, PHP_URL_PORT);
        if (parse_url($origin, PHP_URL_HOST) . ($port ? ":$port" : '') !== ($_SERVER['HTTP_HOST'] ?? '')) {
            throw new ApiError('Origin mismatch.', 403);
        }
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            throw new ApiError('JSON required.', 415);
        }
        $raw = (string) file_get_contents('php://input', length: 600001);
        if (strlen($raw) > 600000) {
            throw new ApiError('Request is too large.', 413);
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            throw new ApiError('Invalid request.');
        }
    }
    // Signing in and registering are the only calls open to visitors.
    if ("$method $path" === 'POST /api/credentials/login') {
        login($body);
        echo to_json(['destination' => '/play']);
        return;
    }
    if ("$method $path" === 'POST /api/credentials/register') {
        register_account($body);
        http_response_code(201);
        echo to_json(['ok' => true]);
        return;
    }
    if ("$method $path" === 'GET /api/hall-of-fame') {
        echo to_json(api_hall_of_fame());
        return;
    }
    $user = current_user() ?? throw new ApiError('Sign in to continue.', 401);
    $result = str_starts_with($path, '/api/admin/') ? api_admin($method, $path, $user, $body) : match ("$method $path") {
        'GET /api/builds' => api_builds_get($user),
        'PUT /api/builds' => api_builds_put($user, $body),
        'POST /api/items' => api_items($user, $body),
        'POST /api/play-context' => api_play_context($user, $body),
        'GET /api/first-steps' => api_first_steps($user),
        'GET /api/friend-room' => api_friend_room_get($user),
        'POST /api/friend-room' => api_friend_room_post($user, $body),
        'GET /api/agency-rivals' => api_agency_rivals($user),
        'GET /api/wastelands' => api_wastelands_get($user),
        'POST /api/wastelands' => api_wastelands_post($user, $body),
        'GET /api/turn-battle' => api_battle_get($user),
        'POST /api/turn-battle' => api_battle_post($user, $body),
        'GET /api/match-history' => api_match_history($user),
        'PUT /api/match-history' => api_match_authorize($user, $body),
        'POST /api/match-history' => api_match_save($user, $body),
        'GET /api/session' => api_session(false),
        'POST /api/session' => api_session(true),
        'POST /api/logout' => api_logout(),
        'POST /api/server' => api_server($user, $body),
        'POST /api/characters/create' => api_character_create($user, $body),
        'POST /api/characters/delete' => api_character_delete($user, $body),
        'POST /api/presence' => api_presence($user),
        'GET /api/world-transmissions' => api_world_transmissions($user),
        default => throw new ApiError('This feature is not available yet.', 404),
    };
    echo to_json($result);
}
