<?php
declare(strict_types=1);

/**
 * Staff ranks. Owners are the accounts named in ADMIN_USERS: they always hold every
 * permission and cannot be assigned, demoted or suspended from the panel. Everyone
 * else gets only what their rank grants, and ranks start with nothing.
 */
const STAFF_PERMISSIONS = [
    'players.view' => ['View players', 'Player directory, saved characters, equipment and supplies.'],
    'players.notes' => ['Account notes', 'Read, add and remove private notes on accounts.'],
    'players.edit' => ['Edit characters', 'Change name, level, rebirth, XP, attributes, credits and supplies.'],
    'items.manage' => ['Manage items', 'Give and remove equipment, run test grants and view item rules.'],
    'accounts.suspend' => ['Suspend accounts', 'Block an account from signing in, and restore it.'],
    'ai.view' => ['View AI pilots', 'AI pilot and agency rival directory.'],
    'announcements.manage' => ['Announcements', 'Publish and remove newspaper notices.'],
    'wastelands.manage' => ['Wastelands', 'Create, publish and reset Wastelands locations.'],
    'hall.manage' => ['Hall of Fame', 'Run ranking maintenance.'],
    'logs.view' => ['View logs', 'Player activity, bank records and the staff audit log.'],
    'worlds.view' => ['View worlds', 'World settings, rounds and enemy rules.'],
];

/** @return array{owner:bool,rank:?string,permissions:string[]} */
function staff_of(?array $user): array
{
    static $cache = [];
    $none = ['owner' => false, 'rank' => null, 'permissions' => []];
    if ($user === null) {
        return $none;
    }
    if (is_admin($user)) {
        return ['owner' => true, 'rank' => 'Owner', 'permissions' => array_keys(STAFF_PERMISSIONS)];
    }
    return $cache[$user['id']] ??= (function () use ($user, $none) {
        $row = query('SELECT r.name,r.permissions FROM staff_assignments a JOIN staff_ranks r ON r.id=a.rank_id WHERE a.user_id=?', [$user['id']])->fetch();
        return $row ? ['owner' => false, 'rank' => $row['name'], 'permissions' => array_values(array_intersect(from_json($row['permissions']), array_keys(STAFF_PERMISSIONS)))] : $none;
    })();
}

function can(?array $user, string $permission): bool
{
    return in_array($permission, staff_of($user)['permissions'], true);
}

/** Anyone allowed into the staff panel at all. */
function is_staff(?array $user): bool
{
    return is_admin($user) || staff_of($user)['permissions'] !== [];
}

function require_permission(array $user, string $permission): void
{
    $allowed = match ($permission) {
        'staff' => is_staff($user),
        'owner' => is_admin($user),
        default => can($user, $permission),
    };
    if (!$allowed) {
        throw new ApiError('Your staff rank does not allow this.', 403);
    }
}

function suspension(int $userId): ?array
{
    return query('SELECT reason,suspended_at FROM suspensions WHERE user_id=?', [$userId])->fetch() ?: null;
}

// ---- Ranks ----

function staff_ranks(): array
{
    $counts = query('SELECT rank_id,COUNT(*) FROM staff_assignments GROUP BY rank_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_map(fn($r) => ['id' => $r['id'], 'name' => $r['name'], 'isDefault' => (bool) $r['is_default'],
        'permissions' => from_json($r['permissions']), 'members' => (int) ($counts[$r['id']] ?? 0)],
        query("SELECT * FROM staff_ranks ORDER BY is_default DESC, FIELD(id,'administrator','moderator','support'), name")->fetchAll());
}

