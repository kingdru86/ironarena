<?php
declare(strict_types=1);

function api_builds_get(array $user): array
{
    $world = require_world($user, $_GET['serverId'] ?? null);
    $save = load_save($user['id'], $world['id']);
    if (!$save) {
        return ['builds' => null, 'revision' => 0, 'updatedAt' => null];
    }
    $pilot = $_GET['pilot'] ?? null;
    if ($pilot === null) {
        return $save;
    }
    if (!in_array($pilot, ['0', '1', '2'], true) || empty($save['builds'][(int) $pilot])) {
        throw new ApiError('Select an existing character.', 404);
    }
    return character_payload($save['builds'], (int) $pilot) + ['revision' => $save['revision'], 'updatedAt' => $save['updatedAt']];
}

/**
 * Copies only the fields a player is allowed to edit onto the stored character.
 * Class, level, inventory, supplies and ids always come from the server.
 */
function merge_build(array $stored, mixed $input): array
{
    $bad = fn() => throw new ApiError('Invalid robot build.');
    is_array($input) || $bad();
    if (($input['archetype'] ?? null) !== $stored['archetype']) {
        throw new ApiError('Character class is permanent after creation.', 409);
    }
    $name = $input['name'] ?? null;
    (is_string($name) && mb_strlen($name) >= 1 && mb_strlen($name) <= 18) || $bad();
    $stored['name'] = $name;
    foreach (['chassis', 'head', 'weapon', 'drive'] as $key) {
        in_array($input[$key] ?? null, [0, 1, 2], true) || $bad();
        $stored[$key] = $input[$key];
    }
    foreach (['color', 'accent'] as $key) {
        (is_string($input[$key] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $input[$key])) || $bad();
        $stored[$key] = $input[$key];
    }
    $attributes = [];
    foreach (['strength', 'intelligence', 'willpower', 'dexterity'] as $key) {
        $value = $input['attributes'][$key] ?? null;
        (is_int($value) && $value >= 10 && $value <= 500) || $bad();
        $attributes[$key] = $value;
    }
    if (array_sum($attributes) > 40 + ($stored['progression']['attributeBudget'] ?? 40)) {
        throw new ApiError('Attributes exceed the saved character allocation budget.');
    }
    $stored['attributes'] = $attributes;
    foreach (array_keys($stored['gear']) as $key) {
        in_array($input['gear'][$key] ?? null, [-1, 0, 1, 2], true) || $bad();
        $stored['gear'][$key] = $input['gear'][$key];
    }
    if (in_array($input['combat']['passive'] ?? null, ['assault-calibration', 'reactive-armor', 'evasion-matrix'], true)) {
        $stored['combat']['passive'] = $input['combat']['passive'];
    }
    if (in_array($input['combat']['skill'] ?? null, ['shock-burst', 'repair-pulse', 'phase-drive'], true)) {
        $stored['combat']['skill'] = $input['combat']['skill'];
    }
    if (in_array($input['arena'] ?? null, ['foundry', 'crossfire', 'reactor'], true)) {
        $stored['arena'] = $input['arena'];
    }
    // The chosen bounty opponent, so the next screen fights what was picked.
    $npc = $input['npc'] ?? null;
    if (is_array($npc)
        && in_array($npc['profile'] ?? null, ['sentinel', 'reaper', 'spectre', 'bulwark', 'arclight', 'venom', 'custom'], true)
        && in_array($npc['difficulty'] ?? null, ['rookie', 'veteran', 'elite'], true)) {
        $stored['npc'] = ['profile' => $npc['profile'], 'difficulty' => $npc['difficulty']];
        if (in_array($npc['tier'] ?? null, ['regular', 'elite', 'enhanced', 'boss', 'uber', 'world'], true)) {
            $stored['npc']['tier'] = $npc['tier'];
        }
    }
    // Equipped items decide the visible models.
    Items::syncModels($stored);
    return $stored;
}

function api_builds_put(array $user, array $body): array
{
    $world = require_world($user, $body['serverId'] ?? null);
    return locked($user['id'], function () use ($user, $world, $body) {
        $save = load_save($user['id'], $world['id']) ?? throw new ApiError('Create a character first.', 409);
        if (($body['revision'] ?? null) !== $save['revision']) {
            throw new ApiError('Your robots changed on another device. Load the latest saved version.', 409);
        }
        $builds = $save['builds'];
        $pilot = $body['pilot'] ?? null;
        $input = $body['builds'] ?? null;
        if (!in_array($pilot, [0, 1, 2], true) || empty($builds[$pilot]) || !is_array($input) || count($input) !== 1) {
            throw new ApiError('Select an existing character.', 409);
        }
        $builds[$pilot] = merge_build($builds[$pilot], $input[0] ?? null);
        $revision = store_save($user['id'], $world['id'], $builds);
        return ['revision' => $revision, 'updatedAt' => iso_now(), 'selectedProgression' => $builds[$pilot]['progression']];
    });
}
