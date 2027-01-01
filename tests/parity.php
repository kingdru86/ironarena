<?php
// Same scenarios as parity.js, run through the PHP port, compared value by value.
require __DIR__ . '/../src/support.php';
require __DIR__ . '/../src/Items.php';
require __DIR__ . '/../src/Combat.php';

$seed = 1;
$rnd = function () use (&$seed) { $seed = ($seed * 48271) % 2147483647; return $seed / 2147483647; };
$expected = file($argv[1], FILE_IGNORE_NEW_LINES);
$line = 0;
$failures = 0;

function diff($a, $b, string $path = ''): ?string {
    if (is_array($a) && is_array($b)) {
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (!array_key_exists($k, $a) || !array_key_exists($k, $b)) return "$path.$k missing on " . (array_key_exists($k, $a) ? 'PHP' : 'JS');
            if ($d = diff($a[$k], $b[$k], "$path.$k")) return $d;
        }
        return null;
    }
    if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) return abs($a - $b) < 1e-9 ? null : "$path: JS $a, PHP $b";
    return $a === $b ? null : "$path: JS " . json_encode($a) . ', PHP ' . json_encode($b);
}
function check(array $actual): void {
    global $expected, $line, $failures;
    $d = diff(json_decode($expected[$line], true), json_decode(json_encode($actual), true));
    $line++;
    if ($d && ++$failures <= 8) echo "case $line: $d\n";
}

for ($n = 0; $n < 3000; $n++) {
    $seed = $n * 7919 + 13;
    check(Items::makeItem(['id' => "i$n", 'slot' => Items::SLOTS[$n % 10], 'model' => $n % 3, 'rarity' => $n % 5, 'origin' => $n % 4 ? 'found' : 'crafted', 'itemLevel' => 1 + $n % 70], $rnd));
}
for ($n = 0; $n < 600; $n++) {
    $seed = $n * 104729 + 7;
    $cls = Items::CLASS_IDS[$n % 12];
    $level = 1 + $n % 70;
    $id = 0;
    $b = ['name' => 'Tester', 'classId' => $cls, 'archetype' => $cls, 'chassis' => 0, 'head' => 0, 'weapon' => 0, 'drive' => 0,
        'attributes' => ['strength' => 10, 'intelligence' => 10, 'willpower' => 10, 'dexterity' => 10],
        'combat' => ['passive' => ['assault-calibration', 'reactive-armor', 'evasion-matrix'][$n % 3], 'skill' => 'shock-burst'],
        'gear' => [], 'progression' => ['level' => $level, 'rebirth' => $n % 4], 'inventoryV2' => ['version' => 2, 'items' => [], 'equipped' => []]];
    Items::starterKit($b, function () use (&$id) { return 's' . (++$id); });
    for ($k = 0; $k < 6; $k++) {
        $slot = Items::SLOTS[(int) floor($rnd() * 10)];
        $it = Items::makeItem(['id' => "x$k", 'slot' => $slot, 'model' => $k % 3, 'rarity' => 1 + (int) floor($rnd() * 4), 'origin' => 'found', 'itemLevel' => $level], $rnd);
        unset($it['requiredClass']);
        if ($slot === 'weapon') $it['hiddenTrait'] = Items::TRAITS[$n % 8];
        $it['enhancement'] = $n % 13;
        $it['endowment'] = $k;
        $b['inventoryV2']['items'][] = $it;
        Items::equipItem($b, $it['id']);
    }
    $s = Combat::create($b, 0, ['regular', 'elite', 'enhanced', 'boss', 'uber', 'world'][$n % 6], ['rookie', 'veteran', 'elite'][$n % 3], ['repair' => 3, 'energy' => 3]);
    for ($t = 0; $t < 40 && $s['status'] === 'active'; $t++) {
        $r = $t % 5;
        [$a, $c] = $r === 1 ? ['skill', 'class-technique'] : ($r === 3 ? ['skill', ['guard', 'repair-pulse', 'phase-drive', 'shock-burst'][$t % 4]] : ['attack', null]);
        try { $s = Combat::act($s, $a, $c, $rnd); } catch (DomainException $e) { $s = Combat::act($s, 'attack', null, $rnd); }
    }
    unset($s['damageScaleVersion']);
    check(['s' => $s, 'seed' => $seed]);
}
echo "$line cases compared, $failures differ\n";
exit($failures ? 1 : 0);
