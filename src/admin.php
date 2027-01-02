<?php
declare(strict_types=1);

/** Staff panel. Who may do what is decided in staff.php. */

const AUDIT_ACTIONS = ['server.settings.update', 'announcement.publish', 'announcement.delete', 'wasteland.location.create', 'wasteland.location.update',
    'wasteland.location.manual_reset', 'wasteland.secret_branch.save', 'wasteland.dungeon_link.save', 'wasteland.secret_cache.save',
    'wasteland.first_clears.reconcile', 'item.test_grant', 'item.mythic_grant', 'account.note.create', 'account.note.delete',
    'staff.rank.create', 'staff.rank.update', 'staff.rank.delete', 'staff.assign', 'staff.revoke', 'player.character.edit', 'player.item.grant',
    'player.item.remove', 'account.suspend', 'account.restore',
    'world.round.update'];
const ACTIVITY_CATEGORIES = ['account', 'equipment', 'income', 'item'];
const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

function audit(int $actor, string $action, string $type, string $target, ?string $worldId, string $summary): void
{
    query('INSERT INTO audit_logs(id,actor_user_id,action,target_type,target_id,world_id,summary,occurred_at) VALUES (?,?,?,?,?,?,?,?)',
        [uuid4(), $actor, $action, $type, mb_substr($target, 0, 100), $worldId, mb_substr($summary, 0, 255), iso_now()]);
}

function like_term(string $value): string
{
    return '%' . addcslashes($value, '\\%_') . '%';
}

function admin_query_text(mixed $value, int $max = 64): string
{
    return is_string($value) ? mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $value)), 0, $max) : '';
}

function world_name(array $world): string
{
    return $world['name'];
}

/** Every world ever run, newest round first, for labels on old records. */
function all_world_names(): array
{
    $names = [];
    foreach (query('SELECT id,mode FROM servers') as $row) {
        $names[$row['id']] = WORLD_RULES[$row['mode']]['name'];
    }
    return $names;
}

// ---- Live status ----

function admin_status(): array
{
    $counts = [];
    foreach (query('SELECT server_id,COUNT(*) AS total FROM presence WHERE last_seen>=? GROUP BY server_id', [gmdate('Y-m-d H:i:s', time() - 120)]) as $row) {
        $counts[$row['server_id']] = (int) $row['total'];
    }
    $servers = [];
    foreach (worlds() as $world) {
        $agency = query('SELECT COUNT(*) AS total, MIN(last_action_at) AS first FROM ai_pilots WHERE server_id=? AND slot>=?', [$world['id'], AGENCY_START])->fetch();
        $next = query("SELECT next_tick_ms FROM ai_ticks WHERE server_id=? AND kind='agency'", [$world['id']])->fetchColumn();
        $servers[] = ['id' => $world['id'], 'number' => $world['number'], 'name' => $world['name'], 'status' => 'online', 'isOpen' => true,
            'onlineSince' => iso_column($world['started_at']), 'playersOnline' => $counts[$world['id']] ?? 0, 'agencyPilots' => (int) $agency['total'],
            'agencyLastActionAt' => $agency['first'], 'agencyNextTickAt' => $next === false ? null : (int) $next];
    }
    return ['servers' => $servers, 'playersOnline' => array_sum(array_column($servers, 'playersOnline')), 'sampledAt' => iso_now()];
}

// ---- Directories ----

function admin_page_number(mixed $value, int $pages): int
{
    return max(1, min($pages, (int) (is_numeric($value) ? $value : 1)));
}

function admin_search_users(string $term, mixed $page): array
{
    $where = '';
    $args = [];
    if ($term !== '') {
        $like = like_term($term);
        $cell = ctype_digit($term) ? (int) $term - 999999 : 0;
        $where = 'WHERE u.id=? OR u.callsign LIKE ? OR u.username LIKE ? OR EXISTS(SELECT 1 FROM saves s WHERE s.user_id=u.id AND s.payload LIKE ?)';
        $args = [$cell, $like, $like, like_term('"name":"' . $term)];
    }
    $total = (int) query("SELECT COUNT(*) FROM users u $where", $args)->fetchColumn();
    $pages = max(1, (int) ceil($total / 25));
    $page = admin_page_number($page, $pages);
    $users = query("SELECT u.* FROM users u $where ORDER BY u.created_at DESC,u.id LIMIT 25 OFFSET " . (($page - 1) * 25), $args)->fetchAll();
    return ['total' => $total, 'page' => $page, 'pages' => $pages, 'users' => array_map('admin_user_summary', $users)];
}

