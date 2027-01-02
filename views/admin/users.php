<?php
$url = fn(array $params) => '/admin/users?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
$from = $directory['total'] === 0 ? 0 : ($directory['page'] - 1) * 25 + 1;
$to = min($directory['page'] * 25, $directory['total']);
?>
<div class="admin-users-toolbar">
  <nav aria-label="User record type" class="admin-users-tabs">
    <a class="<?= $type === 'players' ? 'selected' : '' ?>" href="/admin/users?type=players">PLAYERS</a>
    <a class="<?= $type === 'ai' ? 'selected' : '' ?>" href="/admin/users?type=ai">AI BOTS</a>
  </nav>
  <a class="admin-create-action" href="/admin/users?create=1#admin-user-create">+ CREATE USER</a>
</div>
<?php if ($createMode): ?>
  <section id="admin-user-create" class="admin-create-panel">
    <div class="admin-create-heading"><strong>CREATE USER</strong><a href="/admin/users">CLOSE ×</a></div>
    <nav aria-label="Create account type" class="admin-users-tabs">
      <a class="<?= $newType === 'player' ? 'selected' : '' ?>" href="/admin/users?create=1&amp;newType=player#admin-user-create">PLAYER</a>
      <a class="<?= $newType === 'ai' ? 'selected' : '' ?>" href="/admin/users?create=1&amp;newType=ai#admin-user-create">AI BOT</a>
    </nav>
    <?php if ($newType === 'player'): ?>
      <p>Player registration must use verified authentication. A secure invitation workflow is required before staff-created logins can be enabled. Existing users can register through <a href="/signup">normal registration</a>.</p>
    <?php else: ?>
      <p>AI pilot creation needs a safe expansion of the current fixed 16 slots per world (10 standard pilots and 6 agency rivals). This will become the AI creation form after capacity, persistent identity, scheduler and Hall of Fame handling are implemented. Existing pilots can be viewed below.</p>
    <?php endif; ?>
    <p class="admin-create-notice">Creation is not enabled yet. No account, AI pilot, credentials or game data is changed here.</p>
  </section>
<?php endif; ?>

<?php if ($type === 'ai'): ?>
  <section class="admin-user-directory">
    <form method="get"><input type="hidden" name="type" value="ai"><label for="admin-ai-search">SEARCH AI PILOTS</label>
      <div><input id="admin-ai-search" name="q" value="<?= e($query) ?>" maxlength="64" placeholder="Bot name, world or slot">
        <select name="world" aria-label="World filter"><option value="">ALL WORLDS</option>
          <?php foreach ($worlds as $w): ?><option value="<?= e($w['id']) ?>" <?= $world === $w['id'] ? 'selected' : '' ?>><?= e(strtoupper($w['name'])) ?></option><?php endforeach; ?>
        </select><button class="portal-primary" type="submit">SEARCH →</button>
        <?php if ($query !== '' || $world !== ''): ?><a class="portal-secondary" href="/admin/users?type=ai">CLEAR</a><?php endif; ?>
      </div>
    </form>
    <div class="admin-user-summary"><strong><?= $directory['total'] ?> AI PILOT<?= $directory['total'] === 1 ? '' : 'S' ?></strong><span>SHOWING <?= $from ?>–<?= $to ?> · 25 PER PAGE</span></div>
    <div class="admin-user-table-scroll"><table class="admin-user-table">
      <thead><tr><th scope="col">USER ID</th><th scope="col">USERNAME</th><th scope="col">BP</th><th scope="col">LEVEL</th><th scope="col">QUICK ACTIONS</th></tr></thead>
      <tbody>
        <?php foreach ($directory['users'] as $pilot): ?>
          <tr>
            <td><span class="admin-user-cell-id">AI / <?= e($pilot['worldId']) ?> / <?= $pilot['slot'] ?></span></td>
            <td><strong><?= e($pilot['name']) ?> <small class="admin-user-type-badge">AI · <?= strtoupper($pilot['kind']) ?></small></strong><small><?= e($pilot['worldName']) ?></small></td>
            <td class="admin-user-numeric"><?= number_format($pilot['bp']) ?></td>
            <td class="admin-user-numeric"><?= (int) $pilot['level'] ?><small>REBIRTH <?= (int) $pilot['rebirth'] ?></small></td>
            <td><div class="admin-user-row-actions">
              <a href="<?= e($url(['type' => 'ai', 'q' => $query, 'world' => $world, 'page' => $directory['page'], 'ai' => $pilot['id']])) ?>">EDIT</a>
              <button type="button" disabled title="AI deactivation/deletion requires an audited scheduler-safe workflow.">DELETE</button>
            </div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if (!$directory['total']): ?><p class="admin-user-empty">No matching AI pilots are indexed.</p><?php endif; ?>
    <nav class="admin-user-pagination" aria-label="AI directory pages">
      <?php if ($directory['page'] > 1): ?><a href="<?= e($url(['type' => 'ai', 'q' => $query, 'world' => $world, 'page' => $directory['page'] - 1])) ?>">← PREVIOUS</a><?php else: ?><span>← PREVIOUS</span><?php endif; ?>
      <strong>PAGE <?= $directory['page'] ?> OF <?= $directory['pages'] ?></strong>
      <?php if ($directory['page'] < $directory['pages']): ?><a href="<?= e($url(['type' => 'ai', 'q' => $query, 'world' => $world, 'page' => $directory['page'] + 1])) ?>">NEXT →</a><?php else: ?><span>NEXT →</span><?php endif; ?>
    </nav>
    <?php if ($selected): ?>
      <section class="admin-user-detail">
        <div class="admin-user-detail-heading"><div><span>AI PILOT / <?= e($selected['id']) ?></span><h2><?= e($selected['name']) ?></h2><p><?= strtoupper($selected['kind']) ?> · <?= e($selected['worldName']) ?> · REVISION <?= (int) $selected['version'] ?></p></div><a href="/admin/users?type=ai">CLOSE ×</a></div>
        <div class="admin-ai-summary">
          <div><small>LEVEL</small><strong><?= (int) $selected['level'] ?></strong></div>
          <div><small>BATTLE POWER</small><strong><?= (int) $selected['bp'] ?></strong></div>
          <div><small>WINS / LOSSES</small><strong><?= (int) $selected['wins'] ?> / <?= (int) $selected['losses'] ?></strong></div>
          <div><small>LAST ACTION</small><strong><?= $selected['lastActionAt'] ? $when($selected['lastActionAt']) : 'NOT RECORDED' ?></strong></div>
        </div>
        <?php if ($selected['publicCharacterId']): ?><a class="admin-ai-profile-link" href="/robots/<?= e($selected['publicCharacterId']) ?>">VIEW CHARACTER PROFILE →</a><?php endif; ?>
        <p class="admin-user-readonly">Stats, equipment, inventory and AI personality editing are next. The scheduler currently controls these saves; editing will require concurrency checks and an audit log.</p>
      </section>
    <?php endif; ?>
  </section>
