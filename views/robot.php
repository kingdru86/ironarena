<?php
$num = function ($value, int $digits = 0): string {
    if ($value === null) {
        return '—';
    }
    $text = number_format((float) $value, $digits);
    return $digits ? rtrim(rtrim($text, '0'), '.') : $text;
};
$percent = fn($value) => $value === null ? '—' : number_format($value * 100, 1, '.', '') . '%';
?>
<div class="portal-shell robot-profile-shell">
  <?php site_header('hall'); ?>
  <main class="robot-profile-main">
  <?php if ($robot): $details = $robot['details']; $record = $robot['combatRecord']; $stats = $details['stats']; $power = $details['power']; ?>
    <div class="portal-eyebrow">IRONCLAD / PUBLIC ROBOT RECORD</div>
    <div class="robot-profile-heading">
      <div><span><?= $robot['isAi'] ? 'AI PILOT' : ($robot['world']['archived'] ? 'HISTORICAL RECORD' : 'ACTIVE ARENA RECORD') ?></span><h1><?= e($robot['name']) ?></h1><p><?= e($robot['frame']) ?> FRAME · <?= e(strtoupper($details['className'])) ?> CLASS</p></div>
      <div class="robot-profile-bp"><span>TOTAL BATTLE POWER</span><strong><?= $num($robot['battlePower']) ?></strong></div>
    </div>
    <section class="robot-profile-grid" aria-label="Public robot statistics">
      <article><span><?= $robot['isAi'] ? 'PILOT TYPE' : 'PILOT CELL #' ?></span><strong><?= $robot['isAi'] ? 'AI' : e((string) $robot['cellNumber']) ?></strong><small><?= $robot['isAi'] ? 'AUTOMATED WORLD PILOT' : 'SEVEN-DIGIT ACCOUNT ID' ?></small></article>
      <article><span>WORLD RANK</span><strong>#<?= $num($robot['rank']) ?></strong><small>TOTAL BATTLE POWER</small></article>
      <article><span>LEVEL</span><strong><?= $robot['level'] ?></strong></article>
      <article><span>REBIRTH</span><strong><?= $robot['rebirth'] ?> / 3</strong></article>
      <article><span>WORLD</span><strong><?= e(strtoupper($robot['world']['type'])) ?></strong><small><?= $robot['world']['type'] === 'eternal' ? 'PERMANENT' : 'ROUND ' . e((string) $robot['world']['round']) ?></small></article>
      <article><span>LAST VERIFIED</span><strong><?= e(gmdate('n/j/Y', strtotime($robot['updatedAt'] . ' UTC'))) ?></strong><small>SERVER-CALCULATED</small></article>
    </section>
    <?php if ($record): ?>
    <section class="robot-profile-record" aria-label="Verified PvE combat record">
      <div class="robot-profile-panel-heading"><span>VERIFIED PVE / CHARACTER RECORD</span><h2>COMBAT MASTERY</h2></div>
      <div class="robot-profile-record-grid">
        <article><span>ENCOUNTERS</span><strong><?= $num($record['encounters']) ?></strong></article>
        <article><span>WIN / LOSS / DRAW</span><strong><?= $record['wins'] ?> / <?= $record['losses'] ?> / <?= $record['draws'] ?></strong></article>
        <article><span>TOTAL DAMAGE</span><strong><?= $record['totalDamage'] === null ? '—' : $num(round($record['totalDamage'])) ?></strong></article>
        <article><span>FASTEST VICTORY</span><strong><?= $record['fastestVictory'] === null ? '—' : number_format($record['fastestVictory'], 1, '.', '') . 's' ?></strong></article>
      </div>
      <div class="robot-profile-mastery"><?php foreach ($record['tierKills'] as $tier => $kills): ?><div><span><?= e(strtoupper($tier)) ?></span><strong><?= $kills ?></strong></div><?php endforeach; ?></div>
    </section>
    <?php endif; ?>
    <section class="robot-profile-details" aria-label="Equipped loadout and combat configuration">
      <div class="robot-profile-panel-heading"><span>01 / CANONICAL RANKING VALUE</span><h2>BATTLE POWER BREAKDOWN</h2><p>Each value is calculated on the server from this robot's current progression and equipped components.</p></div>
      <div class="robot-profile-power-grid">
        <?php foreach (['LEVEL' => 'level', 'REBIRTH' => 'rebirth', 'RARITY' => 'quality', 'ENHANCEMENT' => 'plus', 'SOCKETS' => 'sockets', 'GREATER AFFIXES' => 'ga', 'GEMS' => 'gems', 'SETS' => 'set'] as $label => $key): ?>
          <article><span><?= $label ?></span><strong>+<?= e((string) $power[$key]) ?></strong></article>
        <?php endforeach; ?>
      </div>
      <div class="robot-profile-panel-heading"><span>02 / ACTIVE LOADOUT</span><h2>EQUIPPED COMPONENTS</h2><p>Only equipment currently worn by this robot is public. Backpack, bank, currencies and saved alternate loadouts are private.</p></div>
      <div class="robot-profile-equipment">
        <?php foreach ($details['equipment'] as ['slot' => $slot, 'item' => $item]): ?>
        <article class="<?= $item ? 'equipped rarity-' . e(strtolower($item['rarity'])) : 'empty' ?>">
          <div class="robot-profile-equipment-top"><span><?= e(strtoupper($slot)) ?></span><?php if ($item): ?><b><?= e($item['rarity']) ?></b><?php endif; ?></div>
          <?php if ($item): ?>
            <h3><?= e($item['name']) ?></h3><p><?= $item['origin'] ?> · RANK <?= e((string) ($item['rank'] ?? '—')) ?> · +<?= e((string) $item['enhancement']) ?> ENHANCED</p>
            <div class="robot-profile-item-values"><strong><?= $item['battlePower'] ?> BP</strong><small>ENDOWMENT +<?= e((string) $item['endowment']) ?> · TRANSMUTATION <?= e((string) $item['transmutations']) ?>/5</small></div>
            <?php if ($item['base']): ?><p class="robot-profile-base-stat"><?= e((string) $item['base']['value']) ?> <?= $item['base']['type'] ?></p><?php endif; ?>
            <?php if ($item['set']): ?><small class="robot-profile-special"><?= $item['set'] ?> SET</small><?php endif; ?>
            <?php if ($item['ability']): ?><small class="robot-profile-special"><?= $item['ability'] ?></small><?php endif; ?>
            <?php if ($item['affixes']): ?><ul class="robot-profile-affixes"><?php foreach ($item['affixes'] as $a): ?><li><?= $a['greater'] ? '★ ' : '' ?><?= $a['tempered'] ? 'TEMPERED · ' : '' ?><?= e(strtoupper($a['name'])) ?> +<?= e((string) $a['value']) ?><?= e($a['unit']) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (array_filter($item['gems'])): ?><p class="robot-profile-gems">SOCKETS: <?= e(implode(' / ', array_map(fn($g) => $g ? strtoupper($g['name']) . ' R' . $g['rank'] : 'EMPTY', $item['gems']))) ?></p><?php endif; ?>
            <p class="robot-profile-durability">DURABILITY <?= e((string) ($item['durability'] ?? '—')) ?> / 100</p>
          <?php else: ?><p>NO COMPONENT EQUIPPED</p><?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>
      <div class="robot-profile-panel-heading"><span>03 / SERVER-DERIVED PERFORMANCE</span><h2>COMBAT STAT SHEET</h2><p>Calculated from this robot's current level, rebirth, attributes, combat program, and equipped components using the same active combat engine as the Garage.</p></div>
      <div class="robot-profile-combat-grid">
        <?php
        $resistances = [];
        foreach ($stats['resistances'] as $type => $value) {
            $resistances[ucfirst($type) . ' Resistance'] = $percent($value);
        }
        $groups = [
            'CORE' => ['Maximum Life' => $num($stats['hp']), 'Toughness' => $num($stats['toughness']), 'Armor' => $num($stats['armor']), 'Movement Speed' => $num($stats['speed'], 1), 'Maximum Energy' => $num($stats['maxEnergy'])],
            'OFFENSE' => ['Attack Damage' => $num($stats['damage']), 'Attack Type' => $details['attackType'], 'Attack Interval' => $num($stats['rate'], 3) . 's', 'Critical Chance' => $percent($stats['crit']), 'Critical Damage' => $percent($stats['critDamage']), 'Overpower Bonus' => $percent($stats['overpower'] - 1)],
            'DEFENSE' => ['Physical Reduction' => $percent($stats['mitigation']), 'Dodge Chance' => $percent($stats['dodge']), 'Block Chance' => $percent($stats['blockChance'])] + $resistances,
            'RECOVERY & UTILITY' => ['Energy Regeneration' => $num($stats['regen'], 1) . '/s', 'Cooldown Reduction' => $percent($stats['cooldownReduction']), 'Energy Cost Reduction' => $percent($stats['resourceCostReduction']), 'Healing Bonus' => $percent($stats['heal'] - 1), 'Life on Hit' => $num($stats['lifeOnHit'], 1), 'Life on Kill' => $num($stats['lifeOnKill'], 1)],
        ];
        foreach ($groups as $title => $rows): ?>
          <article><h3><?= e($title) ?></h3><?php foreach ($rows as $label => $value): ?><div><span><?= e($label) ?></span><strong><?= e((string) $value) ?></strong></div><?php endforeach; ?></article>
        <?php endforeach; ?>
      </div>
      <div class="robot-profile-panel-heading"><span>04 / ROBOT CONFIGURATION</span><h2><?= e(strtoupper($details['className'])) ?> · ATTRIBUTES &amp; SKILLS</h2></div>
      <div class="robot-profile-detail-columns">
        <div class="robot-profile-stats"><?php foreach ($details['attributes'] as $name => $value): ?><div><span><?= strtoupper($name) ?></span><strong><?= e((string) ($value ?? '—')) ?></strong></div><?php endforeach; ?></div>
        <div class="robot-profile-abilities"><div><span>PASSIVE PROGRAM</span><strong><?= e($details['passive']) ?></strong></div><div><span>ACTIVE SKILL</span><strong><?= e($details['skill']) ?></strong></div></div>
      </div>
      <p class="robot-profile-disclaimer">Allocated attributes are shown separately from final combat totals. Public skills reflect the selected combat configuration.</p>
    </section>
    <section class="robot-profile-world"><span><?= $robot['world']['archived'] ? 'COMPLETED ROUND' : 'CURRENT WORLD' ?></span><h2><?= e($robot['world']['name']) ?></h2><p>This public profile displays equipped items and selected combat configuration when a matching save is available. Account information, unequipped inventory, bank contents, currencies and complete save data remain private.</p><a href="/hall-of-fame?world=<?= e(urlencode($robot['world']['id'])) ?>">VIEW WORLD RANKINGS →</a></section>
  <?php else: ?>
    <section class="robot-profile-missing"><span>PUBLIC RECORD UNAVAILABLE</span><h1>ROBOT NOT FOUND.</h1><p>This robot is not eligible for public rankings or its identity is invalid.</p><a href="/hall-of-fame">RETURN TO HALL OF FAME</a></section>
  <?php endif; ?>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / PUBLIC COMBAT RECORD</span><span>SERVER VERIFIED</span></footer>
</div>
