<div class="portal-shell hof-shell">
  <?php site_header('hall'); ?>
  <main class="hof-main">
    <div class="portal-eyebrow">IRONCLAD / WASTELANDS / FIRSTS</div>
    <h1>WORLD <em><?= $clears ? 'FIRST CLEARS.' : 'DISCOVERERS.' ?></em></h1>
    <p class="hof-intro"><?= $clears ? 'The first claimed Raider Camp and dungeon victories in each world. Combat rewards follow the normal victory claim rules.' : 'The pilots who first uncovered hidden gates, raider camps, dungeons, and unknown structures on their world. Records are server-owned and permanent.' ?></p>
    <nav style="display:flex;gap:14px;flex-wrap:wrap;margin:25px 0">
      <a href="/hall-of-fame">← BATTLE POWER HALL</a>
      <a href="/hall-of-fame/discoveries?world=<?= e(urlencode($server['id'] ?? '')) ?>">DISCOVERIES</a>
      <a href="/hall-of-fame/discoveries?record=clears&amp;world=<?= e(urlencode($server['id'] ?? '')) ?>">FIRST CLEARS</a>
      <?php foreach ($worlds as $w): ?>
        <a href="/hall-of-fame/discoveries?<?= $clears ? 'record=clears&amp;' : '' ?>world=<?= e(urlencode($w['id'])) ?>" style="font-weight:<?= $w['id'] === ($server['id'] ?? null) ? 800 : 400 ?>"><?= e($w['name']) ?></a>
      <?php endforeach; ?>
    </nav>
    <section style="display:grid;gap:12px">
      <?php if (!$rows): ?>
        <p>No public <?= $clears ? 'first clears' : 'world-first discoveries' ?> have been recorded in this world yet.</p>
      <?php else: foreach ($rows as $i => $item): ?>
        <article style="padding:20px;border:1px solid #39475c;border-radius:8px">
          <small><?= $clears ? 'FIRST CLEAR' : 'DISCOVERY' ?> <?= str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT) ?> / <?= e(str_replace('-', ' ', strtoupper($item['kind']))) ?></small>
          <h2 style="margin:8px 0"><?= e($item['name']) ?></h2>
          <p><strong><?= e($item['character_name']) ?></strong><?= $clears ? '' : ' · Pilot ' . e($item['callsign']) ?></p>
          <small><?= e(str_replace('-', ' ', $item['region'])) ?> · <time data-local datetime="<?= e($item['at']) ?>"><?= e($item['at']) ?></time></small>
        </article>
      <?php endforeach; endif; ?>
    </section>
  </main>
</div>
