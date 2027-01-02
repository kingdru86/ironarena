<?php
declare(strict_types=1);

const ADMIN_TOOLS = [
    'bank-logs' => ['BANK TRANSFER LOGS', 'activity', 'Inspect vault and transfer history when supported by the event ledger.', '/admin/activity', 'Open recorded player activity', ['Implement bank-specific transaction search and retention rules.', 'Show precise world and character scope and amounts, preserving private account data.']],
    'system-events' => ['SYSTEM EVENTS', 'activity', 'Inspect server health, job errors and background maintenance history.', '/admin/activity', 'Open existing activity and audit logs', ['Add save, migration and web request failure events.']],
    'user-inventory' => ['USER INVENTORY', 'users', 'Inspect and eventually correct the player and AI inventories.', '/admin/users', 'Find a player or AI pilot', ['Choose a specific world and robot first.', 'Read real saved backpacks, equipment, materials and vault state.', 'Enable edited inventory only with revision checks, equipment validation and audited corrections.']],
    'user-stats' => ['PLAYER STATS & EQUIPMENT', 'users', 'Edit progression, attributes and equipment with BP recalculation.', '/admin/users', 'Find a player or AI pilot', ['Choose the account, world and character.', 'Validate class, level, rebirth, stat budget and item ownership.', 'Recalculate Battle Power and refresh current HOF rankings after an audited save.']],
    'ai-behavior' => ['AI BEHAVIOR', 'users', 'Customize the autonomous pilots through sliders and bounded rules.', '/admin/users?type=ai', 'Open AI bot directory', ['Configure each AI independently by world.', 'Add aggression, ambition, risk, activity and economy sliders, plus saved presets.', 'Validate structured instructions and coordinate writes with the AI tick scheduler.']],
    'item-create' => ['CREATE ITEM', 'items', 'Create validated item templates and equipment.', '/admin/items', 'Open existing item operations', ['Use the shared item generator and equipment schema.', 'Validate rarity, affixes, gems, class restrictions, capacity and unique item IDs.', 'Create templates separately from player item grants; audit all transfers.']],
    'item-edit' => ['EDIT ITEM', 'items', 'Modify item templates and specific owned item instances.', '/admin/items', 'Open existing item operations', ['Find the template or owned item.', 'Use safe revision and ownership checks when editing a saved inventory.', 'Revalidate equips and Battle Power before applying changes.']],
    'item-types' => ['ITEM TYPES & RARITIES', 'items', 'Manage rarity, affix and item-category rules.', '/admin/items', 'Open item operations', ['Expose current item-engine definitions as read-only data first.', 'Introduce typed overrides with simulation and rollback before any balance change.']],
    'enemies' => ['ENEMIES & BOSSES', 'servers', 'Manage PvE enemy templates and future world bosses.', '/admin/wastelands', 'Open Wastelands management', ['List actual supported enemy tiers and region encounters.', 'Safely adjust encounter weights, abilities and difficulty with tests.', 'World-boss design is not yet live and must remain explicitly separate.']],
    'shops' => ['SHOPS & STOCK', 'items', 'Manage supported NPC inventory, vendor values and market stock.', '/admin/items', 'Open item operations', ['Start with NPC vendor definitions that already exist.', 'Add safe price and stock edits with consistent world-based economic scaling.', 'Player-to-player markets remain a separate future system.']],
    'round-control' => ['ROUND CONTROL', 'settings', 'Schedule and inspect Seasonal and Blitz round transitions.', '/admin/settings', 'Open system settings', ['Add a dry run that reports what a rollover would archive.']],
];

const ITEM_SLOT_LABELS = ['head' => 'Head', 'chassis' => 'Chest armor', 'shoulders' => 'Shoulders', 'arms' => 'Arms', 'hands' => 'Hands', 'legs' => 'Legs', 'drive' => 'Feet / drive', 'reactor' => 'Reactor', 'module' => 'Utility module', 'weapon' => 'Weapon'];
const ITEM_RECIPE_NAMES = ['common-equipment' => 'Common equipment', 'uncommon-equipment' => 'Uncommon equipment', 'rare-equipment' => 'Rare equipment'];

