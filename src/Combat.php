<?php
declare(strict_types=1);

/** Server-owned turn combat. Port of public/game/turn-combat.js. */
final class Combat
{
    /** What each class technique does, for the skill buttons. Keep in step with classTechnique(). */
    private const TECHNIQUE_EFFECTS = [
        'strength' => 'Next hit taken -40% and a shield of 15% of maximum Life',
        'juggernaut' => 'Next hit taken -40% and a shield of 15% of maximum Life',
        'ravager' => '1.65x attack, better dodge until your next turn',
        'arcanist' => '1.5x attack as fire damage',
        'intelligence' => '1.5x attack as fire damage',
        'warden' => 'Restores 28% of maximum Life and adds an 8% shield',
        'willpower' => 'Restores 28% of maximum Life and adds an 8% shield',
        'stalker' => '1.55x attack, better dodge until your next turn',
        'dexterity' => '1.55x attack',
        'trojan' => '1.1x attack, then an off-hand strike',
        'assassin' => '1.35x attack, 2.25x when the enemy is at 40% Life or less',
        'ninja' => '1.18x attack and 30 toxin damage for 3 turns',
        'monk' => '1.1x attack and restores 8% of maximum Life',
        'pirate' => '1.75x attack',
        'dragon_warrior' => 'Three hits of 0.58x attack',
        'windwalker' => '1.12x attack and 2 turns of better dodge',
        'thunderstriker' => '1.35x attack as lightning damage, drains 20 enemy Energy',
    ];

    public static function skillList(array $player): array
    {
        $technique = $player['classTechnique'] ?? null;
        $skills = $technique ? [['id' => 'class-technique', 'name' => $technique['name'], 'cost' => $technique['cost'],
            'effect' => self::TECHNIQUE_EFFECTS[$player['classId'] ?? ''] ?? 'Your class technique']] : [];
        return [...$skills,
            ['id' => 'shock-burst', 'name' => 'Shock Burst', 'cost' => 25, 'effect' => '1.35x attack as lightning damage'],
            ['id' => 'repair-pulse', 'name' => 'Repair Pulse', 'cost' => 20, 'effect' => 'Restores 18% of maximum Life'],
            ['id' => 'phase-drive', 'name' => 'Phase Drive', 'cost' => 15, 'effect' => '+15% dodge for 2 turns'],
            ['id' => 'guard', 'name' => 'Guard', 'cost' => 0, 'effect' => 'Next hit taken -40%'],
        ];
    }

    public const TIERS = ['regular' => [1, 1], 'elite' => [1.35, 1.12], 'enhanced' => [1.6, 1.2], 'boss' => [2.2, 1.28], 'uber' => [3.2, 1.4], 'world' => [4.5, 1.5]];
    public const DIFFICULTIES = ['rookie' => .85, 'veteran' => 1, 'elite' => 1.18];

    private const TECHNIQUES = [
        'strength' => 25, 'trojan' => 30, 'dexterity' => 25, 'assassin' => 30, 'ninja' => 25, 'monk' => 25,
        'pirate' => 30, 'dragon_warrior' => 30, 'windwalker' => 20, 'willpower' => 25, 'intelligence' => 30, 'thunderstriker' => 30,
    ];
    private const TECHNIQUE_NAMES = [
        'strength' => 'Bulwark Protocol', 'trojan' => 'Twin Cyclone', 'dexterity' => 'Precision Volley', 'assassin' => 'Shadow Execution',
        'ninja' => 'Toxic Blade Protocol', 'monk' => 'Restorative Palm', 'pirate' => 'Cannon Barrage', 'dragon_warrior' => 'Dragon Chain',
        'windwalker' => 'Gale Dance', 'willpower' => 'Healing Current', 'intelligence' => 'Thermal Burst', 'thunderstriker' => 'Arc Surge',
    ];
    private const TRAITS = [
        'venomous_corruption' => ['name' => 'Venomous Corruption', 'kind' => 'dot', 'chance' => .20, 'damage' => 180, 'ticks' => 3, 'damageType' => 'toxic'],
        'infernal_ignition' => ['name' => 'Infernal Ignition', 'kind' => 'dot', 'chance' => .18, 'damage' => 150, 'ticks' => 3, 'damageType' => 'fire'],
        'serrated_wound' => ['name' => 'Serrated Wound', 'kind' => 'dot', 'chance' => .17, 'damage' => 120, 'ticks' => 3, 'damageType' => 'bleed'],
        'static_disruption' => ['name' => 'Static Disruption', 'kind' => 'shock', 'chance' => .12, 'drain' => 20],
        'cryo_lock' => ['name' => 'Cryo Lock', 'kind' => 'slow', 'chance' => .15, 'slow' => .25, 'duration' => 3],
        'life_siphon' => ['name' => 'Life Siphon', 'kind' => 'siphon', 'chance' => .15, 'heal' => 75],
        'armor_shatter' => ['name' => 'Armor Shatter', 'kind' => 'armor-break', 'chance' => .12, 'bonus' => .15, 'duration' => 3],
        'energy_leech' => ['name' => 'Energy Leech', 'kind' => 'drain', 'chance' => .16, 'drain' => 30, 'restore' => 15],
    ];

