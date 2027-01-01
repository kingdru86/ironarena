<?php
declare(strict_types=1);

/** Friendly rooms: the host's browser runs the fight, the server relays it to one guest. */

const ROOM_LIFETIME_MS = 20 * 60 * 1000;
const ROOM_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const ROOM_INPUTS = ['up', 'down', 'left', 'right', 'fire', 'dash', 'ability', 'repair', 'cell'];
const ROOM_FIGHTER = ['x', 'y', 'hp', 'energy', 'dash', 'abilityCool', 'abilityTime', 'phaseDrive', 'shield', 'angle', 'vulnerable', 'voidMark', 'voidBonus', 'voidSlow'];
const ROOM_REPORT = ['shots', 'hits', 'damage', 'crit', 'lightning', 'physical', 'fire', 'cold', 'poison', 'shadow', 'statusDamage', 'statusesApplied', 'healing', 'ability', 'hazard', 'coreDamage', 'shieldBlocked', 'energyRestored', 'voidMarks'];

function room_number(mixed $v, float $min = -1e7, float $max = 1e7): bool
{
    return (is_int($v) || is_float($v)) && is_finite((float) $v) && $v >= $min && $v <= $max;
}

function room_color(mixed $v): bool
{
    return is_string($v) && preg_match('/^#[\da-f]{6}$/i', $v) === 1;
}

/** An object with exactly these keys. */
function room_keys(mixed $v, array $keys): bool
{
    return is_array($v) && count($v) === count($keys) && !array_diff($keys, array_keys($v));
}

function room_list(mixed $v, int $max, callable $check): bool
{
    if (!is_array($v) || !array_is_list($v) || count($v) > $max) {
        return false;
    }
    foreach ($v as $entry) {
        if (!$check($entry)) {
            return false;
        }
    }
    return true;
}

function room_state_valid(mixed $s): bool
{
    if (!room_keys($s, ['seq', 'score', 'timer', 'elapsed', 'ended', 'winner', 'humanGuest', 'aiTakeover', 'arena', 'report', 'fighters', 'bullets', 'floating'])) {
        return false;
    }
    $side = fn($v) => is_int($v) && ($v === 0 || $v === 1);
    return is_int($s['seq']) && $s['seq'] >= 0
        && room_list($s['score'], 2, $side) && count($s['score']) === 2
        && room_number($s['timer'], 0, 180) && room_number($s['elapsed'], 0, 180.1)
        && is_bool($s['ended']) && is_int($s['winner']) && $s['winner'] >= -1 && $s['winner'] <= 1
        && is_bool($s['humanGuest']) && is_bool($s['aiTakeover']) && in_array($s['arena'], ['foundry', 'crossfire', 'reactor'], true)
        && room_list($s['report'], 2, function ($r) {
            return room_keys($r, ROOM_REPORT) && !array_filter($r, fn($n) => !room_number($n, 0));
        }) && count($s['report']) === 2
        && room_list($s['fighters'], 2, function ($f) {
            if (!room_keys($f, [...ROOM_FIGHTER, 'consumables'])) {
                return false;
            }
            foreach (ROOM_FIGHTER as $key) {
                if (!room_number($f[$key])) {
                    return false;
                }
            }
            $c = $f['consumables'];
            return room_keys($c, ['repairKits', 'energyCells']) && !array_filter($c, fn($n) => !is_int($n) || $n < 0 || $n > 99);
        }) && count($s['fighters']) === 2
        && room_list($s['bullets'], 250, fn($b) => room_keys($b, ['x', 'y', 'vx', 'vy', 'color', 'heavy']) && room_number($b['x']) && room_number($b['y'])
            && room_number($b['vx']) && room_number($b['vy']) && room_color($b['color']) && is_bool($b['heavy']))
        && room_list($s['floating'], 30, fn($f) => room_keys($f, ['x', 'y', 'text', 'color', 'life']) && room_number($f['x']) && room_number($f['y'])
            && is_string($f['text']) && mb_strlen($f['text']) <= 40 && room_color($f['color']) && room_number($f['life']));
}

