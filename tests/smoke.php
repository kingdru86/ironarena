<?php
// Plays through a fresh account against a running server: php tests/smoke.php http://127.0.0.1:8080
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$jar = [];
$failed = 0;

function http(string $method, string $path, ?string $body = null, array $headers = []): array {
    global $base, $jar;
    if ($method !== 'GET' && !array_filter($headers, fn($h) => str_starts_with($h, 'Origin:'))) $headers[] = 'Origin: ' . $base;
    $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '', 'ignore_errors' => true, 'follow_location' => 0]]);
    $response = file_get_contents($base . $path, false, $context);
    foreach ($http_response_header as $line) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $line, $m)) $jar[$m[1]] = $m[2];
    }
    return [(int) explode(' ', $http_response_header[0])[1], (string) $response];
}
function api(string $method, string $path, ?array $body = null): array {
    [$status, $text] = http($method, $path, $body === null ? null : json_encode($body), ['Content-Type: application/json']);
    return [$status, json_decode($text), $text];
}
function ok(bool $condition, string $label, string $detail = ''): void {
    global $failed;
    echo ($condition ? 'ok   ' : 'FAIL ') . $label . ($condition ? '' : "  $detail") . "\n";
    $failed += $condition ? 0 : 1;
}

ok(api('GET', '/api/builds')[0] === 401, 'API needs sign-in');
$name = 'T' . bin2hex(random_bytes(4));
$password = 'correct-horse-battery';
foreach (['/', '/login', '/signup', '/forgot-password'] as $page) ok(http('GET', $page)[0] === 200, "page $page");
ok(http('GET', '/servers')[0] === 303, 'private page redirects to login');
ok(api('POST', '/api/credentials/register', ['username' => $name, 'email' => "$name@example.com", 'password' => 'short'])[0] === 400, 'short password refused');
ok(api('POST', '/api/credentials/register', ['username' => $name, 'email' => "$name@example.com", 'password' => $password])[0] === 201, 'register');
ok(http('POST', '/api/server', '{"serverId":"forge"}', ['Content-Type: application/json', 'Origin: http://evil.example'])[0] === 403, 'cross-site write refused');
ok(http('GET', '/servers')[0] === 200, 'server page');
ok(api('POST', '/api/server', ['serverId' => 'forge'])[0] === 200, 'choose world');
ok(api('GET', '/api/builds')[1]->builds === null, 'empty roster');
ok(http('GET', '/characters')[0] === 303 && http('GET', '/characters/create')[0] === 200, 'create page');
$robot = ['serverId' => 'forge', 'color' => '#d8c7a0', 'accent' => '#ff6b2d'];
ok(api('POST', '/api/characters/create', $robot + ['slot' => '0', 'name' => 'Atlas', 'classId' => 'trojan'])[0] === 200, 'create character');
ok(api('POST', '/api/characters/create', $robot + ['slot' => '1', 'name' => 'Second', 'classId' => 'monk'])[0] === 200, 'create second');
ok(http('GET', '/characters')[0] === 200, 'character page');
ok(api('POST', '/api/play-context', ['serverId' => 'forge', 'pilot' => 0, 'destination' => 'newspaper'])[1]->destination === '/newspaper', 'select character');
ok(http('GET', '/newspaper')[0] === 200, 'newspaper');
[$status, $play] = http('GET', '/garage');
ok($status === 200 && str_contains($play, '/game/index.html?view=garage'), 'game page');
ok(http('GET', '/game/index.html')[0] === 200 && http('GET', '/assets/css/play.css')[0] === 200, 'static files');

[, $save] = api('GET', '/api/builds?pilot=0&serverId=forge');
ok(count($save->build->inventoryV2->items) === 3, 'starter kit');

$build = $save->build;
$build->name = 'Renamed';
$build->progression->level = 70;
$build->inventoryV2->silver = 999999;
[$status, $saved, $raw] = api('PUT', '/api/builds', ['revision' => $save->revision, 'pilot' => 0, 'serverId' => 'forge', 'builds' => [$build]]);
[, $after] = api('GET', '/api/builds?pilot=0');
ok($status === 200 && $after->build->name === 'Renamed', 'save allowed edits', $raw);
ok($after->build->progression->level === 1 && empty($after->build->inventoryV2->silver), 'forged level and credits ignored');
ok(api('PUT', '/api/builds', ['revision' => $save->revision, 'pilot' => 0, 'builds' => [$build]])[0] === 409, 'stale save refused');
$build->attributes->strength = 500;
ok(api('PUT', '/api/builds', ['revision' => $after->revision, 'pilot' => 0, 'builds' => [$build]])[0] === 400, 'over-budget attributes refused');