<?php else: ?>
  <section class="admin-user-directory">
    <form method="get"><label for="admin-user-search">ACCOUNT OR CHARACTER LOOKUP</label><div><input id="admin-user-search" name="q" value="<?= e($query) ?>" maxlength="64" placeholder="User ID, callsign, username, robot name"><button class="portal-primary" type="submit">SEARCH →</button><?php if ($query !== ''): ?><a class="portal-secondary" href="/admin/users">CLEAR</a><?php endif; ?></div></form>
    <div class="admin-user-summary"><strong><?= number_format($directory['total']) ?> ACCOUNT<?= $directory['total'] === 1 ? '' : 'S' ?></strong><span>SHOWING <?= $from ?>–<?= $to ?> · 25 PER PAGE</span></div>
    <div class="admin-user-table-scroll"><table class="admin-user-table">
      <thead><tr><th scope="col">USER ID</th><th scope="col">USERNAME</th><th scope="col">BP</th><th scope="col">LEVEL</th><th scope="col">QUICK ACTIONS</th></tr></thead>
      <tbody>
        <?php foreach ($directory['users'] as $account):
            $featured = null;
            foreach ($account['characters'] as $c) {
                if ($c['worldName'] === $account['selectedWorld'] && $c['active']) {
                    $featured = $c;
                    break;
                }
            }
            $featured ??= $account['characters'][0] ?? null; ?>
          <tr>
            <td><span class="admin-user-cell-id"><?= e($account['cellNumber']) ?></span></td>
            <td><strong><?= e($account['username'] ?? $account['callsign']) ?></strong><?php if ($account['username'] && strcasecmp($account['callsign'], $account['username'])): ?><small><?= e($account['callsign']) ?></small><?php endif; ?></td>
            <td class="admin-user-numeric"><?= $featured ? number_format($featured['battlePower']) : '—' ?></td>
            <td class="admin-user-numeric"><?= $featured ? (int) $featured['level'] : '—' ?><?php if ($featured): ?><small><?= e($featured['worldName']) ?></small><?php endif; ?></td>
            <td><div class="admin-user-row-actions"><a href="<?= e($url(['q' => $query, 'page' => $directory['page'], 'user' => $account['userId']])) ?>">EDIT</a><button type="button" disabled title="Account deletion is not enabled until a secure confirmation, archival and audit workflow is available.">DELETE</button></div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if (!$directory['total']): ?><p class="admin-user-empty"><?= $query !== '' ? 'No matching player accounts were found.' : 'No registered player accounts are available.' ?></p><?php endif; ?>
    <nav class="admin-user-pagination" aria-label="Player directory pages">
      <?php if ($directory['page'] > 1): ?><a href="<?= e($url(['q' => $query, 'page' => $directory['page'] - 1])) ?>">← PREVIOUS</a><?php else: ?><span>← PREVIOUS</span><?php endif; ?>
      <strong>PAGE <?= $directory['page'] ?> OF <?= $directory['pages'] ?></strong>
      <?php if ($directory['page'] < $directory['pages']): ?><a href="<?= e($url(['q' => $query, 'page' => $directory['page'] + 1])) ?>">NEXT →</a><?php else: ?><span>NEXT →</span><?php endif; ?>
    </nav>
    <?php if ($selected): ?>
      <section class="admin-user-detail" aria-label="Selected player details">
        <div class="admin-user-detail-heading"><div><span>PLAYER PROFILE / <?= e($selected['cellNumber']) ?></span><h2><?= e($selected['callsign']) ?></h2><p><?= e($selected['username'] ?? 'No password username') ?> · <?= e($selected['selectedWorld'] ?? 'No selected world') ?> · <?= $selected['saveCount'] ?> world saves</p></div><a href="<?= e($url(['q' => $query, 'page' => $directory['page']])) ?>">CLOSE ×</a></div>
        <div class="admin-user-characters"><strong>CHARACTERS AND WORLD PROGRESSION</strong>
          <?php foreach ($selected['characters'] as $c): ?>
            <?php $editable = $c['active'] && $c['slot'] !== null; ?>
            <a href="<?= $editable ? '/admin/users/character?' . http_build_query(['user' => $selected['userId'], 'world' => $c['worldId'], 'slot' => $c['slot']]) : '/robots/' . e($c['publicCharacterId']) ?>"><span><b><?= e($c['name']) ?></b><small><?= e($c['worldName']) ?> · <?= $c['active'] ? 'ACTIVE' : 'ARCHIVED' ?></small></span><span>LV <?= (int) $c['level'] ?> · R<?= (int) $c['rebirth'] ?> · <?= number_format($c['battlePower']) ?> BP</span></a>
          <?php endforeach; ?>
          <?php if (!$selected['characters']): ?><p>No indexed characters. A save may still be awaiting Hall reconciliation.</p><?php endif; ?>
        </div>
        <div class="admin-user-detail-meta"><span>REGISTERED: <?= $when($selected['createdAt'], 'date') ?></span><span>LAST SEEN: <?= $selected['lastSeen'] ? $when($selected['lastSeen']) : 'NO PRESENCE RECORD' ?></span></div>
        <?php if (can($user, 'players.notes')): ?>
        <section class="admin-account-notes" data-notes="<?= $selected['userId'] ?>"><strong>PRIVATE ADMINISTRATIVE NOTES</strong>
          <form><textarea minlength="3" maxlength="1000" placeholder="Record support or moderation context. Never enter passwords or authentication secrets." required></textarea><button type="submit">ADD NOTE</button></form>
          <p role="status" hidden></p>
          <div data-note-list>
            <?php foreach ($notes as $note): ?>
              <article data-note="<?= e($note['id']) ?>"><p><?= e($note['body']) ?></p><footer><span><?= e($note['author'] ?? (string) $note['author_user_id']) ?> · <?= $when($note['created_at']) ?></span><button type="button" data-remove>REMOVE</button></footer></article>
            <?php endforeach; ?>
            <?php if (!$notes): ?><p data-empty>No administrative notes.</p><?php endif; ?>
          </div>
        </section>
        <?php endif; ?>
        <?php if (can($user, 'accounts.suspend')): ?>
          <div class="admin-user-characters"><strong>ACCOUNT ACCESS</strong></div>
          <?php if ($suspension): ?>
            <form class="staff-form" data-send="DELETE players/suspension" data-confirm="Let <?= e($selected['callsign']) ?> sign in again?">
              <input type="hidden" name="userId" data-int value="<?= $selected['userId'] ?>">
              <p class="admin-user-readonly">SUSPENDED <?= $when($suspension['suspended_at']) ?> · <?= e($suspension['reason']) ?></p>
              <div class="admin-save"><button class="portal-primary" type="submit">RESTORE ACCOUNT</button><p role="status" aria-live="polite"></p></div>
            </form>
          <?php else: ?>
            <form class="staff-form" data-send="POST players/suspension" data-confirm="Suspend <?= e($selected['callsign']) ?>? They are signed out and cannot sign in until restored.">
              <input type="hidden" name="userId" data-int value="<?= $selected['userId'] ?>">
              <div class="admin-fields"><label class="wide"><span>REASON (SHOWN TO THE PLAYER)</span><input name="reason" minlength="3" maxlength="200" required></label></div>
              <div class="admin-save"><button class="admin-remove" type="submit">SUSPEND ACCOUNT</button><p role="status" aria-live="polite"></p></div>
            </form>
          <?php endif; ?>
        <?php endif; ?>
        <p class="admin-user-readonly">Open a character in a running world to edit it. Accounts are suspended rather than deleted, so no game data is lost.</p>
      </section>
    <?php endif; ?>
  </section>
<?php endif; ?>
