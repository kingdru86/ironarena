<?php
declare(strict_types=1);

/** AI pilots (slots 0-9) and agency rivals (slots 10-15). They play with the same rules as people. */

const AI_LIMIT = 16;
const AGENCY_START = 10;
/** name, agency, target Battle Power, class */
const AGENCY_RIVALS = [
    ['NSA', 'NSA', 300, 'ninja'], ['NSA Headquarters', 'NSA', 450, 'intelligence'], ['CIA', 'CIA', 350, 'assassin'],
    ['CIA Headquarters', 'CIA', 550, 'dragon_warrior'], ['FBI', 'FBI', 425, 'strength'], ['FBI Headquarters', 'FBI', 725, 'trojan'],
];
const AI_NAMES = ['Vex Mercer', 'Nyla Forge', 'Kade Vector', 'Mara Wraith', 'Iris Cipher', 'Ronan Rift', 'Sera Hex', 'Vale Drifter', 'Nova Reaver', 'Orion Axiom'];
/** class => [passive, skill], in slot order */
const AI_CLASSES = [
    'strength' => ['reactive-armor', 'shock-burst'], 'trojan' => ['assault-calibration', 'phase-drive'], 'dexterity' => ['evasion-matrix', 'phase-drive'],
    'assassin' => ['evasion-matrix', 'phase-drive'], 'ninja' => ['evasion-matrix', 'phase-drive'], 'monk' => ['reactive-armor', 'repair-pulse'],
    'pirate' => ['assault-calibration', 'shock-burst'], 'dragon_warrior' => ['assault-calibration', 'shock-burst'],
    'willpower' => ['reactive-armor', 'repair-pulse'], 'intelligence' => ['assault-calibration', 'shock-burst'],
];

function create_ai_pilot(int $index, string $now, bool $fresh = false, ?array $behavior = null): array
{
    $agency = $index >= AGENCY_START ? AGENCY_RIVALS[$index - AGENCY_START] : null;
    $classes = array_keys(AI_CLASSES);
    $default = $classes[$index % count($classes)];
    [$passive, $skill] = AI_CLASSES[$default];
    $archetype = $agency[3] ?? $default;
    if ($fresh && $agency) {
        [$passive, $skill] = AI_CLASSES[$archetype] ?? [$passive, $skill];
    }
    $forging = [];
    foreach (Items::SLOTS as $slot) {
        $forging[$slot] = array_fill(0, 3, ['quality' => 0, 'plus' => 0, 'sockets' => 0, 'gems' => 0]);
    }
    $build = [
        'publicCharacterId' => uuid4(), 'createdAt' => $now, 'name' => $agency[0] ?? AI_NAMES[$index],
        'chassis' => 0, 'head' => 0, 'weapon' => 0, 'drive' => 0, 'color' => '#8495a3', 'accent' => '#65c6df',
        'classId' => $archetype, 'archetype' => $archetype,
        'attributes' => ['strength' => 10, 'intelligence' => 10, 'willpower' => 10, 'dexterity' => 10],
        'combat' => ['passive' => $behavior['passive'] ?? $passive, 'skill' => $behavior['skill'] ?? $skill, 'consumables' => ['repairKits' => 3, 'energyCells' => 3]],
        'gear' => ['shoulders' => -1, 'arms' => -1, 'hands' => -1, 'legs' => -1, 'reactor' => -1, 'module' => -1],
        'progression' => ['level' => 1, 'rebirth' => 0, 'xp' => 0, 'lifetimeXp' => 0, 'cycle' => 'initial', 'attributeBudget' => 0],
        'forging' => $forging,
        'inventoryV2' => ['version' => 2, 'items' => [], 'equipped' => [], 'prunedStatic' => true, 'silver' => 0],
    ];
    Items::starterKit($build, 'uuid4');
    $builds = [$build];
    Items::ensureStackItems($builds);
    $build = $builds[0];
    $pilot = ['battle' => null, 'wins' => 0, 'losses' => 0, 'draws' => 0, 'encounters' => 0, 'actions' => 0, 'lastActionAt' => $now];
    if (!$agency) {
        return ['build' => $build] + $pilot;
    }
    $build['agency'] = $agency[1];
    $build['agencyRival'] = true;
    $build['agencyStart'] = $fresh ? 'fresh' : 'legacy';
    if ($fresh) {
        return ['build' => $build] + $pilot;
    }
    // Established rivals carry bound equipment; their Battle Power comes from the items themselves.
    $build['progression']['level'] = Items::LEVEL_CAP;
    $build['attributes'] = ['strength' => 70, 'intelligence' => 70, 'willpower' => 70, 'dexterity' => 70];
    foreach (Items::SLOTS as $slot) {
        if ($old = Items::itemForSlot($build, $slot)) {
            $build['inventoryV2']['items'] = array_values(array_filter($build['inventoryV2']['items'], fn($i) => $i['id'] !== $old['id']));
            unset($build['inventoryV2']['equipped'][$slot]);
        }
        $item = Items::makeItem(['id' => uuid4(), 'slot' => $slot, 'model' => $index % 3, 'rarity' => 4, 'origin' => 'found', 'itemLevel' => 70], fn() => .5);
        unset($item['requiredClass']);
        $item['enhancement'] = 12;
        $item['name'] = $agency[1] . ' ' . strtoupper($slot) . ' MK-V';
        $item['description'] = 'Agency-exclusive equipment. Bound permanently to this AI rival.';
        $item['npcBound'] = true;
        $build['inventoryV2']['items'][] = $item;
        Items::equipItem($build, $item['id']);
    }
    calibrate_agency($build, $agency[2]);
    return ['build' => $build] + $pilot;
}