function admin_user_summary(array $user): array
{
    $names = all_world_names();
    $active = array_column(worlds(), 'id');
    $characters = [];
    $saves = query('SELECT server_id,payload FROM saves WHERE user_id=?', [$user['id']])->fetchAll();
    foreach ($saves as $save) {
        foreach (from_json($save['payload']) as $slot => $build) {
            if ($build) {
                $characters[] = ['slot' => $slot, 'publicCharacterId' => $build['publicCharacterId'] ?? '', 'name' => $build['name'], 'worldId' => $save['server_id'],
                    'worldName' => $names[$save['server_id']] ?? $save['server_id'], 'active' => in_array($save['server_id'], $active, true),
                    'level' => $build['progression']['level'] ?? 1, 'rebirth' => $build['progression']['rebirth'] ?? 0, 'battlePower' => Items::power($build)];
            }
        }
    }
    usort($characters, fn($a, $b) => [$b['active'], $b['battlePower']] <=> [$a['active'], $a['battlePower']]);
    $seen = query('SELECT last_seen FROM presence WHERE user_id=?', [$user['id']])->fetchColumn();
    return ['userId' => (int) $user['id'], 'cellNumber' => str_pad((string) (999999 + $user['id']), 7, '0', STR_PAD_LEFT), 'callsign' => $user['callsign'],
        'username' => $user['username'], 'selectedWorld' => $names[$user['server_id']] ?? null, 'createdAt' => iso_column($user['created_at']),
        'lastSeen' => $seen ? iso_column($seen) : null, 'saveCount' => count($saves), 'characters' => $characters];
}

function admin_notes(int $userId): array
{
    return query('SELECT n.id,n.body,n.created_at,n.author_user_id,u.callsign AS author FROM account_notes n LEFT JOIN users u ON u.id=n.author_user_id
        WHERE n.user_id=? ORDER BY n.created_at DESC,n.id LIMIT 25', [$userId])->fetchAll();
}

function admin_search_ai(string $term, mixed $page, string $worldId): array
{
    $rows = [];
    foreach (worlds() as $world) {
        if ($worldId !== '' && $world['id'] !== $worldId) {
            continue;
        }
        foreach (query('SELECT slot,state,last_action_at FROM ai_pilots WHERE server_id=? ORDER BY slot', [$world['id']]) as $row) {
            $pilot = from_json($row['state']);
            $slot = (int) $row['slot'];
            $name = $pilot['build']['name'] ?? "AI Slot $slot";
            if ($term !== '' && stripos($name, $term) === false && (string) $slot !== $term && stripos($world['id'], $term) === false) {
                continue;
            }
            $rows[] = ['id' => $world['id'] . ':' . $slot, 'slot' => $slot, 'worldId' => $world['id'], 'worldName' => $world['name'], 'name' => $name,
                'kind' => $slot >= AGENCY_START ? 'agency' : 'standard', 'publicCharacterId' => $pilot['build']['publicCharacterId'] ?? null,
                'level' => $pilot['build']['progression']['level'] ?? 1, 'rebirth' => $pilot['build']['progression']['rebirth'] ?? 0,
                'bp' => Items::power($pilot['build']), 'wins' => $pilot['wins'] ?? 0, 'losses' => $pilot['losses'] ?? 0, 'version' => $pilot['actions'] ?? 0,
                'lastActionAt' => ($pilot['actions'] ?? 0) ? $row['last_action_at'] : null];
        }
    }
    $total = count($rows);
    $pages = max(1, (int) ceil($total / 25));
    $page = admin_page_number($page, $pages);
    return ['total' => $total, 'page' => $page, 'pages' => $pages, 'users' => array_slice($rows, ($page - 1) * 25, 25)];
}

// ---- Logs ----

function admin_activity(string $term, string $category, string $worldId): array
{
    $where = ['1=1'];
    $args = [];
    if ($term !== '') {
        $like = like_term($term);
        $where[] = '(a.user_id=? OR u.callsign LIKE ? OR a.title LIKE ? OR a.detail LIKE ?)';
        array_push($args, ctype_digit($term) ? (int) $term - 999999 : 0, $like, $like, $like);
    }
    if (in_array($category, ACTIVITY_CATEGORIES, true)) {
        $where[] = 'a.category=?';
        $args[] = $category;
    }
    if ($worldId !== '') {
        $where[] = 'a.server_id=?';
        $args[] = $worldId;
    }
    return query('SELECT a.*,u.callsign FROM activity a LEFT JOIN users u ON u.id=a.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.occurred_at DESC,a.id LIMIT 100', $args)->fetchAll();
}

function admin_audit_entries(string $term, string $action): array
{
    $where = ['1=1'];
    $args = [];
    if ($term !== '') {
        $like = like_term($term);
        $where[] = '(u.callsign LIKE ? OR a.summary LIKE ? OR a.target_id LIKE ?)';
        array_push($args, $like, $like, $like);
    }
    if (in_array($action, AUDIT_ACTIONS, true)) {
        $where[] = 'a.action=?';
        $args[] = $action;
    }
    return query('SELECT a.*,u.callsign FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.occurred_at DESC,a.id LIMIT 100', $args)->fetchAll();
}

function admin_announcements(): array
{
    return array_map(fn($r) => ['id' => $r['id'], 'serverId' => $r['server_id'], 'title' => $r['title'], 'body' => $r['body'], 'publishedAt' => iso_column($r['published_at'])],
        query('SELECT * FROM announcements ORDER BY published_at DESC LIMIT 50')->fetchAll());
}

// ---- API ----

function require_text(mixed $value, int $min, int $max, string $error): string
{
    $value = is_string($value) ? trim($value) : '';
    if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
        throw new ApiError($error);
    }
    return $value;
}

