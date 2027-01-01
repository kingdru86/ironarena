<section class="admin-hof-operation" aria-labelledby="hof-projection-title" data-hall-ops>
  <div class="admin-hof-title"><div><span>08.2 / PROJECTION RECONCILIATION</span><h2 id="hof-projection-title">RANKING INDEX STATUS</h2></div><a class="portal-secondary" href="/hall-of-fame">OPEN PUBLIC RANKINGS</a></div>
  <p>Existing saves remain authoritative. This operation reads each world save, assigns missing public character identities with revision protection, and idempotently updates the public ranking projection.</p>
  <div class="admin-hof-metrics"><div><span>SOURCE SAVES</span><strong data-hof="saves">—</strong></div><div><span>PROJECTED CHARACTERS</span><strong data-hof="characters">—</strong></div><div><span>LAST CALCULATED</span><strong data-hof="calculated">—</strong></div></div>
  <div class="admin-hof-worlds" hidden></div>
  <div class="admin-hof-progress" aria-label="Reconciliation progress" hidden></div>
  <div class="admin-hof-actions"><button class="portal-primary" type="button" data-run>RECONCILE ALL SAVES</button><button class="portal-secondary" type="button" data-pause hidden>PAUSE AFTER THIS BATCH</button><button class="portal-secondary" type="button" data-refresh>REFRESH STATUS</button></div>
  <p class="admin-hof-message" role="status" aria-live="polite"></p>
</section>