/** Spreads the missing Battle Power evenly over the rival's worn equipment. */
function calibrate_agency(array &$build, int $target): void
{
    $worn = $build['inventoryV2']['equipped'];
    $indexes = [];
    foreach ($build['inventoryV2']['items'] as $i => $item) {
        if (in_array($item['id'], $worn, true)) {
            $indexes[] = $i;
            $build['inventoryV2']['items'][$i]['agencyPower'] = 0;
        }
    }
    $deficit = max(0, $target - Items::power($build));
    foreach ($indexes as $n => $i) {
        $build['inventoryV2']['items'][$i]['agencyPower'] = intdiv($deficit, count($indexes)) + ($n < $deficit % count($indexes) ? 1 : 0);
    }
}

function ai_choose_action(array $state): array
{
    $me = $state['player'];
    if ($me['hp'] < $me['maxHp'] * .35 && $me['supplies']['repair'] > 0) {
        return ['item', 'repair'];
    }
    $defensive = in_array($me['classId'], ['strength', 'juggernaut', 'willpower', 'warden'], true);
    $useTechnique = !$defensive || $me['hp'] < $me['maxHp'] * .45;
    $cost = $me['classTechnique']['cost'] ?? 25;
    if ($useTechnique && $me['energy'] < $cost && $me['supplies']['energy'] > 0) {
        return ['item', 'energy'];
    }
    if ($useTechnique && $state['turn'] % 3 === 0 && $me['energy'] >= $cost) {
        return ['skill', 'class-technique'];
    }
    return ['attack', null];
}

function ai_equip_upgrade(array &$build, array $item): void
{
    if (!Items::canEquip($build, $item)) {
        return;
    }
    $current = Items::itemForSlot($build, $item['slot']);
    if ($current && (Items::itemBP($current) > Items::itemBP($item)
        || (Items::itemBP($current) === Items::itemBP($item) && $current['itemLevel'] >= $item['itemLevel']))) {
        return;
    }
    try {
        Items::equipItem($build, $item['id']);
    } catch (DomainException) {
    }
}

/** Salvages the weakest unused item when the backpack is full. */
function ai_free_slot(array &$build): void
{
    $inv = $build['inventoryV2'];
    if (count($inv['items']) < Items::BACKPACK) {
        return;
    }
    $spare = array_filter($inv['items'], fn($i) => !in_array($i['id'], $inv['equipped'], true) && $i['id'] !== ($inv['offhandWeaponId'] ?? null));
    usort($spare, fn($a, $b) => Items::itemBP($a) <=> Items::itemBP($b));
    if ($spare) {
        $builds = [$build];
        try {
            Items::salvage($builds, 0, 0, $spare[0]['id']);
            $build = $builds[0];
        } catch (DomainException) {
        }
    }
}

function ai_claim_victory(array &$pilot, array $state, float $rate): void
{
    $build = &$pilot['build'];
    $base = Items::matchRewards($state['aiStartLevel'], 'regular', $state['difficulty'] ?? 'rookie');
    Items::addExperience($build, Items::round($base['xp'] * $rate));
    $build['inventoryV2']['silver'] = ($build['inventoryV2']['silver'] ?? 0) + Items::round($base['credits'] * $rate);
    ai_free_slot($build);
    if (secure_random() < .35 && count($build['inventoryV2']['items']) < Items::BACKPACK) {
        $level = max(1, min(Items::LEVEL_CAP, $state['aiStartLevel'] + random_int(0, 14) - 7));
        $item = random_loot('regular', $level);
        $item['acquired'] = ['source' => 'ai-pve', 'at' => $pilot['lastActionAt']];
        $build['inventoryV2']['items'][] = $item;
        ai_equip_upgrade($build, $item);
    }
    $pilot['wins']++;
}

