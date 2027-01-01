<?php
$searchable = in_array($slug, ['user-inventory', 'user-stats', 'ai-behavior', 'bank-logs'], true);
?>
<section class="admin-tool-workbench">
  <div class="admin-tool-header">
    <div><h2><?= e($toolName) ?></h2><p><?= e($data['source'] ?: 'Administrative data') ?></p></div>
    <a href="<?= e($destination) ?>"><?= e($destinationLabel) ?> →</a>
  </div>
  <?php if ($searchable): ?>
    <form method="get" class="admin-tool-filters">
      <label>SEARCH <input name="q" maxlength="64" value="<?= e($query) ?>" placeholder="<?= str_starts_with($slug, 'user-') ? 'Exact ID, cell number, callsign, username' : 'Search records' ?>"></label>
      <label>WORLD <select name="world"><option value="">ALL WORLDS</option><?php foreach ($worlds as $w): ?><option value="<?= e($w['id']) ?>" <?= $world === $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></label>
      <button type="submit">FILTER RESULTS</button>
      <?php if ($query !== '' || $world !== ''): ?><a href="/admin/tools/<?= e($slug) ?>">CLEAR</a><?php endif; ?>
    </form>
  <?php endif; ?>
  <?php if ($data['details']): ?>
    <div class="admin-tool-facts"><?php foreach ($data['details'] as $label => $value): ?><div><small><?= e($label) ?></small><strong><?= e($value) ?></strong></div><?php endforeach; ?></div>
  <?php endif; ?>
  <p class="admin-tool-note"><?= e($data['note']) ?></p>
  <div class="admin-tool-count"><?= count($data['rows']) ?> SHOWN<?= $data['total'] > count($data['rows']) ? " / {$data['total']} TOTAL" : '' ?></div>
  <?php if ($data['rows']): ?>
    <div class="admin-tool-table-wrap"><table class="admin-tool-table">
      <thead><tr><th>RECORD</th><th>DETAILS</th><th>VALUE / STATUS</th><th>ACTION</th></tr></thead>
      <tbody><?php foreach ($data['rows'] as $record): ?>
        <tr><td><strong><?= e($record['name']) ?></strong><small><?= e($record['id']) ?></small></td><td><?= e($record['detail']) ?><?php if ($record['extra']): ?><small><?= e($record['extra']) ?></small><?php endif; ?></td><td><?= e($record['metric']) ?></td><td><?php if ($record['link']): ?><a href="<?= e($record['link']) ?>">OPEN</a><?php else: ?><span>VIEW ONLY</span><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php else: ?>
    <p class="admin-tool-empty"><?= $query !== '' ? 'No matching records in this view.' : 'No saved records are available for this module yet.' ?></p>
  <?php endif; ?>
  <details class="admin-tool-next"><summary>Next development steps</summary><ol><?php foreach ($steps as $step): ?><li><?= e($step) ?></li><?php endforeach; ?></ol></details>
</section>
