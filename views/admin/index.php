<div class="portal-eyebrow">IRONCLAD / ADMINISTRATION / INDEX</div>
<div class="admin-heading"><div><h1>CONTROL<br><em>INDEX.</em></h1><p>Open the protected player, item, announcement, activity, and Wastelands tools from the staff sidebar.</p></div><span>SECTION 00 / INDEX</span></div>
<section class="admin-index-grid">
  <div><span>ACTIVE WORLDS</span><strong><?= count($status['servers']) ?></strong><small>SEASONAL · BLITZ · ETERNAL</small></div>
  <div><span>PLAYERS ONLINE</span><strong><?= (int) $status['playersOnline'] ?></strong><small>ACTIVE WITHIN 2 MINUTES</small></div>
  <div><span>WORLD MODES</span><strong>03</strong><small>FIXED GAME WORLDS</small></div>
</section>
<section class="admin-index-nav" aria-label="Administrative destinations">
  <h2>MANAGEMENT SECTIONS</h2>
  <div class="admin-index-links">
    <?php foreach ([
        ['/admin/users?type=players', 'PLAYERS', 'Search, inspect accounts and notes', 'LIVE'],
        ['/admin/users?type=ai', 'AI BOTS', 'Browse standard bots and agency rivals', 'LIVE'],
        ['/admin/users?create=1#admin-user-create', 'CREATE USER', 'Player or AI creation workflow setup', 'SETUP'],
        ['/admin/staff', 'STAFF RANKS', 'Ranks, permissions and who holds them', 'LIVE'],
        ['/admin/items', 'ITEM OPERATIONS', 'Controlled grants and equipment tools', 'LIVE'],
        ['/admin/announcements', 'ANNOUNCEMENTS', 'Publish world news and notices', 'LIVE'],
        ['/admin/wastelands', 'WASTELANDS', 'Manage published and hidden locations', 'LIVE'],
        ['/admin/activity', 'LOGS & AUDIT', 'Inspect player activity and staff actions', 'LIVE'],
        ['/admin/hall-of-fame', 'HALL OF FAME', 'Rankings and projection backfill', 'LIVE'],
        ['/admin/settings', 'SETTINGS', 'World configuration section', 'SETUP'],
    ] as [$href, $name, $detail, $state]): ?>
      <?php if (!admin_allows($user, $href)) continue; ?>
      <a href="<?= e($href) ?>"><strong><?= e($name) ?></strong><small><?= e($detail) ?></small><span><?= e($state) ?> →</span></a>
    <?php endforeach; ?>
  </div>
</section>
