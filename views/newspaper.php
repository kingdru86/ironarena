<?php $when = fn(string $t) => gmdate('M j, g:i A', strtotime($t . ' UTC')); $events = $news['events']; ?>
<div class="news-shell" data-presence data-transmission="<?= e($world['id']) ?>">
  <?php site_header('newspaper', 'game'); ?>
  <main class="news-main">
    <div class="news-edition"><span><?= e(mb_strtoupper($name)) ?> / PERSONAL EDITION</span><span><?= e(strtoupper($world['name'])) ?> / <?= strtoupper(gmdate('F j, Y')) ?></span></div>
    <section class="news-hero" aria-labelledby="news-title">
      <div>
        <p class="news-eyebrow">IRONCLAD / PERSONAL DISPATCH</p>
        <h1 id="news-title">THE IRONCLAD<br><em>GAZETTE.</em></h1>
        <p class="news-description">Recent server updates beside <?= e($name) ?>’s battles, XP, credits and equipment rewards. Other characters’ activity stays in their own editions.</p>
        <a class="news-enter" href="/garage">ENTER THE GARAGE <span aria-hidden="true">↗</span></a>
      </div>
      <div class="news-hero-seal" aria-hidden="true"><span>I</span><small>YOUR WORLD<br>YOUR RECORD</small></div>
    </section>
    <section class="news-overview" aria-label="Your recent activity summary">
      <div><span>RECENT FIGHTS</span><strong><?= (int) $news['fightCount'] ?></strong></div>
      <div><span>NET CREDIT CHANGE</span><strong><?= $news['income'] ? ($news['income'] > 0 ? '+' : '') . number_format($news['income']) . ' credits' : '—' ?></strong></div>
      <div><span>RECENT EVENTS</span><strong><?= count($events) ?></strong></div>
    </section>
    <div class="news-columns">
      <section class="news-announcements" aria-labelledby="announcements-title">
        <div class="news-section-heading"><div><span><?= e(strtoupper($world['name'])) ?> / BULLETIN</span><h2 id="announcements-title">SERVER ANNOUNCEMENTS</h2></div></div>
        <ol class="news-announcement-list">
        <?php foreach ($bulletins as $b): ?>
          <li><div class="news-event-meta"><span><?= $b['server_id'] ? e($world['name']) : 'ALL WORLDS' ?></span><time datetime="<?= e($b['published_at']) ?>Z"><?= $when($b['published_at']) ?></time></div><h3><?= e($b['title']) ?></h3><p><?= e($b['body']) ?></p></li>
        <?php endforeach; ?>
        </ol>
      </section>
      <section class="news-ledger" aria-labelledby="ledger-title">
        <div class="news-section-heading"><div><span>CHARACTER LEDGER / <?= e(mb_strtoupper($name)) ?></span><h2 id="ledger-title">YOUR RECENT ACTIVITY</h2></div></div>
        <?php if ($events): ?>
        <ol class="news-event-list">
        <?php foreach ($events as $ev):
            $cat = $ev['category']; $money = in_array($cat, ['income', 'money', 'economy'], true); $amount = $ev['amount'] === null ? null : (int) $ev['amount']; ?>
          <li class="news-event">
            <span class="news-event-mark <?= $money ? 'income' : ($cat === 'xp' ? 'xp' : ($cat === 'loot' ? 'loot' : 'fight')) ?>" aria-hidden="true"><?= $money ? '◇' : ($cat === 'xp' ? '✦' : ($cat === 'loot' ? '⬡' : '⚔')) ?></span>
            <div class="news-event-content">
              <div class="news-event-meta"><span><?= e($cat) ?></span><time datetime="<?= e($ev['occurred_at']) ?>Z"><?= $when($ev['occurred_at']) ?></time></div>
              <h3><?= e($ev['title']) ?></h3><p><?= e($ev['detail']) ?></p>
              <?php if ($amount): ?><span class="news-event-amount <?= $cat === 'xp' ? 'xp' : '' ?> <?= $amount < 0 ? 'loss' : '' ?>"><?= ($amount > 0 ? '+' : '') . number_format($amount) ?> <?= e(!$ev['unit'] || $ev['unit'] === 'silver' ? 'credits' : $ev['unit']) ?></span><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
        </ol>
        <?php else: ?>
        <div class="news-empty"><strong>NO RECENT ACTIVITY YET</strong><p>Finish a battle or claim rewards to start this character’s activity record.</p><a href="/garage">ENTER THE GARAGE →</a></div>
        <?php endif; ?>
        <p class="news-ledger-note">Only <?= e($name) ?>’s battle outcomes, claimed XP and equipment, and recorded credit changes appear here. Equipment management stays in the administrative activity log.</p>
      </section>
    </div>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / PERSONAL DISPATCH</span><span>YOUR WORLD. YOUR RECORD.</span></footer>
</div>
