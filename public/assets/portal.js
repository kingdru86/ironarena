'use strict';
// Page behaviour for the portal screens (the game itself has its own scripts).
(() => {
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const destinations = { faq: 'faq', 'text-arena': 'text-arena', garage: 'garage', explore: 'explore', blacksmith: 'blacksmith', gems: 'blacksmith', shop: 'shop', bank: 'bank', bounties: 'bounties', arena: 'arena-hub', training: 'training', appearance: 'appearance', records: 'records', power: 'power', rebirth: 'rebirth', 'field-manual': 'help' };
  // Framed in-game links must replace the whole page, not nest the site inside itself.
  if (window.top !== window) { window.top.location.href = window.location.href; return; }

  async function send(url, body, method = 'POST') {
    const response = await fetch(url, { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || 'Please try again.');
    return data;
  }
  function showError(element, message) { element.textContent = message; element.hidden = !message; }

  // Sign in, sign up and character creation forms.
  const done = { login: ['/api/credentials/login', '/play'], signup: ['/api/credentials/register', '/play'], create: ['/api/characters/create', '/characters'] };
  $$('form[data-form]').forEach(form => form.addEventListener('submit', async event => {
    event.preventDefault();
    const [url, next] = done[form.dataset.form], button = $('button[data-busy]', form), error = $('.portal-error', form);
    const values = Object.fromEntries(new FormData(form));
    showError(error, '');
    if (values.confirm !== undefined && values.confirm !== values.password) return showError(error, 'Passwords do not match.');
    const label = button.textContent;
    button.disabled = true; button.textContent = button.dataset.busy;
    try { await send(url, values); window.location.assign(next); }
    catch (reason) { showError(error, reason.message); button.disabled = false; button.textContent = label; }
  }));

  // Class details on the creation screen.
  const create = $('form[data-classes]');
  if (create) {
    const classes = JSON.parse(create.dataset.classes);
    create.addEventListener('change', event => {
      if (event.target.name !== 'classId') return;
      const chosen = classes[event.target.value];
      $$('[data-intel]', create).forEach(node => {
        const value = chosen[node.dataset.intel];
        if (Array.isArray(value)) node.replaceChildren(...value.map(text => Object.assign(document.createElement('li'), { textContent: text })));
        else node.textContent = value;
      });
    });
  }

  const servers = $('[data-servers]');
  if (servers) {
    let selected = $('.server-card.selected', servers)?.dataset.server;
    const enter = $('[data-enter]', servers);
    servers.addEventListener('click', async event => {
      const card = event.target.closest('[data-server]');
      if (card) {
        selected = card.dataset.server; enter.disabled = false;
        $$('[data-server]', servers).forEach(other => {
          const on = other === card;
          other.classList.toggle('selected', on); other.setAttribute('aria-pressed', on);
          $('.server-card-pick', other).textContent = on ? '◉ SELECTED' : '○ SELECT SERVER';
        });
      } else if (event.target.closest('[data-enter]') && selected) {
        enter.disabled = true; enter.textContent = 'CONNECTING…';
        try { await send('/api/server', { serverId: selected }); window.location.assign('/characters'); }
        catch (reason) { showError($('.portal-error', servers), reason.message); enter.disabled = false; enter.textContent = 'ENTER SELECTED SERVER →'; }
      }
    });
  }

  const roster = $('[data-characters]');
  if (roster) {
    const { server, revision, last, destination } = roster.dataset;
    let selected = last === '' ? null : Number(last), deleting = null;
    const backdrop = $('.character-dialog-backdrop', roster), input = $('input', backdrop), confirm = $('[data-confirm]', backdrop), enter = $('[data-enter]', roster);
    input.addEventListener('input', () => { confirm.disabled = input.value !== deleting.dataset.name; });
    roster.addEventListener('click', async event => {
      const button = event.target.closest('button');
      if (!button) return;
      if (button.dataset.select !== undefined) {
        selected = Number(button.dataset.select); enter.disabled = false;
        $$('[data-select]', roster).forEach(other => {
          const on = other === button;
          other.textContent = on ? '✓ SELECTED' : 'SELECT CHARACTER'; other.setAttribute('aria-pressed', on);
          other.closest('article').classList.toggle('selected', on);
        });
      } else if (button.dataset.delete !== undefined) {
        deleting = button;
        $('h2', backdrop).textContent = `DELETE ${button.dataset.name.toUpperCase()}?`;
        $('[data-dialog-name]', backdrop).textContent = button.dataset.name;
        input.value = ''; confirm.disabled = true; showError($('.portal-error', backdrop), ''); backdrop.hidden = false; input.focus();
      } else if (button.dataset.cancel !== undefined) {
        backdrop.hidden = true;
      } else if (button === confirm) {
        confirm.disabled = true; confirm.textContent = 'DELETING…';
        try { await send('/api/characters/delete', { serverId: server, pilot: Number(deleting.dataset.delete), revision: Number(revision), name: input.value }); window.location.reload(); }
        catch (reason) { showError($('.portal-error', backdrop), reason.message); confirm.disabled = false; confirm.textContent = 'DELETE PERMANENTLY'; }
      } else if (button === enter && selected !== null) {
        enter.disabled = true; enter.textContent = 'ENTERING…';
        const target = String(selected) === last && destination ? destination : 'newspaper';
        try { window.location.assign((await send('/api/play-context', { serverId: server, pilot: selected, destination: target })).destination); }
        catch (reason) { showError($('[data-page-error]', roster), reason.message); enter.disabled = false; enter.textContent = 'ENTER SELECTED CHARACTER →'; }
      }
    });
  }

  // Tells the Actives list this pilot is here.
  if ($('[data-presence]')) {
    const ping = () => { if (document.visibilityState === 'visible') send('/api/presence', {}).catch(() => {}); };
    ping(); setInterval(ping, 45000); document.addEventListener('visibilitychange', ping);
  }

  // Server-rendered timestamps in the visitor's own time zone.
  $$('time[data-local]').forEach(node => { node.textContent = new Date(node.getAttribute('datetime')).toLocaleString(); });

  // Server-wide announcements pop up as they happen.
  const feed = $('[data-transmission]');
  if (feed) {
    const serverId = feed.dataset.transmission, key = 'ironclad-world-transmission:' + serverId;
    let box = null;
    const show = event => {
      box?.remove();
      box = document.createElement('aside');
      box.className = 'world-transmission';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      box.innerHTML = '<div class="world-transmission-header"><span>◈ IRONCLAD WORLD SYSTEM</span><button type="button" aria-label="Dismiss world announcement">×</button></div><div class="world-transmission-kicker">SERVER-WIDE TRANSMISSION</div><strong></strong><p></p><small><span></span> · <a href="/wastelands">WASTELANDS</a></small>';
      $('strong', box).textContent = event.title;
      $('p', box).textContent = event.body;
      $('small span', box).textContent = new Date(event.occurredAt).toLocaleString();
      $('button', box).onclick = () => box.remove();
      document.body.append(box);
    };
    const check = async () => {
      const response = await fetch('/api/world-transmissions', { cache: 'no-store', credentials: 'same-origin' }).catch(() => null);
      if (!response?.ok) return;
      const data = await response.json();
      if (data.serverId !== serverId || !data.event) return;
      let last = null;
      try { last = sessionStorage.getItem(key); sessionStorage.setItem(key, data.event.id); } catch {}
      if (last !== null ? last !== data.event.id : Date.now() - new Date(data.event.occurredAt).getTime() < 120000) show(data.event);
    };
    void check(); setInterval(check, 30000);
  }

  // Hall of Fame board.
  const hall = $('[data-hall]');
  if (hall) {
    const worlds = JSON.parse(hall.dataset.worlds);
    const names = { strength: 'Juggernaut', trojan: 'Ravager', dexterity: 'Railgunner', assassin: 'Phantom', ninja: 'Specter', monk: 'Lifeforge', pirate: 'Bombardier', dragon_warrior: 'Drakon', windwalker: 'Zephyr', willpower: 'Aegis', intelligence: 'Pyrocore', thunderstriker: 'Voltstriker' };
    const esc = value => String(value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const label = world => world.type === 'eternal' ? 'ETERNAL' : `${world.type === 'seasonal' ? 'SEASONAL' : 'BLITZ'} · ROUND ${world.round}`;
    let worldId = worlds.some(w => w.id === hall.dataset.initial) ? hall.dataset.initial : (worlds.find(w => w.type === 'seasonal') || worlds[0]).id;
    let page = 1, query = '', data = null, loading = true, error = '', request = 0;

    const draw = () => {
      const archives = data?.archives ?? [];
      const typed = $('#hof-search', hall)?.value ?? query;
      let html = `<div class="hof-tabs" role="tablist" aria-label="World leaderboard">${worlds.map(w => `<button type="button" role="tab" aria-selected="${w.id === worldId}" data-world="${esc(w.id)}"><strong>${w.type.toUpperCase()}</strong><span>${w.type === 'eternal' ? 'ALL-TIME' : `ROUND ${w.round}`}</span></button>`).join('')}</div>`;
      html += `<div class="hof-toolbar"><div><span>RANKING CATEGORY</span><strong>BATTLE POWER</strong>${archives.length ? `<label class="hof-archive-picker">COMPLETED ROUND<select><option value="">SELECT ARCHIVE</option>${archives.map(w => `<option value="${esc(w.id)}" ${w.id === worldId ? 'selected' : ''}>${w.type.toUpperCase()} · ROUND ${w.round} · ${esc(w.name)}</option>`).join('')}</select></label>` : ''}</div><form><label for="hof-search">ROBOT LOOKUP</label><div><input id="hof-search" maxlength="18" value="${esc(typed)}" placeholder="SEARCH ROBOT NAME"><button type="submit">SEARCH</button>${query ? '<button type="button" class="hof-clear">CLEAR</button>' : ''}</div></form></div>`;
      if (data) html += `<div class="hof-meta"><span>${data.world.archived ? 'ARCHIVE / ' : ''}${label(data.world)} / ${esc(data.world.name.toUpperCase())}</span><span>${data.updatedAt ? `${data.world.archived ? 'FINAL DATA' : 'UPDATED'} ${new Date(data.updatedAt).toLocaleString()}` : 'AWAITING FIRST RANKED ROBOT'}</span></div>`;
      if (error) html += `<div class="hof-state hof-error"><strong>RANKING LINK OFFLINE</strong><span>${esc(error)}</span><button type="button" data-retry>RETRY</button></div>`;
      else if (loading && !data) html += '<div class="hof-state">CALCULATING ARENA STANDINGS…</div>';
      else if (data) {
        const p = data.pagination;
        html += `<div class="hof-table-wrap"><table><thead><tr><th>RANK</th><th>ROBOT</th><th>ARCHETYPE</th><th>LEVEL</th><th>REBIRTH</th><th>WORLD</th><th>BP</th></tr></thead><tbody>${data.entries.map(r => `<tr class="${r.rank <= 3 ? `hof-place-${r.rank}` : ''}"><td data-label="RANK"><b class="hof-rank">#${r.rank}</b></td><td data-label="ROBOT"><a class="hof-robot-link" href="/robots/${esc(r.publicCharacterId)}"><strong>${esc(r.name)}</strong><small>${esc(r.frame)}</small></a></td><td data-label="ARCHETYPE">${esc((names[r.archetype] ?? r.archetype.replaceAll('_', ' ')).toUpperCase())}</td><td data-label="LEVEL">${r.level}</td><td data-label="REBIRTH">${r.rebirth}</td><td data-label="WORLD">${r.world.type.toUpperCase()}</td><td data-label="BP"><b class="hof-bp">${r.battlePower.toLocaleString()}</b></td></tr>`).join('')}</tbody></table></div>`;
        if (!data.entries.length) html += `<div class="hof-state"><strong>NO RANKED ROBOTS FOUND.</strong><span>${query ? 'Try another robot name or world.' : 'Eligible robots will appear after their server save is synchronized.'}</span></div>`;
        html += `<div class="hof-pagination"><span>${p.total ? `${(p.page - 1) * p.pageSize + 1}–${Math.min(p.page * p.pageSize, p.total)} OF ${p.total}` : '0 RANKED ROBOTS'}</span><div><button data-step="-1" ${page <= 1 || loading ? 'disabled' : ''}>← PREVIOUS</button><b>PAGE ${p.page} / ${p.totalPages}</b><button data-step="1" ${page >= p.totalPages || loading ? 'disabled' : ''}>NEXT →</button></div></div>`;
      }
      hall.innerHTML = html;
    };
    const load = async () => {
      const mine = ++request;
      loading = true; error = ''; draw();
      try {
        const params = new URLSearchParams({ world: worldId, category: 'battle_power', page, pageSize: 25 });
        if (query) params.set('search', query);
        const response = await fetch(`/api/hall-of-fame?${params}`, { cache: 'no-store' });
        const body = await response.json();
        if (!response.ok) throw new Error(body.error || 'Unable to load rankings.');
        if (mine === request) data = body;
      } catch (reason) { if (mine === request) error = reason.message; }
      if (mine === request) { loading = false; draw(); }
    };
    const choose = id => { worldId = id; page = 1; query = ''; const box = $('#hof-search', hall); if (box) box.value = ''; void load(); };
    hall.addEventListener('submit', event => { event.preventDefault(); page = 1; query = $('#hof-search', hall).value.trim(); void load(); });
    hall.addEventListener('change', event => { if (event.target.matches('select') && event.target.value) choose(event.target.value); });
    hall.addEventListener('click', event => {
      const button = event.target.closest('button');
      if (!button) return;
      if (button.dataset.world) choose(button.dataset.world);
      else if (button.dataset.step) { page += Number(button.dataset.step); void load(); }
      else if (button.dataset.retry !== undefined) void load();
      else if (button.classList.contains('hof-clear')) { query = ''; page = 1; $('#hof-search', hall).value = ''; void load(); }
    });
    void load();
  }

  $$('[data-signout]').forEach(link => link.addEventListener('click', async event => {
    event.preventDefault();
    try { await send('/api/logout', {}); } finally { window.location.assign('/'); }
  }));

  // Header links switch district inside the running game instead of reloading it.
  const frame = $('.garage-frame');
  if (frame) {
    const mark = () => {
      const path = window.location.pathname;
      $$('.welcome-nav a').forEach(link => {
        const href = link.getAttribute('href');
        const on = href === path || (href === '/explore' && path !== '/garage' && destinations[path.slice(1)] !== undefined);
        link.classList.toggle('is-current', on);
        if (on) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
      });
    };
    $$('.welcome-nav a').forEach(link => link.addEventListener('click', event => {
      const href = link.getAttribute('href'), view = destinations[href.slice(1)];
      if (!view || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (window.location.pathname !== href) window.history.pushState(null, '', href);
      mark();
      frame.contentWindow.postMessage({ type: 'ironclad:restore-view', view }, window.location.origin);
    }));
    window.addEventListener('message', event => {
      if (event.origin !== window.location.origin || event.source !== frame.contentWindow || event.data?.type !== 'ironclad:navigate') return;
      const slug = Object.keys(destinations).find(key => destinations[key] === event.data.view);
      if (slug && window.location.pathname !== `/${slug}`) { window.history.pushState(null, '', `/${slug}`); mark(); }
    });
    window.addEventListener('popstate', () => {
      const view = destinations[window.location.pathname.slice(1)];
      if (view) { frame.contentWindow.postMessage({ type: 'ironclad:restore-view', view }, window.location.origin); mark(); }
    });
  }

  // Idle sign-out: warn in the last two minutes of a 20 minute session.
  const isPublic = ['/', '/login', '/signup', '/register', '/forgot-password', '/hall-of-fame', '/hall-of-fame/discoveries', '/actives'].includes(window.location.pathname);
  if (!isPublic && !window.location.pathname.startsWith('/robots/')) {
    let deadline = Infinity, lastSent = 0, box = null;
    const expired = () => { frame?.contentWindow?.postMessage({ type: 'ironclad:session-expired' }, window.location.origin); window.location.replace('/login'); };
    async function sync(activity) {
      const response = await fetch('/api/session', { method: activity ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: activity ? '{}' : undefined }).catch(() => null);
      if (response?.status === 401) return expired();
      if (response?.ok) { const data = await response.json(); deadline = Date.now() + data.expiresAt - data.serverNow; }
    }
    const input = event => {
      if (!event.isTrusted || (event.type === 'keydown' && (event.repeat || ['Shift', 'Control', 'Alt', 'Meta', 'CapsLock'].includes(event.key)))) return;
      if (Date.now() - lastSent >= 10000) { lastSent = Date.now(); void sync(true); }
    };
    const watched = new WeakSet();
    const watch = doc => { if (!doc || watched.has(doc)) return; watched.add(doc); doc.addEventListener('pointerdown', input, true); doc.addEventListener('keydown', input, true); };
    watch(document); void sync(false);
    setInterval(() => {
      watch(frame?.contentDocument);
      const seconds = Math.ceil((deadline - Date.now()) / 1000);
      if (seconds <= 0) { void sync(false); return; }
      if (seconds > 120) { box?.remove(); box = null; return; }
      if (!box) {
        box = document.createElement('aside');
        box.setAttribute('role', 'status');
        box.style.cssText = 'position:fixed;bottom:16px;right:16px;z-index:10000;max-width:360px;padding:20px;background:#24201b;border:1px solid #ff6b2d;border-radius:12px;color:#fff';
        box.innerHTML = '<strong>Still playing?</strong><p></p><button type="button" class="portal-primary">STAY LOGGED IN</button>';
        box.querySelector('button').onclick = () => void sync(true);
        document.body.append(box);
      }
      box.querySelector('p').textContent = `Your session expires in ${seconds} seconds due to inactivity.`;
    }, 1000);
    setInterval(() => void sync(false), 45000);
  }
})();
