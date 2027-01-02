<?php
declare(strict_types=1);

/** Real-time arena results: encounter tickets, match history, combat records and loot claims. */

const ENCOUNTER_MODES = ['npc', 'gauntlet', 'control', 'training', 'hunt'];
const MATCH_TIERS = ['regular', 'elite', 'enhanced', 'boss', 'uber', 'world'];
const MISSIONS = ['regular' => ['patrol-sweep', 3], 'elite' => ['elite-interdiction', 2], 'enhanced' => ['volatile-hunt', 2],
    'boss' => ['commander-bounty', 1], 'uber' => ['uber-directive', 1], 'world' => ['world-defense', 1]];
/** tier => scrap and the equipment slots it can drop (repeats raise the odds). */
const DROP_TABLES = [
    'regular' => [1, ['head', 'chassis', 'shoulders', 'arms', 'hands', 'legs', 'drive', 'reactor', 'module', 'weapon']],
    'elite' => [2, ['chassis', 'shoulders', 'legs', 'drive', 'head', 'arms', 'hands', 'reactor', 'module', 'weapon', 'weapon']],
    'enhanced' => [4, ['head', 'reactor', 'module', 'weapon', 'weapon', 'chassis', 'shoulders', 'arms', 'hands', 'legs', 'drive']],
    'boss' => [8, ['weapon', 'weapon', 'reactor', 'module', 'chassis', 'head', 'shoulders', 'arms', 'hands', 'legs', 'drive']],
    'uber' => [15, ['weapon', 'weapon', 'reactor', 'reactor', 'module', 'chassis', 'head', 'shoulders', 'arms', 'hands', 'legs', 'drive']],
    'world' => [25, ['weapon', 'weapon', 'reactor', 'reactor', 'module', 'module', 'chassis', 'head', 'shoulders', 'arms', 'hands', 'legs', 'drive']],
];

function arena_world(array $user, mixed $serverId): array
{
    $world = world($user['server_id']) ?? throw new ApiError('Select a server before fighting.', 409);
    if ($serverId !== null && $serverId !== $world['id']) {
        throw new ApiError('Your server changed in another tab.', 409);
    }
    return $world;
}

/** PUT: a ticket that a later result must match, so results cannot be invented after the fact. */
function api_match_authorize(array $user, array $body): array
{
    $pilot = $body['pilot'] ?? null;
    $mode = $body['mode'] ?? null;
    $difficulty = $body['difficulty'] ?? null;
    $tier = $body['enemyTier'] ?? null;
    if (!in_array($pilot, [0, 1, 2], true) || !in_array($mode, ENCOUNTER_MODES, true) || !in_array($difficulty, ['rookie', 'veteran', 'elite'], true)
        || ($tier !== null && !in_array($tier, MATCH_TIERS, true))) {
        throw new ApiError('Invalid encounter configuration.');
    }
    if (($mode === 'hunt') !== ($tier !== null)) {
        throw new ApiError($mode === 'hunt' ? 'Select an enemy tier.' : 'Enemy tiers apply only to hunts.');
    }
    $world = arena_world($user, $body['serverId'] ?? null);
    $build = load_save($user['id'], $world['id'])['builds'][$pilot] ?? null;
    if (!$build) {
        throw new ApiError('Select an existing character before fighting.', 409);
    }
    $id = uuid4();
    $started = now_ms();
    $expires = $started + 30 * 60 * 1000;
    query('DELETE FROM match_encounters WHERE user_id=? AND server_id=? AND expires_ms<?', [$user['id'], $world['id'], $started]);
    $progression = Items::progression($build);
    query('INSERT INTO match_encounters(id,user_id,server_id,pilot,character_id,mode,difficulty,enemy_tier,snapshot,started_ms,expires_ms) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$id, $user['id'], $world['id'], $pilot, $build['publicCharacterId'], $mode, $difficulty, $tier ?? '',
            to_json(['name' => $build['name'], 'level' => $progression['level'], 'rebirth' => $progression['rebirth'], 'cycle' => $progression['cycle'] ?? 'legacy']), $started, $expires]);
    return ['encounterId' => $id, 'startedAt' => $started, 'expiresAt' => $expires];
}

