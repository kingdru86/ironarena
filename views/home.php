<div class="portal-shell welcome-shell">
  <?php site_header('home'); ?>
  <main class="welcome-main welcome-login-layout welcome-home-main">
    <div class="welcome-hero-backdrop" aria-hidden="true"></div>
    <div class="welcome-world-status" aria-label="World cycle status">
      <?php foreach ($worlds as $w):
          $end = $w['ends_at'] ? strtotime($w['ends_at'] . ' UTC') : null;
          $days = $end ? max(0, (int) ceil(($end - time()) / 86400)) : null; ?>
        <div class="welcome-world-card">
          <div><strong><?= e(mode_label($w)) ?></strong><span><?= $w['mode'] === 'eternal' ? 'PERMANENT WORLD' : strtoupper(gmdate('M j, Y', $end)) . ' CYCLE END' ?></span></div>
          <small><?= $w['mode'] === 'eternal' ? 'NO SCHEDULED RESET' : "$days DAYS REMAINING" ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <section class="welcome-copy welcome-story-panel">
      <div class="portal-eyebrow">FREE ONLINE ROBOT COMBAT RPG</div>
      <h1>FORGE YOUR<br><em>WAR MACHINE.</em></h1>
      <p class="welcome-description"><strong>Ironclad Robot Arena</strong> is a world-based combat RPG where every component, attribute, and tactical decision shapes your machine.</p>
      <p class="welcome-subcopy">Build one of twelve combat classes, recover powerful equipment, fight hostile machines, and climb the Hall of Fame across Seasonal, Blitz, and Eternal worlds.</p>
      <div class="welcome-story-links"><a href="/hall-of-fame">VIEW HALL OF FAME</a></div>
    </section>
    <aside class="welcome-access-panel" aria-label="Account access">
      <div class="welcome-access-accent" aria-hidden="true"></div>
      <div class="welcome-access-heading"><div><span>SECURE PILOT NETWORK</span><h2><?= $user ? 'PILOT ACCESS' : 'ACCOUNT LOGIN' ?></h2></div><i aria-hidden="true">◆</i></div>
      <?php if ($user): ?>
        <p class="welcome-access-intro">Your account is authenticated and ready to reconnect to the arena network.</p>
        <div class="welcome-pilot-status"><span>ACTIVE PILOT</span><strong><?= e(strtoupper($user['callsign'])) ?></strong><small><b></b> SYSTEM ONLINE · SECURE CONNECTION</small></div>
        <a class="portal-primary welcome-access-button" href="/play">CONTINUE PLAYING →</a>
      <?php else: ?>
        <p class="welcome-access-intro">Access your pilots, equipment, world progress, and active combat unit from one account.</p>
        <?php require __DIR__ . '/login-form.php'; ?>
        <div class="welcome-connection"><span><b></b> SYSTEM ONLINE</span><span>SECURE CONNECTION</span></div>
        <div class="welcome-panel-links"><a href="/forgot-password">RECOVER ACCOUNT</a><a href="/signup">CREATE NEW PILOT</a></div>
      <?php endif; ?>
    </aside>
  </main>
</div>
