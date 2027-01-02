<?php
$variant = $user ? 'game' : $variant;
$links = $user
    ? [['newspaper', 'NEWSPAPER', '/newspaper'], ['garage', 'GARAGE', '/garage'], ['explore', 'EXPLORE', '/explore'], ['hall', 'HOF', '/hall-of-fame'], ['actives', 'ACTIVES', '/actives']]
    : [['home', 'HOME', '/'], ['hall', 'HOF', '/hall-of-fame'], ['actives', 'ACTIVES', '/actives']];
?>
<header class="portal-header welcome-header public-site-header site-header-<?= e($variant) ?>" data-auth="<?= $user ? 'player' : 'guest' ?>">
  <a class="portal-brand" href="<?= $user ? '/newspaper' : '/' ?>" aria-label="Ironclad home"><span>I</span> IRONCLAD <i>™</i></a>
  <nav class="welcome-nav" aria-label="Site navigation">
    <?php foreach ($links as [$section, $label, $href]): ?>
      <a <?= $current === $section ? 'class="is-current" aria-current="page"' : '' ?> href="<?= $href ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="portal-header-right welcome-header-action">
    <?php if ($user): ?>
      <?php if ($showCallsign): ?><span class="site-pilot-label">PILOT / <?= e(strtoupper($user['callsign'])) ?></span><?php endif; ?>
      <details class="site-account-menu"><summary>ACCOUNT</summary><nav aria-label="Account and help">
        <a href="/servers">SWITCH WORLD</a><a href="/characters">SWITCH ROBOT</a><a href="/field-manual">FIELD MANUAL</a>
        <?php if (is_staff($user)): ?><a href="/admin">ADMIN</a><?php endif; ?>
        <a href="/login" data-signout>SIGN OUT</a>
      </nav></details>
    <?php else: ?>
      <nav class="site-guest-actions" aria-label="Account access">
        <a class="welcome-login" href="/login">LOGIN</a>
        <a class="welcome-register" href="/signup">REGISTER NOW</a>
      </nav>
    <?php endif; ?>
  </div>
</header>