/** What each page needs. "owner" pages manage staff themselves. */
const ADMIN_PAGE_PERMISSIONS = [
    '/admin' => 'staff', '/admin/users' => 'players.view', '/admin/users/character' => 'players.view', '/admin/announcements' => 'announcements.manage',
    '/admin/activity' => 'logs.view', '/admin/items' => 'items.manage', '/admin/hall-of-fame' => 'hall.manage', '/admin/settings' => 'worlds.view',
    '/admin/wastelands' => 'wastelands.manage', '/admin/staff' => 'owner', '/admin/staff/create' => 'owner', '/admin/staff/manage' => 'owner',
    '/admin/tools/bank-logs' => 'logs.view', '/admin/tools/system-events' => 'logs.view', '/admin/tools/staff-roles' => 'owner', '/admin/tools/staff-access' => 'owner',
    '/admin/tools/user-inventory' => 'players.view', '/admin/tools/user-stats' => 'players.view', '/admin/tools/ai-behavior' => 'ai.view',
    '/admin/tools/item-create' => 'items.manage', '/admin/tools/item-edit' => 'items.manage', '/admin/tools/item-types' => 'items.manage',
    '/admin/tools/shops' => 'items.manage', '/admin/tools/enemies' => 'worlds.view', '/admin/tools/round-control' => 'worlds.view',
];

function admin_allows(array $user, string $path): bool
{
    $route = (string) parse_url($path, PHP_URL_PATH);
    // The AI tab of the user directory has its own permission.
    $needed = $route === '/admin/users' && str_contains($path, 'type=ai') ? 'ai.view' : (ADMIN_PAGE_PERMISSIONS[$route] ?? null);
    return match ($needed) {
        null => true,
        'staff' => is_staff($user),
        'owner' => is_admin($user),
        default => can($user, $needed),
    };
}