/** Rebuilds the client's report from known fields only. */
function clean_match_summary(mixed $input): array
{
    $bad = fn() => new ApiError('Invalid match record.');
    $stat = function (mixed $value) use ($bad): float|int {
        if ((!is_int($value) && !is_float($value)) || $value < 0 || $value > 10000000) {
            throw $bad();
        }
        return $value;
    };
    $int = function (mixed $value, int $min, int $max) use ($bad): int {
        if (!is_int($value) || $value < $min || $value > $max) {
            throw $bad();
        }
        return $value;
    };
    if (!is_array($input) || count($input['robots'] ?? []) !== 2 || count($input['report'] ?? []) !== 2 || count($input['score'] ?? []) !== 2
        || !in_array($input['mode'] ?? null, ['duel', 'npc', 'friend', 'gauntlet', 'control', 'training', 'hunt'], true)
        || !in_array($input['arena'] ?? null, ['foundry', 'crossfire', 'reactor', 'range'], true)) {
        throw $bad();
    }
    $robots = [];
    foreach ([0, 1] as $i) {
        $r = $input['robots'][$i] ?? null;
        if (!is_array($r) || !is_string($r['name'] ?? null) || $r['name'] === '' || mb_strlen($r['name']) > 18
            || !preg_match('/^#[0-9a-f]{6}$/i', (string) ($r['color'] ?? '')) || !preg_match('/^#[0-9a-f]{6}$/i', (string) ($r['accent'] ?? ''))) {
            throw $bad();
        }
        $gear = [];
        foreach (['shoulders', 'arms', 'hands', 'legs', 'reactor', 'module'] as $slot) {
            $gear[$slot] = $int($r['gear'][$slot] ?? null, -1, 2);
        }
        $robots[] = ['name' => $r['name'], 'chassis' => $int($r['chassis'] ?? null, 0, 2), 'head' => $int($r['head'] ?? null, 0, 2),
            'weapon' => $int($r['weapon'] ?? null, 0, 2), 'drive' => $int($r['drive'] ?? null, 0, 2), 'color' => $r['color'], 'accent' => $r['accent'],
            'gear' => $gear, 'maxHp' => $stat($r['maxHp'] ?? null), 'bp' => $stat($r['bp'] ?? null)];
    }
    $reports = [];
    foreach ([0, 1] as $i) {
        $source = $input['report'][$i] ?? null;
        if (!is_array($source)) {
            throw $bad();
        }
        $report = [];
        foreach (['shots', 'hits', 'damage', 'crit', 'lightning', 'physical', 'healing', 'ability', 'hazard', 'coreDamage', 'shieldBlocked', 'energyRestored', 'voidMarks'] as $key) {
            $report[$key] = $stat($source[$key] ?? null);
        }
        foreach (['fire', 'cold', 'poison', 'shadow', 'statusDamage', 'statusesApplied'] as $key) {
            $report[$key] = $stat($source[$key] ?? 0);
        }
        $reports[] = $report;
    }
    $out = [
        'pilot' => $int($input['pilot'] ?? null, 0, 2), 'mode' => $input['mode'], 'arena' => $input['arena'], 'robots' => $robots, 'report' => $reports,
        'score' => [$stat($input['score'][0] ?? null), $stat($input['score'][1] ?? null)],
        'winner' => $int($input['winner'] ?? null, -1, 1), 'duration' => $stat($input['duration'] ?? null),
    ];
    foreach (['difficulty' => ['rookie', 'veteran', 'elite'], 'enemyTier' => MATCH_TIERS] as $key => $allowed) {
        if (isset($input[$key])) {
            if (!in_array($input[$key], $allowed, true)) {
                throw $bad();
            }
            $out[$key] = $input[$key];
        }
    }
    return $out;
}

