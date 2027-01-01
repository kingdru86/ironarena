<?php
declare(strict_types=1);

/** Wastelands: exploration, discoveries, camps, dungeons, secrets. */

const WL_REGIONS = [
    'outskirts' => ['id' => 'outskirts', 'name' => 'Rustbelt Outskirts', 'level' => 1, 'range' => '1–15', 'description' => 'Abandoned outskirts and wrecked industrial gates.', 'tone' => 'low'],
    'scrapyard' => ['id' => 'scrapyard', 'name' => 'Scrapyard Expanse', 'level' => 10, 'range' => '10–25', 'description' => 'Scrap-hauler graveyards and prowling salvage machines.', 'tone' => 'medium'],
    'dead-highway' => ['id' => 'dead-highway', 'name' => 'Dead Highway', 'level' => 20, 'range' => '20–40', 'description' => 'Collapsed roads, rogue convoys and raider checkpoints.', 'tone' => 'high'],
    'forbidden-wastes' => ['id' => 'forbidden-wastes', 'name' => 'Forbidden Wastes', 'level' => 35, 'range' => '35–70', 'description' => 'Unstable anomalies and the most dangerous hidden gates.', 'tone' => 'extreme'],
];
const WL_KINDS = ['dungeon', 'world-boss', 'raider-camp', 'hidden-facility', 'event'];
const WL_VISIBILITY = ['draft', 'published', 'disabled'];
const WL_REVEAL = ['global', 'rumor', 'secret'];
const WL_RESETS = ['never', 'daily', 'weekly', 'manual'];
const WL_COOLDOWN_MS = 15000;

/** region => category, title, message */
const WL_REPORTS = [
    'outskirts' => [
        ['ENVIRONMENT', 'Collapsed Perimeter', 'A broken factory gate blocks the old service road. Your scanner finds no safe passage through the debris.'],
        ['HOSTILE TRACE', 'Fresh Machine Tracks', 'Heavy treads cross the dust near the perimeter. The patrol has moved on before your robot can identify it.'],
        ['SIGNAL', 'Fading Relay Pulse', 'A weak industrial signal flickers beyond the ruins, then disappears into interference.'],
    ],
    'scrapyard' => [
        ['ENVIRONMENT', 'Shifting Scrapfield', 'A stack of dismantled haulers settles across your route. The area is unstable, so your robot circles back.'],
        ['HOSTILE TRACE', 'Scavenger Echo', 'Metallic impacts ring out between the wrecks. The source is gone when your scanner reaches the signal.'],
        ['SIGNAL', 'Buried Circuit Noise', 'Your receiver catches a brief pulse beneath the scrap, but cannot resolve a usable location.'],
    ],
    'dead-highway' => [
        ['ENVIRONMENT', 'Fractured Overpass', 'The road ahead has collapsed into the lower lanes. Your robot marks the hazard and returns to the main route.'],
        ['HOSTILE TRACE', 'Convoy Tracks', 'Fresh tire marks cut across the highway. No convoy remains within scanner range.'],
        ['SIGNAL', 'Static on the Road', 'A burst of radio static crosses the abandoned lanes, leaving no reliable coordinates.'],
    ],
    'forbidden-wastes' => [
        ['ENVIRONMENT', 'Unstable Ground', 'The terrain shifts under your robot. It withdraws before the route becomes unsafe.'],
        ['HOSTILE TRACE', 'Distant War Machine', 'A heavy silhouette moves beyond visual range. Your scanner cannot establish an encounter.'],
        ['SIGNAL', 'Anomalous Interference', 'The receiver records a brief anomaly, but the signal is too unstable to locate its source.'],
    ],
];

const WL_ENEMIES = [
    'outskirts' => ['regular' => ['Scrap Scavenger', 'Broken Sentry', 'Dust Crawler', 'Corroded Patrol'], 'enhanced' => ['Feral Reaver', 'Armed Salvager'], 'elite' => ['Outskirts Marauder'], 'boss' => ['Rustbelt Warden']],
    'scrapyard' => ['regular' => ['Scrapyard Scavenger', 'Hydraulic Stalker', 'Rogue Loader'], 'enhanced' => ['Steeljaw Reaver', 'Scrapbound Enforcer'], 'elite' => ['Iron Talon Raider'], 'boss' => ['Scrapyard Overlord']],
    'dead-highway' => ['regular' => ['Highway Drone', 'Wreck Runner', 'Convoy Straggler'], 'enhanced' => ['Roadblock Ravager', 'Highway Marauder'], 'elite' => ['Road Warlord'], 'boss' => ['Dead Highway Commander']],
    'forbidden-wastes' => ['regular' => ['Abyssal Sentinel', 'Void Scavenger'], 'enhanced' => ['Radiant Abomination', 'Obsidian Reaver'], 'elite' => ['Black Gate Guardian'], 'boss' => ['Forsaken Warden']],
];

function now_ms(): int
{
    return (int) floor(microtime(true) * 1000);
}

function iso_ms(int $ms): string
{
    return gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000)) . sprintf('.%03dZ', $ms % 1000);
}

/** DATETIME column value to ISO-8601. */
function iso_column(?string $value): ?string
{
    return $value === null ? null : str_replace(' ', 'T', $value) . 'Z';
}

