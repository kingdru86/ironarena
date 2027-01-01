<div class="portal-shell wastelands-page" data-presence data-transmission="<?= e($serverId) ?>">
  <?php site_header('explore', 'game'); ?>
  <main class="wl-wrap">
    <div class="wl-dashboard" data-wastelands="<?= e($serverId) ?>">
      <aside class="wl-town-nav">
        <div class="wl-aside-heading">EXPLORE / DISTRICTS</div>
        <button type="button" class="wl-menu-toggle" aria-expanded="false" aria-controls="wl-district-links">DESTINATIONS <span aria-hidden="true">▾</span></button>
        <nav id="wl-district-links" aria-label="Explore destinations">
          <?php
          $groups = ['hub' => 'CITY HUB', 'field' => 'FIELD OPERATIONS', 'services' => 'CITY SERVICES', 'combat' => 'COMBAT', 'character' => 'YOUR ROBOT'];
          $previous = null;
          foreach ($nav as $entry): ?>
            <div>
              <?php if ($entry['group'] !== $previous): $previous = $entry['group']; ?><span class="wl-nav-group"><?= e($groups[$entry['group']] ?? $entry['group']) ?></span><?php endif; ?>
              <?php if ($entry['id'] === 'wastelands'): ?>
                <div class="wl-town-link is-active" aria-current="page"><span aria-hidden="true"><?= e($entry['icon']) ?></span><div><strong><?= e($entry['label']) ?></strong><small><?= e($entry['description']) ?></small></div></div>
              <?php else: ?>
                <a href="<?= e($entry['href']) ?>" class="wl-town-link"><span aria-hidden="true"><?= e($entry['icon']) ?></span><div><strong><?= e($entry['label']) ?></strong><small><?= e($entry['description']) ?></small></div></a>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </nav>
      </aside>
      <div class="wl-center-column">
        <div data-announcement></div>
        <section class="wl-landscape" aria-labelledby="wasteland-title">
          <div class="wl-hero-content">
            <span class="wl-kicker">IRONCLAD / OUTSIDE THE WALLS</span>
            <h1 id="wasteland-title">THE WASTELANDS</h1>
            <p>A lawless expanse of ruined industry, rogue machines, secret facilities and undiscovered threats.</p>
          </div>
        </section>
        <nav class="wl-tabs" aria-label="Wastelands sections" data-tabs></nav>
        <div data-error></div>
        <div data-body></div>
      </div>
      <aside class="wl-news-column" data-news></aside>
    </div>
  </main>
</div>
