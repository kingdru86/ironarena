<?php
declare(strict_types=1);

/**
 * Server-side equipment, progression and stat rules.
 * Port of public/game/items-engine.js (the browser keeps using the JS copy for display).
 * tests/parity.php checks that both give the same results.
 */
final class Items
{
    public const SLOTS = ['head', 'chassis', 'shoulders', 'arms', 'hands', 'legs', 'drive', 'reactor', 'module', 'weapon'];
    public const RARITIES = ['Common', 'Uncommon', 'Rare', 'Legendary', 'Mythic'];
    public const ITEM_BP_CAP = 255;
    public const BACKPACK = 30;
    public const VAULT = 60;
    public const LEVEL_CAP = 70;
    public const REBIRTH_CAP = 3;
    public const REBIRTH_LEVEL = 15;
    public const MATERIAL_CAP = 1000000000;
    public const CLASS_IDS = ['strength', 'dexterity', 'intelligence', 'willpower', 'trojan', 'assassin', 'ninja', 'monk', 'pirate', 'dragon_warrior', 'windwalker', 'thunderstriker'];
    public const TRAITS = ['venomous_corruption', 'infernal_ignition', 'serrated_wound', 'static_disruption', 'cryo_lock', 'life_siphon', 'armor_shatter', 'energy_leech'];
    private const BASELINE = 2;

    /** rarity => [affix count, high affix roll, high base roll] */
    private const RARITY = [[0, 0, 1.05], [1, .14, 1.15], [2, .30, 1.30], [3, .60, 1.50], [5, 1, 1.70]];

    private const BASE_ANCHORS = [
        'weapon' => [130, 320, 90], 'head' => [90, 120, 75], 'chassis' => [260, 180, 360], 'shoulders' => [80, 60, 70],
        'arms' => [70, 60, 80], 'hands' => [60, 45, 50], 'legs' => [100, 75, 90], 'drive' => [70, 55, 80],
        'reactor' => [50, 45, 60], 'module' => [35, 40, 30],
    ];

    /** type => [stat key, unit, top value, eligible slots (null = any)]. Order matters: it drives random rolls. */
    private const AFFIXES = [
        'life' => ['hp', '', 1800, null],
        'reduction' => ['damageReduction', '%', 14, ['chassis', 'shoulders', 'legs', 'drive', 'reactor']],
        'critical' => ['critDamage', '%', 50, ['weapon', 'head', 'arms', 'hands', 'module']],
        'fire' => ['fireResistance', '', 80, null],
        'lightning' => ['lightningResistance', '', 80, null],
        'plating' => ['armor', '', 90, ['chassis', 'shoulders', 'legs', 'head']],
        'force' => ['damage', '', 15, ['weapon', 'arms', 'hands']],
        'precision' => ['crit', '%', 3, ['head', 'hands', 'module']],
        'haste' => ['attackSpeed', '%', 7, ['weapon', 'arms', 'hands']],
        'evasion' => ['dodge', '%', 3, ['drive', 'legs', 'module']],
        'block' => ['blockChance', '%', 8, ['chassis', 'shoulders', 'arms']],
        'cooldown' => ['cooldownReduction', '%', 5, ['head', 'reactor', 'module']],
        'capacity' => ['maxEnergy', '', 15, ['head', 'reactor', 'module']],
        'efficiency' => ['resourceCostReduction', '%', 7, ['weapon', 'hands', 'reactor']],
        'generation' => ['resourceGeneration', '%', 10, ['reactor', 'module']],
        'recovery' => ['lifeOnHit', '', 8, ['weapon', 'hands']],
        'scavenging' => ['lifeOnKill', '', 90, ['weapon', 'reactor', 'module']],
        'retaliation' => ['thorns', '', 18, ['chassis', 'shoulders', 'legs']],
        'fortune' => ['luckyHit', '%', 8, ['head', 'hands', 'module']],
        'exposure' => ['vulnerable', '%', 8, ['weapon', 'arms', 'module']],
        'physicalWard' => ['physicalResistance', '', 80, ['chassis', 'shoulders', 'legs', 'drive']],
        'mobility' => ['speed', '', 8, ['legs', 'drive']],
        'repairBoost' => ['heal', '%', 8, ['chassis', 'reactor', 'module']],
    ];

    private const WEAPONS = [
        'pulse' => ['name' => 'Pulse cannon', 'melee' => false],
        'rail' => ['name' => 'Rail driver', 'melee' => false],
        'scatter' => ['name' => 'Scattergun', 'melee' => false],
        'sword' => ['name' => 'Arc sword', 'melee' => true],
        'bat' => ['name' => 'Impact bat', 'melee' => true],
        'hammer' => ['name' => 'Siege hammer', 'melee' => true],
    ];

    private const STARTER_WEAPONS = [
        'strength' => ['hammer', 2, 'Juggernaut Impact Hammer'], 'trojan' => ['sword', 0, 'Ravager One-Handed Sword'],
        'dexterity' => ['rail', 1, 'Railgunner Rail Rifle'], 'assassin' => ['bat', 1, 'Phantom Close-Combat Blade'],
        'ninja' => ['sword', 0, 'Specter Precision Blade'], 'monk' => ['bat', 1, 'Lifeforge Impact Staff'],
        'pirate' => ['scatter', 2, 'Bombardier Scatter Cannon'], 'dragon_warrior' => ['sword', 0, 'Drakon Saber'],
        'windwalker' => ['sword', 0, 'Zephyr Light Blade'], 'willpower' => ['pulse', 0, 'Aegis Restoration Emitter'],
        'intelligence' => ['pulse', 0, 'Pyrocore Thermal Emitter'], 'thunderstriker' => ['pulse', 0, 'Voltstriker Arc Launcher'],
    ];

