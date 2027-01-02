<?php
declare(strict_types=1);

function battle_context(array $user, mixed $serverId): array
{
    $world = require_world($user, $serverId);
    $save = load_save($user['id'], $world['id']) ?? throw new ApiError('Create a character first.', 409);
    $pilot = query('SELECT pilot FROM play_context WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetchColumn();
    if ($pilot === false || empty($save['builds'][(int) $pilot])) {
        throw new ApiError('Select a character before fighting.', 409);
    }
    return [$world, $save['builds'], (int) $pilot, $save['builds'][(int) $pilot]['publicCharacterId']];
}

function present_battle(array $row): array
{
    return array_merge(from_json($row['state']), ['id' => $row['id'], 'version' => (int) $row['version'], 'claimed' => $row['claimed_at'] !== null]);
}

function api_battle_get(array $user): array
{
    [$world, , $pilot, $character] = battle_context($user, $_GET['serverId'] ?? null);
    $row = query('SELECT * FROM battles WHERE user_id=? AND server_id=? AND pilot=? AND character_id=? ORDER BY updated_at DESC LIMIT 1', [$user['id'], $world['id'], $pilot, $character])->fetch();
    return with_skills(['battle' => $row ? present_battle($row) : null]);
}

function with_skills(array $result): array
{
    if (!empty($result['battle']['player'])) {
        $result['battle']['skills'] = Combat::skillList($result['battle']['player']);
    }
    return $result;
}

function api_battle_post(array $user, array $body): array
{
    return with_skills(locked($user['id'], function () use ($user, $body) {
        [$world, $builds, $pilot, $character] = battle_context($user, $body['serverId'] ?? null);
        return match ($body['action'] ?? null) {
            'start' => battle_start($user, $world, $builds, $pilot, $character, $body),
            'turn', 'claim' => battle_continue($user, $world, $builds, $pilot, $character, $body),
            default => throw new ApiError('Invalid battle command.'),
        };
    }));
}

function supplies_of(array $build): array
{
    return ['repair' => Items::stackCount($build['inventoryV2'], 'repair'), 'energy' => Items::stackCount($build['inventoryV2'], 'energy')];
}

function random_loot(string $tier, int $itemLevel): array
{
    return Items::makeItem([
        'id' => uuid4(), 'slot' => Items::SLOTS[random_int(0, 9)], 'model' => random_int(0, 2),
        'rarity' => Items::rollRarity($tier, 'secure_random'), 'origin' => 'found', 'itemLevel' => $itemLevel,
    ], 'secure_random');
}

function battle_start(array $user, array $world, array $builds, int $pilot, string $character, array $body): array
{
    if (($body['pilot'] ?? null) !== $pilot) {
        throw new ApiError('Character selection changed. Reload the game.', 409);
    }
    $source = $body['source'] ?? null;
    if ($source !== null && !in_array($source, ['wastelands', 'agency-rival'], true)) {
        throw new ApiError('Invalid battle command.');
    }
    if ($source !== 'wastelands' && (isset($body['region']) || isset($body['locationId']))) {
        throw new ApiError('Region and location are only valid for a Wastelands encounter.');
    }
    if ($source === 'agency-rival' && (!is_int($body['aiSlot'] ?? null) || $body['aiSlot'] < 10 || $body['aiSlot'] > 15)) {
        throw new ApiError('Select a valid agency rival.');
    }
    // Resume an unfinished fight, or an unclaimed victory, before starting another.
    $open = query("SELECT * FROM battles WHERE user_id=? AND server_id=? AND pilot=? AND character_id=?
        AND (status='active' OR (status='finished' AND outcome='victory' AND claimed_at IS NULL)) ORDER BY updated_at DESC LIMIT 1",
        [$user['id'], $world['id'], $pilot, $character])->fetch();
    if ($open) {
        return ['battle' => present_battle($open), 'resumed' => true];
    }
    $build = $builds[$pilot];
    $state = match ($source) {
        'wastelands' => wasteland_battle($user, $world, $build, $pilot, $character, $body),
        'agency-rival' => agency_battle($world, $build, $pilot, (int) $body['aiSlot']),
        default => Combat::create($build, $pilot, (string) ($body['tier'] ?? 'regular'), (string) ($body['difficulty'] ?? 'veteran'), supplies_of($build)),
    };
    // The opponent picked on the bounty board is the one that shows up. Bosses keep their own names.
    $profiles = ['sentinel' => 'Sentinel Ash', 'reaper' => 'Reaper Voss', 'spectre' => 'Spectre Nyx',
        'bulwark' => 'Bulwark Rook', 'arclight' => 'Arclight Vega', 'venom' => 'Venom Shade'];
    $picked = is_string($body['profile'] ?? null) && isset($profiles[$body['profile']]) ? $body['profile'] : null;
    if ($source === null && $picked && in_array($state['tier'], ['regular', 'elite', 'enhanced'], true)) {
        $state['enemy']['name'] = $profiles[$picked];
        $state['enemy']['profile'] = $picked;
        $state['log'][0]['text'] = "Battle initiated: {$state['player']['name']} vs {$profiles[$picked]}.";
    }
    $state['characterId'] = $character;
    $state['saveCycle'] = $build['progression']['cycle'] ?? 'initial';
    $state['startLevel'] = $build['progression']['level'] ?? 1;
    $id = uuid4();
    query("INSERT INTO battles(id,user_id,server_id,pilot,character_id,state,status,updated_at) VALUES (?,?,?,?,?,?,'active',UTC_TIMESTAMP(6))",
        [$id, $user['id'], $world['id'], $pilot, $character, to_json($state)]);
    return ['battle' => array_merge($state, ['id' => $id, 'version' => 1, 'claimed' => false])];
}

function battle_continue(array $user, array $world, array $builds, int $pilot, string $character, array $body): array
{
    $row = query('SELECT * FROM battles WHERE id=? AND user_id=? AND server_id=?', [(string) ($body['battleId'] ?? ''), $user['id'], $world['id']])->fetch()
        ?: throw new ApiError('Battle not found on this server.', 404);
    if ($row['character_id'] !== $character) {
        throw new ApiError('This battle belongs to another character.', 409);
    }
    if ((int) $row['version'] !== ($body['version'] ?? null)) {
        throw new ApiError('Battle changed in another tab. Reload its latest turn.', 409);
    }
    $state = from_json($row['state']);
    $build = &$builds[$pilot];
    if (($build['progression']['cycle'] ?? null) !== $state['saveCycle']) {
        throw new ApiError('Character progression changed. This encounter cannot continue.', 409);
    }
    $version = (int) $row['version'] + 1;

    if ($body['action'] === 'turn') {
        if ($row['status'] !== 'active') {
            throw new ApiError('This encounter has finished.', 409);
        }
        $command = (string) ($body['command'] ?? '');
        $choice = is_string($body['choice'] ?? null) ? $body['choice'] : null;
        $supply = $command === 'item' && in_array($choice, ['repair', 'energy'], true) ? $choice : null;
        if ($supply && Items::stackCount($build['inventoryV2'], $supply) < 1) {
            throw new ApiError('No supplies left in your inventory.', 409);
        }
        $state = Combat::act($state, $command, $choice, 'secure_random');
        if ($supply) {
            Items::setSupply($build, $supply, Items::stackCount($build['inventoryV2'], $supply) - 1);
            store_save($user['id'], $world['id'], $builds);
        }
        if (($state['mode'] ?? null) === 'wastelands' && $state['outcome'] === 'victory') {
            $state['equipmentDrop'] = in_array($state['tier'], ['boss', 'uber', 'world'], true) || secure_random() < .35;
        }
        query('UPDATE battles SET state=?,version=?,status=?,outcome=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?',
            [to_json($state), $version, $state['status'], $state['outcome'], $row['id']]);
        if ($state['status'] === 'finished' && in_array($state['outcome'], ['victory', 'defeat'], true)) {
            record_turn_fight($user['id'], $world['id'], $character, $state);
        }
        if (($state['mode'] ?? null) === 'agency-rival' && $state['status'] === 'finished') {
            record_agency_result($world['id'], $row['id'], $state, $character);
        }
        return ['battle' => array_merge($state, ['id' => $row['id'], 'version' => $version, 'claimed' => false])];
    }

    if ($row['status'] !== 'finished' || $row['outcome'] !== 'victory' || $row['claimed_at'] !== null) {
        throw new ApiError('Only an unclaimed victory awards equipment and experience.', 409);
    }
    $mode = $state['mode'] ?? null;
    // Agency fights never drop gear; ordinary Wastelands enemies only sometimes do.
    $drops = $mode !== 'agency-rival' && ($mode !== 'wastelands' || in_array($state['tier'], ['boss', 'uber', 'world'], true) || !empty($state['equipmentDrop']));
    // A character's very first win always comes with a piece of gear.
    $drops = $drops || ($mode !== 'agency-rival' && empty($build['progression']['lifetimeXp']));
    if ($drops && count($build['inventoryV2']['items']) >= Items::BACKPACK) {
        throw new ApiError('Backpack is full. Free one slot before claiming.', 409);
    }
    $reward = Items::matchRewards($state['startLevel'], $state['tier'], $state['difficulty']);
    $xp = Items::round($reward['xp'] * $world['rate']);
    // The first win is always worth at least level 2.
    if ($mode !== 'agency-rival' && empty($build['progression']['lifetimeXp']) && ($build['progression']['level'] ?? 1) === 1) {
        $xp = max($xp, Items::xpRequired(1) - (int) ($build['progression']['xp'] ?? 0));
    }
    $credits = Items::round($reward['credits'] * $world['rate']);
    $gained = Items::addExperience($build, $xp);
    $build['inventoryV2']['silver'] = ($build['inventoryV2']['silver'] ?? 0) + $credits;

    $level = $state['startLevel'];
    $itemLevel = $level === Items::LEVEL_CAP ? $level : max(1, min(Items::LEVEL_CAP, $level + random_int(0, 14) - 7));
    $item = null;
    if ($drops) {
        $item = random_loot($state['tier'], $itemLevel);
        $build['inventoryV2']['items'][] = $item;
    }
    $extra = $mode === 'wastelands'
        ? wasteland_claim($user, $world, $builds, $pilot, $character, $state, $itemLevel, $item)
        : ['secretBranch' => null, 'objectiveEarned' => null, 'linkedDungeon' => null, 'secretCache' => null];

    store_save($user['id'], $world['id'], $builds);
    record_claim($user['id'], $world['id'], $pilot, $character, $row['id'], $xp, $credits, $item);
    query('UPDATE battles SET claimed_at=UTC_TIMESTAMP(),version=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?', [$version, $row['id']]);
    return [
        'battle' => array_merge($state, ['id' => $row['id'], 'version' => $version, 'claimed' => true]),
        'reward' => ['xp' => $xp, 'credits' => $credits, 'levelsGained' => $gained, 'item' => $item ? [
            'name' => $item['name'], 'itemLevel' => $item['itemLevel'], 'rarity' => Items::RARITIES[$item['rarity']], 'hiddenTrait' => $item['hiddenTrait'] ?? null,
        ] : null],
    ] + $extra;
}