function staff_members(): array
{
    return query('SELECT a.user_id,a.assigned_at,u.callsign,u.username,r.name AS rank_name,r.id AS rank_id,b.callsign AS by_callsign
        FROM staff_assignments a JOIN users u ON u.id=a.user_id JOIN staff_ranks r ON r.id=a.rank_id LEFT JOIN users b ON b.id=a.assigned_by ORDER BY r.name,u.callsign')->fetchAll();
}

function staff_rank_name(mixed $value, string $exceptId = ''): string
{
    $name = require_text($value, 2, 32, 'Rank names are 2–32 characters.');
    if (!preg_match('/^[\p{L}\p{N} _-]+$/u', $name)) {
        throw new ApiError('Use letters, numbers, spaces, _ or - in a rank name.');
    }
    if (mb_strtolower($name) === 'owner' || query('SELECT 1 FROM staff_ranks WHERE LOWER(name)=LOWER(?) AND id<>?', [$name, $exceptId])->fetch()) {
        throw new ApiError('That rank name is already in use.', 409);
    }
    return $name;
}

function staff_find_rank(mixed $id): array
{
    return query('SELECT * FROM staff_ranks WHERE id=?', [is_string($id) ? $id : ''])->fetch() ?: throw new ApiError('Rank not found.', 404);
}

function admin_rank_add(int $actor, array $body): array
{
    $name = staff_rank_name($body['name'] ?? null);
    $id = uuid4();
    query("INSERT INTO staff_ranks(id,name,permissions,is_default) VALUES (?,?,'[]',0)", [$id, $name]);
    audit($actor, 'staff.rank.create', 'rank', $id, null, "Created staff rank $name.");
    http_response_code(201);
    return ['id' => $id];
}

function admin_rank_save(int $actor, array $body): array
{
    $rank = staff_find_rank($body['id'] ?? null);
    // Built-in ranks keep their names.
    $name = $rank['is_default'] ? $rank['name'] : staff_rank_name($body['name'] ?? $rank['name'], $rank['id']);
    $permissions = $body['permissions'] ?? null;
    if (!is_array($permissions) || array_diff($permissions, array_keys(STAFF_PERMISSIONS))) {
        throw new ApiError('Choose permissions from the list.');
    }
    $permissions = array_values(array_unique($permissions));
    query('UPDATE staff_ranks SET name=?,permissions=? WHERE id=?', [$name, json_encode($permissions), $rank['id']]);
    audit($actor, 'staff.rank.update', 'rank', $rank['id'], null, "Rank $name: " . ($permissions ? implode(', ', $permissions) : 'no permissions'));
    return ['id' => $rank['id']];
}

function admin_rank_delete(int $actor, array $body): array
{
    $rank = staff_find_rank($body['id'] ?? null);
    if ($rank['is_default']) {
        throw new ApiError('Built-in ranks cannot be deleted.', 409);
    }
    if (query('SELECT 1 FROM staff_assignments WHERE rank_id=?', [$rank['id']])->fetch()) {
        throw new ApiError('Remove everyone from this rank before deleting it.', 409);
    }
    query('DELETE FROM staff_ranks WHERE id=?', [$rank['id']]);
    audit($actor, 'staff.rank.delete', 'rank', $rank['id'], null, "Deleted staff rank {$rank['name']}.");
    return ['deleted' => $rank['id']];
}

function admin_staff_assign(int $actor, array $body): array
{
    $rank = staff_find_rank($body['rankId'] ?? null);
    $name = require_text($body['username'] ?? null, 1, 64, 'Enter the account’s username or callsign.');
    $target = query('SELECT id,callsign,username FROM users WHERE username=? OR callsign=?', [$name, $name])->fetch()
        ?: throw new ApiError('No account has that username or callsign.', 404);
    if (is_admin($target)) {
        throw new ApiError('Owner accounts already hold every permission.', 409);
    }
    query('INSERT INTO staff_assignments(user_id,rank_id,assigned_by,assigned_at) VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE rank_id=VALUES(rank_id), assigned_by=VALUES(assigned_by), assigned_at=VALUES(assigned_at)', [$target['id'], $rank['id'], $actor, iso_now()]);
    audit($actor, 'staff.assign', 'account', (string) $target['id'], null, "Gave {$target['callsign']} the {$rank['name']} rank.");
    return ['userId' => (int) $target['id']];
}

function admin_staff_revoke(int $actor, array $body): array
{
    $id = (int) ($body['userId'] ?? 0);
    $row = query('SELECT u.callsign,r.name FROM staff_assignments a JOIN users u ON u.id=a.user_id JOIN staff_ranks r ON r.id=a.rank_id WHERE a.user_id=?', [$id])->fetch()
        ?: throw new ApiError('That account holds no staff rank.', 404);
    query('DELETE FROM staff_assignments WHERE user_id=?', [$id]);
    audit($actor, 'staff.revoke', 'account', (string) $id, null, "Removed {$row['callsign']} from the {$row['name']} rank.");
    return ['userId' => $id];
}

// ---- Editing players ----

/**
 * The account being changed. Only an owner may change their own account, an owner's
 * account or another staff member's.
 */
function staff_target(array $actor, mixed $userId): array
{
    $target = query('SELECT id,callsign,username,server_id FROM users WHERE id=?', [is_numeric($userId) ? (int) $userId : 0])->fetch()
        ?: throw new ApiError('Player account not found.', 404);
    if (!is_admin($actor)) {
        if ((int) $target['id'] === (int) $actor['id']) {
            throw new ApiError('Staff cannot change their own account. Ask the owner.', 403);
        }
        if (is_admin($target) || query('SELECT 1 FROM staff_assignments WHERE user_id=?', [$target['id']])->fetch()) {
            throw new ApiError('Only the owner can change a staff account.', 403);
        }
    }
    return $target;
}

function staff_int(array $body, string $key, int $min, int $max, string $label): int
{
    $value = $body[$key] ?? null;
    if (!is_int($value) || $value < $min || $value > $max) {
        throw new ApiError("$label must be a whole number from $min to " . number_format($max) . '.');
    }
    return $value;
}

function staff_reason(array $body): string
{
    return require_text($body['reason'] ?? null, 3, 200, 'Give a reason of 3–200 characters. It goes in the audit log.');
}

/**
 * Runs one change against a saved character under the player's lock and revision check.
 * $change edits $builds and returns the audit summary.
 */
function staff_change_character(array $actor, array $body, string $action, callable $change): array
{
    $target = staff_target($actor, $body['userId'] ?? null);
    $serverId = is_string($body['worldId'] ?? null) ? $body['worldId'] : '';
    if (!world($serverId)) {
        throw new ApiError('Only characters in a running world can be edited.', 409);
    }
    $slot = staff_int($body, 'slot', 0, 2, 'Character slot');
    $reason = staff_reason($body);
    return locked((int) $target['id'], function () use ($actor, $target, $serverId, $slot, $reason, $body, $action, $change) {
        $save = load_save((int) $target['id'], $serverId);
        if (!$save || empty($save['builds'][$slot]['inventoryV2'])) {
            throw new ApiError('Character not found.', 404);
        }
        if (($body['revision'] ?? null) !== $save['revision']) {
            throw new ApiError('This save changed since you opened it. Reload the page and try again.', 409);
        }
        $builds = $save['builds'];
        $summary = $change($builds, $slot);
        $revision = store_save((int) $target['id'], $serverId, $builds);
        // A battle in progress holds an older copy of this robot.
        query('DELETE FROM battles WHERE user_id=? AND server_id=? AND pilot=? AND claimed_at IS NULL', [$target['id'], $serverId, $slot]);
        $name = $builds[$slot]['name'];
        audit((int) $actor['id'], $action, 'character', $builds[$slot]['publicCharacterId'] ?? "$serverId:$slot", $serverId,
            "{$target['callsign']} / $name: $summary · $reason");
        record_activity((int) $target['id'], 'account', 'Updated by IRONCLAD staff', "$name · $summary", $serverId, $slot, null, null, $builds[$slot]['publicCharacterId'] ?? null);
        return ['revision' => $revision];
    });
}

function admin_character_save(array $actor, array $body): array
{
    return staff_change_character($actor, $body, 'player.character.edit', function (array &$builds, int $slot) use ($body) {
        $build = &$builds[$slot];
        $changes = [];
        $note = function (string $label, mixed $from, mixed $to) use (&$changes) {
            if ($from !== $to) {
                $changes[] = "$label {$from}→{$to}";
            }
        };

        $name = require_text($body['name'] ?? null, 1, 18, 'Use a robot name of 1–18 characters.');
        if (preg_match('/[\x00-\x1F]/', $name)) {
            throw new ApiError('Use a robot name of 1–18 characters.');
        }
        $note('name', $build['name'], $name);
        $build['name'] = $name;

        $before = Items::progression($build);
        $level = staff_int($body, 'level', 1, Items::LEVEL_CAP, 'Level');
        $rebirth = staff_int($body, 'rebirth', 0, Items::REBIRTH_CAP, 'Rebirth');
        $needed = Items::xpRequired($level);
        $xp = staff_int($body, 'xp', 0, max(0, $needed - 1), 'XP at this level');
        $p = $before;
        $p['level'] = $level;
        $p['rebirth'] = $rebirth;
        $p['xp'] = $xp;
        // Each level is worth one attribute point, the same as levelling up normally.
        $budget = max(0, ($before['attributeBudget'] ?? 40) + $level - $before['level']);
        $p['attributeBudget'] = $budget;
        if ($rebirth !== $before['rebirth']) {
            $p['cycle'] = uuid4();
        }
        $note('level', $before['level'], $level);
        $note('rebirth', $before['rebirth'], $rebirth);
        $note('XP', $before['xp'], $xp);
        $build['progression'] = $p;

        $attributes = [];
        foreach (['strength', 'intelligence', 'willpower', 'dexterity'] as $key) {
            $attributes[$key] = staff_int($body, $key, 10, 500, ucfirst($key));
            $note($key, $build['attributes'][$key] ?? 10, $attributes[$key]);
        }
        if (array_sum($attributes) > 40 + $budget) {
            throw new ApiError('Attributes add up to ' . array_sum($attributes) . '. This level allows ' . (40 + $budget) . '.');
        }
        $build['attributes'] = $attributes;

        $credits = staff_int($body, 'credits', 0, 1000000000, 'Credits');
        $note('credits', (int) ($build['inventoryV2']['silver'] ?? 0), $credits);
        $build['inventoryV2']['silver'] = $credits;

        Items::ensureStackItems($builds);
        foreach (['repair' => ['repairKits', 'Repair Kits'], 'energy' => ['energyCells', 'Energy Cells']] as $type => [$field, $label]) {
            $current = Items::stackCount($builds[$slot]['inventoryV2'], $type);
            $count = staff_int($body, $field, 0, 99, $label);
            if ($count !== $current) {
                $note($label, $current, $count);
                Items::setSupply($builds[$slot], $type, $count);
            }
        }
        return $changes ? implode(', ', $changes) : 'no changes';
    });
}

function admin_item_give(array $actor, array $body): array
{
    return staff_change_character($actor, $body, 'player.item.grant', function (array &$builds, int $slot) use ($body) {
        $build = &$builds[$slot];
        if (count($build['inventoryV2']['items']) >= Items::BACKPACK) {
            throw new ApiError('Their backpack is full (' . Items::BACKPACK . ' items).', 409);
        }
        $part = $body['itemSlot'] ?? '';
        if (!in_array($part, Items::SLOTS, true)) {
            throw new ApiError('Choose an equipment slot.');
        }
        $input = ['id' => uuid4(), 'slot' => $part, 'model' => staff_int($body, 'model', 0, 2, 'Style'),
            'rarity' => staff_int($body, 'rarity', 0, count(Items::RARITIES) - 1, 'Rarity'), 'origin' => 'found',
            'itemLevel' => staff_int($body, 'itemLevel', 1, 70, 'Item level')];
        if ($part === 'weapon') {
            $kind = $body['weaponKind'] ?? '';
            if (!in_array($kind, Items::weaponKinds(), true)) {
                throw new ApiError('Choose a weapon type.');
            }
            $input['weaponKind'] = $kind;
        }
        $item = Items::makeItem($input, 'secure_random');
        unset($item['requiredClass'], $item['hiddenTrait']);
        $item['description'] = 'Equipment granted by IRONCLAD staff.';
        $item['acquired'] = ['source' => 'admin', 'at' => iso_now()];
        $build['inventoryV2']['items'][] = $item;
        return 'gave ' . Items::RARITIES[$item['rarity']] . " {$item['name']} (item level {$item['itemLevel']})";
    });
}

function admin_item_remove(array $actor, array $body): array
{
    return staff_change_character($actor, $body, 'player.item.remove', function (array &$builds, int $slot) use ($body) {
        $itemId = is_string($body['itemId'] ?? null) ? $body['itemId'] : '';
        $bank = bank_index($builds);
        foreach ($builds[$bank]['inventoryV2']['stash'] ?? [] as $i => $item) {
            if ($item['id'] === $itemId) {
                array_splice($builds[$bank]['inventoryV2']['stash'], $i, 1);
                return "removed {$item['name']} from the bank";
            }
        }
        $item = Items::findItem($builds[$slot], $itemId) ?? throw new ApiError('That item is no longer there.', 404);
        Items::removeItem($builds[$slot], $itemId);
        $inv = &$builds[$slot]['inventoryV2'];
        $inv['items'] = array_values(array_filter($inv['items'], fn($i) => $i['id'] !== $itemId));
        foreach ($inv['loadouts'] ?? [] as $n => $loadout) {
            $inv['loadouts'][$n]['equipped'] = array_filter($loadout['equipped'], fn($id) => $id !== $itemId);
            if (($loadout['offhandWeaponId'] ?? null) === $itemId) {
                unset($inv['loadouts'][$n]['offhandWeaponId']);
            }
        }
        return "removed {$item['name']}";
    });
}

/** Everything the character editor shows, or null if there is no such character. */
function admin_character(int $userId, string $serverId, int $slot): ?array
{
    $user = query('SELECT id,callsign,username FROM users WHERE id=?', [$userId])->fetch();
    $world = world($serverId);
    $save = $user && $world && $slot >= 0 && $slot <= 2 ? load_save($userId, $serverId) : null;
    if (!$save || empty($save['builds'][$slot]['inventoryV2'])) {
        return null;
    }
    $builds = $save['builds'];
    Items::ensureStackItems($builds);
    $build = $builds[$slot];
    return ['user' => $user, 'world' => $world, 'slot' => $slot, 'revision' => $save['revision'], 'build' => $build,
        'progress' => Items::progression($build), 'stash' => $builds[bank_index($builds)]['inventoryV2']['stash'] ?? [],
        'repairKits' => Items::stackCount($build['inventoryV2'], 'repair'), 'energyCells' => Items::stackCount($build['inventoryV2'], 'energy'),
        'power' => Items::power($build)];
}

// ---- Suspension ----

function admin_suspend(array $actor, array $body): array
{
    $target = staff_target($actor, $body['userId'] ?? null);
    if (is_admin($target)) {
        throw new ApiError('Owner accounts cannot be suspended.', 409);
    }
    $reason = staff_reason($body);
    query('REPLACE INTO suspensions(user_id,reason,suspended_by,suspended_at) VALUES (?,?,?,?)', [$target['id'], $reason, $actor['id'], iso_now()]);
    query('DELETE FROM presence WHERE user_id=?', [$target['id']]);
    audit((int) $actor['id'], 'account.suspend', 'account', (string) $target['id'], null, "Suspended {$target['callsign']} · $reason");
    return ['userId' => (int) $target['id']];
}

function admin_restore(array $actor, array $body): array
{
    $target = staff_target($actor, $body['userId'] ?? null);
    if (!suspension((int) $target['id'])) {
        throw new ApiError('That account is not suspended.', 409);
    }
    query('DELETE FROM suspensions WHERE user_id=?', [$target['id']]);
    audit((int) $actor['id'], 'account.restore', 'account', (string) $target['id'], null, "Restored {$target['callsign']}.");
    return ['userId' => (int) $target['id']];
}
