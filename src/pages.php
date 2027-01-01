<?php
declare(strict_types=1);

function redirect(string $to): never
{
    header("Location: $to", true, 303);
    exit;
}

function page(string $__view, array $data): void
{
    extract($data);
    ob_start();
    require __DIR__ . "/../views/$__view.php";
    $content = (string) ob_get_clean();
    require __DIR__ . '/../views/layout.php';
}

function notice_page(string $heading, string $text, string $href, string $link): void
{
    page('notice', ['title' => 'IRONCLAD', 'css' => 'home'] + compact('heading', 'text', 'href', 'link'));
}

/** The shared site header, same markup as the original. */
function site_header(?string $current = null, string $variant = 'public', bool $showCallsign = true): void
{
    $user = current_user();
    require __DIR__ . '/../views/header.php';
}

function handle_page(string $path, string $method): void
{
    header('Cache-Control: private, no-store');
    if ($method !== 'GET' && $method !== 'HEAD') {
        throw new ApiError('Method not allowed.', 405);
    }
    $user = current_user();
    $royal = 'IRONCLAD — Robot Arena';

    switch ($path) {
        case '/':
            page('home', ['title' => $royal, 'css' => 'home', 'worlds' => worlds(), 'user' => $user]);
            return;
        case '/login':
            page('login', ['title' => $royal, 'css' => 'home']);
            return;
        case '/signup':
        case '/register':
            if ($user) {
                redirect('/play');
            }
            page('signup', ['title' => $royal, 'css' => 'entry']);
            return;
        case '/forgot-password':
            page('forgot', ['title' => $royal, 'css' => 'entry']);
            return;
        case '/hall-of-fame':
            $public = array_map(fn($w) => public_world($w, false), worlds());
            page('hall', ['title' => $royal, 'css' => 'hall', 'publicWorlds' => $public, 'initial' => is_string($_GET['world'] ?? null) ? $_GET['world'] : '']);
            return;
        case '/actives':
            // Keeps the rivals moving if cron is late; leased, so it cannot pile up.
            try {
                foreach (worlds() as $w) {
                    advance_agency_ai($w);
                }
            } catch (Throwable $error) {
                error_log((string) $error);
            }
            page('actives', ['title' => $royal, 'css' => 'actives', 'pilots' => active_pilots(), 'bots' => active_ai_pilots()]);
            return;
        case '/hall-of-fame/discoveries':
            $all = worlds();
            $wanted = is_string($_GET['world'] ?? null) ? $_GET['world'] : '';
            $server = null;
            foreach ($all as $w) {
                if ($w['id'] === $wanted) {
                    $server = $w;
                }
            }
            foreach ($all as $w) {
                $server ??= $w['mode'] === 'seasonal' ? $w : null;
            }
            $server ??= $all[0] ?? null;
            $clears = ($_GET['record'] ?? null) === 'clears';
            page('discoveries', ['title' => $royal, 'css' => 'discoveries', 'worlds' => $all, 'server' => $server, 'clears' => $clears,
                'rows' => $server ? discovery_records($server['id'], $clears) : []]);
            return;
    }
    if ($path === '/admin' || str_starts_with($path, '/admin/')) {
        $user ?? redirect('/login');
        if (!is_admin($user)) {
            http_response_code(403);
            notice_page('ACCESS DENIED', 'Your staff role cannot access administration.', '/newspaper', 'RETURN TO NEWSPAPER');
        } elseif (!admin_page($path, $user)) {
            http_response_code(404);
            notice_page('NOT FOUND', 'That page does not exist.', '/admin', 'RETURN TO ADMINISTRATION');
        }
        return;
    }
    if ($path === '/home') {
        redirect($user ? '/newspaper' : '/login');
    }
    if (str_starts_with($path, '/robots/')) {
        $robot = public_robot_profile(substr($path, 8));
        if (!$robot) {
            http_response_code(404);
        }
        page('robot', ['title' => $royal, 'css' => 'robot', 'robot' => $robot]);
        return;
    }

    $destination = ltrim($path, '/');
    $known = in_array($path, ['/servers', '/characters', '/characters/create', '/play', '/wastelands', '/rivals'], true) || in_array($destination, DESTINATIONS, true);
    if (!$known) {
        http_response_code(404);
        notice_page('NOT FOUND', 'That page does not exist.', '/', 'RETURN HOME');
        return;
    }
    $user ?? redirect('/login');

    $world = world($user['server_id']);
    if ($path === '/servers') {
        $rosters = [];
        foreach (worlds() as $w) {
            $rosters[$w['id']] = roster_summary(load_save($user['id'], $w['id'])['builds'] ?? []);
        }
        page('servers', ['title' => $royal, 'css' => 'servers', 'worlds' => worlds(), 'rosters' => $rosters, 'current' => $user['server_id']]);
        return;
    }
    $world ?? redirect('/servers');
    $save = load_save($user['id'], $world['id']);
    $builds = $save['builds'] ?? [];
    $characters = roster_summary($builds);
    $context = query('SELECT pilot,destination FROM play_context WHERE user_id=? AND server_id=?', [$user['id'], $world['id']])->fetch() ?: null;
    if ($context && empty($builds[$context['pilot']])) {
        $context = null;
    }

    if ($path === '/characters') {
        $characters || redirect('/characters/create');
        page('characters', ['title' => $royal, 'css' => 'characters', 'world' => $world, 'characters' => $characters, 'revision' => $save['revision'], 'context' => $context]);
        return;
    }
    if ($path === '/characters/create') {
        $requested = $_GET['slot'] ?? null;
        $slot = in_array($requested, ['0', '1', '2'], true) ? (int) $requested : null;
        for ($i = 0; $slot === null && $i < 3; $i++) {
            $slot = empty($builds[$i]) ? $i : null;
        }
        if ($slot === null || !empty($builds[$slot])) {
            redirect('/characters');
        }
        page('create', ['title' => $royal, 'css' => 'create', 'world' => $world, 'slot' => $slot, 'empty' => !$characters]);
        return;
    }

    if ($path === '/wastelands') {
        if (!$context) {
            notice_page('NO PILOT SELECTED', 'Choose a character before leaving the walls.', '/characters', 'SELECT CHARACTER');
            return;
        }
        page('wastelands', ['title' => $royal, 'css' => 'wastelands', 'script' => 'wastelands', 'serverId' => $world['id'],
            'nav' => from_json((string) file_get_contents(__DIR__ . '/../public/game/explore-nav.json'))]);
        return;
    }
    if ($path === '/rivals') {
        if (!$context) {
            notice_page('SELECT A ROBOT', 'Choose a character before challenging a rival.', '/characters', 'Choose character');
            return;
        }
        page('rivals', ['title' => $royal, 'css' => 'rivals', 'script' => 'rivals', 'serverId' => $world['id'], 'pilot' => (int) $context['pilot']]);
        return;
    }
    $context ?? redirect('/characters');
    if ($path === '/play') {
        redirect('/' . $context['destination']);
    }
    $pilot = (int) $context['pilot'];
    if ($path === '/newspaper') {
        set_play_context($user['id'], $world['id'], $pilot, 'newspaper');
        page('newspaper', ['title' => $royal, 'css' => 'newspaper', 'world' => $world, 'name' => $builds[$pilot]['name'],
            'news' => news_activity($user['id'], $world['id'], $pilot, $builds[$pilot]['publicCharacterId'], $world['name']),
            'bulletins' => announcements($world['id'])]);
        return;
    }
    $views = ['gems' => 'blacksmith', 'arena' => 'arena-hub', 'field-manual' => 'help'];
    page('play', ['title' => $royal, 'css' => 'play', 'world' => $world, 'pilot' => $pilot, 'district' => $views[$destination] ?? $destination]);
}

function roster_summary(array $builds): array
{
    $list = [];
    foreach ([0, 1, 2] as $i) {
        if ($b = $builds[$i] ?? null) {
            $list[$i] = ['name' => $b['name'], 'level' => $b['progression']['level'], 'frame' => ['Vanguard', 'Wraith', 'Bastion'][$b['chassis']] ?? 'Vanguard',
                'archetype' => Items::className($b['archetype']), 'battlePower' => Items::power($b)];
        }
    }
    return $list;
}