    /** archetype => [name, primary stat, bonus attributes, hp%, armor%, damage bonus, crit bonus] */
    private const CLASSES = [
        'strength' => ['Juggernaut', 'strength', ['strength' => 8, 'willpower' => 4], .04, .14, 0, 0],
        'dexterity' => ['Railgunner', 'dexterity', ['dexterity' => 8, 'strength' => 4], 0, 0, .04, .02],
        'intelligence' => ['Pyrocore', 'intelligence', ['intelligence' => 8, 'willpower' => 4], 0, 0, .06, 0],
        'willpower' => ['Aegis', 'intelligence', ['willpower' => 8, 'intelligence' => 4], .05, .02, 0, 0],
        'trojan' => ['Ravager', 'strength', ['strength' => 8, 'dexterity' => 4], -.05, -.08, .08, .015],
        'assassin' => ['Phantom', 'dexterity', ['dexterity' => 9, 'strength' => 3], -.07, -.08, .07, .055],
        'ninja' => ['Specter', 'dexterity', ['dexterity' => 9, 'intelligence' => 3], -.08, -.06, .05, .035],
        'monk' => ['Lifeforge', 'willpower', ['willpower' => 7, 'dexterity' => 5], .06, .05, .02, .01],
        'pirate' => ['Bombardier', 'strength', ['strength' => 7, 'dexterity' => 5], 0, -.04, .08, .02],
        'dragon_warrior' => ['Drakon', 'strength', ['strength' => 7, 'willpower' => 5], .05, .04, .05, .01],
        'windwalker' => ['Zephyr', 'dexterity', ['dexterity' => 8, 'willpower' => 4], 0, 0, .03, .03],
        'thunderstriker' => ['Voltstriker', 'intelligence', ['intelligence' => 8, 'dexterity' => 4], -.02, 0, .065, .025],
    ];

    private const XP = [300,2250,5000,7500,10750,14796,20026,24010,28458,33396,40286,47934,56374,65644,75778,86814,97740,110686,124640,139640,158440,178658,200340,223536,248289,290620,332948,365648,400277,436886,475530,516260,559130,604192,651499,701104,753060,807419,864235,923559,985446,1049947,1117116,1187005,1259667,1335155,1413522,1494820,1579103,1666422,1756832,1850384,1947132,2047128,2150425,2257076,2367134,2480651,2597681,2718275,2842488,2970371,3101978,3237361,3376573,3519667,3666696,3817712,3972769];

    /** tier => [xp multiplier, credit multiplier, rarity weights] */
    private const REWARDS = [
        'regular' => [1, 1, [45, 30, 20, 4.9, .1]], 'elite' => [1.25, 1.5, [20, 30, 38, 11.75, .25]],
        'enhanced' => [1.5, 2, [10, 25, 45, 19.5, .5]], 'boss' => [2, 3, [0, 10, 54, 35, 1]],
        'uber' => [3, 5, [0, 0, 38, 60, 2]], 'world' => [4, 8, [0, 0, 27, 70, 3]],
    ];

    private const RECIPES = ['common-equipment' => [0, 5], 'uncommon-equipment' => [1, 10], 'rare-equipment' => [2, 20]];

    private const STACKS = [
        'repair' => ['id' => 'stack:repair', 'name' => 'Repair Kit', 'category' => 'consumables', 'description' => 'Restores 35% of maximum Life, modified by healing bonuses.', 'maxStack' => 99, 'stats' => ['lifeRestorePercent' => 35]],
        'energy' => ['id' => 'stack:energy', 'name' => 'Energy Cell', 'category' => 'consumables', 'description' => 'Restores 60 Energy plus 0.4 Energy per Intelligence.', 'maxStack' => 99, 'stats' => ['energyRestore' => 60, 'intelligenceScaling' => 0.4]],
        'scrap' => ['id' => 'stack:scrap', 'name' => 'Scrap', 'category' => 'materials', 'description' => 'Recovered metal used for equipment crafting.', 'maxStack' => 1000000000, 'stats' => ['craftingValue' => 1]],
    ];

    /** JavaScript Math.round. */
    public static function round(float $n): int
    {
        return (int) floor($n + 0.5);
    }

    private static function round2(float $n): float
    {
        return self::round($n * 100) / 100;
    }

    public static function className(string $archetype): string
    {
        return (self::CLASSES[$archetype] ?? self::CLASSES['strength'])[0];
    }

    public static function weaponType(array $build): string
    {
        $model = in_array($build['weapon'] ?? 0, [0, 1, 2], true) ? $build['weapon'] ?? 0 : 0;
        $worn = $build['inventoryV2']['equipped']['weapon'] ?? null;
        $kind = null;
        foreach ($build['inventoryV2']['items'] ?? [] as $item) {
            if ($item['id'] === $worn) {
                $kind = $item['weaponKind'] ?? null;
            }
        }
        return ($kind && isset(self::WEAPONS[$kind]) ? $kind : ['pulse', 'rail', 'scatter'][$model]) === 'pulse' ? 'lightning' : 'physical';
    }

    // ---- Progression ----

    public static function xpRequired(int $level): int
    {
        if ($level < 1 || $level >= self::LEVEL_CAP) {
            return 0;
        }
        return self::XP[$level - 1] ?? self::round(self::XP[count(self::XP) - 1] * 1.06 ** ($level - 69));
    }

    public static function progression(array $build): array
    {
        $p = $build['progression'] ?? [];
        $state = [
            'level' => min(self::LEVEL_CAP, max(1, (int) ($p['level'] ?? 1))),
            'rebirth' => min(self::REBIRTH_CAP, max(0, (int) ($p['rebirth'] ?? 0))),
            'xp' => max(0, (int) ($p['xp'] ?? 0)),
            'lifetimeXp' => max(0, (int) ($p['lifetimeXp'] ?? 0)),
            'cycle' => ($p['cycle'] ?? '') ?: 'legacy',
        ];
        if (isset($p['attributeBudget']) && $p['attributeBudget'] >= 0) {
            $state['attributeBudget'] = (int) $p['attributeBudget'];
        }
        return $state;
    }

    public static function addExperience(array &$build, int $amount): int
    {
        if ($amount < 0) {
            throw new DomainException('Invalid experience reward.');
        }
        $p = self::progression($build);
        $before = $p['level'];
        $p['lifetimeXp'] += $amount;
        if ($p['level'] < self::LEVEL_CAP) {
            $p['xp'] += $amount;
            while ($p['level'] < self::LEVEL_CAP && $p['xp'] >= self::xpRequired($p['level'])) {
                $p['xp'] -= self::xpRequired($p['level']);
                $p['level']++;
            }
        }
        if ($p['level'] === self::LEVEL_CAP) {
            $p['xp'] = 0;
        }
        if (isset($p['attributeBudget'])) {
            $p['attributeBudget'] += $p['level'] - $before;
        }
        $build['progression'] = $p;
        return $p['level'] - $before;
    }

