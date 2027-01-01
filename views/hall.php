<div class="portal-shell hof-shell">
  <?php site_header('hall'); ?>
  <main class="hof-main">
    <div class="portal-eyebrow">IRONCLAD / HALL OF FAME</div>
    <h1>LEGENDS OF<br><em>THE ARENA.</em></h1>
    <p class="hof-intro">The strongest machines. The greatest legends. Rankings are calculated from server-controlled character saves and official Battle Power.</p>
    <p><a href="/hall-of-fame/discoveries" style="font-weight:800">EXPLORE THE HALL OF FIRST DISCOVERERS →</a></p>
    <section class="hof-board" aria-label="Battle Power rankings" data-hall data-initial="<?= e($initial) ?>" data-worlds="<?= e(json_encode($publicWorlds)) ?>"></section>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / PUBLIC COMBAT RECORDS</span><span>TOP 500 · SERVER VERIFIED</span></footer>
</div>