    private array $state;
    /** @var callable */
    private $random;

    private function __construct(array $state, callable $random)
    {
        $this->state = $state;
        $this->random = $random;
    }

    private function roll(): float
    {
        return max(0.0, min(0.999999999, ($this->random)()));
    }

    private static function fighter(array $build, ?string $tier = null): array
    {
        $s = Items::combatStats($build);
        [$hpScale, $damageScale] = $tier ? self::TIERS[$tier] : [1, 1];
        $hp = max(1, Items::round($s['hp'] * $hpScale));
        $energy = max(1, $s['maxEnergy']);
        $weapon = Items::itemForSlot($build, 'weapon');
        $off = Items::offhandWeapon($build);
        $classId = $build['classId'] ?? $build['archetype'] ?? 'strength';
        $mainBase = max(1, $weapon['baseValue'] ?? 1);
        $trait = fn(?array $w) => $w && ($w['origin'] ?? '') === 'found' && isset(self::TRAITS[$w['hiddenTrait'] ?? '']) ? $w['hiddenTrait'] : null;
        return [
            'name' => $build['name'], 'level' => $build['progression']['level'] ?? 1, 'bp' => Items::power($build),
            'hp' => $hp, 'maxHp' => $hp, 'energy' => $energy, 'maxEnergy' => $energy,
            'damage' => max(1, Items::round($s['damage'] * $damageScale)),
            'critical' => max(0, min(.75, $s['crit'])), 'critDamage' => $s['critDamage'], 'dodge' => max(0, min(.5, $s['dodge'])),
            'block' => $s['blockChance'], 'armor' => $s['armorReduction'], 'resistances' => $s['resistances'],
            'damageReduction' => $s['damageReductions'], 'weapon' => $weapon['name'] ?? 'Standard Weapon',
            'hiddenTrait' => $trait($weapon), 'classId' => $classId, 'className' => Items::className($build['archetype'] ?? 'strength'),
            'classTechnique' => isset(self::TECHNIQUES[$classId]) ? ['name' => self::TECHNIQUE_NAMES[$classId], 'cost' => self::TECHNIQUES[$classId]] : null,
            'offhand' => $off ? ['name' => $off['name'], 'power' => min(.75, max(.3, .55 * ($off['baseValue'] ?: 1) / $mainBase)), 'hiddenTrait' => $trait($off)] : null,
            'shield' => 0, 'statuses' => [], 'guard' => 0, 'phase' => 0, 'ability' => 'shock-burst', 'supplies' => ['repair' => 3, 'energy' => 3],
        ];
    }

    public static function create(array $build, int $pilot, string $tier, string $difficulty, array $supplies, ?array $opponent = null): array
    {
        if (!isset(self::TIERS[$tier]) || !isset(self::DIFFICULTIES[$difficulty])) {
            throw new DomainException('Unknown enemy tier.');
        }
        // The enemy mirrors the player's equipment tier so starter fights stay fair.
        $names = ['regular' => 'Rook Sentinel', 'elite' => 'Voss Enforcer', 'enhanced' => 'Nyx Reaver', 'boss' => 'Commander Ash', 'uber' => 'Guardian Vega', 'world' => 'Destroyer Hex'];
        $enemy = $opponent ?? array_merge($build, [
            'name' => $names[$tier],
            'weapon' => ['regular' => 0, 'elite' => 1, 'enhanced' => 2, 'boss' => 1, 'uber' => 1, 'world' => 1][$tier],
            'archetype' => 'strength',
            'attributes' => ['strength' => 12, 'intelligence' => 12, 'willpower' => 12, 'dexterity' => 12],
        ]);
        $p = self::fighter($build);
        // A rival fights with its own loadout: no tier or difficulty scaling.
        $e = self::fighter($enemy, $opponent ? null : $tier);
        if (!$opponent) {
            $e['damage'] = max(1, Items::round($e['damage'] * self::DIFFICULTIES[$difficulty]));
        }
        // Early regular enemies have less Life so first fights are short: half at level 1, full from level 6.
        if (!$opponent && $tier === 'regular') {
            $share = min(1, .5 + .1 * (max(1, $p['level']) - 1));
            $e['hp'] = $e['maxHp'] = max(1, Items::round($e['hp'] * $share));
        }
        $p['supplies'] = $supplies;
        $p['ability'] = $build['combat']['skill'] ?? 'shock-burst';
        return [
            'version' => 1, 'damageScaleVersion' => 2, 'turn' => 1, 'status' => 'active', 'mode' => 'pve', 'tier' => $tier,
            'difficulty' => $difficulty, 'pilot' => $pilot, 'player' => $p, 'enemy' => $e,
            'log' => [
                ['turn' => 0, 'type' => 'system', 'text' => "Battle initiated: {$p['name']} vs {$e['name']}."],
                ['turn' => 1, 'type' => 'system', 'text' => 'Your turn — choose Attack, Skills, Items, or Run.'],
            ],
            'outcome' => null,
        ];
    }

