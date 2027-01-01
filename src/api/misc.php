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
    return ['destination' => "/$destination"];
}

function set_play_context(int $userId, string $serverId, int $pilot, string $destination): void
{
    if (empty(load_save($userId, $serverId)['builds'][$pilot])) {
        throw new ApiError('Create a character before selecting it.', 409);
    }
    query('REPLACE INTO play_context(user_id,server_id,pilot,destination) VALUES (?,?,?,?)', [$userId, $serverId, $pilot, $destination]);
}

/** The real-time arena was replaced by turn combat; the game still asks for its record panel. */
function api_match_history(): array
{
    $tiers = ['regular' => 0, 'elite' => 0, 'enhanced' => 0, 'boss' => 0, 'uber' => 0, 'world' => 0];
    return ['matches' => [], 'record' => ['encounters' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0, 'totalDamage' => 0, 'fastestVictory' => null, 'tierKills' => $tiers, 'updatedAt' => null]];
}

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
