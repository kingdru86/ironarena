<div class="portal-shell actives-shell">
  <?php site_header('actives'); ?>
  <main class="actives-main">
    <div class="portal-eyebrow">IRONCLAD / LIVE NETWORK</div>
    <h1>ACTIVE<br><em>PILOTS.</em></h1>
    <p class="actives-intro">Human pilots appear after a recent game heartbeat. Named AI pilots act while a human is present in their world. Agency rivals train and compete on each world independently.</p>
    <div class="actives-summary"><span><b></b> NETWORK ONLINE</span><strong><?= count($pilots) ?></strong><small><?= count($pilots) ?> HUMAN · 0 AI</small></div>
    <?php if (!$pilots): ?>
      <div class="actives-empty">No pilots are currently broadcasting an active signal.</div>
    <?php else: ?>
      <div class="actives-worlds">
      <?php foreach (['seasonal', 'blitz', 'eternal'] as $mode): $group = array_filter($pilots, fn($p) => $p['worldMode'] === $mode); ?>
        <section class="actives-world">
          <header><span><?= strtoupper($mode) ?></span><strong><?= count($group) ?> HUMAN · 0 AI</strong></header>
          <div>
          <?php foreach ($group as $p): ?>
            <article><i></i><span><?php if ($p['publicCharacterId']): ?><a href="/robots/<?= e($p['publicCharacterId']) ?>" aria-label="View <?= e($p['callsign']) ?>'s robot stats"><?= e($p['callsign']) ?></a><?php else: ?><strong><?= e($p['callsign']) ?></strong><?php endif; ?><small><?= e($p['worldName']) ?></small></span><b>ACTIVE</b></article>
          <?php endforeach; ?>
          <?php if (!$group): ?><p>NO ACTIVE SIGNALS</p><?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / PUBLIC PRESENCE NETWORK</span><span>RECENT ACTIVITY · MAXIMUM 100</span></footer>
</div>
