<?php
$build = $record['build'];
$inv = $build['inventoryV2'];
$target = '<input type="hidden" name="userId" data-int value="' . (int) $record['user']['id'] . '">'
    . '<input type="hidden" name="worldId" value="' . e($record['world']['id']) . '">'
    . '<input type="hidden" name="slot" data-int value="' . (int) $record['slot'] . '">'
    . '<input type="hidden" name="revision" data-int value="' . (int) $record['revision'] . '">';
$number = fn(string $name, string $label, int $value, int $min, int $max) =>
    '<label><span>' . e($label) . '</span><input type="number" name="' . $name . '" data-int min="' . $min . '" max="' . $max . '" value="' . $value . '" required></label>';
$reason = '<label class="wide"><span>REASON (AUDIT LOG)</span><input name="reason" minlength="3" maxlength="200" required></label>';
$equipped = array_values($inv['equipped'] ?? []);
$offhand = $inv['offhandWeaponId'] ?? null;
$rows = array_merge(
    array_map(fn($i) => [$i, in_array($i['id'], $equipped, true) || $i['id'] === $offhand ? 'EQUIPPED' : 'BACKPACK'], $inv['items'] ?? []),
    array_map(fn($i) => [$i, 'BANK'], $record['stash'])
);
?>
<section class="admin-user-detail">
  <div class="admin-user-detail-heading">
    <div><span><?= e($record['user']['callsign']) ?> / <?= e($record['world']['name']) ?> / SLOT <?= $record['slot'] + 1 ?></span><h2><?= e($build['name']) ?></h2><p><?= e(Items::className($build['archetype'])) ?> · <?= number_format($record['power']) ?> BP · SAVE REVISION <?= (int) $record['revision'] ?></p></div>
    <a href="/admin/users?user=<?= (int) $record['user']['id'] ?>">CLOSE ×</a>
  </div>
</section>

<?php if (can($user, 'players.edit')): ?>
  <section class="admin-section">
    <div class="admin-section-title"><div><h2>PROGRESSION</h2></div><p>One attribute point per level: this robot can spend <?= 40 + (int) ($record['progress']['attributeBudget'] ?? 40) ?> in total.</p></div>
    <form class="staff-form" data-send="PATCH players/character">
      <?= $target ?>
      <div class="admin-fields">
        <label class="wide"><span>ROBOT NAME</span><input name="name" minlength="1" maxlength="18" value="<?= e($build['name']) ?>" required></label>
        <?= $number('level', 'LEVEL', $record['progress']['level'], 1, Items::LEVEL_CAP) ?>
        <?= $number('rebirth', 'REBIRTH', $record['progress']['rebirth'], 0, Items::REBIRTH_CAP) ?>
        <?= $number('xp', 'XP AT THIS LEVEL', $record['progress']['xp'], 0, 100000000) ?>
        <?= $number('credits', 'CREDITS', (int) ($inv['silver'] ?? 0), 0, 1000000000) ?>
        <?php foreach (['strength', 'intelligence', 'willpower', 'dexterity'] as $key): ?>
          <?= $number($key, strtoupper($key), (int) ($build['attributes'][$key] ?? 10), 10, 500) ?>
        <?php endforeach; ?>
        <?= $number('repairKits', 'REPAIR KITS', $record['repairKits'], 0, 99) ?>
        <?= $number('energyCells', 'ENERGY CELLS', $record['energyCells'], 0, 99) ?>
        <?= $reason ?>
      </div>
      <div class="admin-save"><button class="portal-primary" type="submit">SAVE CHARACTER</button><p role="status" aria-live="polite"></p></div>
    </form>
  </section>
<?php endif; ?>

<section class="admin-section">
  <div class="admin-section-title"><div><h2>EQUIPMENT</h2></div><p>Backpack <?= count($inv['items'] ?? []) ?>/<?= Items::BACKPACK ?> · Bank <?= count($record['stash']) ?>/<?= Items::VAULT ?> (shared by this account in this world)</p></div>
  <div class="admin-user-table-scroll"><table class="admin-user-table">
    <thead><tr><th scope="col">ITEM</th><th scope="col">SLOT</th><th scope="col">WHERE</th><th scope="col">ACTION</th></tr></thead>
    <tbody>
      <?php foreach ($rows as [$item, $where]): ?>
        <tr>
          <td><strong><?= e($item['name']) ?></strong><small><?= e(Items::RARITIES[$item['rarity']]) ?> · ITEM LEVEL <?= (int) ($item['itemLevel'] ?? 1) ?> · <?= Items::itemBP($item) ?> BP</small></td>
          <td><?= e(ITEM_SLOT_LABELS[$item['slot']] ?? $item['slot']) ?></td>
          <td><?= $where ?></td>
          <td>
            <?php if (can($user, 'items.manage')): ?>
              <form class="staff-form" data-send="DELETE players/items" data-confirm="Remove <?= e($item['name']) ?> for good?" data-ask="reason">
                <?= $target ?><input type="hidden" name="itemId" value="<?= e($item['id']) ?>"><button class="admin-remove" type="submit">REMOVE</button><p role="status" aria-live="polite"></p>
              </form>
            <?php else: ?><span>VIEW ONLY</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$rows): ?><p class="admin-user-empty">This robot has no equipment.</p><?php endif; ?>
</section>

<?php if (can($user, 'items.manage')): ?>
  <section class="admin-section">
    <div class="admin-section-title"><div><h2>GIVE EQUIPMENT</h2></div><p>Rolled by the game’s own item rules and placed in the backpack, not equipped.</p></div>
    <form class="staff-form" data-send="POST players/items">
      <?= $target ?>
      <div class="admin-fields">
        <label><span>SLOT</span><select name="itemSlot"><?php foreach (ITEM_SLOT_LABELS as $id => $label): ?><option value="<?= $id ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>RARITY</span><select name="rarity" data-int><?php foreach (Items::RARITIES as $i => $label): ?><option value="<?= $i ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>STYLE</span><select name="model" data-int><option value="0">Style 1</option><option value="1">Style 2</option><option value="2">Style 3</option></select></label>
        <?= $number('itemLevel', 'ITEM LEVEL', $record['progress']['level'], 1, 70) ?>
        <label><span>WEAPON TYPE (WEAPONS ONLY)</span><select name="weaponKind"><?php foreach (Items::weaponKinds() as $kind): ?><option value="<?= e($kind) ?>"><?= e(ucfirst($kind)) ?></option><?php endforeach; ?></select></label>
        <?= $reason ?>
      </div>
      <div class="admin-save"><button class="portal-primary" type="submit">GIVE ITEM</button><p role="status" aria-live="polite"></p></div>
    </form>
  </section>
<?php endif; ?>
