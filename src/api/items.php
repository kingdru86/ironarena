<?php
declare(strict_types=1);

/** Equipment, vault, trader and loadout actions. Every change happens on the server's copy. */
function api_items(array $user, array $body): array
{
    $world = require_world($user, $body['serverId'] ?? null);
    $pilot = $body['pilot'] ?? null;
    if (!in_array($pilot, [0, 1, 2], true) || !is_int($body['revision'] ?? null)) {
        throw new ApiError('Invalid save version or character.');
    }
    return locked($user['id'], function () use ($user, $world, $body, $pilot) {
        $save = load_save($user['id'], $world['id']) ?? throw new ApiError('Load your robots before managing gear.', 404);
        if ($save['revision'] !== $body['revision']) {
            throw new ApiError('Your save changed on another device. Reload the cloud version.', 409);
        }
        $builds = $save['builds'];
        if (empty($builds[$pilot]['inventoryV2'])) {
            throw new ApiError('Select an existing character.', 409);
        }
        $result = ($body['action'] ?? null) === 'claim'
            ? claim_match($user, $world, $builds, $pilot, $body)
            : apply_item_action($builds, $pilot, $body);
        $revision = store_save($user['id'], $world['id'], $builds);
        record_item_activity($user['id'], $world['id'], $pilot, $builds[$pilot], $body, $result);
        $view = ($body['selectedOnly'] ?? false) === true ? character_payload($builds, $pilot) : ['builds' => $builds];
        return $view + $result + ['revision' => $revision, 'updatedAt' => iso_now()];
    });
}

function require_confirmation(array $body): void
{
    if (($body['confirmed'] ?? false) !== true) {
        throw new ApiError('Review and confirm this action first.');
    }
}

