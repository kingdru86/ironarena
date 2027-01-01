<div class="portal-shell welcome-shell account-entry-shell">
  <?php site_header(); ?>
  <main class="welcome-main account-entry-main">
    <div class="welcome-hero-backdrop" aria-hidden="true"></div>
    <section class="welcome-copy welcome-story-panel account-entry-story">
      <div class="welcome-round-line"><span>PILOT REGISTRY</span><strong>ONE ACCOUNT · THREE WORLDS</strong></div>
      <div class="portal-eyebrow">IRONCLAD / ACCOUNT ACCESS</div>
      <h1>BUILD YOUR<br><em>LEGACY.</em></h1>
      <p class="welcome-description">Create a pilot account, choose your robot, and <strong>forge a machine</strong> that can climb the Hall of Fame.</p>
      <p class="welcome-subcopy">Your account can enter Seasonal, Blitz, and Eternal. Each world keeps its own characters and rankings.</p>
      <div class="welcome-story-links"><a href="/hall-of-fame">VIEW HALL OF FAME</a><a href="/actives">VIEW ACTIVE PILOTS</a></div>
    </section>
    <section class="welcome-access-panel account-entry-panel" aria-label="Pilot registration">
      <div class="welcome-access-accent" aria-hidden="true"></div>
      <div class="welcome-access-heading"><div><span>SECURE PILOT NETWORK</span><h2>REGISTER NOW</h2></div><i aria-hidden="true">◆</i></div>
      <p class="welcome-access-intro">Register with a username, email, and password. One game account is allowed per connection.</p>
      <form class="credentials-form" data-form="signup">
        <label for="signup-username">USERNAME</label><input id="signup-username" name="username" autocomplete="username" minlength="3" maxlength="18" pattern="[A-Za-z][A-Za-z0-9_\-]{2,17}" required>
        <small>3–18 characters. Start with a letter; use letters, numbers, _ or -.</small>
        <label for="signup-email">EMAIL</label><input id="signup-email" name="email" type="email" autocomplete="email" required>
        <label for="signup-password">PASSWORD</label><input id="signup-password" name="password" type="password" autocomplete="new-password" minlength="15" maxlength="128" required>
        <small>At least 15 characters. Password managers and pasted passwords work.</small>
        <label for="signup-confirm">CONFIRM PASSWORD</label><input id="signup-confirm" name="confirm" type="password" autocomplete="new-password" minlength="15" maxlength="128" required>
        <p class="portal-error" role="alert" hidden></p>
        <button class="portal-primary" data-busy="SAVING…">CREATE ACCOUNT →</button>
      </form>
      <div class="welcome-panel-links"><a href="/login">ALREADY HAVE AN ACCOUNT? SIGN IN</a></div>
    </section>
  </main>
  <footer class="portal-footer"><span>IRONCLAD / PILOT REGISTRY</span><span>BUILD · EXPLORE · FIGHT</span></footer>
</div>