    public static function rebirth(array &$build, string $cycle): void
    {
        $p = self::progression($build);
        if ($p['rebirth'] >= self::REBIRTH_CAP) {
            throw new DomainException('Maximum ' . self::REBIRTH_CAP . ' rebirths reached.');
        }
        if ($p['level'] !== self::LEVEL_CAP) {
            throw new DomainException('Reach level ' . self::LEVEL_CAP . ' before rebirth.');
        }
        $build['progression'] = array_merge($p, ['level' => self::REBIRTH_LEVEL, 'xp' => 0, 'rebirth' => $p['rebirth'] + 1, 'cycle' => $cycle]);
    }

    public static function matchRewards(int $level, string $tier, string $difficulty): array
    {
        $rule = self::REWARDS[$tier] ?? throw new DomainException('Unknown encounter tier.');
        $factor = ['rookie' => 1, 'veteran' => 1.1, 'elite' => 1.25][$difficulty] ?? throw new DomainException('Unknown encounter difficulty.');
        $level = min($level, self::LEVEL_CAP);
        $fraction = .2 - .12 * ($level - 1) / (self::LEVEL_CAP - 1);
        return [
            'tier' => $tier,
            'xp' => $level === self::LEVEL_CAP ? 0 : self::round(self::xpRequired($level) * $fraction * $rule[0] * $factor),
            'credits' => self::round((30 + $level * 8) * $rule[1] * $factor),
        ];
    }

    public static function rollRarity(string $tier, callable $random): int
    {
        $roll = $random() * 100;
        foreach ((self::REWARDS[$tier] ?? throw new DomainException('Unknown reward tier.'))[2] as $rarity => $weight) {
            $roll -= $weight;
            if ($roll < 0) {
                return $rarity;
            }
        }
        return 4;
    }

    // ---- Item creation ----

    private static function levelMultiplier(int $level): float
    {
        return ((max(1, min(70, $level)) + 9) / 79) ** 1.4;
    }

    private static function factor(array $item): float
    {
        return (1 + $item['endowment'] * .04) * 1.1 ** $item['transmutations'];
    }

    public static function baseValue(array $item): float
    {
        $enhancement = 1 + max(0, min(12, $item['enhancement'] ?? 0)) * .01;
        return self::round2($item['baseValue'] * $enhancement * 1.1 ** $item['transmutations']);
    }

    private const AFFIX_NAMES = [
        'life' => 'Maximum Life', 'reduction' => 'Damage Reduction', 'critical' => 'Critical Strike Damage', 'fire' => 'Fire Resistance',
        'lightning' => 'Lightning Resistance', 'plating' => 'Armor', 'force' => 'Attack Damage', 'precision' => 'Critical Strike Chance',
        'haste' => 'Attack Speed', 'evasion' => 'Dodge Chance', 'block' => 'Block Chance', 'cooldown' => 'Cooldown Reduction', 'capacity' => 'Maximum Energy',
        'efficiency' => 'Energy Cost Reduction', 'generation' => 'Energy Generation', 'recovery' => 'Life on Hit', 'scavenging' => 'Life on Kill',
        'retaliation' => 'Thorns', 'fortune' => 'Lucky Hit Bonus', 'exposure' => 'Vulnerable Damage Bonus', 'physicalWard' => 'Physical Resistance',
        'mobility' => 'Movement Speed', 'repairBoost' => 'Healing Bonus', 'strength' => 'Strength', 'intelligence' => 'Intelligence',
        'willpower' => 'Willpower', 'dexterity' => 'Dexterity', 'hp' => 'Maximum Life', 'armor' => 'Armor', 'damage' => 'Base Damage',
        'speed' => 'Movement Speed', 'crit' => 'Critical Chance', 'dodge' => 'Dodge Chance', 'resist' => 'All Resistance', 'regen' => 'Energy / sec',
        'heal' => 'Healing', 'attackSpeed' => 'Attack Speed', 'overpower' => 'Overpower Damage',
    ];
    private const GEM_NAMES = ['legacy' => 'Legacy Super Gem', 'core' => 'Offense Pearl Core', 'matrix' => 'Defense Trillion Matrix', 'circuit' => 'Utility Rose Circuit'];

    /** Display name, boosted value and unit of one affix. */
    public static function affixInfo(array $item, array $affix): array
    {
        $type = (string) ($affix['type'] ?? '');
        $unit = self::AFFIXES[$type][1] ?? (in_array($type, ['crit', 'dodge', 'resist', 'heal', 'attackSpeed', 'overpower'], true) ? '%' : '');
        $factor = (1 + ($item['endowment'] ?? 0) * .04) * 1.1 ** ($item['transmutations'] ?? 0);
        return ['name' => self::AFFIX_NAMES[$type] ?? 'Unknown affix', 'value' => self::round2(($affix['value'] ?? 0) * $factor),
            'greater' => !empty($affix['ga']), 'tempered' => !empty($affix['tempered']), 'unit' => $unit];
    }

    public static function gemName(string $type): string
    {
        return self::GEM_NAMES[$type] ?? 'Unknown gem';
    }

    private static function affix(array $item, string $type): array
    {
        [, $unit, $top] = self::AFFIXES[$type];
        $value = self::round2($top * self::RARITY[$item['rarity']][1] * self::levelMultiplier((int) ($item['itemLevel'] ?? 1)));
        return ['type' => $type, 'ga' => false, 'tempered' => false, 'modifier' => $unit === '%' ? 'percent' : 'flat', 'value' => $value];
    }