/** Renders every /admin page. Returns false when the path is not an admin page. */
function admin_page(string $path, array $user): bool
{
    $title = 'IRONCLAD — Robot Arena';
    if (isset(ADMIN_PAGE_PERMISSIONS[$path]) && !admin_allows($user, $path === '/admin/users' && ($_GET['type'] ?? null) === 'ai' ? "$path?type=ai" : $path)) {
        http_response_code(403);
        notice_page('ACCESS DENIED', 'Your staff rank does not include this page.', '/admin', 'RETURN TO ADMINISTRATION');
        return true;
    }
    if ($path === '/admin/tools/staff-roles' || $path === '/admin/tools/staff-access') {
        redirect($path === '/admin/tools/staff-access' ? '/admin/staff/manage' : '/admin/staff');
    }
    $text = fn(string $key, int $max = 64) => admin_query_text($_GET[$key] ?? '', $max);
    $worlds = worlds();
    $worldParam = fn(string $key) => world($text($key, 40)) ? $text($key, 40) : '';
    $base = ['title' => $title, 'css' => 'admin', 'script' => 'admin', 'worlds' => $worlds, 'status' => admin_status(), 'user' => $user,
        'active' => 'index', 'header' => null, 'cards' => [], 'staff' => staff_of($user)];
    $module = fn(string $view, string $active, string $eyebrow, string $h1, string $accent, string $description, array $cards, array $data = []) =>
        page('admin', $data + ['section' => $view, 'active' => $active, 'header' => compact('eyebrow', 'h1', 'accent', 'description'), 'cards' => $cards] + $base);

    switch ($path) {
        case '/admin':
            page('admin', ['section' => 'index'] + $base);
            return true;
        case '/admin/users':
            $type = ($_GET['type'] ?? null) === 'ai' ? 'ai' : 'players';
            $data = ['type' => $type, 'query' => $text('q'), 'world' => $worldParam('world'), 'createMode' => ($_GET['create'] ?? null) === '1',
                'newType' => ($_GET['newType'] ?? null) === 'ai' ? 'ai' : 'player', 'directory' => null, 'selected' => null, 'notes' => []];
            if ($type === 'ai') {
                $data['directory'] = admin_search_ai($data['query'], $_GET['page'] ?? 1, $data['world']);
                foreach ($data['directory']['users'] as $pilot) {
                    if ($pilot['id'] === $text('ai', 60)) {
                        $data['selected'] = $pilot;
                    }
                }
            } else {
                $data['directory'] = admin_search_users($data['query'], $_GET['page'] ?? 1);
                $wanted = (int) $text('user', 20);
                if ($wanted && ($row = query('SELECT * FROM users WHERE id=?', [$wanted])->fetch())) {
                    $data['selected'] = admin_user_summary($row);
                    $data['notes'] = can($user, 'players.notes') ? admin_notes($wanted) : [];
                    $data['suspension'] = suspension($wanted);
                }
            }
            $module('users', 'users', 'USERS', 'USER', 'MANAGEMENT.', 'Manage players and AI pilots from one MCCodes-inspired directory, styled for Ironclad. Character changes require audited server-side actions.', [
                ['02.1', 'User Directory', 'Browse players or AI pilots, 25 records per page.', 'LIVE'], ['02.2', 'Character Details', 'Inspect saved player and AI progression with world context.', 'LIVE'],
                ['02.3', 'Account Notes', 'Read and write existing audited player support notes.', 'LIVE'], ['02.4', 'Advanced Editing', 'Validated player, AI behavior, equipment and attribute editing.', 'PLANNED']], $data);
            return true;
        case '/admin/users/character':
            $record = admin_character((int) $text('user', 20), $text('world', 40), (int) $text('slot', 2));
            if (!$record) {
                return false;
            }
            $module('character', 'users', 'CHARACTER EDITOR', 'EDIT', 'CHARACTER.', 'Change one saved robot. Every change needs a reason and is written to the audit log and the player’s activity record.', [], ['record' => $record]);
            return true;
        case '/admin/staff':
            $module('staff_ranks', 'staff', 'STAFF', 'STAFF', 'RANKS.', 'Choose what each rank may do. Ranks start with no permissions. Owner accounts always have all of them and cannot be changed here.', [], ['ranks' => staff_ranks()]);
            return true;
        case '/admin/staff/create':
            $module('staff_create', 'staff', 'STAFF', 'CREATE', 'RANK.', 'Add a custom rank, then choose its permissions.', []);
            return true;
        case '/admin/staff/manage':
            $module('staff_manage', 'staff', 'STAFF', 'MANAGE', 'STAFF.', 'Give a rank to an existing account, change it or take it away.', [],
                ['ranks' => staff_ranks(), 'members' => staff_members()]);
            return true;
        case '/admin/announcements':
            $module('announcements', 'announcements', 'ANNOUNCEMENTS', 'NEWS', 'DESK.', 'Publish official updates to every world or to one active server. Recent notices appear beside each character’s private activity in the newspaper.', [],
                ['announcements' => admin_announcements()]);
            return true;
        case '/admin/activity':
            $category = in_array($_GET['category'] ?? null, ACTIVITY_CATEGORIES, true) ? $_GET['category'] : '';
            $action = in_array($_GET['auditAction'] ?? null, AUDIT_ACTIONS, true) ? $_GET['auditAction'] : '';
            $module('activity', 'activity', 'ACTIVITY', 'ACTIVITY', 'LOGS.', 'Inspect bounded player-account, equipment, and income events already recorded by the game. Administrative and system audit storage remains planned.', [
                ['05.1', 'Player Activity', 'Filter the existing player activity ledger by account, category, and world.', 'LIVE'], ['05.2', 'Administrator Audit', 'Track supported server, announcement, and controlled item actions by operator.', 'LIVE'],
                ['05.3', 'System Events', 'Review storage, migration, and server health events.', 'PLANNED']], [
                'query' => $text('q'), 'category' => $category, 'world' => $worldParam('world'), 'auditQuery' => $text('auditQuery'), 'auditAction' => $action,
                'entries' => admin_activity($text('q'), $category, $worldParam('world')), 'audit' => admin_audit_entries($text('auditQuery'), $action), 'worldNames' => all_world_names()]);
            return true;
        case '/admin/items':
            $target = admin_target($user);
            $module('items', 'items', 'ITEMS', 'ITEM', 'MANAGEMENT.', 'Inspect equipment rules and grant one controlled Common test item to your selected character.', [
                ['03.1', 'Equipment Catalog', 'Manage equipment templates and their allowed slots.', 'PLANNED'], ['03.2', 'Affixes & Gems', 'Maintain affix pools, Greater Affix eligibility, sockets, and gem ranks.', 'PLANNED'],
                ['03.3', 'Sets & Mythics', 'Configure set membership, unique abilities, and Mythic origins.', 'PLANNED']], [
                'serverName' => $target['world']['name'] ?? null, 'slot' => isset($target['pilot']) ? $target['pilot'] + 1 : null]);
            return true;
        case '/admin/hall-of-fame':
            $module('hall', 'hall-of-fame', 'HALL OF FAME', 'RANKING', 'OPERATIONS.', 'Monitor and reconcile the server-owned Battle Power ranking projection without exposing private character saves.', [
                ['08.1', 'Active Rankings', 'Public Seasonal, Blitz, and Eternal Battle Power leaderboards.', 'LIVE'], ['08.2', 'Projection Reconciliation', 'Safely index existing and legacy character saves in bounded batches.', 'READY'],
                ['08.3', 'Historical Archives', 'Finalize round snapshots and browse completed Seasonal and Blitz rankings.', 'LIVE']]);
            return true;
        case '/admin/settings':
            $module('settings', 'settings', 'SETTINGS', 'SYSTEM', 'SETTINGS.', 'Current world configuration, account policies and access to related operational modules.', [
                ['06.1', 'World Configuration', 'Current Seasonal, Blitz and Eternal settings from the live registry.', 'LIVE DATA'], ['06.2', 'Access & Roles', 'Current role and authentication boundaries.', 'READ ONLY'],
                ['06.3', 'Round Control', 'Inspect cycle dates before adding audited schedule controls.', 'VIEW']]);
            return true;
        case '/admin/wastelands':
            $module('wastelands', 'servers', 'WASTELANDS', 'WORLD', 'DISCOVERIES.', 'Create hidden locations as drafts, configure their discovery chances, and publish them independently in each server. First discoveries are permanently recorded.', []);
            return true;
    }

    $slug = str_starts_with($path, '/admin/tools/') ? substr($path, 13) : '';
    if (!isset(ADMIN_TOOLS[$slug])) {
        return false;
    }
    [$name, $active, $description, $destination, $destinationLabel, $steps] = ADMIN_TOOLS[$slug];
    [$first, $rest] = explode(' ', $name, 2) + [1 => 'MANAGEMENT'];
    $query = $text('q');
    $world = $worldParam('world');
    $cards = [
        ['DATA', 'Live module foundation', 'Read-only real data, filters and links to existing operational tools.', 'READ ONLY'],
        ['NEXT', 'Editing controls', 'Validated, permission-scoped writes will be enabled after backend and gameplay checks.', 'PLANNED']];
    if ($slug === 'round-control') {
        $cards = [['DATA', 'World rounds', 'The active round and end date of each world.', 'LIVE DATA'], ['EDIT', 'End date', 'Owner-only, confirmed and written to the audit log.', 'LIVE']];
    } elseif ($slug === 'system-events') {
        $cards = [['DATA', 'Server history', 'Round changes and scheduled job failures.', 'LIVE DATA']];
    }
    $module('tool', $active, 'ADMIN TOOL', $first, $rest, $description, $cards, [
        'slug' => $slug, 'toolName' => $name, 'destination' => $destination, 'destinationLabel' => $destinationLabel, 'steps' => $steps,
        'query' => $query, 'world' => $world, 'data' => admin_tool_data($slug, $query, $world)]);
    return true;
}

