<?php
declare(strict_types=1);

/** Character roster storage: three slots per player per world, one shared vault. */

/** id => [name, primary stat, role, passive, skill, summary, strengths, playstyle] */
const CREATION_CLASSES = [
    'strength' => ['Juggernaut', 'Strength', 'Armored defender', 'reactive-armor', 'shock-burst', 'A plated front-line fighter with a defensive shield matrix.', ['Armor', 'Shielding', 'Close-range pressure'], 'Hold ground and punish direct attacks.'],
    'trojan' => ['Ravager', 'Strength', 'Dual-wield assault', 'assault-calibration', 'phase-drive', 'An aggressive melee fighter built around two one-handed weapons.', ['Dual wielding', 'Melee pressure', 'Burst damage'], 'Stay close and attack with both weapons.'],
    'dexterity' => ['Railgunner', 'Dexterity', 'Ranged precision', 'evasion-matrix', 'phase-drive', 'A ranged specialist focused on accurate, powerful volleys.', ['Ranged damage', 'Critical strikes', 'Positioning'], 'Keep distance and line up precision shots.'],
    'assassin' => ['Phantom', 'Dexterity', 'Close-range burst', 'evasion-matrix', 'phase-drive', 'A fast striker built for close-quarters execution attacks.', ['Burst damage', 'Critical strikes', 'Mobility'], 'Close in quickly and strike exposed targets.'],
    'ninja' => ['Specter', 'Dexterity', 'Evasive control', 'evasion-matrix', 'phase-drive', 'An agile fighter with evasive attacks and toxic-control techniques.', ['Evasion', 'Toxin effects', 'Fast attacks'], 'Weaken enemies while staying mobile.'],
    'monk' => ['Lifeforge', 'Willpower', 'Combat repair', 'reactive-armor', 'repair-pulse', 'A balanced fighter with restorative support and martial combinations.', ['Recovery', 'Durability', 'Steady offense'], 'Sustain through long encounters and counterattack.'],
    'pirate' => ['Bombardier', 'Strength', 'Explosive firepower', 'assault-calibration', 'shock-burst', 'A heavy gunner built for explosive bursts of damage.', ['Heavy weapons', 'Burst damage', 'Ranged pressure'], 'Overwhelm targets with concentrated fire.'],
    'dragon_warrior' => ['Drakon', 'Strength', 'Chained strikes', 'assault-calibration', 'shock-burst', 'A close-range fighter using chained attacks and battlefield control.', ['Chained attacks', 'Durability', 'Melee control'], 'Press forward and string attacks together.'],
    'windwalker' => ['Zephyr', 'Dexterity', 'Adaptive speed', 'evasion-matrix', 'phase-drive', 'A fast fighter balancing offense with evasive movement.', ['Speed', 'Evasion', 'Flexible offense'], 'Change position and exploit openings.'],
    'willpower' => ['Aegis', 'Willpower', 'Repair and protection', 'reactive-armor', 'repair-pulse', 'A protective unit specializing in repair, cleansing, and recovery.', ['Healing', 'Protection', 'Survival'], 'Outlast opponents and restore damaged systems.'],
    'intelligence' => ['Pyrocore', 'Intelligence', 'Thermal energy', 'assault-calibration', 'shock-burst', 'A reactor-powered specialist using thermal and energy attacks.', ['Thermal attacks', 'Energy damage', 'Ranged offense'], 'Build pressure with focused energy attacks.'],
    'thunderstriker' => ['Voltstriker', 'Intelligence', 'Electrical disruption', 'assault-calibration', 'shock-burst', 'An electrical fighter that disrupts enemy systems.', ['Electrical attacks', 'Energy disruption', 'Burst damage'], 'Drain enemy energy and strike during the disruption.'],
];

/** The signed-in player's current world. */
function require_world(array $user, mixed $claimed = null): array
{
    $world = world($user['server_id']) ?? throw new ApiError('Select a server first.', 409);
    if ($claimed !== null && $claimed !== '' && $claimed !== $world['id']) {
        throw new ApiError('Your server changed in another tab. Return to server selection.', 409);
    }
    return $world;
}

/** Runs $work in a transaction, one request at a time per player, so saves can't overwrite each other. */
function locked(int $userId, callable $work): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        query('SELECT id FROM users WHERE id=? FOR UPDATE', [$userId]);
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

/** @return array{builds:array,revision:int,updatedAt:string}|null */
function load_save(int $userId, string $serverId): ?array
{
    $row = query('SELECT payload,revision,updated_at FROM saves WHERE user_id=? AND server_id=?', [$userId, $serverId])->fetch();
    return $row ? ['builds' => from_json($row['payload']), 'revision' => (int) $row['revision'], 'updatedAt' => str_replace(' ', 'T', $row['updated_at']) . 'Z'] : null;
}

function store_save(int $userId, string $serverId, array $builds): int
{
    query('INSERT INTO saves(user_id,server_id,payload,revision,updated_at) VALUES (?,?,?,1,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE payload=VALUES(payload), revision=revision+1, updated_at=VALUES(updated_at)', [$userId, $serverId, to_json($builds)]);
    return (int) query('SELECT revision FROM saves WHERE user_id=? AND server_id=?', [$userId, $serverId])->fetchColumn();
}

function bank_index(array $builds): int
{
    foreach ($builds as $i => $build) {
        if (!empty($build['inventoryV2'])) {
            return $i;
        }
    }
    throw new ApiError('Vault storage is unavailable.');
}