function ai_buy_supplies(array &$build): ?string
{
    foreach (['repair', 'energy'] as $type) {
        if (Items::stackCount($build['inventoryV2'], $type) < 1 && ($build['inventoryV2']['silver'] ?? 0) >= 50) {
            Items::vendorPurchase($build, $type);
            return $type;
        }
    }
    return null;
}

function ai_buy_upgrade(array &$build): ?string
{
    $level = min(70, 1 + 5 * intdiv(max(1, $build['progression']['level'] ?? 1) - 1, 5));
    foreach (['head', 'chassis', 'weapon'] as $slot) {
        $current = Items::itemForSlot($build, $slot);
        if (($current && $current['itemLevel'] >= $level) || ($build['inventoryV2']['silver'] ?? 0) < 100 + 20 * $level) {
            continue;
        }
        ai_free_slot($build);
        if (count($build['inventoryV2']['items']) >= Items::BACKPACK) {
            continue;
        }
        [, $newId] = Items::vendorPurchase($build, $slot);
        if ($newId) {
            try {
                Items::equipItem($build, $newId);
            } catch (DomainException) {
            }
        }
        return $slot;
    }
    return null;
}

/** One decision: a combat turn, a purchase, an upgrade, a rebirth or a new hunt. */
function advance_ai_pilot(array &$pilot, string $now, float $rate): array
{
    $pilot['lastActionAt'] = $now;
    $pilot['actions']++;
    $build = &$pilot['build'];

    if (($pilot['battle']['status'] ?? null) === 'active') {
        [$action, $choice] = ai_choose_action($pilot['battle']);
        $pilot['battle'] = Combat::act($pilot['battle'], $action, $choice, 'secure_random');
        foreach (['repair', 'energy'] as $type) {
            Items::setSupply($build, $type, (int) $pilot['battle']['player']['supplies'][$type]);
        }
        if ($pilot['battle']['status'] !== 'finished') {
            return ['action' => $action];
        }
        $outcome = $pilot['battle']['outcome'];
        if ($outcome === 'victory') {
            ai_claim_victory($pilot, $pilot['battle'], $rate);
        } elseif ($outcome === 'defeat') {
            $pilot['losses']++;
        } elseif ($outcome === 'draw') {
            $pilot['draws']++;
        }
        $pilot['battle'] = null;
        return ['action' => $outcome, 'battleAction' => $action];
    }
    if ($supply = ai_buy_supplies($build)) {
        return ['action' => 'buy-supply', 'item' => $supply];
    }
    if ($bought = ai_buy_upgrade($build)) {
        return ['action' => 'buy', 'item' => $bought];
    }
    $weapon = $build['inventoryV2']['equipped']['weapon'] ?? null;
    foreach ($build['inventoryV2']['items'] as $i => $item) {
        if ($item['id'] === $weapon && empty($item['locked']) && $item['enhancement'] < min(12, intdiv($pilot['wins'], 5))) {
            Items::modify($build['inventoryV2']['items'][$i], 'enhance', []);
            return ['action' => 'enhance', 'item' => $item['name']];
        }
    }
    $progression = Items::progression($build);
    if ($progression['level'] === Items::LEVEL_CAP && $progression['rebirth'] < Items::REBIRTH_CAP) {
        Items::rebirth($build, uuid4());
        return ['action' => 'rebirth'];
    }
    $pilot['battle'] = Combat::create($build, 0, 'regular', 'rookie', supplies_of($build));
    $pilot['battle']['aiStartLevel'] = $build['progression']['level'];
    $pilot['encounters']++;
    return ['action' => 'start'];
}

/** Plays until one fight resolves, like a short visit from a person. */
function ai_session(array &$pilot, string $now, float $rate): array
{
    $result = advance_ai_pilot($pilot, $now, $rate);
    for ($i = 1; $i < 20 && !in_array($result['action'], ['victory', 'defeat', 'draw', 'rebirth'], true); $i++) {
        $result = advance_ai_pilot($pilot, $now, $rate);
    }
    return $result;
}

/** 32-bit FNV-1a. */
function fnv1a(string $value): int
{
    return (int) hexdec(hash('fnv1a32', $value));
}