/** The saved robot with equipped gear only. Backpack, shared bank and currencies stay private. */
function room_build(array $user, mixed $pilot): ?array
{
    if (!is_int($pilot) || $pilot < 0 || $pilot > 2 || !$user['server_id'] || !world($user['server_id'])) {
        return null;
    }
    $build = load_save($user['id'], $user['server_id'])['builds'][$pilot] ?? null;
    if (!$build) {
        return null;
    }
    if (isset($build['inventoryV2'])) {
        $equipped = $build['inventoryV2']['equipped'];
        $build['inventoryV2'] = ['version' => 2, 'equipped' => $equipped,
            'items' => array_values(array_filter($build['inventoryV2']['items'], fn($i) => in_array($i['id'], $equipped, true)))];
    }
    return $build;
}

function room_row(string $code): ?array
{
    return query('SELECT * FROM friend_rooms WHERE code=?', [$code])->fetch() ?: null;
}

function room_view(array $r, int $userId): array
{
    $host = (int) $r['host_user'] === $userId;
    $view = ['code' => $r['code'], 'serverId' => $r['server_id'], 'role' => $host ? 'host' : 'guest', 'status' => $r['status'],
        'hostBuild' => from_json($r['host_build']), 'guestBuild' => $r['guest_build'] ? from_json($r['guest_build']) : null,
        'state' => $r['state'] ? from_json($r['state']) : null, 'updatedAt' => (int) $r['updated_ms'], 'expiresAt' => (int) $r['expires_ms']];
    if ($host) {
        $view['guestInput'] = from_json($r['guest_input'] ?: '[]') ?: new stdClass();
    }
    return $view;
}

function room_code(mixed $value): string
{
    $code = is_string($value) ? strtoupper(trim($value)) : '';
    if (!preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $code)) {
        throw new ApiError('Enter an eight character room code.');
    }
    return $code;
}

function api_friend_room_get(array $user): array
{
    session_write_close(); // Rooms are polled many times a second; do not queue on the session.
    $code = room_code($_GET['code'] ?? '');
    $r = room_row($code);
    if (!$r || $r['expires_ms'] <= now_ms() || !in_array($user['id'], [(int) $r['host_user'], (int) $r['guest_user']], false)) {
        throw new ApiError('Room unavailable or expired.', 404);
    }
    if ($user['server_id'] !== $r['server_id']) {
        throw new ApiError('Return to this room’s server to play.', 409);
    }
    if (($_GET['lite'] ?? '') === '1') {
        $view = room_view($r, (int) $user['id']);
        return ['status' => $r['status'], 'guestJoined' => (bool) $r['guest_user'], 'state' => $view['role'] === 'guest' ? $view['state'] : null,
            'updatedAt' => $view['updatedAt'], 'expiresAt' => $view['expiresAt']] + ($view['role'] === 'host' ? ['guestInput' => $view['guestInput']] : []);
    }
    return room_view($r, (int) $user['id']);
}

