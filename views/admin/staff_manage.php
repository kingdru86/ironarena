<section class="admin-section">
  <div class="admin-section-title"><div><h2>GIVE A RANK</h2></div><p>The account must already exist. Giving a new rank replaces the old one.</p></div>
  <form class="staff-form" data-send="POST staff/assignments">
    <div class="admin-fields">
      <label class="wide"><span>USERNAME OR CALLSIGN</span><input name="username" maxlength="64" autocomplete="off" required></label>
      <label><span>RANK</span><select name="rankId"><?php foreach ($ranks as $rank): ?><option value="<?= e($rank['id']) ?>"><?= e($rank['name']) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="admin-save"><button class="portal-primary" type="submit">GIVE RANK</button><p role="status" aria-live="polite"></p></div>
  </form>
</section>
<section class="admin-section">
  <div class="admin-section-title"><div><h2>CURRENT STAFF</h2></div><p><?= count($members) ?> assigned, plus the owner.</p></div>
  <div class="admin-user-table-scroll"><table class="admin-user-table">
    <thead><tr><th scope="col">ACCOUNT</th><th scope="col">RANK</th><th scope="col">ASSIGNED</th><th scope="col">ACTION</th></tr></thead>
    <tbody>
      <?php foreach ($members as $m): ?>
        <tr>
          <td><strong><?= e($m['username']) ?></strong><small><?= e($m['callsign']) ?></small></td>
          <td><?= e($m['rank_name']) ?></td>
          <td><?= $when($m['assigned_at']) ?><small><?= $m['by_callsign'] ? 'BY ' . e($m['by_callsign']) : '' ?></small></td>
          <td><form class="staff-form" data-send="DELETE staff/assignments" data-confirm="Remove <?= e($m['callsign']) ?> from staff?"><input type="hidden" name="userId" data-int value="<?= (int) $m['user_id'] ?>"><button class="admin-remove" type="submit">REMOVE</button><p role="status" aria-live="polite"></p></form></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$members): ?><p class="admin-user-empty">No one has a staff rank yet.</p><?php endif; ?>
</section>
