<?php
declare(strict_types=1);

/** Staff management of Wastelands locations, secret bosses, linked dungeons and caches. */

function admin_wl_location(string $id, string $kind = ''): ?array
{
    $row = query('SELECT * FROM wl_locations WHERE id=?' . ($kind ? ' AND kind=?' : ''), $kind ? [$id, $kind] : [$id])->fetch();
    return $row ?: null;
}

function admin_wl_locations(): array
{
    return ['locations' => array_map(fn($l) => ['id' => $l['id'], 'serverId' => $l['server_id'], 'name' => $l['name'], 'description' => $l['description'],
        'region' => $l['region'], 'kind' => $l['kind'], 'minimumLevel' => (int) $l['minimum_level'], 'discoveryChance' => (int) $l['discovery_chance'],
        'revealMode' => $l['reveal_mode'], 'resetMode' => $l['reset_mode'], 'visibility' => $l['visibility'], 'firstCallsign' => $l['callsign'],
        'firstCharacter' => $l['character_name'], 'firstAt' => $l['discovered_at']],
        query('SELECT l.*,d.callsign,d.character_name,d.discovered_at FROM wl_locations l LEFT JOIN wl_discoveries d ON d.location_id=l.id ORDER BY l.created_at DESC LIMIT 150')->fetchAll())];
}

