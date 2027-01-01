<?php $names = array_column($worlds, 'name', 'id'); ?>
<div class="announcement-admin">
  <form class="announcement-form" data-announce>
    <h2>PUBLISH AN UPDATE</h2>
    <label>Audience<select name="serverId"><option value="all">All worlds</option><?php foreach ($worlds as $w): ?><option value="<?= e($w['id']) ?>"><?= e($w['name']) ?></option><?php endforeach; ?></select></label>
    <label>Headline<input name="title" minlength="3" maxlength="100" required></label>
    <label>Announcement<textarea name="body" minlength="10" maxlength="1000" rows="5" required></textarea></label>
    <div class="announcement-submit"><button class="portal-primary">PUBLISH ANNOUNCEMENT</button><span role="status"></span></div>
  </form>
  <section class="announcement-list" aria-label="Published announcements"><h2>PUBLISHED NOTICES</h2>
    <?php foreach ($announcements as $entry): ?>
      <article data-announcement="<?= e($entry['id']) ?>">
        <div><span><?= e($entry['serverId'] ? ($names[$entry['serverId']] ?? $entry['serverId']) : 'All worlds') ?> · <?= $when($entry['publishedAt'], 'date') ?></span><h3><?= e($entry['title']) ?></h3><p><?= e($entry['body']) ?></p></div>
        <button type="button" data-remove>REMOVE</button>
      </article>
    <?php endforeach; ?>
    <?php if (!$announcements): ?><p>No announcements have been published.</p><?php endif; ?>
  </section>
</div>