/** POST: store a finished encounter. */
function api_match_save(array $user, array $body): array
{
    $summary = clean_match_summary($body['summary'] ?? null);
    $replay = $body['replay'] ?? null;
    if (!is_array($replay) || !array_is_list($replay) || count($replay) > 3600) {
        throw new ApiError('Invalid match record.');
    }
    foreach ($replay as $frame) {
        if (!is_array($frame) || count($frame) !== 12 || array_filter($frame, fn($v) => (!is_int($v) && !is_float($v)) || $v < -10 || $v > 10000000)) {
            throw new ApiError('Invalid match record.');
        }
    }
    if (in_array($summary['mode'], ['duel', 'friend'], true)) {
        throw new ApiError('Only enemy encounters can be recorded.');
    }
    $world = arena_world($user, $body['serverId'] ?? null);
    return locked($user['id'], function () use ($user, $world, $body, $summary, $replay) {
        $now = now_ms();
        $ticket = query('SELECT * FROM match_encounters WHERE id=? AND user_id=? AND server_id=? FOR UPDATE',
            [(string) ($body['encounterId'] ?? ''), $user['id'], $world['id']])->fetch()
            ?: throw new ApiError('Combat authorization is missing or already used.', 409);
        if ((int) $ticket['expires_ms'] < $now) {
            throw new ApiError('Combat authorization expired. Start a new encounter.', 409);
        }
        $snapshot = from_json($ticket['snapshot']);
        if ($summary['pilot'] !== (int) $ticket['pilot'] || $summary['mode'] !== $ticket['mode'] || ($summary['difficulty'] ?? 'veteran') !== $ticket['difficulty']
            || ($summary['enemyTier'] ?? '') !== $ticket['enemy_tier'] || $summary['robots'][0]['name'] !== $snapshot['name']) {
            throw new ApiError('Combat result does not match its authorized encounter.', 409);
        }
        if ($summary['duration'] < 1 || $summary['duration'] > ($now - (int) $ticket['started_ms']) / 1000 + 5) {
            throw new ApiError('Combat duration is invalid.');
        }
        if (count($replay) < 2 || abs(end($replay)[0] - $summary['duration']) > 1) {
            throw new ApiError('Combat replay does not match the result.');
        }
        $build = load_save($user['id'], $world['id'])['builds'][$summary['pilot']] ?? null;
        if (!$build || $build['name'] !== $summary['robots'][0]['name'] || $build['publicCharacterId'] !== $ticket['character_id']) {
            throw new ApiError('Character save does not match this encounter.', 409);
        }
        $progression = Items::progression($build);
        $summary['progressionSnapshot'] = ['level' => $progression['level'], 'rebirth' => $progression['rebirth'], 'cycle' => $progression['cycle'] ?? 'legacy'];
        $summary['characterId'] = $build['publicCharacterId'];

        $id = uuid4();
        $created = iso_now();
        query('DELETE FROM match_encounters WHERE id=?', [$ticket['id']]);
        query('INSERT INTO match_history(id,user_id,server_id,pilot,summary,replay,created_at) VALUES (?,?,?,?,?,?,?)',
            [$id, $user['id'], $world['id'], $summary['pilot'], to_json($summary), json_encode($replay), $created]);

        if ($summary['mode'] !== 'training') {
            $tier = $summary['mode'] === 'hunt' ? $summary['enemyTier'] : ($summary['mode'] === 'gauntlet' ? 'boss' : 'regular');
            $win = (int) ($summary['winner'] === 0);
            $kills = array_map(fn($t) => (int) ($win && $t === $tier), MATCH_TIERS);
            query('INSERT INTO combat_records(user_id,server_id,character_id,encounters,wins,losses,draws,regular_kills,elite_kills,enhanced_kills,boss_kills,uber_kills,world_kills,total_damage,fastest_victory,updated_at)
                VALUES (?,?,?,1,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE encounters=encounters+1,wins=wins+VALUES(wins),losses=losses+VALUES(losses),draws=draws+VALUES(draws),
                regular_kills=regular_kills+VALUES(regular_kills),elite_kills=elite_kills+VALUES(elite_kills),enhanced_kills=enhanced_kills+VALUES(enhanced_kills),
                boss_kills=boss_kills+VALUES(boss_kills),uber_kills=uber_kills+VALUES(uber_kills),world_kills=world_kills+VALUES(world_kills),total_damage=total_damage+VALUES(total_damage),
                fastest_victory=IF(VALUES(fastest_victory) IS NULL,fastest_victory,LEAST(COALESCE(fastest_victory,VALUES(fastest_victory)),VALUES(fastest_victory))),updated_at=VALUES(updated_at)',
                [$user['id'], $world['id'], $build['publicCharacterId'], $win, (int) ($summary['winner'] === 1), (int) ($summary['winner'] < 0), ...$kills,
                    $summary['report'][0]['damage'], $win ? $summary['duration'] : null, $created]);
        }
        // Keep the newest 20 per world.
        query('DELETE FROM match_history WHERE user_id=? AND server_id=? AND id NOT IN
            (SELECT id FROM (SELECT id FROM match_history WHERE user_id=? AND server_id=? ORDER BY created_at DESC LIMIT 20) newest)',
            [$user['id'], $world['id'], $user['id'], $world['id']]);
        return ['id' => $id, 'serverId' => $world['id'], 'createdAt' => $created];
    });
}

/** Adds a finished turn-based fight to the same record the replay arena keeps. */
function record_turn_fight(int $userId, string $serverId, string $character, array $state): void
{
    $win = (int) ($state['outcome'] === 'victory');
    $kills = array_map(fn($t) => (int) ($win && $t === $state['tier']), MATCH_TIERS);
    query('INSERT INTO combat_records(user_id,server_id,character_id,encounters,wins,losses,draws,regular_kills,elite_kills,enhanced_kills,boss_kills,uber_kills,world_kills,total_damage,fastest_victory,updated_at)
        VALUES (?,?,?,1,?,?,0,?,?,?,?,?,?,?,NULL,?) ON DUPLICATE KEY UPDATE encounters=encounters+1,wins=wins+VALUES(wins),losses=losses+VALUES(losses),
        regular_kills=regular_kills+VALUES(regular_kills),elite_kills=elite_kills+VALUES(elite_kills),enhanced_kills=enhanced_kills+VALUES(enhanced_kills),
        boss_kills=boss_kills+VALUES(boss_kills),uber_kills=uber_kills+VALUES(uber_kills),world_kills=world_kills+VALUES(world_kills),total_damage=total_damage+VALUES(total_damage),updated_at=VALUES(updated_at)',
        [$userId, $serverId, $character, $win, 1 - $win, ...$kills, max(0, $state['enemy']['maxHp'] - $state['enemy']['hp']), iso_now()]);
}

/** The last turn-based fights of one character (battles are kept for 30 days). */
function recent_turn_fights(int $userId, string $serverId, string $character): array
{
    $fights = [];
    $rows = query("SELECT state,outcome,updated_at FROM battles WHERE user_id=? AND server_id=? AND character_id=? AND status='finished' ORDER BY updated_at DESC LIMIT 20", [$userId, $serverId, $character]);
    foreach ($rows as $row) {
        $state = from_json($row['state']);
        $fights[] = ['mode' => $state['mode'] ?? 'pve', 'tier' => $state['tier'], 'outcome' => $row['outcome'], 'enemy' => $state['enemy']['name'],
            'turns' => $state['turn'], 'createdAt' => str_replace(' ', 'T', substr($row['updated_at'], 0, 19)) . 'Z'];
    }
    return $fights;
}

function api_match_history(array $user): array
{
    $world = world($user['server_id']) ?? throw new ApiError('Select a server before viewing match history.', 409);
    if (isset($_GET['serverId']) && $_GET['serverId'] !== $world['id']) {
        throw new ApiError('Your server changed. Return to server selection.', 409);
    }
    if (isset($_GET['id'])) {
        $row = query('SELECT * FROM match_history WHERE id=? AND user_id=? AND server_id=?', [(string) $_GET['id'], $user['id'], $world['id']])->fetch()
            ?: throw new ApiError('Match not found.', 404);
        return ['id' => $row['id'], 'serverId' => $row['server_id'], 'summary' => from_json($row['summary']), 'replay' => from_json($row['replay']),
            'createdAt' => $row['created_at'], 'lootClaimedAt' => $row['loot_claimed_at']];
    }
    $pilot = isset($_GET['pilot']) ? filter_var($_GET['pilot'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2]]) : null;
    if ($pilot === false) {
        throw new ApiError('Invalid character slot.');
    }
    $character = $pilot === null ? null : (load_save($user['id'], $world['id'])['builds'][$pilot]['publicCharacterId'] ?? '');
    $matches = [];
    $rows = query('SELECT id,server_id,summary,created_at,loot_claimed_at FROM match_history WHERE user_id=? AND server_id=? ORDER BY created_at DESC LIMIT 20', [$user['id'], $world['id']]);
    foreach ($rows as $row) {
        $summary = from_json($row['summary']);
        // A deleted character's fights must not appear under its replacement.
        if ($pilot === null || ($summary['pilot'] === $pilot && $summary['characterId'] === $character)) {
            $matches[] = ['id' => $row['id'], 'serverId' => $row['server_id'], 'summary' => $summary, 'createdAt' => $row['created_at'], 'lootClaimedAt' => $row['loot_claimed_at']];
        }
    }
    $record = null;
    if ($pilot !== null) {
        $r = query('SELECT * FROM combat_records WHERE user_id=? AND server_id=? AND character_id=?', [$user['id'], $world['id'], $character])->fetch() ?: [];
        $kills = [];
        foreach (MATCH_TIERS as $tier) {
            $kills[$tier] = (int) ($r[$tier . '_kills'] ?? 0);
        }
        $record = ['encounters' => (int) ($r['encounters'] ?? 0), 'wins' => (int) ($r['wins'] ?? 0), 'losses' => (int) ($r['losses'] ?? 0), 'draws' => (int) ($r['draws'] ?? 0),
            'totalDamage' => (float) ($r['total_damage'] ?? 0), 'fastestVictory' => isset($r['fastest_victory']) ? (float) $r['fastest_victory'] : null,
            'tierKills' => $kills, 'updatedAt' => $r['updated_at'] ?? null];
    }
    return ['matches' => $matches, 'record' => $record, 'fights' => $character ? recent_turn_fights($user['id'], $world['id'], $character) : []];
}