/** Only the chosen character and the shared vault go to the browser. */
function character_payload(array $builds, int $pilot): array
{
    $bank = $builds[bank_index($builds)]['inventoryV2'];
    return ['build' => $builds[$pilot], 'pilot' => $pilot, 'sharedBank' => [
        'stash' => $bank['stash'] ?? [], 'materials' => $bank['materials'] ?? ['scrap' => 0], 'materialItems' => $bank['materialItems'] ?? [],
    ]];
}

function take_vault(array &$build): array
{
    $vault = [];
    foreach (['stash', 'materials', 'materialItems'] as $key) {
        if (isset($build['inventoryV2'][$key])) {
            $vault[$key] = $build['inventoryV2'][$key];
            unset($build['inventoryV2'][$key]);
        }
    }
    return $vault;
}

function put_vault(array &$build, array $vault): void
{
    foreach ($vault as $key => $value) {
        $build['inventoryV2'][$key] = $value;
    }
}

function create_character(int $userId, string $serverId, int $slot, string $name, string $classId, string $color, string $accent): void
{
    $name = trim($name);
    $length = mb_strlen($name);
    if ($length < 1 || $length > 18 || preg_match('/[\x00-\x1F]/', $name)) {
        throw new ApiError('Use a robot name of 1–18 characters.');
    }
    $class = CREATION_CLASSES[$classId] ?? null;
    if (!$class || !preg_match('/^#[0-9a-f]{6}$/iD', $color) || !preg_match('/^#[0-9a-f]{6}$/iD', $accent) || $slot < 0 || $slot > 2) {
        throw new ApiError('Choose a valid class, slot and paint colors.');
    }
    locked($userId, function () use ($userId, $serverId, $slot, $name, $classId, $class, $color, $accent) {
        $builds = load_save($userId, $serverId)['builds'] ?? [];
        if (!empty($builds[$slot])) {
            throw new ApiError('Choose an empty character slot.', 409);
        }
        $forging = [];
        foreach (Items::SLOTS as $part) {
            $forging[$part] = array_fill(0, 3, ['quality' => 0, 'plus' => 0, 'sockets' => 0, 'gems' => 0]);
        }
        $build = [
            'publicCharacterId' => uuid4(), 'createdAt' => iso_now(), 'name' => $name, 'chassis' => 0, 'head' => 0, 'weapon' => 0, 'drive' => 0,
            'color' => $color, 'accent' => $accent, 'classId' => $classId, 'archetype' => $classId,
            'attributes' => ['strength' => 10, 'intelligence' => 10, 'willpower' => 10, 'dexterity' => 10],
            'combat' => ['passive' => $class[3], 'skill' => $class[4], 'consumables' => ['repairKits' => 3, 'energyCells' => 3]],
            'gear' => ['shoulders' => -1, 'arms' => -1, 'hands' => -1, 'legs' => -1, 'reactor' => -1, 'module' => -1],
            'progression' => ['level' => 1, 'rebirth' => 0, 'xp' => 0, 'lifetimeXp' => 0, 'cycle' => 'initial', 'attributeBudget' => 0],
            'forging' => $forging,
            'inventoryV2' => ['version' => 2, 'items' => [], 'equipped' => [], 'prunedStatic' => true],
        ];
        Items::starterKit($build, 'uuid4');

        // The shared vault always lives on the lowest occupied slot.
        $first = null;
        foreach ($builds as $i => $other) {
            if ($other) {
                $first = $i;
                break;
            }
        }
        if ($first === null) {
            $held = query('SELECT payload FROM vaults WHERE user_id=? AND server_id=?', [$userId, $serverId])->fetchColumn();
            if ($held) {
                put_vault($build, from_json($held));
                query('DELETE FROM vaults WHERE user_id=? AND server_id=?', [$userId, $serverId]);
            }
        } elseif ($slot < $first) {
            put_vault($build, take_vault($builds[$first]));
        }
        for ($i = 0; $i < $slot; $i++) {
            $builds[$i] ??= null;
        }
        $builds[$slot] = $build;
        ksort($builds);
        Items::ensureStackItems($builds);
        store_save($userId, $serverId, $builds);
    });
}

function delete_character(int $userId, string $serverId, int $slot, string $confirmName): void
{
    locked($userId, function () use ($userId, $serverId, $slot, $confirmName) {
        $builds = load_save($userId, $serverId)['builds'] ?? [];
        if (empty($builds[$slot])) {
            throw new ApiError('Character not found.', 404);
        }
        if ($builds[$slot]['name'] !== $confirmName) {
            throw new ApiError('Type the character name exactly to confirm deletion.');
        }
        $gone = [$userId, $serverId, $builds[$slot]['publicCharacterId'] ?? ''];
        query('DELETE FROM combat_records WHERE user_id=? AND server_id=? AND character_id=?', $gone);
        $vault = take_vault($builds[$slot]);
        $builds[$slot] = null;
        $first = null;
        foreach ($builds as $i => $other) {
            if ($other) {
                $first = $i;
                break;
            }
        }
        if ($vault) {
            if ($first === null) {
                query('REPLACE INTO vaults(user_id,server_id,payload) VALUES (?,?,?)', [$userId, $serverId, to_json($vault)]);
            } else {
                put_vault($builds[$first], $vault);
            }
        }
        while ($builds && end($builds) === null) {
            array_pop($builds);
        }
        query('DELETE FROM play_context WHERE user_id=? AND server_id=?', [$userId, $serverId]);
        query('DELETE FROM battles WHERE user_id=? AND server_id=? AND pilot=?', [$userId, $serverId, $slot]);
        store_save($userId, $serverId, $builds);
    });
}
