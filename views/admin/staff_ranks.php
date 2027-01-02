<?php foreach ($ranks as $rank): ?>
  <section class="admin-section">
    <div class="admin-section-title"><div><h2><?= e(mb_strtoupper($rank['name'])) ?></h2></div><p><?= $rank['isDefault'] ? 'BUILT-IN' : 'CUSTOM' ?> · <?= $rank['members'] ?> MEMBER<?= $rank['members'] === 1 ? '' : 'S' ?></p></div>
    <form class="staff-form" data-send="PATCH staff/ranks">
      <input type="hidden" name="id" value="<?= e($rank['id']) ?>">
      <?php if (!$rank['isDefault']): ?>
        <div class="admin-fields"><label class="wide"><span>RANK NAME</span><input name="name" minlength="2" maxlength="32" value="<?= e($rank['name']) ?>" required></label></div>
      <?php endif; ?>
      <div class="staff-permissions">
        <?php foreach (STAFF_PERMISSIONS as $key => [$label, $detail]): ?>
          <label><input type="checkbox" name="permissions[]" value="<?= e($key) ?>" <?= in_array($key, $rank['permissions'], true) ? 'checked' : '' ?>><span><b><?= e($label) ?></b><small><?= e($detail) ?></small></span></label>
        <?php endforeach; ?>
      </div>
      <div class="admin-save"><button class="portal-primary" type="submit">SAVE PERMISSIONS</button><p role="status" aria-live="polite"></p></div>
    </form>
    <?php if (!$rank['isDefault']): ?>
      <form class="staff-form" data-send="DELETE staff/ranks" data-confirm="Delete the <?= e($rank['name']) ?> rank?">
        <input type="hidden" name="id" value="<?= e($rank['id']) ?>"><button class="admin-remove" type="submit">DELETE RANK</button><p role="status" aria-live="polite"></p>
      </form>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
