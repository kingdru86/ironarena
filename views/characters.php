<div class="portal-shell server-shell">
  <?php site_header('characters', 'selection'); ?>
  <main class="server-main">
    <a class="character-back-link" href="/servers">← BACK TO SERVER SELECT</a>
    <div class="portal-eyebrow"><?= e(mode_label($world)) ?> / <?= e(strtoupper($world['name'])) ?> / CHARACTER MANAGEMENT</div>
    <h1>YOUR<br><em>CHARACTERS.</em></h1>
    <p class="server-intro">Select a robot to play, create one in an empty slot, or permanently delete a character. Your server vault remains available to surviving and future characters.</p>
    <div data-characters data-server="<?= e($world['id']) ?>" data-revision="<?= (int) $revision ?>" data-last="<?= $context ? (int) $context['pilot'] : '' ?>" data-destination="<?= e($context['destination'] ?? '') ?>">
      <div class="server-grid character-manage-grid">
      <?php foreach ([0, 1, 2] as $pilot): $c = $characters[$pilot] ?? null; $last = $context && (int) $context['pilot'] === $pilot; ?>
        <article class="server-card character-manage-card <?= $last ? 'selected' : '' ?>">
          <span class="server-card-top">SLOT <?= sprintf('%02d', $pilot + 1) ?><span><?= $c ? ($last ? 'LAST PLAYED' : 'SAVED CHARACTER') : 'EMPTY SLOT' ?></span></span>
          <?php if ($c): ?>
            <strong><?= e(mb_strtoupper($c['name'])) ?></strong><span class="server-card-motto">LEVEL <?= (int) $c['level'] ?> · <?= e(strtoupper($c['frame'])) ?> · <?= e(strtoupper($c['archetype'])) ?></span><span class="server-card-description"><?= (int) $c['battlePower'] ?> BATTLE POWER</span>
            <div class="character-card-actions">
              <button type="button" class="portal-primary" data-select="<?= $pilot ?>" aria-pressed="<?= $last ? 'true' : 'false' ?>"><?= $last ? '✓ SELECTED' : 'SELECT CHARACTER' ?></button>
              <button type="button" class="character-delete-button" data-delete="<?= $pilot ?>" data-name="<?= e($c['name']) ?>">DELETE</button>
            </div>
          <?php else: ?>
            <strong>NO CHARACTER</strong><span class="server-card-motto">Build a new robot for this server.</span><span class="server-card-description">Characters and progression stay separate between worlds.</span><a class="portal-primary character-create-button" href="/characters/create?slot=<?= $pilot ?>">CREATE CHARACTER →</a>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
      </div>
      <p class="portal-error" role="alert" hidden data-page-error></p>
      <div class="server-submit"><button class="portal-primary" type="button" data-enter <?= $context ? '' : 'disabled' ?>>ENTER SELECTED CHARACTER →</button><span>ONE CHARACTER LOADS INTO THE GAME AT A TIME.</span></div>
      <div class="character-dialog-backdrop" hidden>
        <div class="character-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-character-title">
          <h2 id="delete-character-title"></h2>
          <p>This permanently removes this character, its equipment, and progress. Match history remains, but unclaimed rewards for this character are forfeited. The shared server vault is preserved.</p>
          <label>Type <strong data-dialog-name></strong> to confirm<input autocomplete="off"></label>
          <p class="portal-error" role="alert" hidden></p>
          <div class="character-dialog-actions"><button type="button" data-cancel>CANCEL</button><button type="button" class="character-delete-button" data-confirm disabled>DELETE PERMANENTLY</button></div>
        </div>
      </div>
    </div>
  </main>
</div>
