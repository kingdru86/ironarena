<?php
$passives = ['reactive-armor' => 'Reactive Armor', 'assault-calibration' => 'Assault Calibration', 'evasion-matrix' => 'Evasion Matrix'];
$skills = ['shock-burst' => 'Shock Burst', 'repair-pulse' => 'Repair Pulse', 'phase-drive' => 'Phase Drive'];
$intel = [];
foreach (CREATION_CLASSES as $id => [$name, $primary, $role, $passive, $skill, $summary, $strengths, $style]) {
    $intel[$id] = ['name' => $name, 'summary' => $summary, 'primary' => $primary, 'role' => $role, 'passive' => $passives[$passive], 'skill' => $skills[$skill], 'strengths' => $strengths, 'style' => $style];
}
$first = $intel['strength'];
?>
<div class="portal-shell">
  <?php site_header('characters', 'selection', false); ?>
  <main class="create-main">
    <nav class="create-return-links" aria-label="Character creation navigation"><a href="/servers">← BACK TO SERVER SELECT</a><?php if (!$empty): ?><a href="/characters">BACK TO CHARACTERS</a><?php endif; ?></nav>
    <div class="portal-eyebrow"><?= e(mode_label($world)) ?> / <?= e(strtoupper($world['name'])) ?> / CHARACTER CREATION / SLOT <?= $slot + 1 ?></div>
    <h1>BUILD YOUR ROBOT.</h1>
    <p><?= $empty ? 'No characters exist on this server yet. Create your first robot or choose a different server.' : 'Choose your class and colors. This creates one new character in slot ' . ($slot + 1) . '.' ?></p>
    <form class="create-form" data-form="create" data-classes="<?= e(json_encode($intel)) ?>">
      <input type="hidden" name="serverId" value="<?= e($world['id']) ?>">
      <input type="hidden" name="slot" value="<?= (int) $slot ?>">
      <fieldset class="create-fields"><legend>YOUR COMBAT UNIT</legend>
        <label class="create-name" for="robot-name">Robot name<input id="robot-name" name="name" required maxlength="18" autocomplete="off" placeholder="Name your robot"><small>1–18 characters</small></label>
        <fieldset><legend>CHOOSE A CLASS</legend>
          <div class="create-options create-class-options">
          <?php foreach ($intel as $id => $c): ?>
            <label class="create-option"><input type="radio" name="classId" value="<?= e($id) ?>" <?= $id === 'strength' ? 'checked' : '' ?>><strong><?= e($c['name']) ?></strong><span><?= e($c['primary']) ?> · <?= e($c['role']) ?></span></label>
          <?php endforeach; ?>
          </div>
          <section class="class-intel" aria-live="polite">
            <div><span class="class-intel-kicker">SELECTED CLASS</span><h2 data-intel="name"><?= e($first['name']) ?></h2><p data-intel="summary"><?= e($first['summary']) ?></p></div>
            <dl><div><dt>PRIMARY STAT</dt><dd data-intel="primary"><?= e($first['primary']) ?></dd></div><div><dt>ROLE</dt><dd data-intel="role"><?= e($first['role']) ?></dd></div><div><dt>PASSIVE</dt><dd data-intel="passive"><?= e($first['passive']) ?></dd></div><div><dt>ACTIVE SKILL</dt><dd data-intel="skill"><?= e($first['skill']) ?></dd></div></dl>
            <div class="class-intel-grid"><div><h3>CLASS IDENTITY</h3><p data-intel="summary"><?= e($first['summary']) ?></p></div><div><h3>STRENGTHS</h3><ul data-intel="strengths"><?php foreach ($first['strengths'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul></div><div><h3>PLAYSTYLE</h3><p data-intel="style"><?= e($first['style']) ?></p></div></div>
          </section>
        </fieldset>
        <div class="create-paints"><label>Armor paint<input type="color" name="color" value="#d8c7a0"></label><label>Accent lights<input type="color" name="accent" value="#ff6b2d"></label></div>
        <p>Begin at level 1. Your class is permanent once this character is created. You can customize your equipment, allocated attributes and appearance later in the Garage.</p>
        <p role="alert" class="portal-error" hidden></p>
        <button type="submit" class="portal-primary" data-busy="CREATING…">CREATE CHARACTER →</button>
      </fieldset>
    </form>
  </main>
</div>