/** "METHOD route" => [permission needed, handler]. Anything not listed does not exist. */
function admin_routes(array $user, array $body): array
{
    $id = (int) $user['id'];
    return [
        'GET status' => ['staff', fn() => admin_status()],
        'POST users/notes' => ['players.notes', fn() => admin_note_add($id, $user['callsign'], $body)],
        'DELETE users/notes' => ['players.notes', fn() => admin_note_delete($id, $body)],
        'POST announcements' => ['announcements.manage', fn() => admin_announcement_add($id, $body)],
        'DELETE announcements' => ['announcements.manage', fn() => admin_announcement_delete($id, $body)],
        'POST items/test-grant' => ['items.manage', fn() => admin_grant($user, $body, false)],
        'POST items/kingdru-mythic' => ['owner', fn() => admin_grant($user, $body, true)],
        'GET hall-of-fame/backfill' => ['hall.manage', fn() => admin_hall_status()],
        'POST hall-of-fame/backfill' => ['hall.manage', fn() => admin_hall_backfill($body)],
        'POST starter-kit-backfill' => ['items.manage', fn() => admin_starter_backfill($body)],
        'GET wastelands' => ['wastelands.manage', fn() => admin_wl_locations()],
        'POST wastelands' => ['wastelands.manage', fn() => admin_wl_create($id, $body)],
        'PATCH wastelands' => ['wastelands.manage', fn() => admin_wl_update($id, $body)],
        'POST wastelands/reset' => ['wastelands.manage', fn() => admin_wl_reset($id, $body)],
        'POST wastelands/first-clears' => ['wastelands.manage', fn() => admin_wl_first_clears($id, $body)],
        'GET wastelands/secret-branches' => ['wastelands.manage', fn() => admin_wl_branches()],
        'POST wastelands/secret-branches' => ['wastelands.manage', fn() => admin_wl_branch_save($id, $body)],
        'GET wastelands/dungeon-links' => ['wastelands.manage', fn() => admin_wl_links()],
        'POST wastelands/dungeon-links' => ['wastelands.manage', fn() => admin_wl_link_save($id, $body)],
        'GET wastelands/secret-caches' => ['wastelands.manage', fn() => admin_wl_caches()],
        'POST wastelands/secret-caches' => ['wastelands.manage', fn() => admin_wl_cache_save($id, $body)],
        'POST staff/ranks' => ['owner', fn() => admin_rank_add($id, $body)],
        'PATCH staff/ranks' => ['owner', fn() => admin_rank_save($id, $body)],
        'DELETE staff/ranks' => ['owner', fn() => admin_rank_delete($id, $body)],
        'POST staff/assignments' => ['owner', fn() => admin_staff_assign($id, $body)],
        'DELETE staff/assignments' => ['owner', fn() => admin_staff_revoke($id, $body)],
        'PATCH players/character' => ['players.edit', fn() => admin_character_save($user, $body)],
        'POST players/items' => ['items.manage', fn() => admin_item_give($user, $body)],
        'DELETE players/items' => ['items.manage', fn() => admin_item_remove($user, $body)],
        'POST players/suspension' => ['accounts.suspend', fn() => admin_suspend($user, $body)],
        'DELETE players/suspension' => ['accounts.suspend', fn() => admin_restore($user, $body)],
        'PATCH worlds/round' => ['owner', fn() => admin_round_update($id, $body)],
    ];
}