    private function event(string $type, string $text): void
    {
        $this->state['log'][] = ['turn' => $this->state['turn'], 'type' => $type, 'text' => $text];
        $this->state['log'] = array_slice($this->state['log'], -90);
    }

    private static function strongest(array $fighter, string $kind, string $field): float
    {
        $best = 0;
        foreach ($fighter['statuses'] as $s) {
            if ($s['kind'] === $kind) {
                $best = max($best, $s[$field]);
            }
        }
        return $best;
    }

    private function hit(array &$a, array &$t, string $source = 'Attack', float $power = 1, string $element = 'physical', ?string $trait = null): void
    {
        if ($this->roll() < $t['dodge'] + ($t['phase'] > 0 ? .15 : 0)) {
            $this->event('dodge', "{$t['name']} dodges $source.");
            return;
        }
        $critical = $this->roll() < $a['critical'];
        $mitigation = max(0, min(.9, $t['damageReduction'][$element] ?? $t['armor']));
        $damage = max(1, Items::round($a['damage'] * $power * ($critical ? $a['critDamage'] : 1) * (1 - $mitigation) * (1 + self::strongest($t, 'armor-break', 'bonus'))));
        if ($t['guard'] > 0) {
            $damage = max(1, Items::round($damage * .6));
        }
        if ($t['shield'] > 0) {
            $absorbed = min($t['shield'], $damage);
            $t['shield'] -= $absorbed;
            $damage -= $absorbed;
        }
        $t['hp'] = max(0, $t['hp'] - $damage);
        $this->event($critical ? 'critical' : 'attack', "{$a['name']} uses $source" . ($critical ? ' — CRITICAL!' : '') . " {$t['name']} takes $damage damage.");
        if ($damage > 0 && $t['hp'] > 0) {
            $this->trigger($a, $t, $trait);
        }
    }

    private function trigger(array &$a, array &$t, ?string $override): void
    {
        $id = $override ?: $a['hiddenTrait'];
        $trait = self::TRAITS[$id] ?? null;
        if (!$trait || $this->roll() >= $trait['chance']) {
            return;
        }
        $this->event('trait', "{$a['name']} activates {$trait['name']}!");
        if ($trait['kind'] === 'siphon') {
            $heal = min($trait['heal'], $a['maxHp'] - $a['hp']);
            $a['hp'] += $heal;
            $this->event('heal', "{$a['name']} siphons $heal Life.");
            return;
        }
        if ($trait['kind'] === 'drain' || $trait['kind'] === 'shock') {
            $amount = min($trait['drain'], $t['energy']);
            $t['energy'] -= $amount;
            if ($trait['kind'] === 'drain') {
                $a['energy'] = min($a['maxEnergy'], $a['energy'] + min($trait['restore'], $amount));
            } else {
                $t['shockTurns'] = 1;
            }
            $this->event('trait', "{$t['name']} loses $amount Energy" . ($trait['kind'] === 'shock' ? ' and is disrupted.' : '.'));
            return;
        }
        $duration = (int) ($trait['kind'] === 'dot' ? $trait['ticks'] : ceil($trait['duration']));
        $t['statuses'] = array_values(array_filter($t['statuses'], fn($s) => $s['id'] !== $id));
        $t['statuses'][] = [
            'id' => $id, 'name' => $trait['name'], 'kind' => $trait['kind'], 'remaining' => $duration,
            'tickDamage' => $trait['kind'] === 'dot' ? $trait['damage'] / $trait['ticks'] : 0,
            'damageType' => $trait['damageType'] ?? '', 'slow' => $trait['slow'] ?? 0, 'bonus' => $trait['bonus'] ?? 0,
        ];
        $this->event('trait', "{$t['name']} is affected by {$trait['name']} ($duration turns).");
    }

