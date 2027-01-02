<?php
declare(strict_types=1);

const DESTINATIONS = ['newspaper', 'faq', 'text-arena', 'garage', 'explore', 'blacksmith', 'gems', 'shop', 'bank', 'bounties', 'arena', 'arena-hub', 'training', 'appearance', 'records', 'power', 'rebirth', 'field-manual', 'help'];

function api_play_context(array $user, array $body): array
{
    $world = require_world($user, $body['serverId'] ?? null);
    $pilot = $body['pilot'] ?? null;
    $destination = $body['destination'] ?? null;
    if (!in_array($pilot, [0, 1, 2], true) || !in_array($destination, DESTINATIONS, true)) {
        throw new ApiError('Choose a valid character and destination.');
    }
    set_play_context($user['id'], $world['id'], $pilot, $destination);
    if ($destination === 'shop' || $destination === 'blacksmith') {
        $character = load_save($user['id'], $world['id'])['builds'][$pilot]['publicCharacterId'];
        query('INSERT IGNORE INTO first_steps_visits(user_id,server_id,character_id) VALUES (?,?,?)', [$user['id'], $world['id'], $character]);
    }
    return ['destination' => "/$destination"];
}

/** Progress through the new-player path, read from what the character has actually done. */
function api_first_steps(array $user): array
{
    $world = require_world($user);
    $pilot = query('SELECT pilot FROM play_context WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetchColumn();
    $build = $pilot === false ? null : (load_save($user['id'], $world['id'])['builds'][(int) $pilot] ?? null);
    if (!$build || ($build['progression']['level'] ?? 1) > 10) {
        return ['show' => false];
    }
    $key = [$user['id'], $world['id'], $build['publicCharacterId']];
    $inventory = $build['inventoryV2'] ?? ['items' => [], 'equipped' => []];
    $worn = array_filter($inventory['equipped'] ?? []);
    $loot = array_filter($inventory['items'], fn($i) => in_array($i['id'], $worn, true) && !str_starts_with($i['description'] ?? '', 'Level 1 '));
    $steps = [
        ['label' => 'Create your robot', 'done' => true, 'url' => '/characters'],
        ['label' => 'Scan Rustbelt Outskirts until you find a site', 'url' => '/wastelands',
            'done' => (bool) query('SELECT 1 FROM wl_player_discoveries WHERE user_id=? AND server_id=? LIMIT 1', [$user['id'], $world['id']])->fetchColumn()],
        ['label' => 'Win your first fight', 'done' => !empty($build['progression']['lifetimeXp']), 'url' => '/arena'],
        ['label' => 'Equip a piece of loot', 'done' => (bool) $loot, 'url' => '/garage'],
        ['label' => 'Spend a stat point', 'done' => array_sum($build['attributes'] ?? []) > 40, 'url' => '/training'],
        ['label' => 'Visit the trader or the Forge', 'url' => '/shop',
            'done' => (bool) query('SELECT 1 FROM first_steps_visits WHERE user_id=? AND server_id=? AND character_id=?', $key)->fetchColumn()],
    ];
    $done = count(array_filter($steps, fn($s) => $s['done']));
    return ['show' => $done < count($steps), 'character' => $build['publicCharacterId'], 'done' => $done, 'steps' => $steps];
}

function set_play_context(int $userId, string $serverId, int $pilot, string $destination): void
{
    if (empty(load_save($userId, $serverId)['builds'][$pilot])) {
        throw new ApiError('Create a character before selecting it.', 409);
    }
    query('REPLACE INTO play_context(user_id,server_id,pilot,destination) VALUES (?,?,?,?)', [$userId, $serverId, $pilot, $destination]);
}

/** The real-time arena was replaced by turn combat; the game still asks for its record panel. */

function api_session(bool $active): array
{
    if ($active) {
        $_SESSION['seen'] = time();
    }
    return ['expiresAt' => ($_SESSION['seen'] + IDLE_SECONDS) * 1000, 'serverNow' => time() * 1000];
}

function api_logout(): array
{
    sign_out();
    return ['ok' => true];
}

function api_server(array $user, array $body): array
{
    $world = world(is_string($body['serverId'] ?? null) ? $body['serverId'] : null) ?? throw new ApiError('Choose an available server.');
    if ($world['id'] !== $user['server_id']) {
        query('UPDATE users SET server_id=? WHERE id=?', [$world['id'], $user['id']]);
        record_activity($user['id'], 'account', 'Server selected', "{$user['callsign']} joined {$world['name']} · Server {$world['number']}", $world['id']);
    }
    return ['serverId' => $world['id']];
}

function api_character_create(array $user, array $body): array
{
    $world = require_world($user, $body['serverId'] ?? null);
    $slot = filter_var($body['slot'] ?? null, FILTER_VALIDATE_INT);
    $text = fn(string $key) => is_string($body[$key] ?? null) ? $body[$key] : '';
    create_character($user['id'], $world['id'], $slot === false ? -1 : $slot, $text('name'), $text('classId'), $text('color'), $text('accent'));
    return ['ok' => true];
}

function api_character_delete(array $user, array $body): array
{
    $world = require_world($user, $body['serverId'] ?? null);
    $pilot = $body['pilot'] ?? null;
    if (!in_array($pilot, [0, 1, 2], true) || !is_string($body['name'] ?? null)) {
        throw new ApiError('Choose a character and confirm its name.');
    }
    if (($body['revision'] ?? null) !== (load_save($user['id'], $world['id'])['revision'] ?? null)) {
        throw new ApiError('Roster changed. Reload character select.', 409);
    }
    delete_character($user['id'], $world['id'], $pilot, $body['name']);
    return ['deletedSlot' => $pilot];
}
