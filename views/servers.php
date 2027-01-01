<div class="portal-shell server-shell" data-presence<?php if ($current): ?> data-transmission="<?= e($current) ?>"<?php endif; ?>>
  <?php site_header('servers', 'selection'); ?>
  <main class="server-main">
    <div class="portal-eyebrow">IRONCLAD / SERVER GATEWAY</div>
    <h1>CHOOSE YOUR<br><em>SERVER.</em></h1>
    <p class="server-intro">Seasonal runs eight months at 1×, Blitz runs five months at 4.5× XP and credits, and Eternal never resets. Each world keeps its own characters and bank.</p>
    <div class="server-selector" data-servers data-current="<?= e($current) ?>">
      <div class="server-grid">
      <?php foreach ($worlds as $w): $roster = $rosters[$w['id']]; $on = $w['id'] === $current; ?>
        <button type="button" class="server-card <?= $on ? 'selected' : '' ?>" data-server="<?= e($w['id']) ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>">
          <span class="server-card-top"><small>WORLD SELECTION</small><span><?= $on ? 'CURRENT · ' : '' ?>ONLINE · <?= count($roster) ?>/3 CHARACTERS</span></span>
          <span class="server-mode-badge"><?= e((string) $w['rate']) ?>× XP &amp; CREDITS</span>
          <strong><?= e(mode_label($w)) ?></strong><span class="server-card-motto"><?= e($w['motto']) ?></span><span class="server-card-description"><?= e($w['description']) ?></span>
          <span class="server-round-details"><?= $w['ends_at'] ? 'ROUND ENDS ' . strtoupper(gmdate('M j, Y', strtotime($w['ends_at'] . ' UTC'))) : 'NO RESET · PERMANENT PROGRESS' ?></span>
          <span class="server-character-count"><b><?= count($roster) ?></b> / 3 CHARACTERS</span>
          <span class="server-roster">
          <?php foreach ($roster as $i => $c): ?>
            <span class="server-character"><span class="server-character-slot"><?= sprintf('%02d', $i + 1) ?></span><span><b><?= e(mb_strtoupper($c['name'])) ?></b><small>LEVEL <?= (int) $c['level'] ?> · <?= e(strtoupper($c['frame'])) ?> · <?= e(strtoupper($c['archetype'])) ?></small></span><em><?= (int) $c['battlePower'] ?> BP</em></span>
          <?php endforeach; ?>
          <?php if (!$roster): ?><span class="server-empty-roster"><b>NO CHARACTERS</b><small>Enter this server to create its first character.</small></span><?php endif; ?>
          </span>
          <span class="server-card-pick"><?= $on ? '◉ SELECTED' : '○ SELECT SERVER' ?></span>
        </button>
      <?php endforeach; ?>
      </div>
      <p class="portal-error" role="alert" hidden></p>
      <div class="server-submit"><button class="portal-primary" type="button" data-enter <?= in_array($current, array_column($worlds, 'id'), true) ? '' : 'disabled' ?>>ENTER SELECTED SERVER →</button><span>EACH SERVER KEEPS ITS OWN ROSTER AND SHARED BANK.</span></div>
    </div>
    <p class="server-note">Timed rounds open a fresh world when they end. Finished-round data is archived, not deleted. Eternal progress never resets.</p>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / SERVER GATEWAY</span><span>ONE PILOT. THREE FRONTS.</span></footer>
</div>