    private function tick(array &$who): void
    {
        $remaining = [];
        foreach ($who['statuses'] as $s) {
            if ($s['kind'] === 'dot') {
                $amount = min($who['hp'], max(0, Items::round($s['tickDamage'])));
                $who['hp'] -= $amount;
                $this->event('status', "{$who['name']} suffers $amount {$s['damageType']} damage from {$s['name']}.");
            }
            $s['remaining']--;
            if ($s['remaining'] > 0 && $who['hp'] > 0) {
                $remaining[] = $s;
            }
        }
        $who['statuses'] = $remaining;
        $who['guard'] = 0;
        if ($who['phase'] > 0) {
            $who['phase']--;
        }
    }

    private function finished(): bool
    {
        $p = $this->state['player']['hp'];
        $e = $this->state['enemy']['hp'];
        if ($p > 0 && $e > 0) {
            return false;
        }
        $outcome = $e <= 0 && $p > 0 ? 'victory' : ($p <= 0 && $e > 0 ? 'defeat' : 'draw');
        $this->state['status'] = 'finished';
        $this->state['outcome'] = $outcome;
        $this->event('system', ['victory' => 'VICTORY — enemy defeated.', 'defeat' => 'DEFEAT — robot disabled.', 'draw' => 'DRAW.'][$outcome]);
        return true;
    }

    private function heal(array &$who, float $share): int
    {
        $amount = min($who['maxHp'] - $who['hp'], Items::round($who['maxHp'] * $share));
        $who['hp'] += $amount;
        return $amount;
    }

    private function technique(array &$a, array &$t): void
    {
        switch ($a['classId']) {
            case 'strength':
                $a['guard'] = 1;
                $a['shield'] += Items::round($a['maxHp'] * .15);
                $this->event('skill', "{$a['name']} activates Bulwark Protocol and raises a defensive shield.");
                break;
            case 'trojan':
                $this->hit($a, $t, 'Twin Cyclone', 1.1);
                if ($t['hp'] > 0 && $a['offhand']) {
                    $this->hit($a, $t, $a['offhand']['name'], max(.25, $a['offhand']['power']), 'physical', $a['offhand']['hiddenTrait']);
                }
                break;
            case 'dexterity':
                $this->hit($a, $t, 'Precision Volley', 1.55);
                break;
            case 'assassin':
                $this->hit($a, $t, 'Shadow Execution', $t['hp'] / $t['maxHp'] <= .4 ? 2.25 : 1.35);
                break;
            case 'ninja':
                $this->hit($a, $t, 'Toxic Blade Protocol', 1.18);
                if ($t['hp'] > 0) {
                    $t['statuses'] = array_values(array_filter($t['statuses'], fn($s) => $s['id'] !== 'ninja-toxin'));
                    $t['statuses'][] = ['id' => 'ninja-toxin', 'name' => 'Toxin Circuit', 'kind' => 'dot', 'remaining' => 3, 'tickDamage' => 30, 'damageType' => 'toxic'];
                    $this->event('status', "{$t['name']} is affected by Toxin Circuit.");
                }
                break;
            case 'monk':
                $this->hit($a, $t, 'Restorative Palm', 1.1);
                $amount = $this->heal($a, .08);
                $this->event('heal', "{$a['name']} recovers $amount Life.");
                break;
            case 'pirate':
                $this->hit($a, $t, 'Cannon Barrage', 1.75);
                break;
            case 'dragon_warrior':
                for ($i = 0; $i < 3 && $t['hp'] > 0; $i++) {
                    $this->hit($a, $t, 'Dragon Chain ' . ($i + 1), .58);
                }
                break;
            case 'windwalker':
                $a['phase'] = 2;
                $this->hit($a, $t, 'Gale Dance', 1.12);
                break;
            case 'willpower':
                $amount = $this->heal($a, .28);
                $a['shield'] += Items::round($a['maxHp'] * .08);
                $this->event('heal', "{$a['name']} uses Healing Current for $amount Life and a barrier.");
                break;
            case 'intelligence':
                $this->hit($a, $t, 'Thermal Burst', 1.5, 'fire');
                break;
            case 'thunderstriker':
                $this->hit($a, $t, 'Arc Surge', 1.35, 'lightning');
                $drained = min(20, $t['energy']);
                $t['energy'] -= $drained;
                $this->event('skill', "{$t['name']} loses $drained Energy.");
                break;
            default:
                throw new DomainException('Unknown class technique.');
        }
    }