/**
 * Moves the day a Seasonal or Blitz round ends. The rollover itself stays with
 * the scheduler, so the new date must leave at least a day to change your mind.
 */
function admin_round_update(int $actor, array $body): array
{
    $world = world(is_string($body['worldId'] ?? null) ? $body['worldId'] : null);
    if (!$world || $world['mode'] === 'eternal') {
        throw new ApiError('Choose the current Seasonal or Blitz world. Eternal never resets.');
    }
    if (mb_strtoupper(trim((string) ($body['confirm'] ?? ''))) !== mb_strtoupper($world['name'])) {
        throw new ApiError('Type ' . mb_strtoupper($world['name']) . ' to confirm.');
    }
    $utc = new DateTimeZone('UTC');
    $old = new DateTimeImmutable($world['ends_at'], $utc);
    $now = new DateTimeImmutable('now', $utc);
    $day = is_string($body['endsOn'] ?? null) ? $body['endsOn'] : '';
    $end = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "$day {$old->format('H:i:s')}", $utc);
    if (!$end || $end->format('Y-m-d') !== $day) {
        throw new ApiError('Choose an end date.');
    }
    if ($end < $now->modify('+1 day') || $end > $now->modify('+36 months')) {
        throw new ApiError('The round must end at least 24 hours from now and within 36 months.');
    }
    if ($end == $old) {
        return ['ok' => true, 'endsOn' => $day];
    }
    if (!query("SELECT GET_LOCK('ironclad_worlds', 10)")->fetchColumn()) {
        throw new ApiError('The worlds are being updated. Try again.', 409);
    }
    try {
        $changed = query('UPDATE servers SET ends_at=? WHERE id=? AND is_active=1 AND ends_at=? AND ends_at > UTC_TIMESTAMP()',
            [$end->format('Y-m-d H:i:s'), $world['id'], $world['ends_at']])->rowCount();
    } finally {
        query("SELECT RELEASE_LOCK('ironclad_worlds')");
    }
    if (!$changed) {
        throw new ApiError('The round changed while you were editing. Reload and try again.', 409);
    }
    $summary = "{$world['name']} round {$world['round_no']} end moved from {$old->format('Y-m-d')} to $day";
    audit($actor, 'world.round.update', 'world', $world['id'], $world['id'], $summary);
    system_event('round', $world['id'], $summary);
    return ['ok' => true, 'endsOn' => $day];
}

function api_admin(string $method, string $path, array $user, array $body): array
{
    require_permission($user, 'staff');
    [$permission, $handler] = admin_routes($user, $body)["$method " . substr($path, strlen('/api/admin/'))]
        ?? throw new ApiError('This feature is not available yet.', 404);
    require_permission($user, $permission);
    return $handler();
}

function admin_note_add(int $actor, string $callsign, array $body): array
{
    $error = 'Enter a valid account and a note of 3 to 1,000 characters.';
    $note = require_text($body['body'] ?? null, 3, 1000, $error);
    $target = query('SELECT id,callsign FROM users WHERE id=?', [(int) ($body['targetUserId'] ?? 0)])->fetch() ?: throw new ApiError('Player account not found.', 404);
    $id = uuid4();
    $now = iso_now();
    query('INSERT INTO account_notes(id,user_id,author_user_id,body,created_at) VALUES (?,?,?,?,?)', [$id, $target['id'], $actor, $note, $now]);
    audit($actor, 'account.note.create', 'account', (string) $target['id'], null, "Added an administrative note for {$target['callsign']}.");
    http_response_code(201);
    return ['note' => ['id' => $id, 'authorUserId' => $actor, 'authorCallsign' => $callsign, 'body' => $note, 'createdAt' => $now]];
}