$item = $after->build->inventoryV2->equipped->weapon;
$revision = $after->revision;
$act = function (array $body) use (&$revision) {
    $r = api('POST', '/api/items', $body + ['pilot' => 0, 'revision' => $revision, 'serverId' => 'forge', 'selectedOnly' => true]);
    if ($r[0] === 200) $revision = $r[1]->revision;
    return $r;
};
ok($act(['action' => 'unequip', 'itemId' => $item])[0] === 200, 'unequip');
ok($act(['action' => 'saveLoadout', 'name' => 'A'])[0] === 200, 'save loadout');
ok($act(['action' => 'equip', 'itemId' => $item])[0] === 200, 'equip');
ok($act(['action' => 'equipLoadout', 'loadoutIndex' => 0])[0] === 200, 'equip loadout');
ok($act(['action' => 'bankDeposit', 'itemId' => $item])[0] === 200, 'deposit');
ok($act(['action' => 'bankWithdraw', 'itemId' => $item])[0] === 200, 'withdraw');
ok($act(['action' => 'equip', 'itemId' => $item])[0] === 200, 're-equip');
ok($act(['action' => 'buyVendor', 'stockId' => 'repair', 'confirmed' => true])[0] === 400, 'cannot buy without credits');
ok($act(['action' => 'salvage', 'itemId' => $item, 'confirmed' => true])[0] === 400, 'cannot salvage equipped item');

$claimed = null;
for ($fight = 0; $fight < 15 && !$claimed; $fight++) {
    [$status, $r, $raw] = api('POST', '/api/turn-battle', ['action' => 'start', 'pilot' => 0, 'tier' => 'regular', 'difficulty' => 'rookie']);
    if ($status !== 200) { ok(false, 'start battle', $raw); break; }
    $battle = $r->battle;
    for ($turn = 0; $turn < 100 && $battle->status === 'active'; $turn++) {
        $use = $turn === 0 && $battle->player->supplies->repair > 0 ? ['command' => 'item', 'choice' => 'repair'] : ['command' => 'attack'];
        [$status, $r, $raw] = api('POST', '/api/turn-battle', ['action' => 'turn', 'battleId' => $battle->id, 'version' => $battle->version] + $use);
        if ($status !== 200) { ok(false, 'turn', $raw); break 2; }
        $battle = $r->battle;
    }
    if ($battle->outcome === 'victory') {
        [$status, $r, $raw] = api('POST', '/api/turn-battle', ['action' => 'claim', 'battleId' => $battle->id, 'version' => $battle->version]);
        ok($status === 200 && $r->reward->xp > 0, 'claim reward', $raw);
        ok(api('POST', '/api/turn-battle', ['action' => 'claim', 'battleId' => $battle->id, 'version' => $r->battle->version])[0] === 409, 'no double claim');
        $claimed = $r;
    }
}
ok($claimed !== null, 'won a fight');
ok(api('GET', '/api/turn-battle')[0] === 200 && api('GET', '/api/match-history?pilot=0')[0] === 200, 'battle and record reads');
ok(api('GET', '/api/builds?pilot=0')[1]->build->inventoryV2->silver > 0, 'credits banked');
[, $paper] = http('GET', '/newspaper');
ok(str_contains($paper, 'Battle credits earned') && str_contains($paper, 'defeated'), 'newspaper records the win');
[, $current] = api('GET', '/api/builds?pilot=0');
ok(api('POST', '/api/characters/delete', ['serverId' => 'forge', 'pilot' => 0, 'revision' => $current->revision, 'name' => 'Renamed'])[0] === 200, 'delete character');
ok(api('GET', '/api/builds?pilot=1')[0] === 200, 'other character kept');
ok(api('GET', '/api/session')[1]->expiresAt > 0, 'session clock');
ok(api('POST', '/api/logout', [])[0] === 200 && api('GET', '/api/builds')[0] === 401, 'log out');
ok(api('POST', '/api/credentials/login', ['identifier' => "$name@example.com", 'password' => 'wrong-password-here'])[0] === 401, 'wrong password refused');
ok(api('POST', '/api/credentials/login', ['identifier' => "$name@example.com", 'password' => $password])[0] === 200, 'log in by email');
ok(api('POST', '/api/presence', [])[0] === 200, 'presence');
[$status, $actives] = http('GET', '/actives');
ok($status === 200 && str_contains($actives, strtoupper($name)), 'actives lists pilot');
ok(http('GET', '/hall-of-fame')[0] === 200, 'hall page');
[$status, $hall] = api('GET', '/api/hall-of-fame?world=forge&search=Second');
ok($status === 200 && $hall->pagination->total >= 1 && !isset($hall->entries[0]->userId), 'hall ranks robot, no account ids');
ok(http('GET', '/admin')[0] === 403, 'admin refused to others');
echo $failed ? "$failed failed\n" : "all passed\n";
exit($failed ? 1 : 0);
