<?php
declare(strict_types=1);

/** The newspaper: server bulletins plus the selected character's own record. */

function record_activity(int $userId, string $category, string $title, string $detail, ?string $serverId = null, ?int $pilot = null, ?int $amount = null, ?string $unit = null, ?string $characterId = null): void
{
    query('INSERT INTO activity(id,user_id,server_id,pilot,category,title,detail,amount,unit,character_id,occurred_at) VALUES (?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6))',
        [uuid4(), $userId, $serverId, $pilot, $category, mb_substr($title, 0, 160), mb_substr($detail, 0, 255), $amount, $unit, $characterId]);
}

function record_claim(int $userId, string $serverId, int $pilot, string $character, string $battleId, int $xp, int $credits, ?array $item): void
{
    if ($xp > 0) {
        record_activity($userId, 'xp', 'Experience earned', 'Claimed encounter rewards', $serverId, $pilot, $xp, 'xp', $character);
    }
    record_activity($userId, 'income', 'Battle credits earned', 'Claimed encounter rewards', $serverId, $pilot, $credits, 'silver', $character);
    if ($item) {
        record_activity($userId, 'loot', 'Equipment found', $item['name'] . ' · Level ' . $item['itemLevel'] . ' ' . Items::RARITIES[$item['rarity']], $serverId, $pilot, null, null, $character);
    }
}

function record_item_activity(int $userId, string $serverId, int $pilot, array $build, array $body, array $result): void
{
    $titles = ['buyVendor' => 'Purchased from trader', 'craft' => 'Crafted equipment', 'salvage' => 'Salvaged equipment', 'bankDeposit' => 'Deposited equipment',
        'bankWithdraw' => 'Withdrew equipment', 'sell' => 'Sold equipment', 'discard' => 'Discarded equipment', 'equip' => 'Equipped item',
        'equipOffhand' => 'Equipped offhand weapon', 'unequipOffhand' => 'Unequipped offhand weapon', 'unequip' => 'Unequipped item', 'enhance' => 'Enhanced equipment',
        'endow' => 'Endowed equipment', 'socket' => 'Added socket', 'gem' => 'Changed socketed gem', 'repair' => 'Repaired equipment', 'saveLoadout' => 'Saved loadout',
        'equipLoadout' => 'Equipped loadout', 'deleteLoadout' => 'Deleted loadout', 'rebirth' => 'Robot reborn'];
    $action = $body['action'];
    if (isset($titles[$action])) {
        $category = $action === 'sell' ? 'income' : ($action === 'buyVendor' ? 'economy' : 'equipment');
        record_activity($userId, $category, $titles[$action], $build['name'] . ($result['outcome'] ? " · {$result['outcome']}" : ''), $serverId, $pilot, null, null, $build['publicCharacterId']);
    }
}

function announcements(string $serverId): array
{
    $rows = query('SELECT server_id,title,body,published_at FROM announcements WHERE server_id IS NULL OR server_id=? ORDER BY published_at DESC LIMIT 8', [$serverId])->fetchAll();
    foreach (query('SELECT server_id,title,body,occurred_at FROM wl_events WHERE server_id=? ORDER BY occurred_at DESC LIMIT 8', [$serverId]) as $event) {
        $rows[] = ['server_id' => $event['server_id'], 'title' => $event['title'], 'body' => $event['body'], 'published_at' => str_replace('T', ' ', substr($event['occurred_at'], 0, 19))];
    }
    $rows[] = ['server_id' => null, 'title' => 'Character-specific activity is live', 'body' => 'The newspaper separates official server updates from the selected character’s battle outcomes and recorded credit changes.', 'published_at' => '2026-11-03 20:10:00'];
    $rows[] = ['server_id' => null, 'title' => 'Three world modes are available', 'body' => 'Season runs for eight months at standard rates, Blitz runs for five months at 4.5× XP and credits, and Eternal keeps progress permanently.', 'published_at' => '2026-11-03 19:00:00'];
    usort($rows, fn($a, $b) => strcmp($b['published_at'], $a['published_at']));
    return array_slice($rows, 0, 8);
}

/** @return array{events:array,fightCount:int,income:int} */
function news_activity(int $userId, string $serverId, int $pilot, string $character, string $serverName): array
{
    $events = query("SELECT category,title,detail,amount,unit,occurred_at FROM activity WHERE user_id=? AND server_id=? AND pilot=? AND character_id=?
        AND category IN ('xp','loot','income','economy') AND (category='loot' OR amount IS NOT NULL) ORDER BY occurred_at DESC LIMIT 30", [$userId, $serverId, $pilot, $character])->fetchAll();
    $income = 0;
    foreach ($events as $event) {
        if ($event['category'] === 'income' || $event['category'] === 'economy') {
            $income += (int) $event['amount'];
        }
    }
    $fights = query("SELECT state,updated_at FROM battles WHERE user_id=? AND server_id=? AND pilot=? AND character_id=? AND status='finished' ORDER BY updated_at DESC LIMIT 20", [$userId, $serverId, $pilot, $character])->fetchAll();
    foreach ($fights as $row) {
        $state = from_json($row['state']);
        $me = $state['player']['name'];
        $foe = $state['enemy']['name'];
        $title = ['victory' => "$me defeated $foe", 'defeat' => "$me was defeated by $foe", 'draw' => "$me and $foe drew", 'escaped' => "$me escaped $foe"][$state['outcome']] ?? null;
        if ($title) {
            $events[] = ['category' => 'fight', 'title' => $title, 'detail' => strtoupper($serverName) . ' · ' . strtoupper($state['regionName'] ?? 'ARENA') . ' · ' . strtoupper($state['tier']), 'amount' => null, 'unit' => null, 'occurred_at' => $row['updated_at']];
        }
    }
    $matches = query('SELECT summary,created_at,loot_claimed_at FROM match_history WHERE user_id=? AND server_id=? AND pilot=? ORDER BY created_at DESC LIMIT 20', [$userId, $serverId, $pilot])->fetchAll();
    $fightCount = count($fights);
    foreach ($matches as $row) {
        $m = from_json($row['summary']);
        if (($m['characterId'] ?? null) !== $character) {
            continue;
        }
        [$first, $second] = [$m['robots'][0]['name'], $m['robots'][1]['name']];
        $title = [-1 => "$first and $second drew", 0 => "$first defeated $second", 1 => "$second defeated $first"][$m['winner']];
        $detail = strtoupper($serverName) . ' · ' . strtoupper($m['mode']) . (isset($m['enemyTier']) ? ' · ' . strtoupper($m['enemyTier']) : '')
            . " · {$m['score'][0]}–{$m['score'][1]}" . ($row['loot_claimed_at'] ? ' · Loot claimed' : '');
        $events[] = ['category' => 'fight', 'title' => $title, 'detail' => $detail, 'amount' => null, 'unit' => null, 'occurred_at' => str_replace('T', ' ', substr($row['created_at'], 0, 19))];
        $fightCount++;
    }
    usort($events, fn($a, $b) => strcmp($b['occurred_at'], $a['occurred_at']));
    return ['events' => array_slice($events, 0, 20), 'fightCount' => $fightCount, 'income' => $income];
}