function admin_note_delete(int $actor, array $body): array
{
    $id = (string) ($body['id'] ?? '');
    $target = query('SELECT user_id FROM account_notes WHERE id=?', [$id])->fetchColumn();
    if ($target === false) {
        throw new ApiError('Account note not found.', 404);
    }
    query('DELETE FROM account_notes WHERE id=?', [$id]);
    audit($actor, 'account.note.delete', 'account', (string) $target, null, 'Removed an administrative account note.');
    return ['deleted' => $id];
}

function admin_announcement_add(int $actor, array $body): array
{
    $error = 'Enter a title and message within the allowed lengths.';
    $title = require_text($body['title'] ?? null, 3, 100, $error);
    $text = require_text($body['body'] ?? null, 10, 1000, $error);
    $serverId = $body['serverId'] ?? null;
    if ($serverId !== null && !(is_string($serverId) && world($serverId))) {
        throw new ApiError('Select an active server.');
    }
    $id = uuid4();
    query('INSERT INTO announcements(id,server_id,title,body,published_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$id, $serverId, $title, $text]);
    audit($actor, 'announcement.publish', 'announcement', $id, $serverId, "Published announcement: $title");
    http_response_code(201);
    return ['announcement' => ['id' => $id, 'serverId' => $serverId, 'title' => $title, 'body' => $text, 'publishedAt' => iso_now()]];
}

function admin_announcement_delete(int $actor, array $body): array
{
    $id = (string) ($body['id'] ?? '');
    $row = query('SELECT title,server_id FROM announcements WHERE id=?', [$id])->fetch() ?: throw new ApiError('Announcement not found.', 404);
    query('DELETE FROM announcements WHERE id=?', [$id]);
    audit($actor, 'announcement.delete', 'announcement', $id, $row['server_id'], "Removed announcement: {$row['title']}");
    return ['deleted' => $id];
}

/** The selected character of the signed-in administrator, or null. */
function admin_target(array $user): ?array
{
    $world = world($user['server_id']);
    if (!$world) {
        return null;
    }
    $pilot = query('SELECT pilot FROM play_context WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetchColumn();
    return ['world' => $world, 'pilot' => $pilot === false ? null : (int) $pilot];
}

/** One controlled item for the administrator's own selected character. */
function admin_grant(array $user, array $body, bool $mythic): array
{
    if (($body['confirm'] ?? null) !== true || count($body) !== 1) {
        throw new ApiError($mythic ? 'Confirm the Mythic grant.' : 'Confirm the test item grant.');
    }
    if ($mythic && strtoupper($user['callsign']) !== 'KINGDRU') {
        throw new ApiError('This grant is reserved for KINGDRU.', 403);
    }
    $target = admin_target($user) ?? throw new ApiError('Select a server first.', 409);
    $pilot = $target['pilot'] ?? throw new ApiError('Select a character first.', 409);
    $world = $target['world'];
    $itemId = $mythic ? 'admin-kingdru-mythic-15000-v1' : 'admin-test-common-visor-v1';
    $itemName = $mythic ? 'Kingdru Mythic Armament' : 'Iron Test Visor';

    db()->beginTransaction();
    $row = query('SELECT payload FROM saves WHERE user_id=? AND server_id=? FOR UPDATE', [$user['id'], $world['id']])->fetch()
        ?: throw new ApiError('Character save not found.', 404);
    $builds = from_json($row['payload']);
    $build = $builds[$pilot] ?? null;
    if (!isset($build['inventoryV2']['items'])) {
        db()->rollBack();
        throw new ApiError('Load the character inventory first.', 409);
    }
    $holdings = query('SELECT payload FROM vaults WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetchColumn();
    $owned = str_contains((string) $holdings, '"' . $itemId . '"');
    foreach ($builds as $entry) {
        foreach (array_merge($entry['inventoryV2']['items'] ?? [], $entry['inventoryV2']['stash'] ?? []) as $item) {
            $owned = $owned || ($item['id'] ?? null) === $itemId;
        }
    }
    if ($owned) {
        db()->rollBack();
        return ['alreadyPresent' => true, 'itemName' => $itemName, 'character' => $build['name'], 'serverId' => $world['id']];
    }
    if (count($build['inventoryV2']['items']) >= Items::BACKPACK) {
        db()->rollBack();
        throw new ApiError('Backpack is full (' . Items::BACKPACK . ' items).', 409);
    }
    if ($mythic) {
        $worn = Items::itemForSlot($build, 'weapon');
        [$kind, $model] = Items::starterWeapon($build['archetype']);
        $kind = in_array($worn['weaponKind'] ?? null, Items::weaponKinds(), true) ? $worn['weaponKind'] : $kind;
        $model = in_array($worn['model'] ?? null, [0, 1, 2], true) ? $worn['model'] : $model;
        $item = Items::makeItem(['id' => $itemId, 'slot' => 'weapon', 'model' => $model, 'weaponKind' => $kind, 'rarity' => 4, 'origin' => 'found', 'itemLevel' => 70], fn() => .5);
        $item['description'] = 'Owner-granted Mythic weapon. Normal attacks deal 15,000 damage before critical effects and enemy defenses.';
        $item['baseValue'] = 15000;
        $item['fixedHitDamage'] = 15000;
        $item['requiredClass'] = $build['archetype'];
        $item['acquired'] = ['source' => 'admin', 'at' => iso_now()];
        unset($item['hiddenTrait']);
    } else {
        $item = Items::makeItem(['id' => $itemId, 'slot' => 'head', 'model' => 0, 'rarity' => 0, 'origin' => 'found', 'itemLevel' => 1], fn() => .5);
        $item['description'] = 'Level 1 Common test equipment for checking inventory and item details.';
    }
    $item['name'] = $itemName;
    $builds[$pilot]['inventoryV2']['items'][] = $item;
    store_save((int) $user['id'], $world['id'], $builds);
    audit((int) $user['id'], $mythic ? 'item.mythic_grant' : 'item.test_grant', 'character', $build['publicCharacterId'] ?? $world['id'] . ":$pilot", $world['id'],
        $mythic ? "Granted $itemName to {$build['name']}: 15,000 normal attack damage." : "Granted $itemName to {$build['name']}.");
    db()->commit();
    record_activity((int) $user['id'], 'item', $mythic ? 'Mythic weapon granted' : 'Test item granted',
        $mythic ? "$itemName · 15,000 damage" : "$itemName · Level 1 Common", $world['id'], $pilot, null, null, $build['publicCharacterId'] ?? null);
    http_response_code(201);
    return ['itemName' => $itemName, 'itemId' => $itemId, 'character' => $build['name'], 'serverId' => $world['id']] + ($mythic ? ['damage' => 15000] : ['rarity' => 'Common']);
}

// ---- Hall of Fame and starter gear maintenance ----

function admin_hall_status(): array
{
    $rows = query('SELECT server_id,payload,updated_at FROM saves')->fetchAll();
    $perWorld = [];
    $characters = 0;
    foreach ($rows as $row) {
        $count = count(array_filter(from_json($row['payload'])));
        $characters += $count;
        $perWorld[$row['server_id']]['entries'] = ($perWorld[$row['server_id']]['entries'] ?? 0) + $count;
        $perWorld[$row['server_id']]['updated'] = max($perWorld[$row['server_id']]['updated'] ?? '', $row['updated_at']);
    }
    $worlds = [];
    foreach (query("SELECT id,mode,is_active FROM servers ORDER BY is_active DESC,mode,started_at DESC") as $server) {
        $worlds[] = ['server_id' => $server['id'], 'name' => WORLD_RULES[$server['mode']]['name'], 'mode' => $server['mode'], 'is_active' => (int) $server['is_active'],
            'entries' => $perWorld[$server['id']]['entries'] ?? 0, 'updated_at' => iso_column($perWorld[$server['id']]['updated'] ?? null)];
    }
    $last = $rows ? max(array_column($rows, 'updated_at')) : null;
    return ['sourceSaves' => count($rows), 'projectedCharacters' => $characters, 'lastCalculatedAt' => iso_column($last), 'worlds' => $worlds];
}

/** Walks the saves in batches, applying $change to each roster and saving the ones it altered. */
function admin_each_save(array $cursor, int $limit, ?string $serverId, callable $change): array
{
    $user = (int) ($cursor['userId'] ?? 0);
    $server = (string) ($cursor['worldId'] ?? '');
    $sql = 'SELECT user_id,server_id FROM saves WHERE (user_id>? OR (user_id=? AND server_id>?))' . ($serverId ? ' AND server_id=?' : '')
        . ' ORDER BY user_id,server_id LIMIT ' . ($limit + 1);
    $rows = query($sql, $serverId ? [$user, $user, $server, $serverId] : [$user, $user, $server])->fetchAll();
    $page = array_slice($rows, 0, $limit);
    foreach ($page as $row) {
        db()->beginTransaction();
        $builds = from_json((string) query('SELECT payload FROM saves WHERE user_id=? AND server_id=? FOR UPDATE', [$row['user_id'], $row['server_id']])->fetchColumn());
        if ($change($builds)) {
            store_save((int) $row['user_id'], $row['server_id'], $builds);
        }
        db()->commit();
    }
    $last = $page ? end($page) : null;
    return ['processed' => count($page), 'done' => count($rows) <= $limit, 'nextCursor' => $last ? ['userId' => (string) $last['user_id'], 'worldId' => $last['server_id']] : null];
}

function admin_hall_backfill(array $body): array
{
    $limit = $body['limit'] ?? 50;
    if (!is_int($limit) || $limit < 1 || $limit > 100) {
        throw new ApiError('Limit must be between 1 and 100.');
    }
    $projected = 0;
    $result = admin_each_save(is_array($body['cursor'] ?? null) ? $body['cursor'] : [], $limit, null, function (array &$builds) use (&$projected) {
        $changed = false;
        foreach ($builds as $i => $build) {
            if ($build) {
                $projected++;
                if (empty($build['publicCharacterId'])) {
                    $builds[$i]['publicCharacterId'] = uuid4();
                    $changed = true;
                }
            }
        }
        return $changed;
    });
    return $result + ['projected' => $projected, 'skipped' => 0];
}

function admin_starter_backfill(array $body): array
{
    if (($body['confirm'] ?? null) !== true) {
        throw new ApiError('Confirm the update and use a valid server/cursor.');
    }
    $counts = array_fill_keys(['rostersChecked', 'charactersEligible', 'charactersUpdated', 'itemsGranted', 'alreadyCovered', 'skippedBackpackFull', 'skippedNoInventory', 'skippedInvalidRoster', 'revisionConflicts'], 0);
    $cursor = ['userId' => $body['afterUserId'] ?? 0, 'worldId' => $body['afterServerId'] ?? ''];
    $result = admin_each_save($cursor, 25, is_string($body['serverId'] ?? null) ? $body['serverId'] : null, function (array &$builds) use (&$counts) {
        $counts['rostersChecked']++;
        $changed = false;
        foreach ($builds as $i => $build) {
            if (!$build || ($build['progression']['level'] ?? 0) !== 1) {
                continue;
            }
            $counts['charactersEligible']++;
            if (!isset($build['inventoryV2'])) {
                $counts['skippedNoInventory']++;
                continue;
            }
            $outcome = Items::backfillStarterKit($build, 'uuid4');
            if ($outcome['changed']) {
                $builds[$i] = $build;
                $changed = true;
                $counts['charactersUpdated']++;
                $counts['itemsGranted'] += count($outcome['added']);
            } elseif ($outcome['reason'] === 'backpack-full') {
                $counts['skippedBackpackFull']++;
            } else {
                $counts['alreadyCovered']++;
            }
        }
        return $changed;
    });
    return ['counts' => $counts, 'nextCursor' => $result['done'] ? null : ['afterServerId' => $result['nextCursor']['worldId'], 'afterUserId' => (int) $result['nextCursor']['userId']],
        'message' => 'Keep calling with nextCursor until it is null. Missing equipment is granted only once and never replaces existing gear.'];
}