/** UTC replay window: daily, or weekly from Monday. */
function camp_reset_window(string $mode, int $nowMs): array
{
    if ($mode !== 'daily' && $mode !== 'weekly') {
        return ['cycle' => null, 'nextResetAt' => null];
    }
    $midnight = intdiv(intdiv($nowMs, 1000), 86400) * 86400;
    $start = $mode === 'weekly' ? $midnight - ((int) gmdate('N', $midnight) - 1) * 86400 : $midnight;
    $end = $start + ($mode === 'weekly' ? 7 : 1) * 86400;
    return ['cycle' => iso_ms($start * 1000), 'nextResetAt' => iso_ms($end * 1000)];
}

/** The replay cycle a location is in now; null when clears never reset. */
function location_cycle(string $serverId, string $locationId, string $resetMode, int $nowMs): ?string
{
    if ($resetMode !== 'manual') {
        return camp_reset_window($resetMode, $nowMs)['cycle'];
    }
    return query("SELECT event_key FROM wl_events WHERE server_id=? AND location_id=? AND event_type='manual_reset' ORDER BY occurred_at DESC,event_key DESC LIMIT 1",
        [$serverId, $locationId])->fetchColumn() ?: 'initial';
}

function roll_encounter(string $regionId, int $level): ?array
{
    $region = WL_REGIONS[$regionId] ?? null;
    if (!$region || $level < $region['level']) {
        return null;
    }
    $rate = secure_random();
    $tier = $rate < .025 && $level >= $region['level'] + 5 ? 'boss'
        : ($rate < .12 && $level >= $region['level'] + 3 ? 'elite'
        : ($rate < .35 && $level >= $region['level'] + 1 ? 'enhanced' : 'regular'));
    $pool = WL_ENEMIES[$regionId][$tier];
    return [
        'region' => $regionId, 'regionName' => $region['name'], 'enemyName' => $pool[random_int(0, count($pool) - 1)], 'tier' => $tier,
        'difficulty' => ['outskirts' => 'rookie', 'scrapyard' => 'veteran', 'dead-highway' => 'veteran', 'forbidden-wastes' => 'elite'][$regionId],
    ];
}

