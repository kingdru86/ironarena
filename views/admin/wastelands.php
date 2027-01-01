<?php
$card = 'display:grid;gap:14px;padding:22px;background:#162130;border:1px solid #354559;border-radius:10px';
$input = 'background:#111b28;color:#fff;padding:10px;border:1px solid #526178;border-radius:5px;width:100%';
$label = 'display:grid;gap:5px;font-size:12px;font-weight:700;color:#aebed1';
$muted = 'margin:0;color:#adbcd0';
$check = 'display:flex;gap:9px;align-items:center';
$messages = '<p role="alert" style="color:#ff9696" hidden></p><p role="status" style="color:#9be6bc" hidden></p>';
?>
<section style="display:grid;gap:24px;padding:20px 0" data-wastelands>
  <section style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;padding:18px;background:#162130;border:1px solid #354559;border-radius:10px">
    <div><h2 style="margin:0 0 5px">Historical First Clears</h2><p style="<?= $muted ?>">Find the earliest claimed commander and guardian victories. Existing saves and rewards stay untouched.</p></div>
    <button type="button" data-first-clears>RECONCILE FIRST CLEARS</button>
  </section>

  <section style="<?= $card ?>" data-editor="branch">
    <h2 style="margin:0">Optional Secret Bosses</h2>
    <p style="<?= $muted ?>">One optional boss per dungeon. A claimed room-one victory rolls the configured chance once for that robot and replay cycle. Disabled branches and unconfigured chances never roll. The hidden boss uses normal Boss combat rewards.</p>
    <p data-none>Create a dungeon before configuring a secret boss.</p>
    <div data-body style="display:grid;gap:14px" hidden>
      <label>Dungeon<select style="<?= $input ?>" data-parent><option value="">Choose a dungeon</option></select></label>
      <div data-fields style="display:grid;gap:14px" hidden>
        <label>Boss name<input style="<?= $input ?>" name="name" maxlength="80"></label>
        <label>Discovery chance (basis points: 1–9,999; never guaranteed)<input style="<?= $input ?>" name="chance" type="number" min="1" max="9999" placeholder="Unset while disabled"></label>
        <label>Entry requirement<select style="<?= $input ?>" name="requirement"><option value="none">Revealed branch only</option><option value="conduit_clue">Conduit clue · claim room one on Conduit route</option><option value="guardian_key">Guardian key · claim the dungeon guardian</option></select><small data-locked hidden>Existing player outcomes lock this access rule.</small></label>
        <label style="<?= $check ?>"><input type="checkbox" name="enabled"> Enable this branch</label>
        <button type="button" data-save>SAVE SECRET BOSS</button>
        <small>Chance and reward balance must be reviewed before enabling a branch on a live world. Hidden outcomes remain private until discovered.</small>
      </div>
    </div>
    <?= $messages ?>
  </section>

  <section style="<?= $card ?>" data-editor="link">
    <h2 style="margin:0">Linked Dungeons</h2>
    <p style="<?= $muted ?>">A guardian clear may reveal an optional entrance to another published dungeon in the same world. The destination uses its own standard room fights, replay window and rewards. Every link starts disabled.</p>
    <p data-none>Create dungeons before configuring a link.</p>
    <div data-body style="display:grid;gap:14px" hidden>
      <label>Source dungeon<select style="<?= $input ?>" data-parent><option value="">Choose a dungeon</option></select></label>
      <div data-fields style="display:grid;gap:14px" hidden>
        <label>Secret destination dungeon<select style="<?= $input ?>" name="target"><option value="">Choose a different dungeon</option></select></label>
        <label>Reveal chance (basis points: 1–9,999; never guaranteed)<input style="<?= $input ?>" name="chance" type="number" min="1" max="9999" placeholder="Unset while disabled"></label>
        <label style="<?= $check ?>"><input type="checkbox" name="enabled"> Enable this link</label>
        <button type="button" data-save>SAVE DUNGEON LINK</button>
        <small>Publish both dungeons and review the chance before enabling. A reveal belongs only to the character who claimed the source guardian victory.</small>
      </div>
    </div>
    <?= $messages ?>
  </section>

  <section style="<?= $card ?>" data-editor="cache">
    <h2 style="margin:0">Secret Caches</h2>
    <p style="<?= $muted ?>">A claimed room-one victory may uncover a cache. Scrap and optional equipment save with the normal battle reward. Caches start disabled with no chance or amount.</p>
    <p data-none>Create a dungeon before configuring a cache.</p>
    <div data-body style="display:grid;gap:14px" hidden>
      <label>Dungeon<select style="<?= $input ?>" data-parent><option value="">Choose a dungeon</option></select></label>
      <div data-fields style="display:grid;gap:14px" hidden>
        <label>Reveal chance (basis points: 1–9,999)<input style="<?= $input ?>" name="chance" type="number" min="1" max="9999" placeholder="Unset while disabled"></label>
        <label>Scrap award (1–1,000,000,000)<input style="<?= $input ?>" name="amount" type="number" min="1" max="1000000000" placeholder="Unset while disabled"></label>
        <label style="<?= $check ?>"><input type="checkbox" name="equipment"> Also grant one equipment item</label>
        <label style="<?= $check ?>"><input type="checkbox" name="enabled"> Enable this cache</label>
        <button type="button" data-save>SAVE SECRET CACHE</button>
        <small>Equipment uses the existing item roll for the encounter tier and needs one free backpack slot after the normal drop. A full bank or backpack skips only that cache reward; ordinary battle rewards still apply. Cache outcomes cannot be rerolled.</small>
      </div>
    </div>
    <?= $messages ?>
  </section>

  <form style="display:grid;gap:16px;background:#162130;padding:22px;border:1px solid #354559;border-radius:10px" data-create>
    <h2 style="margin:0">Create Hidden Location</h2>
    <p style="<?= $muted ?>">New locations remain invisible until an administrator publishes them. Discovery chance is measured in basis points (100 = 1% per selected scan).</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px">
      <label style="<?= $label ?>">World<select style="<?= $input ?>" name="serverId"><?php foreach ($worlds as $w): ?><option value="<?= e($w['id']) ?>"><?= e($w['name']) ?></option><?php endforeach; ?></select></label>
      <label style="<?= $label ?>">Content Type<select style="<?= $input ?>" name="kind"><?php foreach (WL_KINDS as $kind): ?><option value="<?= e($kind) ?>"><?= e($kind) ?></option><?php endforeach; ?></select></label>
      <label style="<?= $label ?>">Region<select style="<?= $input ?>" name="region"><?php foreach (array_keys(WL_REGIONS) as $region): ?><option value="<?= e($region) ?>" <?= $region === 'scrapyard' ? 'selected' : '' ?>><?= e($region) ?></option><?php endforeach; ?></select></label>
      <label style="<?= $label ?>">Minimum Level<input style="<?= $input ?>" name="minimumLevel" type="number" min="1" max="70" value="1"></label>
      <label style="<?= $label ?>">Discovery Chance (1–10,000)<input style="<?= $input ?>" name="discoveryChance" type="number" min="1" max="10000" value="100"></label>
      <label style="<?= $label ?>">Announcement Privacy<select style="<?= $input ?>" name="revealMode"><option value="rumor">Rumor (no exact location)</option><option value="global">Reveal Location Name</option><option value="secret">Completely Secret</option></select></label>
      <label style="<?= $label ?>">Camp / Dungeon Replay<select style="<?= $input ?>" name="resetMode"><option value="never">Never</option><option value="daily">Daily (00:00 UTC)</option><option value="weekly">Weekly (Monday 00:00 UTC)</option><option value="manual">Manual (staff reset)</option></select></label>
    </div>
    <label style="<?= $label ?>">Name<input style="<?= $input ?>" name="name" required minlength="3" maxlength="80" placeholder="The Abyssal Forge"></label>
    <label style="<?= $label ?>">Description<textarea style="<?= $input ?>" name="description" required minlength="5" maxlength="600" rows="3" placeholder="An ancient mechanical gate lies buried in the ruins."></textarea></label>
    <button class="portal-primary" type="submit">CREATE DRAFT LOCATION</button>
  </form>
  <p role="alert" style="color:#ff9696" data-page-error hidden></p>
  <p role="status" style="color:#9be6bc" data-page-message hidden></p>
  <section style="display:grid;gap:12px"><h2>Managed Locations</h2><div data-locations style="display:grid;gap:12px"><p>No custom locations yet.</p></div></section>
</section>