    public static function act(array $state, string $action, ?string $choice, callable $random): array
    {
        if (($state['status'] ?? '') !== 'active') {
            throw new DomainException('Battle has already finished.');
        }
        if (!in_array($action, ['attack', 'skill', 'item', 'run'], true)) {
            throw new DomainException('Invalid battle command.');
        }
        $combat = new self($state, $random);
        $combat->resolve($action, $choice);
        return $combat->state;
    }

    private function resolve(string $action, ?string $choice): void
    {
        $p = &$this->state['player'];
        $e = &$this->state['enemy'];
        if ($action === 'run') {
            $this->state['status'] = 'finished';
            $this->state['outcome'] = 'escaped';
            $this->event('system', "{$p['name']} escaped the PvE encounter.");
            return;
        }
        if ($action === 'attack') {
            $slowed = self::strongest($p, 'slow', 'slow');
            if ($slowed > 0 && $this->roll() < $slowed) {
                $this->event('status', "{$p['name']} is slowed and misses the attack.");
            } else {
                $this->hit($p, $e);
                if ($p['offhand'] && $e['hp'] > 0) {
                    $this->hit($p, $e, $p['offhand']['name'], $p['offhand']['power'], 'physical', $p['offhand']['hiddenTrait']);
                }
            }
        } elseif ($action === 'skill') {
            $costs = ['shock-burst' => 25, 'repair-pulse' => 20, 'phase-drive' => 15, 'guard' => 0, 'class-technique' => self::TECHNIQUES[$p['classId']] ?? 25];
            $cost = $costs[$choice] ?? throw new DomainException('Unknown combat skill.');
            if ($p['energy'] < $cost) {
                throw new DomainException('Not enough Energy.');
            }
            $p['energy'] -= $cost;
            if ($choice === 'class-technique') {
                $this->technique($p, $e);
            } elseif ($choice === 'shock-burst') {
                $this->hit($p, $e, 'Shock Burst', 1.35, 'lightning');
            } elseif ($choice === 'repair-pulse') {
                $amount = $this->heal($p, .18);
                $this->event('heal', "{$p['name']} repairs $amount Life.");
            } elseif ($choice === 'phase-drive') {
                $p['phase'] = 2;
                $this->event('skill', "{$p['name']} activates Phase Drive (evasion for 2 turns).");
            } else {
                $p['guard'] = 1;
                $this->event('skill', "{$p['name']} braces for the next attack.");
            }
        } else {
            if (!in_array($choice, ['repair', 'energy'], true)) {
                throw new DomainException('Unknown combat item.');
            }
            if ($p['supplies'][$choice] <= 0) {
                throw new DomainException("No $choice supplies remain.");
            }
            $p['supplies'][$choice]--;
            if ($choice === 'repair') {
                $amount = $this->heal($p, .35);
                $this->event('item', "{$p['name']} uses Repair Kit and restores $amount Life.");
            } else {
                $restored = min($p['maxEnergy'] - $p['energy'], 60);
                $p['energy'] += $restored;
                $this->event('item', "{$p['name']} uses Energy Cell and restores $restored Energy.");
            }
        }
        if ($this->finished()) {
            return;
        }
        $this->tick($e);
        if ($this->finished()) {
            return;
        }
        $frozen = self::strongest($e, 'slow', 'slow');
        if (!empty($e['shockTurns'])) {
            $e['shockTurns'] = 0;
            $this->event('trait', "{$e['name']} is disrupted and loses its action.");
        } elseif ($frozen > 0 && $this->roll() < $frozen) {
            $this->event('status', "{$e['name']} is slowed by Frost and loses this action.");
        } elseif ($e['energy'] >= 25 && $this->roll() < .2) {
            $e['energy'] -= 25;
            $this->hit($e, $p, 'Core Strike', 1.2, 'lightning');
        } else {
            $this->hit($e, $p);
        }
        if ($this->finished()) {
            return;
        }
        $this->tick($p);
        if ($this->finished()) {
            return;
        }
        $p['energy'] = min($p['maxEnergy'], $p['energy'] + 12);
        $e['energy'] = min($e['maxEnergy'], $e['energy'] + 12);
        $this->state['turn']++;
        $this->event('system', "Turn {$this->state['turn']} — choose an action.");
    }
}
