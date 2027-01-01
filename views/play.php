<div class="garage-shell" data-presence data-transmission="<?= e($world['id']) ?>">
  <?php site_header($district === 'garage' ? 'garage' : 'explore', 'game'); ?>
  <div class="game-context-bar"><span>SERVER / <a href="/servers"><?= e(strtoupper($world['name'])) ?></a></span><span>ACTIVE CHARACTER / <a href="/characters">SLOT <?= $pilot + 1 ?></a></span></div>
  <iframe class="garage-frame" title="IRONCLAD <?= e($world['name']) ?> Robot Arena" src="/game/index.html?view=<?= e(rawurlencode($district)) ?>&amp;pilot=<?= (int) $pilot ?>&amp;server=<?= e(rawurlencode($world['id'])) ?>&amp;embedded=1"></iframe>
</div>