function apply_item_action(array &$builds, int $pilot, array $body): array
{
    $action = is_string($body['action'] ?? null) ? $body['action'] : '';
    $bank = bank_index($builds);
    $build = &$builds[$pilot];
    $inv = &$build['inventoryV2'];
    $itemId = is_string($body['itemId'] ?? null) && strlen($body['itemId']) <= 80 ? $body['itemId'] : '';
    $out = ['itemId' => $itemId ?: null, 'outcome' => null];
    $equippedNow = fn() => in_array($itemId, $inv['equipped'], true) || ($inv['offhandWeaponId'] ?? null) === $itemId;
    $without = fn(array $list) => array_values(array_filter($list, fn($i) => $i['id'] !== $itemId));

    switch ($action) {
        case 'init':
        case 'prune':
            if ($action === 'init') {
                foreach (array_keys($builds) as $i) {
                    if ($builds[$i]) {
                        Items::backfillStarterKit($builds[$i], 'uuid4');
                    }
                }
            }
            $inv['prunedStatic'] = true;
            Items::ensureStackItems($builds);
            $builds[$bank]['inventoryV2']['stash'] ??= [];
            break;
        case 'consume':
            $type = $body['consumable'] ?? null;
            if (!in_array($type, ['repair', 'energy'], true)) {
                throw new ApiError('Select a repair kit or energy cell.');
            }
            $count = Items::stackCount($inv, $type);
            if ($count < 1) {
                throw new ApiError('No supplies of this type remain.', 409);
            }
            Items::setSupply($build, $type, $count - 1);
            $out['outcome'] = 'consumed';
            break;
        case 'rebirth':
            Items::rebirth($build, uuid4());
            $out['outcome'] = 'reborn';
            break;
        case 'buyVendor':
            require_confirmation($body);
            [, $out['itemId']] = Items::vendorPurchase($build, (string) ($body['stockId'] ?? ''));
            $out['outcome'] = 'purchased';
            break;
        case 'craft':
            require_confirmation($body);
            [$item, $cost] = Items::craft($builds, $pilot, $bank, $body, 'secure_random');
            $out = ['itemId' => $item['id'], 'outcome' => 'crafted', 'materialsSpent' => ['scrap' => $cost]];
            break;
        case 'bankDeposit':
            $stash = $builds[$bank]['inventoryV2']['stash'] ?? [];
            $item = Items::findItem($build, $itemId) ?? throw new ApiError('Item not in your backpack.', 404);
            if ($equippedNow()) {
                throw new ApiError('Unequip the item before banking it.');
            }
            if (Items::inLoadout($inv, $itemId)) {
                throw new ApiError('Remove the item from saved loadouts before banking it.');
            }
            if (count($stash) >= Items::VAULT) {
                throw new ApiError('Bank is full (60 items).');
            }
            $inv['items'] = $without($inv['items']);
            $stash[] = $item;
            $builds[$bank]['inventoryV2']['stash'] = $stash;
            $out['outcome'] = 'banked';
            break;
        case 'bankWithdraw':
            $stash = $builds[$bank]['inventoryV2']['stash'] ?? [];
            $found = array_values(array_filter($stash, fn($i) => $i['id'] === $itemId));
            if (!$found) {
                throw new ApiError('Item not in the bank.', 404);
            }
            if (count($inv['items']) >= Items::BACKPACK) {
                throw new ApiError('Backpack is full (30 items).');
            }
            $builds[$bank]['inventoryV2']['stash'] = $without($stash);
            $inv['items'][] = $found[0];
            $out['outcome'] = 'withdrawn';
            break;
        case 'saveLoadout':
            $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
            if ($name === '' || mb_strlen($name) > 24) {
                throw new ApiError('Loadout name must be 1–24 characters.');
            }
            $loadouts = $inv['loadouts'] ?? [];
            $index = count($loadouts);
            foreach ($loadouts as $i => $loadout) {
                if (mb_strtolower($loadout['name']) === mb_strtolower($name)) {
                    $index = $i;
                }
            }
            if ($index >= 5) {
                throw new ApiError('Maximum of five saved loadouts.');
            }
            $loadouts[$index] = ['name' => $name, 'equipped' => $inv['equipped']]
                + (empty($inv['offhandWeaponId']) ? [] : ['offhandWeaponId' => $inv['offhandWeaponId']]);
            $inv['loadouts'] = $loadouts;
            $out['outcome'] = 'loadout-saved';
            break;
        case 'equipLoadout':
        case 'deleteLoadout':
            $index = $body['loadoutIndex'] ?? null;
            if (!is_int($index) || !isset($inv['loadouts'][$index])) {
                throw new ApiError('Loadout not found.', 404);
            }
            if ($action === 'deleteLoadout') {
                array_splice($inv['loadouts'], $index, 1);
                $out['outcome'] = 'loadout-deleted';
                break;
            }
            $loadout = $inv['loadouts'][$index];
            $inv['equipped'] = [];
            unset($inv['offhandWeaponId']);
            // Equip one at a time so class and Crafted Mythic limits are enforced.
            foreach ($loadout['equipped'] as $slot => $id) {
                if ((Items::findItem($build, $id)['slot'] ?? null) !== $slot) {
                    throw new ApiError('This loadout contains missing equipment.');
                }
                Items::equipItem($build, $id);
            }
            if (!empty($loadout['offhandWeaponId'])) {
                Items::equipOffhand($build, $loadout['offhandWeaponId']);
            }
            Items::syncModels($build);
            $out['outcome'] = 'loadout-equipped';
            break;
        case 'found':
            throw new ApiError('Equipment is earned from completed battles.', 422);
        default:
            $index = null;
            foreach ($inv['items'] as $i => $item) {
                if ($item['id'] === $itemId) {
                    $index = $i;
                }
            }
            if ($index === null) {
                throw new ApiError('Item not found.', 404);
            }
            if ($action === 'equip') {
                Items::equipItem($build, $itemId);
            } elseif ($action === 'equipOffhand') {
                Items::equipOffhand($build, $itemId);
                $out['outcome'] = 'offhand-equipped';
            } elseif ($action === 'unequipOffhand') {
                if (($inv['offhandWeaponId'] ?? null) !== $itemId) {
                    throw new ApiError('This weapon is not equipped in the off hand.');
                }
                unset($inv['offhandWeaponId']);
                $out['outcome'] = 'offhand-unequipped';
            } elseif ($action === 'unequip') {
                Items::removeItem($build, $itemId);
            } elseif ($action === 'salvage') {
                require_confirmation($body);
                $out['materialsEarned'] = ['scrap' => Items::salvage($builds, $pilot, $bank, $itemId)];
                $out['outcome'] = 'salvaged';
            } elseif ($action === 'sell' || $action === 'discard') {
                require_confirmation($body);
                if ($equippedNow()) {
                    throw new ApiError('Unequip or replace this item before removing it.');
                }
                if (Items::inLoadout($inv, $itemId)) {
                    throw new ApiError('Remove this item from saved loadouts before removing it.');
                }
                if ($action === 'sell') {
                    $value = Items::vendorSellValue($inv['items'][$index]) ?? throw new ApiError('Sell value is awaiting balance values.', 422);
                    $inv['silver'] = ($inv['silver'] ?? 0) + $value;
                }
                $inv['items'] = $without($inv['items']);
                $out['outcome'] = $action === 'sell' ? 'sold' : 'discarded';
            } else {
                $out['outcome'] = Items::modify($inv['items'][$index], $action, [
                    'socket' => $body['socket'] ?? null, 'type' => $body['gemType'] ?? null, 'rank' => $body['gemRank'] ?? null,
                ]);
            }
    }
    return $out;
}