/** Read-only records behind the /admin/tools pages. */
function admin_tool_data(string $slug, string $query, string $worldId): array
{
    $worlds = worlds();
    $row = fn(string $id, string $name, string $detail, string $metric, ?string $extra = null, ?string $link = null) => compact('id', 'name', 'detail', 'metric', 'extra', 'link');
    $result = fn(array $rows, string $source, string $note, array $details = [], ?int $total = null) => ['rows' => $rows, 'total' => $total ?? count($rows), 'source' => $source, 'note' => $note, 'details' => $details];
    $defs = Items::definitions();

    if ($slug === 'system-events') {
        $names = all_world_names();
        $rows = array_map(fn($e) => $row(strtoupper($e['kind']), $e['message'], $names[$e['world_id']] ?? 'All worlds', $e['occurred_at'] . ' UTC'),
            query('SELECT * FROM system_events ORDER BY id DESC LIMIT 100')->fetchAll());
        $last = query("SELECT value FROM meta WHERE name='cron_last'")->fetchColumn();
        return $result($rows, 'Server job history', 'Round changes and scheduled job failures from the last 90 days. A repeating failure is listed once an hour.',
            ['Last scheduled run' => $last ?: 'Not run yet']);
    }
    if ($slug === 'round-control') {
        $status = admin_status();
        $online = array_column($status['servers'], 'playersOnline', 'id');
        $rows = array_map(fn($w) => $row($w['id'], $w['name'], "ONLINE / OPEN · ROUND {$w['round_no']}",
            $w['mode'] === 'eternal' ? 'PERMANENT' : ($w['ends_at'] ? date('n/j/Y', strtotime($w['ends_at'] . ' UTC')) : 'UNSCHEDULED'),
            "{$w['rate']}× rewards · " . ($w['months'] ?? 'No') . " months · " . ($online[$w['id']] ?? 0) . ' players online'), $worlds);
        return $result($rows, 'Active world registry and monitored status',
            'When a Seasonal or Blitz round reaches its end date, the scheduler archives it and starts a fresh one. Only an owner can move that date. Eternal never resets.');
    }
    if (in_array($slug, ['item-create', 'item-edit', 'item-types'], true)) {
        $rarities = array_map(fn($i, $name) => $row((string) $i, $name, "Equipment rarity tier $i", ($i + 1) . ' base BP', 'Item generation available through game item engine'), array_keys(Items::RARITIES), Items::RARITIES);
        $slots = array_map(fn($id, $label) => $row($id, $label, 'Equipment slot', 'ACTIVE', 'Requires validated character inventory when editing'), array_keys(ITEM_SLOT_LABELS), ITEM_SLOT_LABELS);
        $recipes = array_map(fn($id) => $row($id, $id, 'Registered crafting recipe', 'DEFINED'), array_keys($defs['recipes']));
        return $result($slug === 'item-types' ? array_merge($rarities, $slots) : array_merge($slots, $recipes), 'Current live item engine definitions',
            'This page reads actual item categories and recipes. Existing controlled item grants are on Item Operations. Creating or changing item records needs a validated, audited write API.',
            ['Rarity tiers' => (string) count($rarities), 'Equipment slots' => (string) count($slots), 'Registered recipes' => (string) count($recipes)]);
    }
    if ($slug === 'enemies') {
        $rows = array_map(fn($id, $rule) => $row($id, strtoupper($id), 'Current reward-tier definition', "{$rule[0]}× XP · {$rule[1]}× credits", 'Encounter design is managed separately from future world bosses'), array_keys($defs['rewards']), $defs['rewards']);
        return $result($rows, 'Combat reward tiers', 'Current PvE reward tiers, not a list of future world bosses.');
    }
    if ($slug === 'shops') {
        $rows = [];
        foreach ($defs['stacks'] as $id => $entry) {
            $rows[] = $row($id, $entry['name'], $entry['description'], strtoupper($entry['category']), "Stack limit: {$entry['maxStack']}");
        }
        foreach ($defs['recipes'] as $id => [$rarity, $scrap]) {
            $rows[] = $row("recipe-$id", $id, 'Current crafting definition', "$scrap scrap", 'This is not a player-market listing');
        }
        return $result($rows, 'NPC consumable/material and recipe definitions', 'This page shows existing game item definitions, not dynamic shop prices. Actual vendor quotes depend on a character build. Player markets are not implemented.');
    }
    if ($slug === 'bank-logs') {
        $like = like_term($query);
        $args = [$like, $like, $like];
        $filter = "(a.title LIKE ? OR a.detail LIKE ? OR u.callsign LIKE ?) AND (a.title LIKE '%bank%' OR a.title LIKE '%vault%' OR a.detail LIKE '%bank%' OR a.detail LIKE '%vault%' OR a.title IN ('Deposited equipment','Withdrew equipment'))";
        if ($worldId !== '') {
            $filter .= ' AND a.server_id=?';
            $args[] = $worldId;
        }
        $names = all_world_names();
        $rows = array_map(fn($r) => $row($r['id'], $r['title'], ($r['callsign'] ?? 'Player') . ' · ' . ($names[$r['server_id']] ?? 'Global') . ' · ' . $r['occurred_at'] . ' UTC',
            $r['amount'] === null ? '—' : (string) $r['amount'], mb_substr((string) $r['detail'], 0, 300)),
            query("SELECT a.*,u.callsign FROM activity a LEFT JOIN users u ON u.id=a.user_id WHERE $filter ORDER BY a.occurred_at DESC LIMIT 50", $args)->fetchAll());
        return $result($rows, 'Recorded player activity', 'Read-only recent events from the existing activity ledger; no transaction data is fabricated.');
    }
    if ($slug === 'ai-behavior') {
        $found = admin_search_ai($query, 1, $worldId);
        $rows = array_map(fn($p) => $row($p['id'], $p['name'], "{$p['worldName']} · {$p['kind']} · LV {$p['level']} · {$p['wins']} wins / {$p['losses']} losses", "{$p['bp']} BP", null,
            '/admin/users?' . http_build_query(['type' => 'ai', 'world' => $p['worldId'], 'ai' => $p['id']])), $found['users']);
        return $result($rows, 'Persisted AI pilot saves', 'Real AI pilot records are shown. Personality sliders and custom rules are not yet connected to the AI decision engine.', [], $found['total']);
    }

    // user-inventory and user-stats: one account at a time.
    if ($query === '') {
        return $result([], 'Player saves', 'Search a user ID, cell number, username or callsign to inspect saved characters. No private save payload is exposed to the browser.');
    }
    $number = ctype_digit($query) ? (int) $query : 0;
    $account = query('SELECT id,callsign FROM users WHERE id=? OR id=? OR callsign LIKE ? OR username LIKE ? LIMIT 1', [$number, $number - 999999, like_term($query), like_term($query)])->fetch();
    if (!$account) {
        return $result([], 'Player saves', 'No matching account was found.');
    }
    $names = array_column($worlds, 'name', 'id');
    $records = [];
    foreach (query('SELECT server_id,payload,revision FROM saves WHERE user_id=? ORDER BY server_id', [$account['id']]) as $save) {
        if (!isset($names[$save['server_id']]) || ($worldId !== '' && $worldId !== $save['server_id'])) {
            continue;
        }
        $worldName = $names[$save['server_id']];
        foreach (from_json($save['payload']) as $index => $build) {
            if (!$build) {
                continue;
            }
            $inv = $build['inventoryV2'] ?? [];
            $a = $build['attributes'] ?? [];
            $worn = array_filter($inv['equipped'] ?? []);
            $extra = $slug === 'user-inventory'
                ? 'Equipped ' . count($worn) . ' · Backpack ' . count($inv['items'] ?? []) . ' · Stash ' . count($inv['stash'] ?? []) . ' · Materials ' . count($inv['materialItems'] ?? []) . ' · Consumables ' . count($inv['consumableItems'] ?? []) . ' · Credits ' . ($inv['silver'] ?? 0)
                : 'STR ' . ($a['strength'] ?? '—') . ' · INT ' . ($a['intelligence'] ?? '—') . ' · WIL ' . ($a['willpower'] ?? '—') . ' · DEX ' . ($a['dexterity'] ?? '—') . ' · Rebirth ' . ($build['progression']['rebirth'] ?? 0) . ' · XP ' . ($build['progression']['xp'] ?? 0);
            $link = '/admin/users/character?' . http_build_query(['user' => $account['id'], 'world' => $save['server_id'], 'slot' => $index]);
            $records[] = $row("{$save['server_id']}:$index", $build['name'] ?? 'Unnamed', "$worldName · {$build['archetype']} · Save revision {$save['revision']}",
                'LV ' . ($build['progression']['level'] ?? 1) . ' · ' . Items::power($build) . ' BP', $extra, $link);
            if ($slug !== 'user-inventory') {
                continue;
            }
            foreach (array_slice($inv['items'] ?? [], 0, 30) as $item) {
                $records[] = $row("{$save['server_id']}:$index:item:{$item['id']}", $item['name'] ?? 'Unknown equipment',
                    "{$build['name']} · $worldName · " . ($item['slot'] ?? 'item') . ' · ' . (in_array($item['id'], $worn, true) ? 'EQUIPPED' : 'BACKPACK'),
                    'Rank ' . ($item['rank'] ?? 1) . ' · +' . ($item['enhancement'] ?? 0), 'Rarity: ' . (Items::RARITIES[$item['rarity'] ?? -1] ?? 'Unknown') . ' · Durability ' . ($item['durability'] ?? '—'));
            }
            foreach (array_slice(array_merge($inv['consumableItems'] ?? [], $inv['materialItems'] ?? []), 0, 60) as $item) {
                $records[] = $row("{$save['server_id']}:$index:stack:{$item['id']}", $item['name'] ?? 'Stack item', "{$build['name']} · $worldName · " . ($item['category'] ?? 'materials'), '×' . ($item['quantity'] ?? 0));
            }
        }
    }
    return $result($records, 'Persisted character saves', "Found account {$account['callsign']}. This is a read-only, server-calculated inspection view; editing will require revisions and audit logging.");
}
