<?php $callsign = $user['callsign']; $ready = $serverName && $slot; ?>
<section class="admin-test-item" id="give" aria-labelledby="test-item-title" data-grant="test-grant">
  <span>03.4 / ADMINISTRATOR TEST GRANT</span>
  <h2 id="test-item-title">LEVEL 1 COMMON ITEM</h2>
  <p>Grant one <strong>Iron Test Visor</strong> to your selected character. It has no affixes and is not equipped automatically. Repeating the grant will not create a duplicate.</p>
  <div class="admin-test-target">TARGET · <?= $ready ? e("$callsign / $serverName / CHARACTER $slot") : 'Select a server and character to enable this grant.' ?></div>
  <button class="portal-primary" type="button" <?= $ready ? '' : 'disabled' ?>>GIVE TEST ITEM</button>
  <p role="status" aria-live="polite"></p>
</section>
<?php if (is_admin($user) && strtoupper($callsign) === 'KINGDRU'): ?>
  <section class="admin-test-item" aria-labelledby="kingdru-mythic-title" data-grant="kingdru-mythic">
    <span>03.5 / OWNER MYTHIC GRANT</span>
    <h2 id="kingdru-mythic-title">KINGDRU MYTHIC ARMAMENT</h2>
    <p>Grant one class-compatible Mythic weapon with 15,000 normal attack damage before critical effects and enemy defenses. Your current weapon stays in your backpack.</p>
    <div class="admin-test-target">TARGET · <?= $ready ? e("$callsign / $serverName / CHARACTER $slot") : 'Select a server and character first.' ?></div>
    <button class="portal-primary" type="button" <?= $ready ? '' : 'disabled' ?>>GIVE MYTHIC WEAPON</button>
    <p role="status" aria-live="polite"></p>
  </section>
<?php endif; ?>