/** An empty world gets a small replayable route; staff can disable these. */
function ensure_core_locations(string $serverId): void
{
    if (query("SELECT 1 FROM wl_locations WHERE server_id=? AND visibility='published' LIMIT 1", [$serverId])->fetchColumn()) {
        return;
    }
    $now = iso_now();
    $core = [
        ['raider-camp', 'Rustbelt Raider Camp', 'A raider patrol guards a salvaged outpost beyond the Rustbelt gate.', 'daily'],
        ['dungeon', 'Abandoned Relay Vault', 'A sealed relay vault with a perimeter route and a guardian chamber.', 'weekly'],
    ];
    foreach ($core as [$kind, $name, $description, $reset]) {
        $h = substr(hash('sha256', "ironclad-core-wasteland/$serverId/$kind"), 0, 32);
        $h[12] = '5';
        $h[16] = dechex(hexdec($h[16]) & 3 | 8);
        $id = substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
        query("INSERT IGNORE INTO wl_locations(id,server_id,name,region,kind,description,minimum_level,discovery_chance,visibility,reveal_mode,reset_mode,created_by,created_at,updated_at)
            VALUES (?,?,?,'outskirts',?,?,1,10000,'published','global',?,'core-game',?,?)", [$id, $serverId, $name, $kind, $description, $reset, $now, $now]);
    }
}

/** Every claimed site victory for a character, oldest first. */
function wasteland_victories(int $userId, string $serverId, string $characterId): array
{
    $rows = query("SELECT state,claimed_at FROM battles WHERE user_id=? AND server_id=? AND character_id=? AND status='finished'
        AND outcome='victory' AND claimed_at IS NOT NULL AND state LIKE '%\"locationId\"%' ORDER BY claimed_at,id", [$userId, $serverId, $characterId])->fetchAll();
    return array_map(fn($r) => ['state' => from_json($r['state']), 'claimedAt' => iso_column($r['claimed_at'])], $rows);
}

/** Rooms or stages cleared at a site in its current replay cycle. */
function site_progress(array $victories, string $locationId, string $field, string $cycleField, ?string $cycle): int
{
    $cleared = 0;
    foreach ($victories as ['state' => $s]) {
        if (($s['locationId'] ?? null) === $locationId && ($cycle === null || ($s[$cycleField] ?? 'initial') === $cycle)) {
            $cleared = max($cleared, (int) ($s[$field] ?? 0));
        }
    }
    return $cleared;
}

/** Linked entrances this character has revealed in each source's current cycle. */
function revealed_links(int $userId, string $serverId, string $characterId, int $nowMs): array
{
    $rows = query("SELECT k.id,k.source_location_id,k.target_location_id,t.name,t.region,t.description,t.minimum_level,t.reset_mode,
        s.reset_mode AS source_reset,o.cycle,o.rolled_at
        FROM wl_link_outcomes o JOIN wl_dungeon_links k ON k.id=o.link_id AND k.server_id=o.server_id
        JOIN wl_locations s ON s.id=k.source_location_id AND s.server_id=k.server_id
        JOIN wl_locations t ON t.id=k.target_location_id AND t.server_id=k.server_id
        WHERE o.user_id=? AND o.server_id=? AND o.character_id=? AND o.revealed=1 AND k.enabled=1
        AND s.visibility='published' AND t.visibility='published' AND t.kind='dungeon' ORDER BY o.rolled_at DESC", [$userId, $serverId, $characterId])->fetchAll();
    return array_values(array_filter($rows, fn($r) => $r['cycle'] === (location_cycle($serverId, $r['source_location_id'], $r['source_reset'], $nowMs) ?? 'initial')));
}

/** Discovered locations plus anything reachable through revealed links. */
function accessible_locations(int $userId, string $serverId, array $links): array
{
    $found = array_fill_keys(query('SELECT location_id FROM wl_player_discoveries WHERE user_id=? AND server_id=?', [$userId, $serverId])->fetchAll(PDO::FETCH_COLUMN), true);
    do {
        $changed = false;
        foreach ($links as $link) {
            if (isset($found[$link['source_location_id']]) && !isset($found[$link['target_location_id']])) {
                $found[$link['target_location_id']] = true;
                $changed = true;
            }
        }
    } while ($changed);
    return $found;
}

/** The signed-in player, their selected world and character. */
function wasteland_session(array $user, mixed $serverId): array
{
    [$world, $builds, $pilot, $character] = battle_context($user, $serverId);
    ensure_core_locations($world['id']);
    return [$world, $builds, $pilot, $character];
}

function api_wastelands_get(array $user): array
{
    [$world, $builds, $pilot, $character] = wasteland_session($user, $_GET['serverId'] ?? null);
    $serverId = $world['id'];
    $nowMs = now_ms();
    $build = $builds[$pilot];
    $victories = wasteland_victories($user['id'], $serverId, $character);
    $links = revealed_links($user['id'], $serverId, $character, $nowMs);
    $accessible = accessible_locations($user['id'], $serverId, $links);

    $found = query('SELECT l.id,l.name,l.kind,l.region,l.description,l.visibility,l.reset_mode,l.minimum_level,p.discovered_at,
        d.callsign AS first_callsign,d.character_name AS first_character,d.discovered_at AS first_at
        FROM wl_player_discoveries p JOIN wl_locations l ON l.id=p.location_id LEFT JOIN wl_discoveries d ON d.location_id=l.id
        WHERE p.user_id=? AND p.server_id=? ORDER BY p.discovered_at DESC LIMIT 200', [$user['id'], $serverId])->fetchAll();
    $locations = [];
    foreach ($found as $l) {
        $locations[$l['id']] = ['id' => $l['id'], 'name' => $l['name'], 'kind' => $l['kind'], 'region' => $l['region'], 'description' => $l['description'],
            'visibility' => $l['visibility'], 'resetMode' => $l['reset_mode'], 'minimumLevel' => (int) $l['minimum_level'], 'discoveredAt' => $l['discovered_at'],
            'firstCallsign' => $l['first_callsign'], 'firstCharacter' => $l['first_character'], 'firstAt' => $l['first_at']];
    }
    $links = array_values(array_filter($links, fn($l) => isset($accessible[$l['source_location_id']])));
    foreach ($links as $l) {
        $locations[$l['target_location_id']] ??= ['id' => $l['target_location_id'], 'name' => $l['name'], 'kind' => 'dungeon', 'region' => $l['region'],
            'description' => $l['description'], 'visibility' => 'published', 'minimumLevel' => (int) $l['minimum_level'], 'resetMode' => $l['reset_mode'],
            'discoveredAt' => $l['rolled_at'], 'linked' => true];
    }

    $cycles = [];
    foreach ($locations as $id => $location) {
        $cycles[$id] = location_cycle($serverId, $id, $location['resetMode'], $nowMs);
        $count = 0;
        $last = $firstCamp = $firstDungeon = null;
        foreach ($victories as ['state' => $s, 'claimedAt' => $at]) {
            if (($s['locationId'] ?? null) !== $id) {
                continue;
            }
            $count++;
            $last = $at;
            if (($s['campStage'] ?? null) === 2) {
                $firstCamp ??= $at;
            }
            if (($s['dungeonStage'] ?? null) === 2) {
                $firstDungeon ??= $at;
            }
        }
        $locations[$id] += ['patrolsCleared' => $count, 'lastPatrolAt' => $last, 'firstCampClearAt' => $firstCamp, 'firstDungeonClearAt' => $firstDungeon,
            'campStageCleared' => site_progress($victories, $id, 'campStage', 'campCycle', $cycles[$id]),
            'dungeonRoomsCleared' => site_progress($victories, $id, 'dungeonStage', 'dungeonCycle', $cycles[$id]),
            'nextCampResetAt' => camp_reset_window($location['resetMode'], $nowMs)['nextResetAt']];
    }

    $secretBranches = [];
    $branchRows = query("SELECT b.id,b.parent_location_id,b.name,b.access_requirement,o.cycle FROM wl_secret_outcomes o
        JOIN wl_secret_branches b ON b.id=o.branch_id JOIN wl_locations l ON l.id=b.parent_location_id AND l.server_id=o.server_id
        WHERE o.user_id=? AND o.server_id=? AND o.character_id=? AND o.revealed=1 AND b.enabled=1 AND l.visibility='published'
        ORDER BY o.rolled_at DESC LIMIT 50", [$user['id'], $serverId, $character])->fetchAll();
    foreach ($branchRows as $b) {
        if (!isset($locations[$b['parent_location_id']]) || $b['cycle'] !== ($cycles[$b['parent_location_id']] ?? 'initial')) {
            continue;
        }
        $ready = $b['access_requirement'] === 'none' || query('SELECT 1 FROM wl_objectives WHERE server_id=? AND location_id=? AND character_id=? AND cycle=? AND objective=?',
            [$serverId, $b['parent_location_id'], $character, $b['cycle'], $b['access_requirement']])->fetchColumn();
        $cleared = null;
        foreach ($victories as ['state' => $s, 'claimedAt' => $at]) {
            if (($s['secretBranchId'] ?? null) === $b['id'] && ($s['dungeonCycle'] ?? 'initial') === $b['cycle']) {
                $cleared = $at;
                break;
            }
        }
        $secretBranches[] = ['id' => $b['id'], 'parentLocationId' => $b['parent_location_id'], 'name' => $b['name'],
            'accessRequirement' => $b['access_requirement'], 'entryReady' => $ready ? 1 : 0, 'clearedAt' => $cleared];
    }

    $linked = array_map(fn($l) => ['id' => $l['id'], 'sourceLocationId' => $l['source_location_id'], 'targetLocationId' => $l['target_location_id'],
        'targetName' => $l['name'], 'targetRegion' => $l['region'], 'targetDescription' => $l['description'], 'minimumLevel' => (int) $l['minimum_level'],
        'revealedAt' => $l['rolled_at'], 'dungeonRoomsCleared' => $locations[$l['target_location_id']]['dungeonRoomsCleared'] ?? 0], $links);

    $current = fn(array $row) => isset($locations[$row['location_id']]) && $row['cycle'] === ($cycles[$row['location_id']] ?? 'initial');
    $caches = array_map(fn($c) => ['locationId' => $c['location_id'], 'scrapAwarded' => (int) $c['scrap_awarded'], 'equipmentName' => $c['equipment_name'], 'recoveredAt' => $c['rolled_at']],
        array_values(array_filter(query('SELECT c.location_id,o.cycle,o.scrap_awarded,o.equipment_name,o.rolled_at FROM wl_cache_outcomes o
            JOIN wl_secret_caches c ON c.id=o.cache_id AND c.server_id=o.server_id WHERE o.user_id=? AND o.server_id=? AND o.character_id=? AND o.revealed=1
            ORDER BY o.rolled_at DESC LIMIT 50', [$user['id'], $serverId, $character])->fetchAll(), $current)));
    $objectives = array_map(fn($q) => ['locationId' => $q['location_id'], 'objective' => $q['objective'], 'earnedAt' => $q['earned_at']],
        array_values(array_filter(query('SELECT location_id,cycle,objective,earned_at FROM wl_objectives WHERE user_id=? AND server_id=? AND character_id=?
            ORDER BY earned_at DESC LIMIT 100', [$user['id'], $serverId, $character])->fetchAll(), $current)));

    $firsts = query("SELECT d.location_id,IF(l.reveal_mode='global',l.name,'Uncharted anomaly') AS name,l.region,l.kind,d.callsign,d.character_name,d.discovered_at
        FROM wl_discoveries d JOIN wl_locations l ON l.id=d.location_id WHERE d.server_id=? AND l.reveal_mode!='secret'
        ORDER BY d.discovered_at DESC LIMIT 40", [$serverId])->fetchAll();
    $events = query("SELECT event_type AS type,title,body,occurred_at AS occurredAt FROM wl_events WHERE server_id=? AND event_type IN ('first_discovery','first_clear')
        ORDER BY occurred_at DESC LIMIT 20", [$serverId])->fetchAll();
    $log = [];
    foreach (query('SELECT title,detail,occurred_at FROM wl_scan_log WHERE user_id=? AND server_id=? AND character_id=? ORDER BY occurred_at DESC LIMIT 20',
        [$user['id'], $serverId, $character]) as $row) {
        $d = from_json($row['detail']);
        $log[] = ['title' => $row['title'], 'region' => $d['region'], 'kind' => $d['kind'], 'category' => $d['category'] ?? 'DISCOVERY', 'message' => $d['message'], 'occurredAt' => $row['occurred_at']];
    }
    $cooldown = query('SELECT explored_at_ms FROM wl_cooldowns WHERE user_id=? AND server_id=?', [$user['id'], $serverId])->fetchColumn();

    return [
        'serverId' => $serverId, 'pilot' => $pilot, 'character' => ['name' => $build['name'], 'level' => $build['progression']['level'] ?? 1],
        'regions' => array_values(WL_REGIONS), 'discoveries' => array_values($locations),
        'worldFirsts' => array_map(fn($f) => ['locationId' => $f['location_id'], 'name' => $f['name'], 'region' => $f['region'], 'kind' => $f['kind'],
            'callsign' => $f['callsign'], 'characterName' => $f['character_name'], 'discoveredAt' => $f['discovered_at']], $firsts),
        'events' => $events, 'scanLog' => $log, 'secretBranches' => $secretBranches, 'linkedDungeons' => $linked, 'secretCaches' => $caches,
        'dungeonObjectives' => $objectives, 'nextExploreAt' => $cooldown === false ? 0 : (int) $cooldown + WL_COOLDOWN_MS,
    ];
}

function scan_log(int $userId, string $serverId, string $characterId, string $title, array $detail): void
{
    query('INSERT INTO wl_scan_log(id,user_id,server_id,character_id,title,detail,occurred_at) VALUES (?,?,?,?,?,?,?)',
        [uuid4(), $userId, $serverId, $characterId, mb_substr($title, 0, 160), to_json($detail), iso_now()]);
}

/** An unsuccessful scan: 10% ambush, 25% one Scrap, otherwise a field report. */
function quiet_outcome(array $user, array $world, array $builds, int $pilot, string $character, string $region): array
{
    [$category, $title, $message] = WL_REPORTS[$region][random_int(0, 2)];
    $roll = secure_random();
    if ($roll < .10) {
        $started = battle_start($user, $world, $builds, $pilot, $character, ['pilot' => $pilot, 'source' => 'wastelands', 'region' => $region]);
        $resumed = !empty($started['resumed']);
        $report = ['category' => 'HOSTILE CONTACT', 'title' => $resumed ? 'Existing fight detected' : 'Wasteland ambush',
            'message' => $resumed ? 'Your unfinished fight is still active. Continue it in Hunt.' : 'A hostile machine intercepted your scan. Finish the encounter in Hunt; rewards require a claimed victory.'];
        scan_log($user['id'], $world['id'], $character, $report['title'], ['kind' => 'ambush', 'region' => $region] + $report);
        return ['outcome' => 'ambush', 'report' => $report, 'battleId' => $started['battle']['id']];
    }
    if ($roll < .35) {
        $bank = bank_index($builds);
        $current = Items::stackCount($builds[$bank]['inventoryV2'], 'scrap');
        if ($current < Items::MATERIAL_CAP) {
            Items::setStackCount($builds[$bank]['inventoryV2'], 'scrap', $current + 1);
            store_save($user['id'], $world['id'], $builds);
            $text = 'Recovered 1 Scrap while sweeping the region.';
            scan_log($user['id'], $world['id'], $character, 'Scrap recovered', ['kind' => 'scavenge', 'region' => $region, 'category' => 'SALVAGE', 'message' => $text]);
            return ['outcome' => 'scavenged', 'report' => ['category' => 'SALVAGE', 'title' => 'Scrap recovered', 'message' => $text], 'reward' => ['scrap' => 1]];
        }
    }
    scan_log($user['id'], $world['id'], $character, $title, ['kind' => 'field_report', 'region' => $region, 'category' => $category, 'message' => $message]);
    return ['outcome' => 'quiet', 'report' => ['category' => $category, 'title' => $title, 'message' => $message]];
}

function api_wastelands_post(array $user, array $body): array
{
    $regionId = $body['region'] ?? null;
    if (($body['action'] ?? null) !== 'explore' || !is_string($regionId) || !isset(WL_REGIONS[$regionId])) {
        throw new ApiError('Choose a valid region to explore.');
    }
    return locked($user['id'], function () use ($user, $body, $regionId) {
        [$world, $builds, $pilot, $character] = wasteland_session($user, $body['serverId'] ?? null);
        $serverId = $world['id'];
        $build = $builds[$pilot];
        $level = $build['progression']['level'] ?? 1;
        if ($level < WL_REGIONS[$regionId]['level']) {
            throw new ApiError('This wasteland region requires level ' . WL_REGIONS[$regionId]['level'] . '.', 403);
        }
        $nowMs = now_ms();
        $next = $nowMs + WL_COOLDOWN_MS;
        $last = query('SELECT explored_at_ms FROM wl_cooldowns WHERE user_id=? AND server_id=? FOR UPDATE', [$user['id'], $serverId])->fetchColumn();
        if ($last !== false && (int) $last > $nowMs - WL_COOLDOWN_MS) {
            throw new ApiError('Scanners are recharging. Explore again shortly.', 429, ['nextExploreAt' => (int) $last + WL_COOLDOWN_MS]);
        }
        query('REPLACE INTO wl_cooldowns(user_id,server_id,explored_at_ms) VALUES (?,?,?)', [$user['id'], $serverId, $nowMs]);

        $candidates = query("SELECT l.* FROM wl_locations l WHERE l.server_id=? AND l.region=? AND l.visibility='published' AND l.minimum_level<=?
            AND NOT EXISTS(SELECT 1 FROM wl_player_discoveries p WHERE p.user_id=? AND p.server_id=? AND p.location_id=l.id)
            AND NOT EXISTS(SELECT 1 FROM wl_dungeon_links k WHERE k.server_id=l.server_id AND k.target_location_id=l.id)
            ORDER BY l.id LIMIT 200", [$serverId, $regionId, $level, $user['id'], $serverId])->fetchAll();
        $location = $candidates ? $candidates[random_int(0, count($candidates) - 1)] : null;
        if (!$location || random_int(0, 9999) >= (int) $location['discovery_chance']) {
            return quiet_outcome($user, $world, $builds, $pilot, $character, $regionId) + [
                'message' => $candidates ? 'No hidden location was discovered during this scan.' : 'No undiscovered location is available in this region at your current level.',
                'nextExploreAt' => $next,
            ];
        }

        $now = iso_now();
        $notice = null;
        if ($location['reveal_mode'] !== 'secret') {
            $notice = $location['reveal_mode'] === 'global'
                ? ['title' => 'FIRST DISCOVERY — ' . $location['name'], 'body' => "{$user['callsign']} has made the first discovery of {$location['name']} on this server."]
                : ['title' => 'FIRST DISCOVERY — UNKNOWN SIGNAL', 'body' => "{$user['callsign']} has discovered an unknown " . str_replace('-', ' ', $location['kind']) . ' in ' . str_replace('-', ' ', $location['region']) . '. Its exact location remains undisclosed.'];
        }
        query('INSERT IGNORE INTO wl_player_discoveries(user_id,server_id,location_id,character_id,discovered_at) VALUES (?,?,?,?,?)',
            [$user['id'], $serverId, $location['id'], $character, $now]);
        $first = query('INSERT IGNORE INTO wl_discoveries(location_id,server_id,user_id,character_id,character_name,callsign,discovered_at) VALUES (?,?,?,?,?,?,?)',
            [$location['id'], $serverId, $user['id'], $character, $build['name'], $user['callsign'], $now])->rowCount() > 0;
        if ($first && $notice) {
            query("INSERT IGNORE INTO wl_events(event_key,server_id,location_id,event_type,title,body,occurred_at) VALUES (?,?,?,'first_discovery',?,?,?)",
                ['first:' . $location['id'], $serverId, $location['id'], mb_substr($notice['title'], 0, 160), $notice['body'], $now]);
        }
        scan_log($user['id'], $serverId, $character, $location['name'], ['kind' => 'discovery', 'region' => $regionId, 'category' => 'DISCOVERY', 'message' => $location['description']]);
        return ['outcome' => 'discovered', 'first' => $first,
            'location' => ['id' => $location['id'], 'name' => $location['name'], 'kind' => $location['kind'], 'region' => $location['region'], 'description' => $location['description']],
            'announcement' => $first ? $notice : null, 'nextExploreAt' => $next];
    });
}

/** Builds the fight for a Wastelands start request: random hunt, camp, dungeon or secret chamber. */
function wasteland_battle(array $user, array $world, array $build, int $pilot, string $character, array $body): array
{
    $serverId = $world['id'];
    $level = $build['progression']['level'] ?? 1;
    $regionId = $body['region'] ?? null;
    if (!is_string($regionId) || !isset(WL_REGIONS[$regionId])) {
        throw new ApiError('Select a Wastelands region.');
    }
    if ($level < WL_REGIONS[$regionId]['level']) {
        throw new ApiError('Your character cannot enter this region.', 403);
    }
    $nowMs = now_ms();
    $site = $secret = $path = $cycle = null;
    $stage = 0;
    $locationId = $body['locationId'] ?? null;
    $branchId = $body['secretBranchId'] ?? null;
    $route = $body['dungeonPath'] ?? null;
    if ($route !== null && !in_array($route, ['perimeter', 'conduit'], true)) {
        throw new ApiError('Invalid battle command.');
    }
    if ($locationId !== null) {
        $site = query("SELECT * FROM wl_locations WHERE id=? AND server_id=? AND region=? AND kind IN ('raider-camp','dungeon') AND visibility='published'",
            [(string) $locationId, $serverId, $regionId])->fetch();
        if (!$site || (int) $site['minimum_level'] > $level
            || !isset(accessible_locations($user['id'], $serverId, revealed_links($user['id'], $serverId, $character, $nowMs))[$site['id']])) {
            throw new ApiError('This location is not available to your character.', 403);
        }
        $cycle = location_cycle($serverId, $site['id'], $site['reset_mode'], $nowMs);
        $victories = wasteland_victories($user['id'], $serverId, $character);
        if ($branchId !== null) {
            if ($site['kind'] !== 'dungeon' || $route !== null) {
                throw new ApiError('Choose an unlocked secret dungeon branch.');
            }
            $key = $cycle ?? 'initial';
            $secret = query('SELECT b.id,b.name,b.access_requirement FROM wl_secret_branches b JOIN wl_secret_outcomes o ON o.branch_id=b.id
                WHERE b.id=? AND b.server_id=? AND b.parent_location_id=? AND b.enabled=1 AND o.user_id=? AND o.character_id=? AND o.cycle=? AND o.revealed=1',
                [(string) $branchId, $serverId, $site['id'], $user['id'], $character, $key])->fetch();
            $unlocked = $secret && ($secret['access_requirement'] === 'none' || query('SELECT 1 FROM wl_objectives WHERE server_id=? AND location_id=? AND character_id=? AND cycle=? AND objective=?',
                [$serverId, $site['id'], $character, $key, $secret['access_requirement']])->fetchColumn());
            $done = $secret && array_filter($victories, fn($v) => ($v['state']['secretBranchId'] ?? null) === $secret['id'] && ($v['state']['dungeonCycle'] ?? 'initial') === $key);
            if (!$unlocked || $done) {
                throw new ApiError('This secret branch is unavailable or already cleared.', 403);
            }
        } else {
            $dungeon = $site['kind'] === 'dungeon';
            $cleared = site_progress($victories, $site['id'], $dungeon ? 'dungeonStage' : 'campStage', $dungeon ? 'dungeonCycle' : 'campCycle', $cycle);
            if ($cleared >= 2) {
                throw new ApiError('This location has already been cleared by this character.', 409);
            }
            $stage = $cleared + 1;
            if ($dungeon) {
                if ($stage === 1) {
                    $path = $route ?? 'perimeter';
                } else {
                    if ($route !== null) {
                        throw new ApiError('The guardian follows the route chosen in the first room.');
                    }
                    $path = 'perimeter';
                    foreach ($victories as ['state' => $s]) {
                        if (($s['locationId'] ?? null) === $site['id'] && ($s['dungeonStage'] ?? null) === 1 && ($cycle === null || ($s['dungeonCycle'] ?? 'initial') === $cycle)) {
                            $path = ($s['dungeonPath'] ?? null) === 'conduit' ? 'conduit' : 'perimeter';
                        }
                    }
                }
            } elseif ($route !== null) {
                throw new ApiError('Dungeon routes are only available in dungeon rooms.');
            }
        }
    } elseif ($route !== null || $branchId !== null) {
        throw new ApiError('Choose a discovered dungeon before selecting a branch.');
    }

    $encounter = roll_encounter($regionId, $level) ?? throw new ApiError('No encounter is available in this region.', 409);
    $tier = $secret || $stage === 2 ? 'boss' : ($path ? ($path === 'conduit' ? 'enhanced' : 'regular') : $encounter['tier']);
    $state = Combat::create($build, $pilot, $tier, $encounter['difficulty'], supplies_of($build));
    $state['mode'] = 'wastelands';
    $state['region'] = $regionId;
    $state['regionName'] = $encounter['regionName'];
    if ($site) {
        $state['locationId'] = $site['id'];
        $state['locationName'] = $site['name'];
        if ($secret) {
            $state += ['secretBoss' => true, 'secretBranchId' => $secret['id'], 'dungeonCycle' => $cycle];
        } elseif ($site['kind'] === 'dungeon') {
            $state += ['dungeonStage' => $stage, 'dungeonRooms' => 2, 'dungeonCycle' => $cycle, 'dungeonPath' => $path];
        } else {
            $state += ['campStage' => $stage, 'campStages' => 2, 'campCycle' => $cycle];
        }
    }
    $state['enemy']['name'] = $secret ? $secret['name'] : ($site
        ? ($site['kind'] === 'dungeon' ? ($stage === 2 ? 'Dungeon Guardian' : ($path === 'conduit' ? 'Conduit Enforcer' : 'Perimeter Sentinel')) : ($stage === 2 ? 'Raider Commander' : 'Raider Patrol'))
        : $encounter['enemyName']);
    $me = $state['player']['name'];
    $foe = $state['enemy']['name'];
    $state['log'][0]['text'] = !$site ? "Wastelands encounter: $me encounters $foe in {$encounter['regionName']}."
        : ($secret ? "Hidden chamber: $me encounters $foe beneath {$site['name']}."
            : ($site['kind'] === 'dungeon' ? 'Dungeon ' . ($path === 'conduit' ? 'conduit' : 'perimeter') . ' route, room ' : 'Raider Camp stage ') . "$stage/2: $me encounters $foe at {$site['name']}.");

    if ($site && $site['kind'] === 'dungeon' && !$secret) {
        if ($stage === 1) {
            $damage = min($state['player']['hp'] - 1, max(1, Items::round($state['player']['maxHp'] * .05)));
            $state['player']['hp'] -= $damage;
            $state['dungeonHazard'] = ['kind' => 'collapsing-entry', 'name' => 'Collapsing Entry', 'effect' => 'life', 'amount' => $damage];
            $text = "Collapsing Entry damages $me for $damage Life. The trap cannot disable a robot before combat.";
        } else {
            $drained = min($state['player']['energy'], max(1, Items::round($state['player']['maxEnergy'] * .10)));
            $state['player']['energy'] -= $drained;
            $state['dungeonHazard'] = ['kind' => 'energy-surge', 'name' => 'Energy Surge', 'effect' => 'energy', 'amount' => $drained];
            $text = "Energy Surge drains $drained Energy from $me before the guardian fight.";
        }
        array_splice($state['log'], 1, 0, [['turn' => 0, 'type' => 'hazard', 'text' => $text]]);
    }
    return $state;
}

/** Rolls made once when a site victory is claimed: secrets, objectives, caches, links, first clears. */
function wasteland_claim(array $user, array $world, array &$builds, int $pilot, string $character, array $state, int $itemLevel, ?array &$item): array
{
    $serverId = $world['id'];
    $locationId = $state['locationId'] ?? null;
    $result = ['secretBranch' => null, 'objectiveEarned' => null, 'linkedDungeon' => null, 'secretCache' => null];
    if (!$locationId) {
        return $result;
    }
    $now = iso_now();
    $cycle = $state['dungeonCycle'] ?? 'initial';
    $room = $state['dungeonStage'] ?? 0;
    $build = &$builds[$pilot];
    $key = [$character, $cycle];

    if ($room === 1) {
        $branch = query('SELECT id,name,chance FROM wl_secret_branches WHERE server_id=? AND parent_location_id=? AND enabled=1 AND chance BETWEEN 1 AND 9999', [$serverId, $locationId])->fetch();
        if ($branch) {
            $revealed = random_int(0, 9999) < (int) $branch['chance'];
            $new = query('INSERT IGNORE INTO wl_secret_outcomes(branch_id,server_id,user_id,character_id,cycle,revealed,rolled_at) VALUES (?,?,?,?,?,?,?)',
                [$branch['id'], $serverId, $user['id'], ...$key, (int) $revealed, $now])->rowCount();
            if ($new && $revealed) {
                $result['secretBranch'] = ['id' => $branch['id'], 'name' => $branch['name']];
            }
        }
        $cache = query('SELECT id,chance,scrap_amount,grant_equipment FROM wl_secret_caches WHERE server_id=? AND location_id=? AND enabled=1
            AND chance BETWEEN 1 AND 9999 AND scrap_amount BETWEEN 1 AND 1000000000', [$serverId, $locationId])->fetch();
        if ($cache && !query('SELECT 1 FROM wl_cache_outcomes WHERE cache_id=? AND character_id=? AND cycle=?', [$cache['id'], ...$key])->fetchColumn()) {
            $hit = random_int(0, 9999) < (int) $cache['chance'];
            $scrap = 0;
            $gear = null;
            if ($hit) {
                $bank = bank_index($builds);
                $current = Items::stackCount($builds[$bank]['inventoryV2'], 'scrap');
                if ($current + (int) $cache['scrap_amount'] <= Items::MATERIAL_CAP) {
                    $scrap = (int) $cache['scrap_amount'];
                    Items::setStackCount($builds[$bank]['inventoryV2'], 'scrap', $current + $scrap);
                }
                if ($cache['grant_equipment']) {
                    // The cache item takes the last free slot ahead of an ordinary drop.
                    if ($item && count($build['inventoryV2']['items']) >= Items::BACKPACK) {
                        array_pop($build['inventoryV2']['items']);
                        $item = null;
                    }
                    if (count($build['inventoryV2']['items']) < Items::BACKPACK) {
                        $gear = random_loot($state['tier'], $itemLevel);
                        $build['inventoryV2']['items'][] = $gear;
                    }
                }
            }
            query('INSERT INTO wl_cache_outcomes(cache_id,server_id,user_id,character_id,cycle,revealed,scrap_awarded,equipment_item_id,equipment_name,rolled_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$cache['id'], $serverId, $user['id'], ...$key, (int) ($scrap || $gear), $scrap, $gear['id'] ?? null, $gear['name'] ?? null, $now]);
            if ($scrap || $gear) {
                $result['secretCache'] = ['scrap' => $scrap, 'equipment' => $gear ? ['name' => $gear['name'], 'itemLevel' => $gear['itemLevel'], 'rarity' => Items::RARITIES[$gear['rarity']]] : null];
                if ($scrap) {
                    record_activity($user['id'], 'loot', 'Secret Scrap cache', "Recovered $scrap Scrap from a hidden dungeon cache.", $serverId, $pilot, $scrap, null, $character);
                }
                if ($gear) {
                    record_activity($user['id'], 'loot', 'Secret cache equipment', $gear['name'] . ' · Level ' . $gear['itemLevel'] . ' ' . Items::RARITIES[$gear['rarity']], $serverId, $pilot, null, null, $character);
                }
            }
        }
    }

    $objective = $room === 1 && ($state['dungeonPath'] ?? null) === 'conduit' ? 'conduit_clue' : ($room === 2 ? 'guardian_key' : null);
    if ($objective) {
        query('INSERT IGNORE INTO wl_objectives(server_id,location_id,user_id,character_id,cycle,objective,earned_at) VALUES (?,?,?,?,?,?,?)',
            [$serverId, $locationId, $user['id'], ...$key, $objective, $now]);
        $result['objectiveEarned'] = $objective;
    }

    if ($room === 2) {
        $link = query("SELECT k.id,k.chance,t.name FROM wl_dungeon_links k JOIN wl_locations t ON t.id=k.target_location_id AND t.server_id=k.server_id
            WHERE k.server_id=? AND k.source_location_id=? AND k.enabled=1 AND k.chance BETWEEN 1 AND 9999 AND t.kind='dungeon' AND t.visibility='published'", [$serverId, $locationId])->fetch();
        if ($link) {
            $revealed = random_int(0, 9999) < (int) $link['chance'];
            $new = query('INSERT IGNORE INTO wl_link_outcomes(link_id,server_id,user_id,character_id,cycle,revealed,rolled_at) VALUES (?,?,?,?,?,?,?)',
                [$link['id'], $serverId, $user['id'], ...$key, (int) $revealed, $now])->rowCount();
            if ($new && $revealed) {
                $result['linkedDungeon'] = ['name' => $link['name']];
            }
        }
    }

    if (($state['campStage'] ?? 0) === 2 || $room === 2) {
        $kind = ($state['campStage'] ?? 0) === 2 ? 'raider-camp' : 'dungeon';
        if (query("SELECT 1 FROM wl_locations WHERE id=? AND server_id=? AND kind=? AND reveal_mode!='secret'", [$locationId, $serverId, $kind])->fetchColumn()) {
            $camp = $kind === 'raider-camp';
            query("INSERT IGNORE INTO wl_events(event_key,server_id,location_id,event_type,title,body,occurred_at) VALUES (?,?,?,'first_clear',?,?,?)",
                ['first-clear:' . $locationId, $serverId, $locationId, 'FIRST ' . ($camp ? 'CAMP' : 'DUNGEON') . ' CLEAR',
                    $build['name'] . ' claimed the first ' . ($camp ? 'Raider Camp' : 'dungeon') . ' clear on this world.', $now]);
        }
    }
    return $result;
}
