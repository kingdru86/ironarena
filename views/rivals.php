<div class="portal-shell wastelands-page" data-presence>
  <?php site_header('explore', 'game'); ?>
  <main class="wl-wrap">
    <section class="wl-dashboard" aria-label="Agency rivals" data-rivals="<?= e($serverId) ?>" data-pilot="<?= (int) $pilot ?>">
      <div class="wl-panel">
        <div class="wl-panel-heading"><span>ARENA / AGENCY ADVERSARIES</span><h2>Agency Rivals</h2></div>
        <p>Six persistent NPC competitors from the NSA, CIA and FBI train in each world. They use saved equipment and calculated Battle Power, and players can challenge them. Agency-exclusive equipment does not drop from challenges.</p>
        <p><a href="/hall-of-fame">View Hall of Fame</a> · <a href="/wastelands">Return to Wastelands</a></p>
        <div data-notices></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:18px" data-roster></div>
      </div>
      <div data-challenge></div>
    </section>
  </main>
</div>