function admin_wl_create(int $actor, array $body): array
{
    $invalid = 'Invalid Wastelands location fields.';
    $name = require_text($body['name'] ?? null, 3, 80, $invalid);
    $description = require_text($body['description'] ?? null, 5, 600, $invalid);
    $level = $body['minimumLevel'] ?? null;
    $chance = $body['discoveryChance'] ?? null;
    if (!isset(WL_REGIONS[$body['region'] ?? '']) || !in_array($body['kind'] ?? '', WL_KINDS, true) || !in_array($body['revealMode'] ?? '', WL_REVEAL, true)
        || !in_array($body['resetMode'] ?? '', WL_RESETS, true) || !is_int($level) || $level < 1 || $level > 70 || !is_int($chance) || $chance < 1 || $chance > 10000) {
        throw new ApiError($invalid);
    }
    $world = world(is_string($body['serverId'] ?? null) ? $body['serverId'] : null) ?? throw new ApiError('Select an active server.');
    $id = uuid4();
    $now = iso_now();
    query("INSERT INTO wl_locations(id,server_id,name,region,kind,description,minimum_level,discovery_chance,visibility,reveal_mode,reset_mode,created_by,created_at,updated_at)
        VALUES (?,?,?,?,?,?,?,?,'draft',?,?,?,?,?)", [$id, $world['id'], $name, $body['region'], $body['kind'], $description, $level, $chance, $body['revealMode'], $body['resetMode'], (string) $actor, $now, $now]);
    audit($actor, 'wasteland.location.create', 'wasteland_location', $id, $world['id'], "Created draft Wastelands location: $name");
    http_response_code(201);
    return ['id' => $id, 'visibility' => 'draft', 'message' => 'Location created as draft. Publish after reviewing.'];
}

function admin_wl_update(int $actor, array $body): array
{
    $visibility = $body['visibility'] ?? '';
    $reveal = $body['revealMode'] ?? null;
    if (!in_array($visibility, WL_VISIBILITY, true) || ($reveal !== null && !in_array($reveal, WL_REVEAL, true))) {
        throw new ApiError('Invalid publishing action.');
    }
    $location = admin_wl_location((string) ($body['id'] ?? '')) ?? throw new ApiError('Location not found.', 404);
    query('UPDATE wl_locations SET visibility=?,reveal_mode=COALESCE(?,reveal_mode),updated_at=? WHERE id=?', [$visibility, $reveal, iso_now(), $location['id']]);
    audit($actor, 'wasteland.location.update', 'wasteland_location', $location['id'], $location['server_id'], "Updated {$location['name']} from {$location['visibility']} to $visibility");
    return ['id' => $location['id'], 'visibility' => $visibility, 'message' => 'Location updated.'];
}

function admin_wl_reset(int $actor, array $body): array
{
    $requestId = (string) ($body['requestId'] ?? '');
    if (($body['confirmed'] ?? null) !== true || !preg_match(UUID_PATTERN, $requestId)) {
        throw new ApiError('Confirm a valid manual reset.');
    }
    $location = admin_wl_location((string) ($body['locationId'] ?? ''));
    if (!$location || !in_array($location['kind'], ['raider-camp', 'dungeon'], true) || $location['reset_mode'] !== 'manual' || $location['visibility'] !== 'published') {
        throw new ApiError('Published manual-reset camp or dungeon not found.', 404);
    }
    $now = iso_now();
    $applied = query("INSERT IGNORE INTO wl_events(event_key,server_id,location_id,event_type,title,body,occurred_at) VALUES (?,?,?,'manual_reset','Manual replay reset','A new clear cycle was opened by staff.',?)",
        ["manual-reset:{$location['id']}:$requestId", $location['server_id'], $location['id'], $now])->rowCount() === 1;
    if ($applied) {
        audit($actor, 'wasteland.location.manual_reset', 'wasteland_location', $location['id'], $location['server_id'], "Opened a new manual clear cycle for {$location['name']}");
    }
    return ['locationId' => $location['id'], 'resetAt' => $now, 'applied' => $applied];
}

/** Finds the earliest claimed commander and guardian victories for public camps and dungeons. */
function admin_wl_first_clears(int $actor, array $body): array
{
    $cursor = $body['cursor'] ?? '';
    if (!is_string($cursor) || strlen($cursor) > 80) {
        throw new ApiError('Invalid cursor.');
    }
    $locations = query("SELECT id,server_id,kind FROM wl_locations WHERE id>? AND kind IN ('raider-camp','dungeon') AND reveal_mode!='secret' ORDER BY id LIMIT 25", [$cursor])->fetchAll();
    $recorded = 0;
    foreach ($locations as $location) {
        $dungeon = $location['kind'] === 'dungeon';
        $stage = $dungeon ? '$.dungeonStage' : '$.campStage';
        $first = query("SELECT claimed_at,JSON_VALUE(state,'$.player.name') AS name FROM battles WHERE server_id=? AND status='finished' AND claimed_at IS NOT NULL
            AND JSON_VALUE(state,'$.locationId')=? AND JSON_VALUE(state,'$.outcome')='victory' AND JSON_VALUE(state,'$stage')=2 ORDER BY claimed_at,id LIMIT 1",
            [$location['server_id'], $location['id']])->fetch();
        if (!$first) {
            continue;
        }
        $when = str_replace(' ', 'T', $first['claimed_at']) . '.000Z';
        $name = mb_substr(trim((string) $first['name']), 0, 18) ?: 'A pilot';
        $recorded += query("INSERT INTO wl_events(event_key,server_id,location_id,event_type,title,body,occurred_at) VALUES (?,?,?,'first_clear',?,?,?)
            ON DUPLICATE KEY UPDATE body=IF(VALUES(occurred_at)<occurred_at,VALUES(body),body), occurred_at=LEAST(occurred_at,VALUES(occurred_at))",
            ['first-clear:' . $location['id'], $location['server_id'], $location['id'], $dungeon ? 'FIRST DUNGEON CLEAR' : 'FIRST CAMP CLEAR',
                $name . ' claimed the first ' . ($dungeon ? 'dungeon' : 'Raider Camp') . ' clear on this world.', $when])->rowCount() ? 1 : 0;
    }
    if ($recorded) {
        audit($actor, 'wasteland.first_clears.reconcile', 'wasteland_first_clear', 'batch', null, "Reconciled $recorded historical public first-clear records.");
    }
    $last = $locations ? end($locations) : null;
    return ['processed' => count($locations), 'recorded' => $recorded, 'done' => count($locations) < 25, 'nextCursor' => $last['id'] ?? null];
}

/** Optimistic lock shared by the three optional-reward editors. */
function admin_wl_check_revision(?array $existing, mixed $revision): void
{
    if ($existing ? $revision !== (int) $existing['revision'] : $revision !== null) {
        throw new ApiError('Configuration changed. Reload it before saving.', 409);
    }
}

function admin_wl_chance(array $body, string $key, int $max, string $error): ?int
{
    $value = $body[$key] ?? null;
    if ($value !== null && (!is_int($value) || $value < 1 || $value > $max)) {
        throw new ApiError($error);
    }
    return $value;
}

function admin_wl_branches(): array
{
    return ['branches' => array_map(fn($b) => ['id' => $b['id'], 'parentLocationId' => $b['parent_location_id'], 'serverId' => $b['server_id'], 'parentName' => $b['parent_name'],
        'name' => $b['name'], 'accessRequirement' => $b['access_requirement'], 'chanceBasisPoints' => $b['chance'] === null ? null : (int) $b['chance'],
        'enabled' => (bool) $b['enabled'], 'revision' => (int) $b['revision'], 'hasOutcomes' => (int) $b['outcomes']],
        query('SELECT b.*,l.name AS parent_name,EXISTS(SELECT 1 FROM wl_secret_outcomes o WHERE o.branch_id=b.id) AS outcomes
            FROM wl_secret_branches b JOIN wl_locations l ON l.id=b.parent_location_id ORDER BY b.created_at DESC LIMIT 150')->fetchAll())];
}

function admin_wl_branch_save(int $actor, array $body): array
{
    $invalid = 'Choose a valid boss name and configured chance before enabling.';
    $name = require_text($body['name'] ?? null, 3, 80, $invalid);
    $chance = admin_wl_chance($body, 'chanceBasisPoints', 9999, $invalid);
    $enabled = $body['enabled'] ?? null;
    $requirement = $body['accessRequirement'] ?? null;
    if (!is_bool($enabled) || ($enabled && $chance === null) || ($requirement !== null && !in_array($requirement, ['none', 'conduit_clue', 'guardian_key'], true))) {
        throw new ApiError($invalid);
    }
    $parent = admin_wl_location((string) ($body['parentLocationId'] ?? ''), 'dungeon') ?? throw new ApiError('Dungeon not found.', 404);
    $existing = query('SELECT * FROM wl_secret_branches WHERE parent_location_id=?', [$parent['id']])->fetch() ?: null;
    admin_wl_check_revision($existing, $body['revision'] ?? null);
    if ($existing && $requirement && $requirement !== $existing['access_requirement']
        && query('SELECT 1 FROM wl_secret_outcomes WHERE branch_id=? LIMIT 1', [$existing['id']])->fetchColumn()) {
        throw new ApiError('Players have branch outcomes. Its access requirement cannot be changed.', 409);
    }
    $now = iso_now();
    $id = $existing['id'] ?? uuid4();
    if ($existing) {
        query('UPDATE wl_secret_branches SET name=?,chance=?,enabled=?,access_requirement=COALESCE(?,access_requirement),revision=revision+1,updated_at=? WHERE id=?',
            [$name, $chance, (int) $enabled, $requirement, $now, $id]);
    } else {
        query('INSERT INTO wl_secret_branches(id,server_id,parent_location_id,name,chance,access_requirement,enabled,revision,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,1,?,?,?)',
            [$id, $parent['server_id'], $parent['id'], $name, $chance, $requirement ?? 'none', (int) $enabled, (string) $actor, $now, $now]);
    }
    audit($actor, 'wasteland.secret_branch.save', 'wasteland_secret_branch', $id, $parent['server_id'],
        ($existing ? 'Updated' : 'Created') . " optional boss branch for {$parent['name']}" . ($enabled ? ' (enabled).' : ' (disabled).'));
    return ['id' => $id, 'revision' => (int) ($existing['revision'] ?? 0) + 1, 'enabled' => $enabled, 'chanceBasisPoints' => $chance];
}

function admin_wl_links(): array
{
    return ['links' => array_map(fn($k) => ['id' => $k['id'], 'sourceLocationId' => $k['source_location_id'], 'targetLocationId' => $k['target_location_id'],
        'serverId' => $k['server_id'], 'sourceName' => $k['source_name'], 'targetName' => $k['target_name'],
        'chanceBasisPoints' => $k['chance'] === null ? null : (int) $k['chance'], 'enabled' => (bool) $k['enabled'], 'revision' => (int) $k['revision']],
        query('SELECT k.*,s.name AS source_name,t.name AS target_name FROM wl_dungeon_links k JOIN wl_locations s ON s.id=k.source_location_id
            JOIN wl_locations t ON t.id=k.target_location_id ORDER BY k.created_at DESC LIMIT 150')->fetchAll())];
}

function admin_wl_link_save(int $actor, array $body): array
{
    $invalid = 'Choose distinct dungeons and a chance below 100% before enabling.';
    $chance = admin_wl_chance($body, 'chanceBasisPoints', 9999, $invalid);
    $enabled = $body['enabled'] ?? null;
    $sourceId = (string) ($body['sourceLocationId'] ?? '');
    $targetId = (string) ($body['targetLocationId'] ?? '');
    if (!is_bool($enabled) || $sourceId === $targetId || ($enabled && $chance === null)) {
        throw new ApiError($invalid);
    }
    $source = admin_wl_location($sourceId, 'dungeon');
    $target = admin_wl_location($targetId, 'dungeon');
    if (!$source || !$target || $source['server_id'] !== $target['server_id']) {
        throw new ApiError('Choose two distinct dungeons in the same world.');
    }
    if ($enabled && ($source['visibility'] !== 'published' || $target['visibility'] !== 'published')) {
        throw new ApiError('Publish both dungeons before enabling their link.');
    }
    if ($enabled && $target['reveal_mode'] !== 'secret') {
        throw new ApiError('The destination must use Secret announcement privacy.');
    }
    $existing = query('SELECT * FROM wl_dungeon_links WHERE source_location_id=?', [$source['id']])->fetch() ?: null;
    admin_wl_check_revision($existing, $body['revision'] ?? null);
    if ($enabled && query('SELECT 1 FROM wl_player_discoveries WHERE server_id=? AND location_id=? LIMIT 1', [$source['server_id'], $target['id']])->fetchColumn()) {
        throw new ApiError('This destination was already discovered by a player. Choose an undiscovered secret dungeon.', 409);
    }
    if ($existing && $existing['target_location_id'] !== $target['id'] && query('SELECT 1 FROM wl_link_outcomes WHERE link_id=? LIMIT 1', [$existing['id']])->fetchColumn()) {
        throw new ApiError('This link has player outcomes. Its destination cannot be changed.', 409);
    }
    $now = iso_now();
    $id = $existing['id'] ?? uuid4();
    if ($existing) {
        query('UPDATE wl_dungeon_links SET target_location_id=?,chance=?,enabled=?,revision=revision+1,updated_at=? WHERE id=?', [$target['id'], $chance, (int) $enabled, $now, $id]);
    } else {
        query('INSERT INTO wl_dungeon_links(id,server_id,source_location_id,target_location_id,chance,enabled,revision,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,1,?,?,?)',
            [$id, $source['server_id'], $source['id'], $target['id'], $chance, (int) $enabled, (string) $actor, $now, $now]);
    }
    audit($actor, 'wasteland.dungeon_link.save', 'wasteland_dungeon_link', $id, $source['server_id'],
        ($existing ? 'Updated' : 'Created') . " linked dungeon from {$source['name']} to {$target['name']}" . ($enabled ? ' (enabled).' : ' (disabled).'));
    return ['id' => $id, 'revision' => (int) ($existing['revision'] ?? 0) + 1, 'enabled' => $enabled];
}

function admin_wl_caches(): array
{
    return ['caches' => array_map(fn($c) => ['id' => $c['id'], 'locationId' => $c['location_id'], 'serverId' => $c['server_id'], 'locationName' => $c['location_name'],
        'chanceBasisPoints' => $c['chance'] === null ? null : (int) $c['chance'], 'scrapAmount' => $c['scrap_amount'] === null ? null : (int) $c['scrap_amount'],
        'grantEquipment' => (bool) $c['grant_equipment'], 'enabled' => (bool) $c['enabled'], 'revision' => (int) $c['revision']],
        query('SELECT c.*,l.name AS location_name FROM wl_secret_caches c JOIN wl_locations l ON l.id=c.location_id ORDER BY c.created_at DESC LIMIT 150')->fetchAll())];
}

function admin_wl_cache_save(int $actor, array $body): array
{
    $invalid = 'Choose a valid dungeon, chance below 100%, and Scrap amount.';
    $chance = admin_wl_chance($body, 'chanceBasisPoints', 9999, $invalid);
    $scrap = admin_wl_chance($body, 'scrapAmount', 1000000000, $invalid);
    $enabled = $body['enabled'] ?? null;
    $equipment = $body['grantEquipment'] ?? false;
    if (!is_bool($enabled) || !is_bool($equipment) || ($enabled && ($chance === null || $scrap === null))) {
        throw new ApiError($invalid);
    }
    $location = admin_wl_location((string) ($body['locationId'] ?? ''), 'dungeon') ?? throw new ApiError('Dungeon not found.', 404);
    if ($enabled && $location['visibility'] !== 'published') {
        throw new ApiError('Publish the dungeon before enabling its cache.');
    }
    $existing = query('SELECT * FROM wl_secret_caches WHERE location_id=?', [$location['id']])->fetch() ?: null;
    admin_wl_check_revision($existing, $body['revision'] ?? null);
    $now = iso_now();
    $id = $existing['id'] ?? uuid4();
    if ($existing) {
        query('UPDATE wl_secret_caches SET chance=?,scrap_amount=?,grant_equipment=?,enabled=?,revision=revision+1,updated_at=? WHERE id=?', [$chance, $scrap, (int) $equipment, (int) $enabled, $now, $id]);
    } else {
        query('INSERT INTO wl_secret_caches(id,server_id,location_id,chance,scrap_amount,grant_equipment,enabled,revision,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,1,?,?,?)',
            [$id, $location['server_id'], $location['id'], $chance, $scrap, (int) $equipment, (int) $enabled, (string) $actor, $now, $now]);
    }
    audit($actor, 'wasteland.secret_cache.save', 'wasteland_secret_cache', $id, $location['server_id'],
        ($existing ? 'Updated' : 'Created') . " optional cache for {$location['name']}" . ($equipment ? ' with equipment' : ' with Scrap only') . ($enabled ? ' (enabled).' : ' (disabled).'));
    return ['id' => $id, 'revision' => (int) ($existing['revision'] ?? 0) + 1, 'enabled' => $enabled];
}