function api_friend_room_post(array $user, array $body): array
{
    session_write_close();
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 50000) {
        throw new ApiError('Room message too large.', 413);
    }
    $id = (int) $user['id'];
    $action = $body['action'] ?? '';
    $now = now_ms();

    if ($action === 'create') {
        $build = room_build($user, $body['pilot'] ?? null) ?? throw new ApiError('Select a server and save this character first.', 409);
        $existing = query("SELECT code FROM friend_rooms WHERE host_user=? AND expires_ms>? AND status IN ('waiting','ready','playing') ORDER BY updated_ms DESC LIMIT 1", [$id, $now])->fetchColumn();
        if ($existing) {
            throw new ApiError('Leave your existing room before creating another.', 409, ['code' => $existing]);
        }
        query('DELETE FROM friend_rooms WHERE expires_ms<?', [$now]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= ROOM_ALPHABET[random_int(0, 31)];
            }
            $added = query("INSERT IGNORE INTO friend_rooms(code,server_id,host_user,host_build,status,updated_ms,expires_ms) VALUES (?,?,?,?,'waiting',?,?)",
                [$code, $user['server_id'], $id, to_json($build), $now, $now + ROOM_LIFETIME_MS])->rowCount();
            if ($added) {
                return room_view(room_row($code), $id);
            }
        }
        throw new ApiError('Could not create a room. Retry.', 503);
    }

    $code = room_code($body['code'] ?? '');
    $r = room_row($code);
    if (!$r || $r['expires_ms'] <= $now) {
        throw new ApiError('Room unavailable or expired.', 404);
    }
    if ($user['server_id'] !== $r['server_id']) {
        throw new ApiError('Both players must select the same server.', 409);
    }
    $isHost = (int) $r['host_user'] === $id;
    $isGuest = $r['guest_user'] !== null && (int) $r['guest_user'] === $id;
    $over = in_array($r['status'], ['closed', 'finished'], true);

    if ($action === 'join') {
        if ($isHost) {
            return room_view($r, $id);
        }
        if ($over) {
            throw new ApiError('This match has ended. Create a new room.', 409);
        }
        if ($r['guest_user'] !== null && !$isGuest) {
            throw new ApiError('This room already has two players.', 409);
        }
        if (!$isGuest) {
            $build = room_build($user, $body['pilot'] ?? null) ?? throw new ApiError('Save this character before joining.', 409);
            $taken = query("UPDATE friend_rooms SET guest_user=?,guest_build=?,guest_input=?,status=IF(status='waiting','ready',status) WHERE code=? AND guest_user IS NULL AND status IN ('waiting','playing')",
                [$id, to_json($build), json_encode(['at' => $now]), $code])->rowCount();
            if (!$taken) {
                throw new ApiError('Room filled or ended before you joined.', 409);
            }
        }
        return room_view(room_row($code), $id);
    }
    if (!$isHost && !$isGuest) {
        throw new ApiError('You are not in this room.', 403);
    }
    if ($action === 'leave') {
        if ($isHost) {
            query("UPDATE friend_rooms SET status='closed',updated_ms=? WHERE code=?", [$now, $code]);
        } else {
            query('UPDATE friend_rooms SET guest_input=? WHERE code=?', [json_encode(['at' => 0]), $code]);
        }
        return ['ok' => true];
    }
    if ($over) {
        throw new ApiError('This match has ended.', 409);
    }
    if ($action === 'input') {
        if (!$isGuest) {
            throw new ApiError('Only the guest sends remote controls.', 403);
        }
        $input = $body['input'] ?? null;
        if (!is_array($input) || array_diff(array_keys($input), ROOM_INPUTS) || array_filter($input, fn($v) => !is_bool($v))) {
            throw new ApiError('Invalid controls.');
        }
        query("UPDATE friend_rooms SET guest_input=? WHERE code=? AND status IN ('ready','playing')", [json_encode($input + ['at' => $now]), $code]);
        return ['ok' => true];
    }
    if ($action === 'state') {
        if (!$isHost) {
            throw new ApiError('Only the host can run the simulation.', 403);
        }
        $state = $body['state'] ?? null;
        if (!room_state_valid($state)) {
            throw new ApiError('Invalid match state.');
        }
        if ($r['state'] !== null && $state['seq'] <= (int) $r['state_seq']) {
            throw new ApiError('Stale match state.', 409);
        }
        if ($state['humanGuest'] && $r['guest_user'] === null) {
            throw new ApiError('No player has joined this room.', 409);
        }
        $packed = to_json($state);
        if (strlen($packed) > 40000) {
            throw new ApiError('Match state too large.', 413);
        }
        $saved = query("UPDATE friend_rooms SET state=?,state_seq=?,status=?,updated_ms=?,expires_ms=? WHERE code=? AND status IN ('waiting','ready','playing') AND state_seq=?",
            [$packed, $state['seq'], $state['ended'] ? 'finished' : 'playing', $now, $now + ROOM_LIFETIME_MS, $code, $r['state_seq']])->rowCount();
        if (!$saved) {
            throw new ApiError('Room changed. Retry.', 409);
        }
        return ['ok' => true];
    }
    throw new ApiError('Unknown room action.');
}