    public static function makeItem(array $input, callable $random): array
    {
        $slot = $input['slot'] ?? '';
        $model = $input['model'] ?? null;
        $rarity = $input['rarity'] ?? null;
        $origin = $input['origin'] ?? '';
        $level = $input['itemLevel'] ?? 1;
        if (!in_array($slot, self::SLOTS, true) || !in_array($model, [0, 1, 2], true) || !in_array($rarity, [0, 1, 2, 3, 4], true)
            || !in_array($origin, ['found', 'crafted'], true) || !is_int($level) || $level < 1 || $level > 70) {
            throw new DomainException('Invalid item roll.');
        }
        $names = ['head' => 'Visor', 'chassis' => 'Frame Plate', 'shoulders' => 'Pauldrons', 'arms' => 'Actuators', 'hands' => 'Gauntlets', 'legs' => 'Greaves', 'drive' => 'Striders', 'reactor' => 'Reactor', 'module' => 'Control Seal', 'weapon' => 'Cannon'];
        $prefix = ['Iron', 'Emerald', 'Azure', 'Crimson', 'Astral'][$rarity];
        $item = [
            'id' => $input['id'], 'slot' => $slot, 'model' => $model, 'rarity' => $rarity, 'origin' => $origin, 'itemLevel' => $level,
            'rank' => 1, 'name' => "$prefix {$names[$slot]}", 'description' => 'Recovered arena equipment with rarity-scaled stats.',
            'baseType' => $slot === 'weapon' ? 'damage' : 'armor', 'baseValue' => 0, 'enhancement' => 0, 'endowment' => 0,
            'transmutations' => 0, 'locked' => false, 'durability' => 100, 'maxDurability' => 100,
            'sellValue' => intdiv(100 + 20 * $level, 4), 'set' => null, 'ability' => null, 'affixes' => [], 'sockets' => [],
            'balanceVersion' => self::BASELINE,
        ];
        if ($slot === 'weapon') {
            $kind = ($input['weaponKind'] ?? null) ?: ($random() < .5
                ? ['pulse', 'rail', 'scatter'][$model]
                : ['sword', 'bat', 'hammer'][min(2, (int) floor($random() * 3))]);
            $weapon = self::WEAPONS[$kind] ?? throw new DomainException('Unknown weapon type.');
            $item['weaponKind'] = $kind;
            $item['name'] = "$prefix {$weapon['name']}";
        }
        $item['baseValue'] = self::round2(self::BASE_ANCHORS[$slot][$model] * self::RARITY[$rarity][2] * self::levelMultiplier($level));

        $pool = array_keys(array_filter(self::AFFIXES, fn(array $a) => $a[3] === null || in_array($slot, $a[3], true)));
        while (count($item['affixes']) < self::RARITY[$rarity][0] && $pool) {
            $type = array_splice($pool, (int) floor($random() * count($pool)), 1)[0];
            $random(); // the JS engine spends one roll per affix
            $item['affixes'][] = self::affix($item, $type);
        }
        if ($origin === 'found' && $random() < .02) {
            $item['requiredClass'] = self::CLASS_IDS[(int) floor($random() * count(self::CLASS_IDS))];
        }
        if ($slot === 'weapon' && $origin === 'found' && $random() < .001) {
            $item['hiddenTrait'] = self::TRAITS[(int) floor($random() * count(self::TRAITS))];
        }
        return $item;
    }

    public static function starterKit(array &$build, callable $newId): void
    {
        [$kind, $model, $label] = self::STARTER_WEAPONS[$build['archetype']] ?? throw new DomainException('Invalid starter character.');
        $templates = [
            ['chassis', 0, 'Starter Chest Armor', null],
            ['legs', 0, 'Starter Leg Armor', null],
            ['weapon', $model, $label, $kind],
        ];
        foreach ($templates as [$slot, $m, $name, $weaponKind]) {
            $item = self::makeItem(['id' => $newId(), 'slot' => $slot, 'model' => $m, 'weaponKind' => $weaponKind, 'rarity' => 0, 'origin' => 'found', 'itemLevel' => 1], fn() => .5);
            $item['name'] = $name;
            $item['description'] = $slot === 'weapon'
                ? 'Level 1 starter weapon assigned to the ' . self::className($build['archetype']) . ' class.'
                : 'Level 1 armor provided when this character was created.';
            unset($item['hiddenTrait'], $item['requiredClass']);
            if ($slot === 'weapon') {
                $item['requiredClass'] = $build['archetype'];
            }
            $build['inventoryV2']['items'][] = $item;
            $build['inventoryV2']['equipped'][$slot] = $item['id'];
        }
        $build['inventoryV2']['starterBackfillComplete'] = true;
        self::syncModels($build);
    }

    /** Fills missing chest, leg and weapon slots for an existing level 1 character, once. */
    public static function backfillStarterKit(array &$build, callable $newId): array
    {
        if (($build['progression']['level'] ?? null) !== 1 || !isset(self::STARTER_WEAPONS[$build['archetype'] ?? ''])) {
            return ['added' => [], 'changed' => false, 'reason' => 'not-eligible'];
        }
        if (!isset($build['inventoryV2']) || !empty($build['inventoryV2']['starterBackfillComplete'])) {
            return ['added' => [], 'changed' => false, 'reason' => 'already-processed'];
        }
        [$kind, $model, $label] = self::STARTER_WEAPONS[$build['archetype']];
        $templates = [['chassis', (int) ($build['chassis'] ?? 0), 'Starter Chest Armor', null], ['legs', 0, 'Starter Leg Armor', null], ['weapon', $model, $label, $kind]];
        $have = array_column($build['inventoryV2']['items'], 'slot');
        $missing = array_values(array_filter($templates, fn($t) => !in_array($t[0], $have, true)));
        if (count($build['inventoryV2']['items']) + count($missing) > self::BACKPACK) {
            return ['added' => [], 'changed' => false, 'reason' => 'backpack-full'];
        }
        $added = [];
        foreach ($missing as [$slot, $m, $name, $weaponKind]) {
            $item = self::makeItem(['id' => $newId(), 'slot' => $slot, 'model' => $m, 'weaponKind' => $weaponKind, 'rarity' => 0, 'origin' => 'found', 'itemLevel' => 1], fn() => .5);
            $item['name'] = $name;
            $item['description'] = $slot === 'weapon'
                ? 'Level 1 starter weapon assigned to the ' . self::className($build['archetype']) . ' class.'
                : 'Level 1 armor granted to an existing level 1 character.';
            unset($item['hiddenTrait'], $item['requiredClass']);
            if ($slot === 'weapon') {
                $item['requiredClass'] = $build['archetype'];
            }
            $build['inventoryV2']['items'][] = $item;
            $build['inventoryV2']['equipped'][$slot] ??= $item['id'];
            $added[] = $item;
        }
        $build['inventoryV2']['starterBackfillComplete'] = true;
        if ($added) {
            self::syncModels($build);
        }
        return ['added' => $added, 'changed' => true, 'reason' => $added ? 'backfilled' : 'already-equipped'];
    }

    public static function starterWeapon(string $archetype): array
    {
        return self::STARTER_WEAPONS[$archetype] ?? throw new DomainException('Invalid starter character.');
    }

    public static function weaponKinds(): array
    {
        return array_keys(self::WEAPONS);
    }

    public static function definitions(): array
    {
        return ['rewards' => self::REWARDS, 'recipes' => self::RECIPES, 'stacks' => self::STACKS];
    }

