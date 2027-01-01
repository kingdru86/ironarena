<section class="admin-tool-workbench">
  <div class="admin-tool-header"><div><h2>ACTIVE WORLD SETTINGS</h2><p>Live registry values — no unsaved overrides</p></div><a href="/admin/tools/round-control">ROUND DETAILS →</a></div>
  <div class="admin-tool-table-wrap"><table class="admin-tool-table">
    <thead><tr><th>WORLD</th><th>STATUS</th><th>RATE</th><th>ROUND / END DATE</th></tr></thead>
    <tbody><?php foreach ($worlds as $w): ?>
      <tr><td><strong><?= e($w['name']) ?></strong><small><?= e($w['id']) ?></small></td><td>ONLINE · OPEN</td><td><?= e((string) $w['rate']) ?>×</td><td>ROUND <?= (int) $w['round_no'] ?><small><?= $w['ends_at'] ? $when($w['ends_at'] . ' UTC', 'date') : 'NO ROLLOVER' ?></small></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <div class="admin-tool-facts"><div><small>Default Seasonal Duration</small><strong>8 MONTHS</strong></div><div><small>Default Blitz Duration</small><strong>5 MONTHS</strong></div><div><small>Eternal</small><strong>PERMANENT</strong></div></div>
  <p class="admin-tool-note">The 2,000 BP world ceilings, extended Eternal caps and advanced world balancing remain specifications. Editing them here without server-side support would create false settings.</p>
  <div class="admin-index-links"><a href="/admin/tools/staff-roles"><strong>STAFF ROLES</strong><small>Inspect configured owner access</small><span>OPEN →</span></a>
    <a href="/admin/tools/round-control"><strong>ROUND CONTROL</strong><small>Inspect world rollover timing</small><span>OPEN →</span></a>
    <a href="/admin/activity"><strong>AUDIT LOG</strong><small>Review existing administrative changes</small><span>OPEN →</span></a></div>
</section>