/** Turns a recorded victory into XP, credits, supplies, scrap and one item. */
function claim_match(array $user, array $world, array &$builds, int $pilot, array $body): array
{
    $matchId = is_string($body['matchId'] ?? null) ? $body['matchId'] : '';
    $match = query('SELECT summary,loot_claimed_at FROM match_history WHERE id=? AND user_id=? AND server_id=? FOR UPDATE', [$matchId, $user['id'], $world['id']])->fetch()
        ?: throw new ApiError('Match not found.', 404);
    if ($match['loot_claimed_at'] !== null) {
        throw new ApiError('Loot already claimed for this match.', 409);
    }
    $summary = from_json($match['summary']);
    if ($summary['winner'] !== 0 || !in_array($summary['mode'], ['npc', 'hunt', 'gauntlet', 'control'], true)) {
        throw new ApiError('Win an enemy encounter to claim rewards. Training does not award loot or XP.');
    }
    $build = &$builds[$pilot];
    if ($summary['pilot'] !== $pilot || $summary['characterId'] !== $build['publicCharacterId']) {
        throw new ApiError('Select the character who completed this encounter.');
    }
    $progression = Items::progression($build);
    $snapshot = $summary['progressionSnapshot'];
    if ($snapshot['cycle'] !== ($progression['cycle'] ?? 'legacy') || $snapshot['rebirth'] !== $progression['rebirth']) {
        throw new ApiError('This encounter belongs to an earlier rebirth cycle.', 409);
    }
    $tier = $summary['mode'] === 'gauntlet' ? 'boss' : ($summary['mode'] === 'hunt' ? $summary['enemyTier'] : 'regular');
    $reward = Items::matchRewards($snapshot['level'], $tier, $summary['difficulty'] ?? 'veteran');
    $xp = Items::round($reward['xp'] * $world['rate']);
    $credits = Items::round($reward['credits'] * $world['rate']);

    [$missionId, $target] = MISSIONS[$tier];
    $count = (int) ($build['pve']['missions'][$missionId] ?? 0) + 1;
    $completed = $count >= $target;
    $build['pve']['missions'][$missionId] = $completed ? 0 : $count;
    $build['pve']['completed'] ??= [];
    if ($completed) {
        $build['pve']['completed'][$missionId] = (int) ($build['pve']['completed'][$missionId] ?? 0) + 1;
    }
    $rewards = ['tier' => $tier, 'xp' => $xp, 'credits' => $credits];
    if ($completed) {
        $rewards = ['tier' => $tier, 'xp' => Items::round($xp * 1.25), 'credits' => Items::round($credits * 1.25), 'baseXp' => $xp, 'baseCredits' => $credits];
    }
    $rewards['levelsGained'] = Items::addExperience($build, $rewards['xp']);
    $build['inventoryV2']['silver'] = ($build['inventoryV2']['silver'] ?? 0) + $rewards['credits'];
    foreach (['repair', 'energy'] as $supply) {
        Items::setSupply($build, $supply, min(99, Items::stackCount($build['inventoryV2'], $supply) + 1));
    }

    if (count($build['inventoryV2']['items']) >= Items::BACKPACK) {
        throw new ApiError('Inventory is full (' . Items::BACKPACK . ' items). Bank or discard unused gear first.');
    }
    [$scrap, $slots] = DROP_TABLES[$tier];
    $level = $snapshot['level'];
    $itemLevel = $level === Items::LEVEL_CAP ? $level : max(1, min(Items::LEVEL_CAP, $level + random_int(0, 14) - 7));
    $item = Items::makeItem(['id' => uuid4(), 'slot' => $slots[random_int(0, count($slots) - 1)], 'model' => random_int(0, 2),
        'rarity' => Items::rollRarity($tier, 'secure_random'), 'origin' => 'found', 'itemLevel' => $itemLevel], 'secure_random');
    $item['acquired'] = ['source' => 'encounter', 'tier' => $tier, 'matchId' => $matchId, 'at' => iso_now()];
    $build['inventoryV2']['items'][] = $item;
    $bank = bank_index($builds);
    Items::setStackCount($builds[$bank]['inventoryV2'], 'scrap', min(Items::MATERIAL_CAP, Items::stackCount($builds[$bank]['inventoryV2'], 'scrap') + $scrap));

    query('UPDATE match_history SET loot_claimed_at=? WHERE id=?', [iso_now(), $matchId]);
    record_claim($user['id'], $world['id'], $pilot, $build['publicCharacterId'], $matchId, $rewards['xp'], $rewards['credits'], $item);
    return ['itemId' => $item['id'], 'outcome' => 'loot-claimed', 'rewards' => $rewards, 'materialsEarned' => ['scrap' => $scrap],
        'mission' => ['id' => $missionId, 'target' => $target, 'progress' => $build['pve']['missions'][$missionId],
            'completions' => $build['pve']['completed'][$missionId] ?? 0, 'completed' => $completed, 'rewardMultiplier' => $completed ? 1.25 : 1]];
}