    // ---- Inventory lookups ----

    public static function findItem(array $build, ?string $id): ?array
    {
        foreach ($build['inventoryV2']['items'] ?? [] as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        return null;
    }

    public static function offhandWeapon(array $build): ?array
    {
        $inv = $build['inventoryV2'] ?? [];
        if (($build['archetype'] ?? '') !== 'trojan' || empty($inv['offhandWeaponId'])) {
            return null;
        }
        $item = self::findItem($build, $inv['offhandWeaponId']);
        $ok = $item && $item['slot'] === 'weapon' && in_array($item['weaponKind'] ?? '', ['sword', 'bat'], true)
            && ($inv['equipped']['weapon'] ?? null) !== $item['id'];
        return $ok ? $item : null;
    }

    public static function equipped(array $build): array
    {
        $list = [];
        foreach ($build['inventoryV2']['equipped'] ?? [] as $id) {
            if ($item = self::findItem($build, $id)) {
                $list[] = $item;
            }
        }
        if ($off = self::offhandWeapon($build)) {
            $list[] = $off;
        }
        return $list;
    }

    public static function itemForSlot(array $build, string $slot): ?array
    {
        return self::findItem($build, $build['inventoryV2']['equipped'][$slot] ?? null);
    }

    private static function setCount(array $build): int
    {
        return count(array_filter(self::equipped($build), fn($i) => ($i['set'] ?? null) === 'voidreign'
            && in_array($i['slot'], ['chassis', 'head', 'hands', 'drive', 'module'], true)));
    }

    /** Battle Power contributed by one component. Agency-bound gear is not capped. */
    public static function bpParts(array $item): array
    {
        $gems = 0;
        foreach ($item['sockets'] as $gem) {
            if ($gem) {
                $gems += $gem['type'] === 'legacy' ? 1 : ($gem['rank'] === 10 ? 15 : 0);
            }
        }
        return [
            'rarity' => $item['rarity'] + 1, 'enhancement' => $item['enhancement'], 'sockets' => count($item['sockets']) * 3,
            'ga' => 2 * count(array_filter($item['affixes'], fn($a) => $a['ga'])), 'gems' => $gems, 'set' => empty($item['set']) ? 0 : 2,
        ];
    }

    public static function itemBP(array $item): int
    {
        $ordinary = array_sum(self::bpParts($item));
        return (int) (!empty($item['npcBound']) ? $ordinary + max(0, (int) ($item['agencyPower'] ?? 0)) : min(self::ITEM_BP_CAP, $ordinary));
    }

    public static function powerBreakdown(array $build): array
    {
        $p = ['level' => $build['progression']['level'], 'rebirth' => min(self::REBIRTH_CAP, $build['progression']['rebirth'] ?? 0) * 5,
            'quality' => 0, 'plus' => 0, 'sockets' => 0, 'ga' => 0, 'gems' => 0, 'set' => 0, 'agency' => 0];
        foreach (self::equipped($build) as $item) {
            $n = self::bpParts($item);
            $p['quality'] += $n['rarity'];
            $p['plus'] += $n['enhancement'];
            foreach (['sockets', 'ga', 'gems', 'set'] as $key) {
                $p[$key] += $n[$key];
            }
            if (!empty($build['agencyRival']) && !empty($item['npcBound'])) {
                $p['agency'] += max(0, (int) ($item['agencyPower'] ?? 0));
            }
        }
        if (self::setCount($build) >= 5) {
            $p['set'] += 10;
        }
        return $p + ['total' => (int) array_sum($p)];
    }

    public static function power(array $build): int
    {
        return self::powerBreakdown($build)['total'];
    }

    private static function bonuses(array $build): array
    {
        $out = [];
        $add = function (string $key, float $value) use (&$out) {
            $out[$key] = ($out[$key] ?? 0) + $value;
        };
        foreach (self::equipped($build) as $item) {
            if (!empty($build['agencyRival']) && !empty($item['npcBound'])) {
                $grade = max(0, (int) ($item['agencyPower'] ?? 0));
                $add('hp', $grade * 4);
                $add('damage', $grade * .08);
                $add('armor', $grade * .3);
            }
            if ($item['baseType'] === 'armor') {
                $add('armor', self::baseValue($item));
            }
            foreach ($item['affixes'] as $affix) {
                [$key, $unit] = self::AFFIXES[$affix['type']];
                $add($key, self::round2($affix['value'] * self::factor($item)) / ($unit === '%' ? 100 : 1));
            }
        }
        $set = self::setCount($build);
        if ($set >= 2) {
            $add('hpPercent', .1);
        }
        if ($set >= 3) {
            $add('damageReduction', .15);
        }
        return $out;
    }

    public static function combatStats(array $build): array
    {
        $pick = fn($v) => in_array($v, [0, 1, 2], true) ? $v : 0;
        $chassis = $pick($build['chassis'] ?? 0);
        $head = $pick($build['head'] ?? 0);
        $weapon = $pick($build['weapon'] ?? 0);
        $drive = $pick($build['drive'] ?? 0);
        $g = self::bonuses($build);
        $p = self::progression($build);
        [, $primary, $training, $hpPct, $armorPct, $damageBonus, $critBonus] = self::CLASSES[$build['archetype'] ?? ''] ?? self::CLASSES['strength'];
        $stages = 1 + intdiv($p['level'] - 1, 10);
        $attr = [];
        foreach (['strength', 'intelligence', 'willpower', 'dexterity'] as $key) {
            $attr[$key] = ($build['attributes'][$key] ?? 10) + ($g[$key] ?? 0) + ($training[$key] ?? 0) * $stages;
        }
        $passive = $build['combat']['passive'] ?? '';
        $passive = in_array($passive, ['reactive-armor', 'evasion-matrix'], true) ? $passive : 'assault-calibration';
        $armor = (100 + $attr['strength'] * 4 + ($g['armor'] ?? 0)) * ($passive === 'reactive-armor' ? 1.12 : 1) * (1 + $armorPct);

        $main = self::itemForSlot($build, 'weapon');
        $weaponDamage = $main && $main['baseType'] === 'damage' ? self::baseValue($main) : [13, 32, 9][$weapon];
        $levelScale = 1 + ($p['level'] - 1) * .004;
        $rebirthScale = 1 + $p['rebirth'] * .01;

        $hp = self::round((([120, 85, 175][$chassis] + [10, 0, 0][$head] + [10, 0, 30][$drive]) * 10 + ($g['hp'] ?? 0)) * (1 + ($g['hpPercent'] ?? 0)) * (1 + $hpPct));
        $damage = self::round(($weaponDamage * 10 + ($g['damage'] ?? 0)) * (1 + $attr[$primary] * .01) * (1 + ($g['damagePercent'] ?? 0)) * ($passive === 'assault-calibration' ? 1.08 : 1));
        $hp = self::round($hp * $levelScale * $rebirthScale);
        $damage = self::round($damage * $levelScale * $rebirthScale * (1 + $damageBonus));

        $armorReduction = min(.85, $armor / ($armor + 600 + $p['level'] * 10));
        $reduction = min(.75, ($g['damageReduction'] ?? 0) + ($passive === 'reactive-armor' ? .05 : 0));
        $resistances = [];
        $damageReductions = [];
        $toughness = [];
        foreach (['physical', 'fire', 'cold', 'lightning', 'poison', 'shadow'] as $type) {
            $rating = ($g[$type . 'Resistance'] ?? 0) + $attr['intelligence'] * 4 + ($g['resist'] ?? 0) * 1000;
            $resist = min(.7, $rating / ($rating + 500 + $p['level'] * 5));
            $resistances[$type] = $resist;
            $damageReductions[$type] = 1 - (1 - $armorReduction) * (1 - $resist) * (1 - $reduction);
            $toughness[$type] = self::round($hp / (1 - $damageReductions[$type]));
        }
        if (($main['fixedHitDamage'] ?? null) === 15000) {
            $damage = 15000;
        }
        $kind = $main['weaponKind'] ?? ['pulse', 'rail', 'scatter'][$weapon];
        $attackSpeed = 1 + ($g['attackSpeed'] ?? 0);
        $melee = ['sword' => .55, 'bat' => .75, 'hammer' => 1.05][$kind] ?? null;
        $rate = $melee !== null ? $melee / $attackSpeed : [.22, .65, .66][$weapon] * ($head === 2 ? .9 : 1) / $attackSpeed;
        return [
            'hp' => $hp, 'damage' => $damage, 'maxEnergy' => self::round(100 + ($g['maxEnergy'] ?? 0)),
            'crit' => min(.75, .05 + $attr['dexterity'] * .002 + ($g['crit'] ?? 0) + $critBonus),
            'critDamage' => 1.5 + ($g['critDamage'] ?? 0),
            'dodge' => min(.5, $attr['dexterity'] * .0015 + ($g['dodge'] ?? 0) + ($passive === 'evasion-matrix' ? .06 : 0)),
            'blockChance' => min(.5, $g['blockChance'] ?? 0),
            'armorReduction' => $armorReduction, 'resistances' => $resistances, 'damageReductions' => $damageReductions,
            'armor' => $armor, 'toughness' => min($toughness), 'rate' => $rate, 'mitigation' => $damageReductions['physical'],
            'speed' => ([185, 230, 145][$chassis] * [1, 1.2, .85][$drive] + ($g['speed'] ?? 0)) * ($passive === 'evasion-matrix' ? 1.06 : 1),
            'regen' => (20 + $attr['willpower'] * .2 + ($g['regen'] ?? 0)) * (1 + ($g['resourceGeneration'] ?? 0)),
            'heal' => 1 + $attr['willpower'] * .01 + ($g['heal'] ?? 0) + (['willpower' => .18, 'monk' => .12][$build['archetype'] ?? ''] ?? 0),
            'overpower' => 1 + $attr['willpower'] * .02 + ($g['overpower'] ?? 0),
            'cooldownReduction' => min(.5, $g['cooldownReduction'] ?? 0), 'resourceCostReduction' => min(.5, $g['resourceCostReduction'] ?? 0),
            'lifeOnHit' => $g['lifeOnHit'] ?? 0, 'lifeOnKill' => $g['lifeOnKill'] ?? 0,
        ];
    }

    // ---- Equipping ----

    public static function syncModels(array &$build): void
    {
        foreach (self::SLOTS as $slot) {
            $item = self::itemForSlot($build, $slot);
            if (in_array($slot, ['chassis', 'head', 'weapon', 'drive'], true)) {
                if ($item) {
                    $build[$slot] = $item['model'];
                }
            } else {
                $build['gear'][$slot] = $item ? $item['model'] : -1;
            }
        }
    }

    public static function canEquip(array $build, array $item): bool
    {
        return empty($item['requiredClass']) || $item['requiredClass'] === ($build['archetype'] ?? null);
    }

    private static function assertClass(array $build, array $item, string $prefix = 'This item'): void
    {
        if (!self::canEquip($build, $item)) {
            $class = self::CLASSES[$item['requiredClass']][0] ?? 'specified';
            throw new DomainException("$prefix requires the $class class.");
        }
    }

    private static function craftedMythics(array $items): int
    {
        return count(array_filter($items, fn($i) => $i['rarity'] === 4 && $i['origin'] === 'crafted'));
    }

    public static function equipItem(array &$build, string $id): void
    {
        $item = self::findItem($build, $id) ?? throw new DomainException('Item not found.');
        self::assertClass($build, $item);
        if (($build['inventoryV2']['offhandWeaponId'] ?? null) === $id) {
            throw new DomainException('Unequip this weapon from your off hand first.');
        }
        $current = $build['inventoryV2']['equipped'][$item['slot']] ?? null;
        $others = array_filter(self::equipped($build), fn($i) => $i['id'] !== $current);
        if ($item['rarity'] === 4 && $item['origin'] === 'crafted' && self::craftedMythics($others) >= 2) {
            throw new DomainException('Only two Crafted Mythics can be equipped. Found Mythics use normal slot limits.');
        }
        $build['inventoryV2']['equipped'][$item['slot']] = $id;
        if ($item['slot'] === 'weapon' && !in_array($item['weaponKind'] ?? '', ['sword', 'bat'], true)) {
            unset($build['inventoryV2']['offhandWeaponId']);
        }
        self::syncModels($build);
    }

    public static function equipOffhand(array &$build, string $id): void
    {
        if (($build['archetype'] ?? '') !== 'trojan') {
            throw new DomainException('Only Trojans can dual wield.');
        }
        $item = self::findItem($build, $id);
        $main = self::itemForSlot($build, 'weapon');
        if (!$item || $item['slot'] !== 'weapon' || !in_array($item['weaponKind'] ?? '', ['sword', 'bat'], true)) {
            throw new DomainException('Off hand requires a one-handed sword or impact bat.');
        }
        self::assertClass($build, $item, 'This offhand weapon');
        if (!$main || !in_array($main['weaponKind'] ?? '', ['sword', 'bat'], true)) {
            throw new DomainException('Equip a one-handed main weapon first.');
        }
        if ($main['id'] === $id) {
            throw new DomainException('A weapon cannot be held in both hands.');
        }
        $offId = $build['inventoryV2']['offhandWeaponId'] ?? null;
        $others = array_filter(self::equipped($build), fn($i) => $i['id'] !== $offId);
        if ($item['rarity'] === 4 && $item['origin'] === 'crafted' && self::craftedMythics($others) >= 2) {
            throw new DomainException('Only two Crafted Mythics can be equipped.');
        }
        $build['inventoryV2']['offhandWeaponId'] = $id;
    }

    public static function removeItem(array &$build, string $id): void
    {
        $item = self::findItem($build, $id) ?? throw new DomainException('Item not found.');
        if (($build['inventoryV2']['offhandWeaponId'] ?? null) === $id) {
            unset($build['inventoryV2']['offhandWeaponId']);
        }
        if (($build['inventoryV2']['equipped'][$item['slot']] ?? null) === $id) {
            unset($build['inventoryV2']['equipped'][$item['slot']]);
            if ($item['slot'] === 'weapon') {
                unset($build['inventoryV2']['offhandWeaponId']);
            }
        }
        self::syncModels($build);
    }

    public static function inLoadout(array $inv, string $id): bool
    {
        foreach ($inv['loadouts'] ?? [] as $loadout) {
            if (in_array($id, $loadout['equipped'], true) || ($loadout['offhandWeaponId'] ?? null) === $id) {
                return true;
            }
        }
        return false;
    }

    // ---- Stacks (supplies and Scrap) ----

    /** Scrap lives in the shared vault ($inv); supplies live on the character ($inv = its inventory). */
    public static function stackCount(array $inv, string $type): int
    {
        $def = self::STACKS[$type];
        $key = $def['category'] === 'consumables' ? 'consumableItems' : 'materialItems';
        if (isset($inv[$key])) {
            $sum = 0;
            foreach ($inv[$key] as $item) {
                if (str_starts_with($item['id'], $def['id'] . ':')) {
                    $sum += $item['quantity'];
                }
            }
            return $sum;
        }
        return $type === 'scrap' ? (int) ($inv['materials']['scrap'] ?? 0) : 3;
    }

    public static function setStackCount(array &$inv, string $type, int $quantity): void
    {
        $def = self::STACKS[$type];
        $key = $def['category'] === 'consumables' ? 'consumableItems' : 'materialItems';
        if ($quantity < 0 || $quantity > $def['maxStack'] * self::BACKPACK) {
            throw new DomainException('Invalid item quantity.');
        }
        $bag = $inv[$key] ?? [];
        $mine = fn($i) => str_starts_with($i['id'], $def['id'] . ':');
        $existing = array_values(array_filter($bag, $mine));
        $others = array_values(array_filter($bag, fn($i) => !$mine($i)));
        $needed = (int) ceil($quantity / $def['maxStack']);
        if (count($others) + $needed > self::BACKPACK) {
            throw new DomainException($def['category'] === 'consumables' ? 'Consumables bag is full.' : 'Materials bag is full.');
        }
        for ($n = 0; $n < $needed; $n++) {
            $others[] = array_merge($def, [
                'id' => $existing[$n]['id'] ?? $def['id'] . ':' . uuid4(), 'kind' => 'stack', 'itemLevel' => 1, 'rarity' => 0,
                'quantity' => min($def['maxStack'], $quantity - $n * $def['maxStack']),
            ]);
        }
        $inv[$key] = $others;
        if ($type === 'scrap') {
            $inv['materials'] = ['scrap' => $quantity];
        }
    }

    /** Keeps the legacy combat.consumables counters in step with the supply stacks. */
    public static function setSupply(array &$build, string $type, int $quantity): void
    {
        self::setStackCount($build['inventoryV2'], $type, $quantity);
        $build['combat'] ??= ['passive' => 'assault-calibration', 'skill' => 'shock-burst'];
        $build['combat']['consumables'] ??= ['repairKits' => 3, 'energyCells' => 3];
        $build['combat']['consumables'][$type === 'repair' ? 'repairKits' : 'energyCells'] = $quantity;
    }

    public static function ensureStackItems(array &$builds): void
    {
        $bankIndex = null;
        foreach (array_keys($builds) as $i) {
            if (empty($builds[$i]['inventoryV2'])) {
                continue;
            }
            $bankIndex ??= $i;
            foreach (['repair', 'energy'] as $type) {
                self::setSupply($builds[$i], $type, self::stackCount($builds[$i]['inventoryV2'], $type));
            }
        }
        if ($bankIndex !== null) {
            self::setStackCount($builds[$bankIndex]['inventoryV2'], 'scrap', self::stackCount($builds[$bankIndex]['inventoryV2'], 'scrap'));
        }
    }

    // ---- Economy ----

    public static function vendorSellValue(array $item): ?int
    {
        if (isset($item['sellValue']) && $item['sellValue'] >= 0) {
            return (int) $item['sellValue'];
        }
        return null;
    }

    /** @return array{0:string,1:?string,2:int} name, new item id, price */
    public static function vendorPurchase(array &$build, string $stockId): array
    {
        $level = min(70, 1 + 5 * intdiv(max(1, $build['progression']['level'] ?? 1) - 1, 5));
        $gear = 100 + 20 * $level;
        $stock = [
            'weapon' => ['Common class weapon', $gear], 'chassis' => ['Common frame plate', $gear], 'head' => ['Common visor', $gear],
            'repair' => ['Repair Kit', 50], 'energy' => ['Energy Cell', 50],
        ][$stockId] ?? throw new DomainException('This item is not sold by the trader.');
        [$name, $price] = $stock;
        if (($build['inventoryV2']['silver'] ?? 0) < $price) {
            throw new DomainException('Not enough credits.');
        }
        $newId = null;
        if (in_array($stockId, ['weapon', 'chassis', 'head'], true)) {
            if (count($build['inventoryV2']['items']) >= self::BACKPACK) {
                throw new DomainException('Backpack is full.');
            }
            $weapon = self::STARTER_WEAPONS[$build['archetype']] ?? throw new DomainException('No class weapon is available.');
            $isWeapon = $stockId === 'weapon';
            $item = self::makeItem(['id' => uuid4(), 'slot' => $stockId, 'model' => $isWeapon ? $weapon[1] : 0, 'weaponKind' => $isWeapon ? $weapon[0] : null, 'rarity' => 0, 'origin' => 'crafted', 'itemLevel' => $level], fn() => 0);
            if ($isWeapon) {
                $item['name'] = $weapon[2];
                $item['requiredClass'] = $build['archetype'];
            }
            $item['description'] = 'Standard equipment supplied by the Forge City trader.';
            $item['sellValue'] = intdiv($price, 4);
            $item['acquired'] = ['source' => 'vendor', 'at' => iso_now()];
            $build['inventoryV2']['items'][] = $item;
            $newId = $item['id'];
            $name = $item['name'];
        } else {
            $count = self::stackCount($build['inventoryV2'], $stockId);
            if ($count >= 99) {
                throw new DomainException('Supply stock is full (99).');
            }
            self::setSupply($build, $stockId, $count + 1);
        }
        $build['inventoryV2']['silver'] -= $price;
        return [$name, $newId, $price];
    }

    public static function craft(array &$builds, int $pilot, int $bankIndex, array $input, callable $random): array
    {
        [$rarity, $cost] = self::RECIPES[$input['recipeId'] ?? ''] ?? throw new DomainException('Recipe is unavailable.');
        $slot = $input['slot'] ?? '';
        $model = $input['model'] ?? null;
        $kind = $input['weaponKind'] ?? null;
        if (!in_array($slot, self::SLOTS, true) || !in_array($model, [0, 1, 2], true)) {
            throw new DomainException('Select a valid equipment slot and model.');
        }
        if ($slot === 'weapon' && (!is_string($kind) || !isset(self::WEAPONS[$kind])
            || (in_array($kind, ['pulse', 'rail', 'scatter'], true) && ['pulse', 'rail', 'scatter'][$model] !== $kind))) {
            throw new DomainException('Select a matching weapon type and model.');
        }
        if (count($builds[$pilot]['inventoryV2']['items']) >= self::BACKPACK) {
            throw new DomainException('Backpack is full. Free a slot before crafting.');
        }
        $scrap = self::stackCount($builds[$bankIndex]['inventoryV2'], 'scrap');
        if ($scrap < $cost) {
            throw new DomainException('Not enough Scrap.');
        }
        $item = self::makeItem(['id' => uuid4(), 'slot' => $slot, 'model' => $model, 'weaponKind' => $slot === 'weapon' ? $kind : null, 'rarity' => $rarity, 'origin' => 'crafted', 'itemLevel' => min(70, max(1, (int) ($builds[$pilot]['progression']['level'] ?? 1)))], $random);
        $item['description'] = 'Forged at the Blacksmith with rarity-scaled stats.';
        self::setStackCount($builds[$bankIndex]['inventoryV2'], 'scrap', $scrap - $cost);
        $builds[$pilot]['inventoryV2']['items'][] = $item;
        return [$item, $cost];
    }

    public static function salvage(array &$builds, int $pilot, int $bankIndex, string $id): int
    {
        $inv = $builds[$pilot]['inventoryV2'];
        $item = self::findItem($builds[$pilot], $id) ?? throw new DomainException('Select an item from this character’s backpack.');
        if (in_array($id, $inv['equipped'], true) || ($inv['offhandWeaponId'] ?? null) === $id) {
            throw new DomainException('Unequip this item before salvaging it.');
        }
        if (self::inLoadout($inv, $id)) {
            throw new DomainException('Remove this item from saved loadouts first.');
        }
        if (array_filter($item['sockets'])) {
            throw new DomainException('Remove socketed gems at Gemworks first.');
        }
        $gain = $item['rarity'] + 1;
        $current = self::stackCount($builds[$bankIndex]['inventoryV2'], 'scrap');
        if ($current + $gain > self::MATERIAL_CAP) {
            throw new DomainException('Shared Scrap storage is full.');
        }
        self::setStackCount($builds[$bankIndex]['inventoryV2'], 'scrap', $current + $gain);
        $builds[$pilot]['inventoryV2']['items'] = array_values(array_filter($builds[$pilot]['inventoryV2']['items'], fn($i) => $i['id'] !== $id));
        return $gain;
    }

    /** Workshop actions. Enchant, temper and transmute stay closed until their odds are configured. */
    public static function modify(array &$item, string $action, array $args): string
    {
        if ($action === 'repair') {
            $item['durability'] = $item['maxDurability'];
            return 'repaired';
        }
        if ($item['locked']) {
            throw new DomainException('This item is permanently unmodifiable.');
        }
        switch ($action) {
            case 'enhance':
                if ($item['enhancement'] >= 12) {
                    throw new DomainException('Enhancement is already +12.');
                }
                $item['enhancement']++;
                return 'enhanced';
            case 'endow':
                if ($item['endowment'] >= 12) {
                    throw new DomainException('This build supports Endowment through +12.');
                }
                $item['endowment']++;
                return 'endowed';
            case 'socket':
                if (count($item['sockets']) >= 2) {
                    throw new DomainException('The item already has two sockets.');
                }
                $item['sockets'][] = null;
                return 'socketed';
            case 'gem':
                $socket = $args['socket'] ?? null;
                if (!is_int($socket) || $socket < 0 || $socket >= count($item['sockets'])) {
                    throw new DomainException('Select an existing socket.');
                }
                if (($args['type'] ?? null) === null) {
                    $item['sockets'][$socket] = null;
                } else {
                    $rank = $args['rank'] ?? null;
                    if (!in_array($args['type'], ['legacy', 'core', 'matrix', 'circuit'], true) || !is_int($rank) || $rank < 1 || $rank > 10) {
                        throw new DomainException('Invalid gem.');
                    }
                    $item['sockets'][$socket] = ['type' => $args['type'], 'rank' => $rank];
                }
                return 'gemmed';
            case 'enchant':
                throw new DomainException('Enchanting ranges and Greater Affix odds are awaiting balance values.');
            case 'temper':
                throw new DomainException('Tempering chance, attempt limit, and affix ranges are awaiting balance values.');
            case 'transmute':
                throw new DomainException('Transmutation success and continuation odds are awaiting balance values.');
        }
        throw new DomainException('Unknown item action.');
    }
}
