<?php
$uptime = function (?string $since): string {
    if (!$since) {
        return '—';
    }
    $s = max(0, time() - strtotime($since));
    [$d, $h, $m] = [intdiv($s, 86400), intdiv($s % 86400, 3600), intdiv($s % 3600, 60)];
    return $d ? "{$d}d {$h}h" : ($h ? "{$h}h {$m}m" : "{$m}m");
};
$training = function (array $server): string {
    if ($server['agencyPilots'] < 6) {
        return 'SETUP';
    }
    $recent = $server['agencyLastActionAt'] && time() - strtotime($server['agencyLastActionAt']) < 900;
    return $server['agencyNextTickAt'] && $recent ? 'TRAINING' : 'WAITING';
};
/** A UTC time that admin.js rewrites into the viewer's local time. */
$when = function (?string $iso, string $format = 'datetime'): string {
    if (!$iso) {
        return '';
    }
    $t = strtotime($iso);
    return '<time datetime="' . gmdate('c', $t) . '" data-local="' . $format . '">' . gmdate($format === 'date' ? 'n/j/Y' : ($format === 'time' ? 'H:i' : 'n/j/Y, H:i:s'), $t) . '</time>';
};
$groups = [
    'General' => [['index', '/admin', 'Index'], ['settings', '/admin/settings', 'Basic Settings'], ['announcements', '/admin/announcements', 'Add Announcement']],
    'Staff Roles' => [['staff', '/admin/staff', 'Staff Ranks'], ['staff', '/admin/staff/create', 'Create Rank'], ['staff', '/admin/staff/manage', 'Manage Staff']],
    'Users' => [['users', '/admin/users?type=players', 'Player Directory'], ['users', '/admin/users?type=ai', 'AI Bot Directory'], ['users', '/admin/users?create=1#admin-user-create', 'Create User (setup)'],
        ['users', '/admin/users', 'Edit User (details)'], ['users', '/admin/tools/user-inventory', 'Edit User Inventory'], ['users', '/admin/tools/user-stats', 'Edit Stats & Equipment'], ['users', '/admin/tools/ai-behavior', 'AI Behavior Settings', true]],
    'Items' => [['items', '/admin/items', 'Item Operations'], ['items', '/admin/tools/item-create', 'Create New Item', true], ['items', '/admin/tools/item-edit', 'Edit Item', true],
        ['items', '/admin/tools/item-types', 'Item Types & Rarities', true], ['items', '/admin/items', 'Controlled Test Grant']],
    'Logs' => [['activity', '/admin/activity', 'Player Activity'], ['activity', '/admin/activity?category=income', 'Economy Logs', true], ['activity', '/admin/tools/bank-logs', 'Bank Transfer Logs', true],
        ['activity', '/admin/activity?category=item', 'Item Transfer Logs', true], ['activity', '/admin/activity', 'Administrator Logs']],
    'World Management' => [['hall-of-fame', '/admin/hall-of-fame', 'Hall Of Fame'], ['servers', '/admin/wastelands', 'Wastelands Management'], ['items', '/admin/tools/enemies', 'Enemies & Bosses', true],
        ['items', '/admin/tools/shops', 'Shops & Stock', true], ['settings', '/admin/wastelands', 'Explore Areas', true], ['settings', '/admin/tools/round-control', 'Round Control', true]],
    'Special' => [['announcements', '/admin/announcements', 'Edit Newspaper'], ['activity', '/admin/tools/system-events', 'System Events', true], ['index', '/newspaper', 'Back To Game']],
];
// Staff only see the pages their rank includes.
$groups = array_filter(array_map(fn(array $links) => array_values(array_filter($links, fn(array $l) => admin_allows($user, $l[1]))), $groups));
?>
<link rel="stylesheet" href="/assets/css/staff.css">
<div class="portal-shell admin-shell" data-presence>
  <?php site_header('admin', 'admin'); ?>
  <aside class="admin-status-rail" aria-label="Live game status">
    <header><span>LIVE STATUS</span><strong>GAME SERVERS</strong></header>
    <div class="admin-status-total"><span>PLAYERS ONLINE</span><strong data-status-total><?= (int) $status['playersOnline'] ?></strong><small>Active within 2 minutes</small></div>
    <div class="admin-status-list">
      <?php foreach ($status['servers'] as $server): ?>
        <section data-status-server="<?= e($server['id']) ?>">
          <div class="admin-status-name"><i class="<?= e($server['status']) ?>"></i><div><strong><?= e($server['name']) ?></strong><span><?= strtoupper($server['status']) . ($server['isOpen'] ? ' / OPEN' : ' / CLOSED') ?></span></div></div>
          <dl><div><dt>Players</dt><dd data-status="players"><?= (int) $server['playersOnline'] ?></dd></div><div><dt>Uptime</dt><dd data-status="uptime"><?= $uptime($server['onlineSince']) ?></dd></div><div><dt>Agency rivals</dt><dd data-status="agency"><?= (int) $server['agencyPilots'] ?>/6 · <?= $training($server) ?></dd></div></dl>
        </section>
      <?php endforeach; ?>
    </div>
    <footer><span>LAST SAMPLE</span><span data-status-sampled><?= $when($status['sampledAt'], 'time') ?></span></footer>
  </aside>
  <div class="admin-workspace">
    <aside class="admin-sidebar" aria-label="Administration sections">
      <div class="admin-sidebar-heading"><span>IRONCLAD</span><strong>STAFF PANEL</strong></div>
      <a class="admin-back-link" href="/newspaper">› Back To Game</a>
      <nav>
        <?php foreach ($groups as $label => $links): ?>
          <section class="admin-menu-group"><h2><?= e($label) ?></h2>
            <?php foreach ($links as $link): ?>
              <a href="<?= e($link[1]) ?>" class="<?= $active === $link[0] ? 'active ' : '' ?><?= !empty($link[3]) ? 'admin-planned-link' : '' ?>"><span aria-hidden="true">›</span><?= e($link[2]) ?><?= !empty($link[3]) ? '<b>SETUP</b>' : '' ?></a>
            <?php endforeach; ?>
          </section>
        <?php endforeach; ?>
      </nav>
      <div class="admin-sidebar-note"><b>Staff Online:</b><strong><i></i> <?= e(mb_strtoupper((string) $staff['rank'])) ?></strong><small>Explicit permissions active</small></div>
    </aside>
    <?php if ($section === 'index'): ?>
      <main class="admin-main"><?php require __DIR__ . '/admin/index.php'; ?></main>
    <?php else: ?>
      <main class="admin-main admin-module-main">
        <div class="portal-eyebrow">IRONCLAD / ADMINISTRATION / <?= e($header['eyebrow']) ?></div>
        <div class="admin-heading admin-module-heading"><div><h1><?= e($header['h1']) ?><br><em><?= e($header['accent']) ?></em></h1><p><?= e($header['description']) ?></p></div><span>SECTION <?= e($cards[0][0] ?? '00') ?> / <?= e($header['eyebrow']) ?></span></div>
        <?php if ($cards): ?>
          <section class="admin-module-grid">
            <?php foreach ($cards as [$number, $cardTitle, $text, $state]): ?>
              <article class="admin-module-card"><span><?= e($number) ?></span><div><h2><?= e($cardTitle) ?></h2><p><?= e($text) ?></p></div><strong><?= e($state) ?></strong></article>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>
        <?php require __DIR__ . "/admin/$section.php"; ?>
      </main>
    <?php endif; ?>
  </div>
  <footer class="portal-footer"><span>IRONCLAD / ADMINISTRATION</span><span>AUTHORIZED OPERATORS ONLY</span></footer>
</div>