/** Each pilot keeps its own 3 to 6 hour play window per UTC day. */
function ai_plays_now(string $worldId, int $slot, int $now): bool
{
    $key = "$worldId:$slot:" . gmdate('Y-m-d', $now);
    $duration = 180 + fnv1a("$key:duration") % 181;
    $start = fnv1a("$key:start") % (1441 - $duration);
    $minute = intdiv($now % 86400, 60);
    return $minute >= $start && $minute < $start + $duration;
}

function ai_pilot_rows(string $serverId): array
{
    $rows = [];
    foreach (query('SELECT slot,state FROM ai_pilots WHERE server_id=? ORDER BY slot', [$serverId]) as $row) {
        $rows[(int) $row['slot']] = from_json($row['state']);
    }
    return $rows;
}

function store_ai_pilot(string $serverId, int $slot, array $pilot): void
{
    query('INSERT INTO ai_pilots(server_id,slot,state,last_action_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),last_action_at=VALUES(last_action_at)',
        [$serverId, $slot, to_json($pilot), $pilot['lastActionAt']]);
}

/** Only one request or cron run advances a world per interval. */
function ai_lease(string $serverId, string $kind, int $intervalMs, ?int $atMs = null): bool
{
    $now = $atMs ?? now_ms();
    query('INSERT IGNORE INTO ai_ticks(server_id,kind,next_tick_ms) VALUES (?,?,0)', [$serverId, $kind]);
    return query('UPDATE ai_ticks SET next_tick_ms=? WHERE server_id=? AND kind=? AND next_tick_ms<=?', [$now + $intervalMs, $serverId, $kind, $now])->rowCount() === 1;
}

/** Creates any missing rivals. In a new round they start over at level 1 but keep how they fight. */
function ensure_agency_rivals(array $world): void
{
    $have = query('SELECT slot FROM ai_pilots WHERE server_id=? AND slot>=?', [$world['id'], AGENCY_START])->fetchAll(PDO::FETCH_COLUMN);
    if (count($have) === AI_LIMIT - AGENCY_START) {
        return;
    }
    $fresh = $world['mode'] !== 'eternal' && (int) $world['round_no'] > 1;
    $prior = [];
    if ($fresh) {
        $previous = query('SELECT id FROM servers WHERE mode=? AND is_active=0 ORDER BY started_at DESC LIMIT 1', [$world['mode']])->fetchColumn();
        $prior = $previous ? ai_pilot_rows($previous) : [];
    }
    for ($slot = AGENCY_START; $slot < AI_LIMIT; $slot++) {
        if (!in_array($slot, array_map('intval', $have), true)) {
            $pilot = create_ai_pilot($slot, iso_now(), $fresh, $prior[$slot]['build']['combat'] ?? null);
            query('INSERT IGNORE INTO ai_pilots(server_id,slot,state,last_action_at) VALUES (?,?,?,?)', [$world['id'], $slot, to_json($pilot), '1970-01-01T00:00:00.000Z']);
        }
    }
}

/** Runs the pilots in a slot range that are inside their play window. */
function run_ai_slots(array $world, int $from, int $to, ?int $atMs = null): void
{
    $rows = ai_pilot_rows($world['id']);
    $now = $atMs === null ? time() : intdiv($atMs, 1000);
    $stamp = gmdate('Y-m-d\TH:i:s.000\Z', $now);
    for ($slot = $from; $slot < $to; $slot++) {
        if (!ai_plays_now($world['id'], $slot, $now)) {
            continue;
        }
        $pilot = $rows[$slot] ?? create_ai_pilot($slot, $stamp);
        if ($slot < AGENCY_START) {
            $pilot['build']['name'] = AI_NAMES[$slot];
        }
        // Standard pilots have different habits: higher slots visit more often.
        $sessions = $slot < AGENCY_START ? 1 + intdiv($slot, 3) : 1;
        for ($i = 0; $i < $sessions; $i++) {
            $result = ai_session($pilot, $stamp, (float) $world['rate']);
            if ($result['action'] === 'rebirth') {
                break;
            }
        }
        $pilot['lastActivity'] = ['at' => $pilot['lastActionAt']] + $result;
        store_ai_pilot($world['id'], $slot, $pilot);
    }
}

function advance_standard_ai(array $world): void
{
    if (ai_lease($world['id'], 'standard', 45000)) {
        run_ai_slots($world, 0, AGENCY_START);
    }
}

/** One training turn per minute. Cron passes earlier minutes to catch up between its runs. */
function advance_agency_ai(array $world, ?int $atMs = null): void
{
    if (ai_lease($world['id'], 'agency', 60000, $atMs)) {
        ensure_agency_rivals($world);
        run_ai_slots($world, AGENCY_START, AI_LIMIT, $atMs);
    }
}

