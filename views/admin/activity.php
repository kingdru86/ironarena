<section class="admin-activity">
  <form method="get">
    <label>ACCOUNT OR EVENT<input name="q" value="<?= e($query) ?>" maxlength="64" placeholder="Account ID, callsign, title, or detail"></label>
    <label>CATEGORY<select name="category"><option value="">ALL CATEGORIES</option><?php foreach (ACTIVITY_CATEGORIES as $c): ?><option value="<?= $c ?>" <?= $category === $c ? 'selected' : '' ?>><?= strtoupper($c) ?></option><?php endforeach; ?></select></label>
    <label>WORLD<select name="world"><option value="">ALL WORLDS</option><?php foreach ($worlds as $w): ?><option value="<?= e($w['id']) ?>" <?= $world === $w['id'] ? 'selected' : '' ?>><?= e(strtoupper($w['name'])) ?></option><?php endforeach; ?></select></label>
    <button class="portal-primary" type="submit">FILTER →</button>
    <?php if ($query !== '' || $category !== '' || $world !== ''): ?><a class="portal-secondary" href="/admin/activity">CLEAR</a><?php endif; ?>
  </form>
  <div class="admin-activity-summary"><strong><?= count($entries) ?> EVENT<?= count($entries) === 1 ? '' : 'S' ?></strong><span>NEWEST 100 MAXIMUM</span></div>
  <?php if ($entries): ?>
    <div class="admin-activity-table"><table>
      <thead><tr><th>TIME</th><th>PLAYER</th><th>CATEGORY</th><th>EVENT</th><th>WORLD / CHARACTER</th><th>AMOUNT</th></tr></thead>
      <tbody><?php foreach ($entries as $entry): ?>
        <tr><td><?= $when($entry['occurred_at'] . ' UTC') ?></td><td><strong><?= e($entry['callsign'] ?? 'UNREGISTERED') ?></strong><code><?= (int) $entry['user_id'] ?></code></td><td><?= e(strtoupper($entry['category'])) ?></td><td><strong><?= e($entry['title']) ?></strong><small><?= e($entry['detail']) ?></small></td><td><?= e($worldNames[$entry['server_id']] ?? 'GLOBAL') ?><?= $entry['pilot'] === null ? '' : ' · SLOT ' . ($entry['pilot'] + 1) ?></td><td><?= $entry['amount'] === null ? '—' : number_format((int) $entry['amount']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php else: ?><p class="admin-activity-empty">No player activity matches the selected filters.</p><?php endif; ?>

  <div class="admin-audit-heading"><span>05.2 / ADMINISTRATIVE AUDIT</span><h2>OPERATOR ACTIONS</h2><p>Only completed server, announcement, and controlled item operations are recorded. Authentication secrets and request payloads are never stored.</p></div>
  <form method="get">
    <label>OPERATOR OR TARGET<input name="auditQuery" value="<?= e($auditQuery) ?>" maxlength="64" placeholder="Operator, target, or summary"></label>
    <label>ACTION<select name="auditAction"><option value="">ALL ACTIONS</option><?php foreach (AUDIT_ACTIONS as $a): ?><option value="<?= $a ?>" <?= $auditAction === $a ? 'selected' : '' ?>><?= strtoupper($a) ?></option><?php endforeach; ?></select></label>
    <button class="portal-primary" type="submit">FILTER AUDIT →</button>
    <?php if ($auditQuery !== '' || $auditAction !== ''): ?><a class="portal-secondary" href="/admin/activity">CLEAR</a><?php endif; ?>
  </form>
  <div class="admin-activity-summary"><strong><?= count($audit) ?> AUDIT EVENT<?= count($audit) === 1 ? '' : 'S' ?></strong><span>NEWEST 100 MAXIMUM</span></div>
  <?php if ($audit): ?>
    <div class="admin-activity-table"><table>
      <thead><tr><th>TIME</th><th>OPERATOR</th><th>ACTION</th><th>TARGET</th><th>WORLD</th><th>SUMMARY</th></tr></thead>
      <tbody><?php foreach ($audit as $entry): ?>
        <tr><td><?= $when($entry['occurred_at']) ?></td><td><strong><?= e($entry['callsign'] ?? 'ADMINISTRATOR') ?></strong><code><?= (int) $entry['actor_user_id'] ?></code></td><td><?= e($entry['action']) ?></td><td><?= e($entry['target_type']) ?><?= $entry['target_id'] !== '' ? ' / ' . e($entry['target_id']) : '' ?></td><td><?= e($worldNames[$entry['world_id']] ?? 'GLOBAL') ?></td><td><?= e($entry['summary']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php else: ?><p class="admin-activity-empty">No administrative actions match the selected filters.</p><?php endif; ?>
</section>
