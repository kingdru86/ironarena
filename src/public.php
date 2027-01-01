<?php
declare(strict_types=1);

/** Public Hall of Fame and live pilot list. Rankings are worked out from the server's own saves. */

const HALL_FRAMES = ['VANGUARD', 'STRIKER', 'COLOSSUS'];

/** Created on demand so databases set up before this feature get it too. */
function ensure_presence_table(): void
{
    query('CREATE TABLE IF NOT EXISTS presence (
        user_id INT UNSIGNED PRIMARY KEY,
        server_id VARCHAR(32) NOT NULL,
        last_seen DATETIME NOT NULL,
        KEY (last_seen),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
}

function api_presence(array $user): array
{
    if (world($user['server_id'])) {
        ensure_presence_table();
        query('INSERT INTO presence(user_id,server_id,last_seen) VALUES (?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE server_id=VALUES(server_id), last_seen=VALUES(last_seen)', [$user['id'], $user['server_id']]);
    }
    return ['ok' => true];
}

/** Every character in a world, best first. */
function ranked_robots(string $serverId): array
{
    $rows = [];
    foreach (query('SELECT user_id,payload,updated_at FROM saves WHERE server_id=?', [$serverId]) as $save) {
        foreach (from_json($save['payload']) as $slot => $build) {
            if (empty($build['publicCharacterId'])) {
                continue;
            }
            $rows[] = [
                'publicCharacterId' => $build['publicCharacterId'], 'name' => mb_substr((string) $build['name'], 0, 18),
                'archetype' => (string) $build['archetype'], 'frame' => HALL_FRAMES[$build['chassis'] ?? 0] ?? 'UNKNOWN',
                'level' => (int) $build['progression']['level'], 'rebirth' => (int) ($build['progression']['rebirth'] ?? 0),
                'battlePower' => Items::power($build), 'isAi' => false,
                'userId' => (int) $save['user_id'], 'slot' => (int) $slot, 'updatedAt' => $save['updated_at'],
            ];
        }
    }
    usort($rows, fn($a, $b) => [$b['battlePower'], $b['level'], $b['rebirth'], $a['publicCharacterId']] <=> [$a['battlePower'], $a['level'], $a['rebirth'], $b['publicCharacterId']]);
    foreach ($rows as $i => &$row) {
        $row['rank'] = $i + 1;
    }
    return array_slice($rows, 0, 500);
}

function public_world(array $row, bool $archived): array
{
    return ['id' => $row['id'], 'name' => $row['name'], 'type' => $row['mode'],
        'round' => $row['mode'] === 'eternal' ? null : (int) $row['round_no'], 'archived' => $archived];
}

function api_hall_of_fame(): array
{
    $text = fn(string $key, string $default = '') => is_string($_GET[$key] ?? null) ? $_GET[$key] : $default;
    $page = filter_var($text('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    $pageSize = (int) $text('pageSize', '25');
    $search = trim($text('search'));
    if ($text('category', 'battle_power') !== 'battle_power') {
        throw new ApiError('Ranking category is unavailable.');
    }
    if ($page === false || !in_array($pageSize, [25, 50], true) || mb_strlen($search) > 18) {
        throw new ApiError('Invalid ranking request.');
    }
    $active = worlds();
    $archives = [];
    foreach (query("SELECT * FROM servers WHERE is_active=0 AND mode IN ('seasonal','blitz') ORDER BY started_at DESC, id LIMIT 50")->fetchAll() as $old) {
        $archives[] = public_world($old + ['name' => WORLD_RULES[$old['mode']]['name']], true);
    }
    $all = array_merge(array_map(fn($w) => public_world($w, false), $active), $archives);
    $wanted = $text('world');
    $selected = null;
    foreach ($all as $w) {
        if ($wanted === '' ? $w['type'] === 'seasonal' : $w['id'] === $wanted) {
            $selected = $w;
            break;
        }
    }
    $selected ?? throw new ApiError('World not found.', 404);

    $ranked = ranked_robots($selected['id']);
    $updated = $ranked ? max(array_column($ranked, 'updatedAt')) : null;
    if ($search !== '') {
        $ranked = array_values(array_filter($ranked, fn($r) => mb_stripos($r['name'], $search) !== false));
    }
    $entries = array_map(function (array $r) use ($selected) {
        unset($r['userId'], $r['slot'], $r['updatedAt']);
        return $r + ['world' => $selected];
    }, array_slice($ranked, ($page - 1) * $pageSize, $pageSize));

    return [
        'world' => $selected,
        'worlds' => array_map(fn($w) => public_world($w, false), $active),
        'archives' => $archives,
        'updatedAt' => $updated ? str_replace(' ', 'T', $updated) . 'Z' : null,
        'pagination' => ['page' => $page, 'pageSize' => $pageSize, 'total' => count($ranked),
            'totalPages' => max(1, (int) ceil(count($ranked) / $pageSize)), 'maxEntries' => 500],
        'entries' => $entries,
    ];
}

/** Pilots seen in the last five minutes, grouped by world mode. */
function active_pilots(): array
{
    ensure_presence_table();
    $worlds = array_column(worlds(), null, 'id');
    $rows = query('SELECT u.id,u.callsign,p.server_id,c.pilot FROM presence p JOIN users u ON u.id=p.user_id
        LEFT JOIN play_context c ON c.user_id=p.user_id AND c.server_id=p.server_id
        WHERE p.last_seen >= UTC_TIMESTAMP() - INTERVAL 5 MINUTE ORDER BY p.last_seen DESC, u.callsign LIMIT 100')->fetchAll();
    $pilots = [];
    foreach ($rows as $row) {
        if ($world = $worlds[$row['server_id']] ?? null) {
            $builds = load_save((int) $row['id'], $world['id'])['builds'] ?? [];
            $build = $builds[(int) ($row['pilot'] ?? 0)] ?? null;
            $pilots[] = ['callsign' => $row['callsign'], 'worldName' => $world['name'], 'worldMode' => $world['mode'],
                'publicCharacterId' => $build['publicCharacterId'] ?? null];
        }
    }
    return $pilots;
}

function api_world_transmissions(array $user): array
{
    $serverId = $user['server_id'] ?? throw new ApiError('Choose a server first.', 409);
    $event = query('SELECT event_key AS id,title,body,occurred_at AS occurredAt FROM wl_events WHERE server_id=? ORDER BY occurred_at DESC,event_key DESC LIMIT 1', [$serverId])->fetch();
    return ['serverId' => $serverId, 'event' => $event ?: null];
}

/** First discoveries or first clears for one world; secret locations never appear. */
function discovery_records(string $serverId, bool $clears): array
{
    return query($clears
        ? "SELECT IF(l.reveal_mode='global',l.name,'Uncharted anomaly') AS name,l.kind,l.region,'' AS callsign,e.body AS character_name,e.occurred_at AS at
            FROM wl_events e JOIN wl_locations l ON l.id=e.location_id WHERE e.server_id=? AND e.event_type='first_clear' AND l.reveal_mode!='secret'
            ORDER BY e.occurred_at,e.location_id LIMIT 100"
        : "SELECT IF(l.reveal_mode='global',l.name,'Uncharted anomaly') AS name,l.kind,l.region,d.callsign,d.character_name,d.discovered_at AS at
            FROM wl_discoveries d JOIN wl_locations l ON l.id=d.location_id WHERE d.server_id=? AND l.reveal_mode!='secret'
            ORDER BY d.discovered_at DESC,d.location_id LIMIT 100", [$serverId])->fetchAll();
}