/** AI pilots seen playing in the last 15 minutes. */
function active_ai_pilots(): array
{
    $list = [];
    $now = time();
    $cutoff = gmdate('Y-m-d\TH:i:s.000\Z', $now - 900);
    foreach (worlds() as $world) {
        foreach (query('SELECT slot,state,last_action_at FROM ai_pilots WHERE server_id=? AND last_action_at>=? ORDER BY slot', [$world['id'], $cutoff]) as $row) {
            if (!ai_plays_now($world['id'], (int) $row['slot'], $now)) {
                continue;
            }
            $pilot = from_json($row['state']);
            $list[] = ['callsign' => $pilot['build']['name'], 'worldId' => $world['id'], 'worldMode' => $world['mode'],
                'publicCharacterId' => $pilot['build']['publicCharacterId'], 'level' => $pilot['build']['progression']['level'],
                'wins' => $pilot['wins'], 'battlePower' => Items::power($pilot['build']), 'lastActionAt' => $row['last_action_at'],
                'lastAction' => $pilot['lastActivity']['action'] ?? null];
        }
    }
    return $list;
}

/** A turn-based challenge against a rival's saved robot. */
function agency_battle(array $world, array $build, int $pilot, int $slot): array
{
    $row = query('SELECT state FROM ai_pilots WHERE server_id=? AND slot=?', [$world['id'], $slot])->fetchColumn()
        ?: throw new ApiError('Agency rival has not appeared in this world yet. Try again shortly.', 409);
    $rival = from_json($row)['build'];
    $state = Combat::create($build, $pilot, 'regular', 'veteran', supplies_of($build), $rival);
    $state['mode'] = 'agency-rival';
    $state['aiSlot'] = $slot;
    $state['log'][0]['text'] = "Agency challenge: {$state['player']['name']} vs {$state['enemy']['name']}.";
    return $state;
}

function record_agency_result(string $serverId, string $battleId, array $state, string $character): void
{
    $outcome = ['victory' => 'loss', 'defeat' => 'win', 'draw' => 'draw'][$state['outcome']] ?? 'escape';
    query('INSERT IGNORE INTO agency_results(battle_id,server_id,ai_slot,player_character_id,agency_outcome,completed_at) VALUES (?,?,?,?,?,?)',
        [$battleId, $serverId, $state['aiSlot'], $character, $outcome, iso_now()]);
}

function api_agency_rivals(array $user): array
{
    $world = world($user['server_id']);
    if (!$world || !load_save($user['id'], $world['id'])) {
        throw new ApiError('Select a playable world.', 409);
    }
    $pilot = query('SELECT pilot FROM play_context WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetchColumn();
    if ($pilot === false) {
        throw new ApiError('Select your character first.', 409);
    }
    ensure_agency_rivals($world);
    $results = [];
    foreach (query('SELECT ai_slot,agency_outcome,COUNT(*) AS total FROM agency_results WHERE server_id=? GROUP BY ai_slot,agency_outcome', [$world['id']]) as $row) {
        $results[(int) $row['ai_slot']][$row['agency_outcome']] = (int) $row['total'];
    }
    $rows = ai_pilot_rows($world['id']);
    $rivals = [];
    foreach (AGENCY_RIVALS as $i => [$name, $agency, $target]) {
        $slot = AGENCY_START + $i;
        $saved = $rows[$slot] ?? null;
        $record = $results[$slot] ?? [];
        $rivals[] = ['slot' => $slot, 'name' => $name, 'agency' => $agency, 'targetBP' => $target,
            'battlePower' => $saved ? Items::power($saved['build']) : null, 'level' => $saved['build']['progression']['level'] ?? null,
            'wins' => $saved['wins'] ?? 0, 'losses' => $saved['losses'] ?? 0, 'challengeWins' => $record['win'] ?? 0, 'challengeLosses' => $record['loss'] ?? 0,
            'challengeDraws' => $record['draw'] ?? 0, 'challengeEscapes' => $record['escape'] ?? 0,
            'publicCharacterId' => $saved['build']['publicCharacterId'] ?? null, 'ready' => (bool) $saved];
    }
    $build = load_save($user['id'], $world['id'])['builds'][(int) $pilot] ?? null;
    return ['serverId' => $world['id'], 'pilot' => (int) $pilot, 'yourBattlePower' => $build ? Items::power($build) : null, 'rivals' => $rivals];
}
