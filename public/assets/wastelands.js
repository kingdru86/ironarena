'use strict';
// Wastelands screen: exploration, site list, records and turn-based hunting.
(() => {
  const root = document.querySelector('[data-wastelands]');
  if (!root) return;
  const serverId = root.dataset.wastelands;
  const slot = name => root.querySelector(`[data-${name}]`);
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = value => new Date(value).toLocaleString();
  const titleCase = s => String(s || '').replaceAll('-', ' ').replace(/\b\w/g, x => x.toUpperCase());
  const num = value => Number(value).toLocaleString();
  const when = (test, html) => test ? html : '';
  const tiles = [['scan', '◎', 'Explore', 'Search for hidden locations'], ['hunt', '⚔', 'Hunt', 'Enemies, XP & equipment'], ['locations', '⌖', 'Locations', 'Your discovered sites'],
    ['intel', '▤', 'Intel', 'Regions & transmissions'], ['events', '♧', 'World Events', 'Server-wide discoveries'], ['firsts', '★', 'Hall of Firsts', 'Recorded world firsts']];
  const fallbackRegions = [
    { id: 'outskirts', name: 'Rustbelt Outskirts', range: '1–15', level: 1, description: 'The broken factory perimeter.', tone: 'low' },
    { id: 'scrapyard', name: 'Scrapyard Expanse', range: '10–25', level: 10, description: 'Lost machinery and scavenger nests.', tone: 'medium' },
    { id: 'dead-highway', name: 'Dead Highway', range: '20–40', level: 20, description: 'Raiders prowl the abandoned routes.', tone: 'high' },
    { id: 'forbidden-wastes', name: 'Forbidden Wastes', range: '35–70', level: 35, description: 'Unstable gates and ancient war machines.', tone: 'extreme' },
  ];

  const state = { data: null, loading: true, busy: false, error: '', result: null, tab: 'scan', regionId: 'outskirts', site: null };
  const regions = () => state.data?.regions || fallbackRegions;
  const selected = () => regions().find(r => r.id === state.regionId) || regions()[0];
  const level = () => state.data?.character.level || 1;
  const locked = () => level() < selected().level;
  const seconds = () => Math.max(0, Math.ceil(((state.data?.nextExploreAt || 0) - Date.now()) / 1000));

  async function request(url, body) {
    const response = await fetch(url, body ? { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }
      : { cache: 'no-store', credentials: 'same-origin' });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw Object.assign(Error(data.error || 'Please try again.'), { status: response.status });
    return data;
  }
  async function refresh() {
    const data = await request('/api/wastelands?serverId=' + encodeURIComponent(serverId));
    const changed = JSON.stringify(data) !== JSON.stringify(state.data);
    state.data = data;
    if (changed) render();
  }

  // ---------- exploration ----------
  function exploreLabel() {
    const wait = seconds();
    return state.busy ? 'SCANNING REGION…' : locked() ? 'REGION LOCKED' : wait ? `SCANNER RECHARGING · ${wait}s` : '◎ BEGIN EXPLORATION';
  }
  const exploreDisabled = () => state.loading || state.busy || !state.data || locked() || seconds() > 0;
  async function explore() {
    if (state.busy || locked() || seconds() > 0) return;
    Object.assign(state, { busy: true, error: '', result: null });
    render();
    try {
      state.result = await request('/api/wastelands', { action: 'explore', region: state.regionId, serverId });
      await refresh();
    } catch (reason) {
      state.error = reason.message;
      void refresh().catch(() => {});
    } finally { state.busy = false; render(); }
  }

  function resultBox() {
    const r = state.result;
    if (!r) return '';
    const kind = r.location?.kind || '';
    return `<div class="wl-result" role="status">${when(r.first, '<span class="wl-first">★ WORLD FIRST DISCOVERY ★</span>')}
      <h3>${esc(r.location?.name || r.report?.title || (r.outcome === 'quiet' ? 'NO SIGNAL DETECTED' : 'EXPLORATION COMPLETE'))}</h3>
      <p>${esc(r.location?.description || r.report?.message || r.message)}</p>
      ${when(r.report, `<small>${esc(r.report?.category)} · ${esc(r.message)} ${r.reward ? 'Reward: +1 Scrap.' : 'No rewards were awarded.'}</small>`)}
      ${when(r.outcome === 'ambush', '<button type="button" class="wl-secondary-link" data-act="tab" data-id="hunt">⚔ CONTINUE AMBUSH →</button>')}
      ${when(r.location, `<small>${esc(titleCase(kind))} · ${esc(titleCase(r.location?.region))}</small>`)}
      ${when(['raider-camp', 'dungeon'].includes(kind), `<button type="button" class="wl-secondary-link" data-act="enter-found">⚔ ${kind === 'dungeon' ? 'ENTER THIS DUNGEON' : 'PATROL THIS RAIDER CAMP'} →</button>`)}
      ${when(r.announcement, `<p class="wl-notice">${esc(r.announcement?.body)}</p>`)}
    </div>`;
  }

  function scanTab() {
    const data = state.data, region = selected();
    return `<div class="wl-main-grid">
      <section class="wl-panel wl-expedition">
        <div class="wl-panel-heading"><span>EXPLORATION / FIELD OPS</span><h2>Explore the Wastelands</h2></div>
        <div class="wl-pilot"><div class="wl-pilot-glyph" aria-hidden="true">◈</div><div><small>ACTIVE ROBOT</small><strong>${esc(data?.character.name || 'Connecting...')}</strong><span>LV. ${level()} · ${esc(data?.serverId?.toUpperCase() || '—')}</span></div></div>
        <p>Choose a region and scan for hidden dungeons, raider camps, world-boss signals, and lost installations. First discoverers become part of server history.</p>
        <label class="wl-region-select-label" for="wl-region-select">SELECT EXPEDITION REGION</label>
        <select id="wl-region-select" data-change="region">${regions().map(r => `<option value="${r.id}"${r.id === state.regionId ? ' selected' : ''}>${esc(r.name)} · Lv ${r.range}</option>`).join('')}</select>
        <div class="wl-region-brief"><span>${esc(region.description)}</span><strong class="${locked() ? 'wl-high-threat' : ''}">${locked() ? `LOCKED · LEVEL ${region.level} REQUIRED` : 'REGION ACCESS GRANTED'}</strong></div>
        <button class="wl-primary" data-act="explore" data-explore${exploreDisabled() ? ' disabled' : ''}>${exploreLabel()}</button>
        <p class="wl-disclaimer">Scans can reveal hidden sites. On an unsuccessful scan: 10% ambush, 25% recover 1 shared Scrap, 65% field report. The scanner recharges for 15 seconds. Ambush rewards come only from a claimed victory.</p>
        <button class="wl-secondary-link wl-hunt-switch" data-act="tab" data-id="hunt">⚔ HUNT ENEMIES FOR XP &amp; LOOT →</button>
        ${resultBox()}
      </section>
      <section class="wl-panel wl-regions">
        <div class="wl-panel-heading"><span>THREAT / SCOUTING</span><h2>Region Overview</h2></div>
        ${regions().map(r => `<button type="button" data-act="region" data-id="${r.id}" class="wl-region-row ${state.regionId === r.id ? 'is-selected' : ''}">
          <span class="wl-region-icon region-${r.id}" aria-hidden="true">◆</span>
          <span class="wl-region-details"><strong>${esc(r.name)}</strong><small>Level ${r.range}</small></span>
          <span class="wl-region-status ${level() < r.level ? 'locked' : 'unlocked'}">${level() < r.level ? '⊘ LOCKED' : '✓ OPEN'}</span>
        </button>`).join('')}
      </section>
    </div><section class="wl-panel wl-scan-history" aria-label="Recent field reports">
      <div class="wl-panel-heading"><span>CHARACTER / FIELD LOG</span><h2>Recent Scans</h2></div>
      ${!data?.scanLog.length ? '<p class="wl-empty">No scans recorded for this robot yet.</p>' : `<ul class="wl-event-list">${data.scanLog.map(entry => `<li>
        <span>${esc(entry.category)} · ${esc(titleCase(entry.region))}</span><h3>${esc(entry.title)}</h3><p>${esc(entry.message)}</p><small>${esc(fmt(entry.occurredAt))} · ${entry.kind === 'discovery' ? 'Location discovered' : entry.kind === 'scavenge' ? '+1 Scrap' : entry.kind === 'ambush' ? 'Fight in Hunt' : 'No rewards awarded'}</small></li>`).join('')}</ul>`}
    </section>`;
  }

  function locationCard(loc) {
    const data = state.data, playable = ['raider-camp', 'dungeon'].includes(loc.kind), dungeon = loc.kind === 'dungeon';
    const cleared = dungeon ? (loc.dungeonRoomsCleared || 0) : (loc.campStageCleared || 0);
    const firstClear = dungeon ? loc.firstDungeonClearAt : loc.firstCampClearAt;
    const progress = !playable ? '' : `<div class="wl-camp-progress"><strong>${cleared >= 2 ? (dungeon ? 'DUNGEON CLEARED' : 'CAMP SECURED') : `${dungeon ? 'ROOM' : 'STAGE'} ${cleared + 1} OF 2`}</strong>
      <small>${loc.patrolsCleared || 0} lifetime claimed victories${loc.lastPatrolAt ? ` · Last ${esc(fmt(loc.lastPatrolAt))}` : ''}</small>
      ${when(firstClear, `<small>First ${dungeon ? 'cleared' : 'secured'} ${esc(fmt(firstClear))}</small>`)}
      <small>${loc.nextCampResetAt ? `${esc(titleCase(loc.resetMode))} replay resets ${esc(fmt(loc.nextCampResetAt))}` : loc.resetMode === 'manual' ? 'Reopens when staff starts a new cycle' : 'One-time clear'}</small></div>`;
    const enter = playable && loc.visibility === 'published' && level() >= (loc.minimumLevel || 1) && cleared < 2
      ? `<button type="button" class="wl-secondary-link" data-act="enter" data-id="${loc.id}">⚔ ${dungeon ? (cleared ? 'CHALLENGE GUARDIAN' : 'ENTER DUNGEON') : (cleared ? 'CHALLENGE COMMANDER' : 'FIGHT CAMP PATROL')} →</button>` : '';
    const objectives = (data.dungeonObjectives || []).filter(o => o.locationId === loc.id).map(o => `<div class="wl-camp-progress"><strong>${o.objective === 'conduit_clue' ? 'CONDUIT CLUE RECOVERED' : 'GUARDIAN KEY RECOVERED'}</strong><small>Claimed ${esc(fmt(o.earnedAt))} for this dungeon cycle.</small></div>`).join('');
    const secrets = (data.secretBranches || []).filter(b => b.parentLocationId === loc.id).map(b => `<div class="wl-camp-progress"><strong>HIDDEN CHAMBER DISCOVERED · ${esc(b.name)}</strong>${b.clearedAt ? `<small>Secret boss cleared ${esc(fmt(b.clearedAt))}</small>`
      : b.entryReady ? `<button type="button" class="wl-secondary-link" data-act="secret" data-id="${b.id}">⚔ ENTER SECRET BOSS CHAMBER →</button>`
        : `<small>Entry sealed · ${b.accessRequirement === 'guardian_key' ? 'Claim the guardian key.' : 'Recover the clue by clearing room one on the Conduit route.'}</small>`}</div>`).join('');
    const links = (data.linkedDungeons || []).filter(l => l.sourceLocationId === loc.id).map(l => `<div class="wl-camp-progress"><strong>LINKED DUNGEON REVEALED · ${esc(l.targetName)}</strong><small>${esc(l.targetDescription)} · Level ${l.minimumLevel}+ · ${esc(titleCase(l.targetRegion))}</small><small>Revealed ${esc(fmt(l.revealedAt))}</small>${l.dungeonRoomsCleared >= 2 ? '<small>Linked dungeon cleared in its current cycle.</small>'
      : level() < l.minimumLevel ? `<small>Reach Level ${l.minimumLevel} to enter.</small>` : `<button type="button" class="wl-secondary-link" data-act="linked" data-id="${l.id}">⚔ ENTER LINKED DUNGEON →</button>`}</div>`).join('');
    const caches = (data.secretCaches || []).filter(c => c.locationId === loc.id).map(c => `<div class="wl-camp-progress"><strong>SECRET CACHE RECOVERED</strong>${when(c.scrapAwarded > 0, `<small>+${num(c.scrapAwarded)} Scrap saved to the shared material bank.</small>`)}${when(c.equipmentName, `<small>${esc(c.equipmentName)} added to this robot’s backpack.</small>`)}<small>Claimed ${esc(fmt(c.recoveredAt))}</small></div>`).join('');
    return `<article class="wl-record"><span>${esc(titleCase(loc.kind))} / ${esc(titleCase(loc.region))}</span><h3>${esc(loc.name)}</h3><p>${esc(loc.description)}</p><small>${loc.linked ? 'Linked entrance revealed' : 'Discovered'} ${esc(fmt(loc.discoveredAt))}</small>
      ${progress}${enter}${objectives}${secrets}${links}${caches}</article>`;
  }

  function tabBody() {
    const data = state.data;
    switch (state.tab) {
      case 'scan': return scanTab();
      case 'hunt': return huntTab();
      case 'locations': return `<section class="wl-panel"><div class="wl-panel-heading"><span>PERSONAL EXPLORATION LOG</span><h2>Discovered Locations</h2></div>
        ${!data?.discoveries.length ? '<p class="wl-empty">You have not discovered any hidden locations on this server.</p>' : `<div class="wl-record-grid">${data.discoveries.map(locationCard).join('')}</div>`}</section>`;
      case 'intel': return `<section class="wl-panel"><div class="wl-panel-heading"><span>REGIONAL INTELLIGENCE</span><h2>Wasteland Threat Briefing</h2></div>
        <div class="wl-record-grid">${regions().map(r => `<article class="wl-record"><span>THREAT LEVEL / ${esc(r.tone.toUpperCase())}</span><h3>${esc(r.name)}</h3><p>${esc(r.description)}</p><small>Recommended access: Level ${r.level}+</small></article>`).join('')}</div>
        <p class="wl-disclaimer">Intel reports are region guides, not proof that a dungeon or boss has spawned.</p></section>`;
      case 'events': return `<section class="wl-panel"><div class="wl-panel-heading"><span>LIVE WORLD TRANSMISSIONS</span><h2>Server Events</h2></div>
        ${!data?.events.length ? '<p class="wl-empty">No public world-first transmissions on this server yet.</p>' : `<ul class="wl-event-list">${data.events.map(e => `<li><span>◉ SYSTEM ANNOUNCEMENT</span><h3>${esc(e.title)}</h3><p>${esc(e.body)}</p><small>${esc(fmt(e.occurredAt))}</small></li>`).join('')}</ul>`}</section>`;
      default: return `<section class="wl-panel"><div class="wl-panel-heading"><span>PERMANENT WORLD HISTORY</span><h2>Hall of First Discoverers</h2></div>
        ${!data?.worldFirsts.length ? '<p class="wl-empty">No publicly recognized world-first discoveries yet. Secret findings remain concealed.</p>' : `<ul class="wl-event-list">${data.worldFirsts.map(f => `<li><span>★ FIRST DISCOVERY · ${esc(titleCase(f.kind))}</span><h3>${esc(f.name)}</h3><p>${esc(f.characterName)} · Pilot ${esc(f.callsign)}</p><small>${esc(fmt(f.discoveredAt))}</small></li>`).join('')}</ul>`}
        <a class="wl-secondary-link" href="/hall-of-fame/discoveries">OPEN PUBLIC HALL OF FIRSTS →</a><a class="wl-secondary-link" href="/hall-of-fame/discoveries?record=clears">VIEW FIRST CLEARS →</a></section>`;
    }
  }

  function newsColumn() {
    const data = state.data;
    return `<section class="wl-panel wl-side-panel"><div class="wl-panel-heading"><span>SERVER / LIVE INTEL</span><h2>Active World Events</h2></div>
      ${!data?.events.length ? '<p class="wl-empty">No active discovery announcements. Be the first to reveal a hidden location.</p>' : data.events.slice(0, 3).map(e => `<article class="wl-alert"><span class="wl-alert-icon">◉</span><div><strong>${esc(e.title)}</strong><p>${esc(e.body)}</p><small>${esc(fmt(e.occurredAt))}</small></div></article>`).join('')}
      <p class="wl-disclaimer">Countdowns and server-wide boss encounters are upcoming gameplay features.</p></section>
      <section class="wl-panel wl-side-panel"><div class="wl-panel-heading"><span>LEGENDARY HISTORY</span><h2>Recent Discoveries</h2></div>
      ${!data?.worldFirsts.length ? '<p class="wl-empty">No world firsts recorded yet.</p>' : data.worldFirsts.slice(0, 4).map(f => `<article class="wl-first-row"><span class="wl-first-symbol">★</span><div><strong>${esc(f.name)}</strong><p>${esc(titleCase(f.kind))} / ${esc(f.region.replaceAll('-', ' '))}</p><small>${esc(f.callsign)} · ${esc(fmt(f.discoveredAt))}</small></div></article>`).join('')}
      <a class="wl-secondary-link" href="/hall-of-fame/discoveries">VIEW ALL FIRSTS →</a></section>`;
  }

  // ---------- hunting ----------
  let hunt;
  const freshHunt = () => ({ battle: null, loading: true, busy: false, error: '', reward: null, extra: {}, path: 'perimeter', claimAttempted: null });

  async function readBattle(panel) {
    const result = await request('/api/turn-battle?serverId=' + encodeURIComponent(serverId));
    panel.battle = result.battle || null;
  }
  function openHunt() {
    const panel = hunt = freshHunt();
    void readBattle(panel).catch(reason => { panel.error = reason.message; }).finally(() => { panel.loading = false; render(); });
  }
  async function command(input) {
    const panel = hunt;
    if (panel.busy) return;
    Object.assign(panel, { busy: true, error: '' });
    render();
    let rewarded = false;
    try {
      const result = await request('/api/turn-battle', { ...input, serverId });
      if (result.battle) panel.battle = result.battle;
      if (result.reward) { panel.reward = result.reward; panel.extra = result; rewarded = true; }
      if (result.resumed && result.battle?.mode !== 'wastelands') panel.error = 'An Arena battle is already underway. Finish it in the Arena before starting a hunt.';
    } catch (reason) {
      if (reason.status === 409) await readBattle(panel).catch(() => {});
      panel.error = reason.message;
    } finally {
      panel.busy = false;
      if (rewarded) {
        if (state.site?.secretBranchId) state.site = null;
        void refresh().catch(() => {});
      }
      render();
    }
  }
  const isClaimable = battle => battle?.mode === 'wastelands' && battle.status === 'finished' && battle.outcome === 'victory' && !battle.claimed;

  function siteDetail() {
    const site = state.site;
    if (!site) return null;
    const location = state.data?.discoveries.find(l => l.id === site.id);
    const link = state.data?.linkedDungeons?.find(l => l.targetLocationId === site.id);
    return { ...site, stageCleared: site.kind === 'dungeon' ? (location?.dungeonRoomsCleared || link?.dungeonRoomsCleared || 0) : (location?.campStageCleared || 0) };
  }
  function meter(value, max, label, tone) {
    const width = Math.max(0, Math.min(100, Math.round(value / (max || 1) * 100)));
    return `<div class="wl-fighter-meter"><div><span>${label}</span><strong>${num(Math.round(value))} / ${num(Math.round(max))}</strong></div><div class="wl-fighter-bar ${tone}"><span style="width:${width}%"></span></div></div>`;
  }
  function combatArea() {
    const panel = hunt, b = panel.battle, active = b.status === 'active', claimable = isClaimable(b), key = b.id + ':' + b.version;
    const place = b.locationName ? (b.secretBoss ? `SECRET BOSS · ${b.locationName}` : b.dungeonStage ? `DUNGEON · ${b.locationName} · ${b.dungeonPath?.toUpperCase() || 'PERIMETER'} ROUTE · ROOM ${b.dungeonStage}/${b.dungeonRooms || 2}`
      : `RAIDER CAMP · ${b.locationName} · STAGE ${b.campStage || 1}/${b.campStages || 2}`) : 'REGION · ' + (b.regionName || selected().name);
    const technique = b.player.classTechnique, energy = b.player.energy, supplies = b.player.supplies || {};
    const btn = (cmd, choice, label, off, cls = '') => `<button${cls} data-act="fight" data-command="${cmd}" data-choice="${choice}"${panel.busy || off ? ' disabled' : ''}>${label}</button>`;
    return `<div class="wl-combat-area">
      <div class="wl-hunt-meta"><span>${esc(place)}</span><span>${esc(b.tier.toUpperCase())} / TURN ${b.turn}</span></div>
      ${when(b.dungeonHazard, `<p class="wl-hunt-intro" role="status">⚠ ${esc(b.dungeonHazard?.name)}: −${num(b.dungeonHazard?.amount || 0)} ${b.dungeonHazard?.effect === 'life' ? 'Life' : 'Energy'} on entry. This hazard is already reflected in your current meter.</p>`)}
      <div class="wl-fighters">${[b.player, b.enemy].map((unit, i) => `<article class="wl-fighter ${i ? 'is-enemy' : 'is-player'}">
        <div class="wl-fighter-symbol" aria-hidden="true">${i ? '☠' : '⬡'}</div>
        <div class="wl-fighter-detail"><span>${i ? 'HOSTILE UNIT' : 'YOUR ROBOT'}</span><strong>${esc(unit.name)}</strong><small>LV ${unit.level} ${i ? '· ' + esc(b.tier.toUpperCase()) : '· ' + esc(unit.className)}</small></div>
        ${meter(unit.hp, unit.maxHp, 'HP', 'life')}${meter(unit.energy, unit.maxEnergy, 'ENERGY', 'energy')}
        <div class="wl-status-line">${unit.statuses?.length ? unit.statuses.map(s => `<span>${esc(s.name)} (${s.remaining}t)</span>`).join('') : '<span>No active effects</span>'}</div>
      </article>`).join('')}</div>
      <div class="wl-combat-log" role="log" aria-label="Combat events" aria-live="polite">${(b.log || []).slice(-14).map(entry => `<p><span>T${entry.turn}</span>${esc(entry.text)}</p>`).join('')}</div>
      ${when(active, `<div class="wl-combat-controls">
        ${btn('attack', '', '⚔ Attack')}
        ${btn('skill', 'class-technique', `✦ ${esc(technique?.name || 'Class Skill')}${technique ? ` · ${technique.cost} Energy` : ''}`, Boolean(technique && energy < technique.cost))}
        ${btn('skill', 'shock-burst', 'ϟ Shock Burst', energy < 25)}
        ${btn('skill', 'repair-pulse', '✚ Repair Pulse', energy < 20)}
        ${btn('skill', 'phase-drive', '◇ Phase Drive', energy < 15)}
        ${btn('skill', 'guard', '⬡ Guard')}
        ${btn('item', 'repair', `<img src="/game/assets/repair-kit.svg?v=165" alt=""> Repair Kit (${supplies.repair || 0})`, !(supplies.repair >= 1))}
        ${btn('item', 'energy', `<img src="/game/assets/energy-cell.svg?v=165" alt=""> Energy Cell (${supplies.energy || 0})`, !(supplies.energy >= 1))}
        ${btn('run', '', '↩ Retreat', false, ' class="wl-run"')}
      </div>`)}
      ${when(b.status === 'finished', `<div class="wl-hunt-finished">
        <strong>${b.outcome === 'victory' ? 'VICTORY — ENEMY DEFEATED' : b.outcome === 'defeat' ? 'ROBOT DISABLED' : b.outcome === 'escaped' ? 'RETREATED SAFELY' : 'ENCOUNTER ENDED'}</strong>
        ${when(claimable, `<p>${panel.busy || panel.claimAttempted !== key ? 'Securing XP, credits and any equipment drop…' : 'Rewards could not be claimed. Check your backpack and retry.'}</p>${when(!panel.busy && panel.claimAttempted === key, '<button class="wl-primary" data-act="claim">RETRY REWARD CLAIM</button>')}`)}
        ${when(b.claimed, '<p>XP, credits and any equipment drop have been saved to your character.</p><div class="wl-victory-actions"><a href="/garage" class="wl-primary">GARAGE</a><button type="button" class="wl-primary" data-act="continue">CONTINUE EXPLORING</button></div>')}
        ${when(b.outcome !== 'victory', '<p>No rewards for this encounter. You can try another hunt.</p>')}
      </div>`)}
    </div>`;
  }
  function rewardBox() {
    const r = hunt.reward, x = hunt.extra;
    if (!r) return '';
    return `<div class="wl-hunt-reward" role="status"><strong>REWARDS SECURED</strong>
      <p>+${num(r.xp)} XP · +${num(r.credits)} Credits · ${r.levelsGained} levels gained</p>
      ${r.item ? `<p>${esc(r.item.rarity)} ${esc(r.item.name)} · Item Level ${r.item.itemLevel}${r.item.hiddenTrait ? ' · Hidden trait discovered!' : ''}</p>` : '<p>No equipment dropped this encounter. Experience and credits were awarded.</p>'}
      ${when(x.secretBranch, `<p><strong>HIDDEN CHAMBER DISCOVERED · ${esc(x.secretBranch?.name)}</strong><br><button type="button" class="wl-secondary-link" data-act="tab" data-id="locations">View the chamber in Discovered Locations →</button></p>`)}
      ${when(x.linkedDungeon, `<p><strong>LINKED DUNGEON REVEALED · ${esc(x.linkedDungeon?.name)}</strong><br><button type="button" class="wl-secondary-link" data-act="tab" data-id="locations">View its entrance in Discovered Locations →</button></p>`)}
      ${when(x.secretCache?.scrap > 0, `<p><strong>SECRET CACHE FOUND · +${num(x.secretCache?.scrap || 0)} Scrap</strong><br>Saved to your shared material bank.</p>`)}
      ${when(x.secretCache?.equipment, `<p><strong>SECRET CACHE EQUIPMENT · ${esc(x.secretCache?.equipment?.rarity)} ${esc(x.secretCache?.equipment?.name)}</strong><br>Item Level ${x.secretCache?.equipment?.itemLevel} · Saved to your backpack.</p>`)}
      ${when(x.objectiveEarned, `<p><strong>${x.objectiveEarned === 'conduit_clue' ? 'CONDUIT CLUE RECOVERED' : 'GUARDIAN KEY RECOVERED'}</strong><br>Saved for this dungeon cycle. Revealed chambers may require it for entry.</p>`)}
    </div>`;
  }
  function huntPanel() {
    const panel = hunt, b = panel.battle, site = siteDetail(), lock = locked();
    const existing = b && b.mode !== 'wastelands' && (b.status === 'active' || (b.outcome === 'victory' && !b.claimed));
    const active = b?.mode === 'wastelands' && b.status === 'active', claimable = isClaimable(b);
    const done = Boolean(site && !site.secretBranchId && site.stageCleared >= 2);
    const label = panel.loading ? 'LOADING ENCOUNTER…' : lock ? 'REGION LOCKED' : claimable ? 'SECURING REWARDS…' : panel.busy ? 'DEPLOYING…' : site?.secretBranchId ? '⚔ CHALLENGE SECRET BOSS'
      : (site?.stageCleared || 0) >= 2 ? (site?.kind === 'dungeon' ? 'DUNGEON CLEARED' : 'CAMP SECURED') : site?.kind === 'dungeon' ? (site.stageCleared ? '⚔ CHALLENGE DUNGEON GUARDIAN' : '⚔ ENTER DUNGEON')
        : site?.stageCleared === 1 ? '⚔ CHALLENGE CAMP COMMANDER' : site ? '⚔ FIGHT CAMP PATROL' : '⚔ HUNT RANDOM ENEMY';
    const intro = site ? (site.secretBranchId ? `Challenge ${site.secretBranchName} in a hidden chamber beneath ${site.name}. This optional fight does not replace the main dungeon route.`
      : site.kind === 'dungeon' ? `Enter ${site.name}. Clear the sentinel room, then defeat the guardian to complete the dungeon.` : `Raid ${site.name}. Defeat the patrol, then its commander to secure the camp.`)
      : `Patrol ${selected().name} for rogue machines and raiders.`;
    return `<section class="wl-panel wl-hunt-panel" aria-label="Wastelands hunting and combat">
      <div class="wl-panel-heading"><span>FIELD OPERATIONS / TURN-BASED PvE</span><h2>Wastelands Hunt</h2></div>
      <p class="wl-hunt-intro">${esc(intro)} Victory automatically claims experience, credits and any equipment drop through the protected reward ledger.</p>
      ${when(site, `<div class="wl-camp-target"><span>${site?.secretBranchId ? 'SECRET BOSS CHAMBER' : site?.stageCleared >= 2 ? (site?.kind === 'dungeon' ? 'DUNGEON CLEARED' : 'CAMP SECURED') : `${site?.kind === 'dungeon' ? 'DUNGEON · ROOM' : 'RAIDER CAMP · STAGE'} ${site?.stageCleared + 1} OF 2`} · ${esc(site?.name)}</span><button type="button" data-act="cancel-site">RETURN TO RANDOM HUNTS</button></div>`)}
      ${when(site?.kind === 'dungeon' && !site.secretBranchId && site.stageCleared === 0 && !active && !claimable, `<label class="wl-region-select-label" for="wl-dungeon-path">ROOM ONE ROUTE<select class="wl-hunt-region-select" id="wl-dungeon-path" data-change="path"><option value="perimeter"${panel.path === 'perimeter' ? ' selected' : ''}>Perimeter · Regular Sentinel</option><option value="conduit"${panel.path === 'conduit' ? ' selected' : ''}>Conduit · Enhanced Enforcer</option></select><small>The route follows your robot into the guardian room. Each fight uses its normal tier rewards.</small></label>`)}
      ${when(panel.error, `<p class="wl-error" role="alert">${esc(panel.error)}</p>`)}
      ${existing ? '<p class="wl-hunt-blocked">You have an unfinished Arena encounter. <a href="/arena">Return to Arena</a> to complete it before hunting.</p>' : `
        ${when(!b || b.mode !== 'wastelands' || b.status === 'finished', `<button class="wl-primary" data-act="start"${panel.loading || panel.busy || lock || claimable || done ? ' disabled' : ''}>${label}</button>`)}
        ${b?.mode === 'wastelands' ? combatArea() : ''}
        ${rewardBox()}`}
      <p class="wl-disclaimer">These encounters use the existing PvE combat and reward engine. Site clears follow each location’s configured replay window. Dungeon entry hazards and staff-controlled manual resets are active. Optional secret bosses require staff configuration; other hidden room types and world bosses are planned.</p>
    </section>`;
  }
  function huntTab() {
    const region = selected();
    return `<div class="wl-hunt-wrapper">
      <section class="wl-panel">
        <div class="wl-panel-heading"><span>FIELD DEPLOYMENT / REGION</span><h2>Choose Hunting Grounds</h2></div>
        <label class="wl-region-select-label" for="wl-hunt-region">WASTELANDS REGION</label>
        <select class="wl-hunt-region-select" id="wl-hunt-region" data-change="hunt-region">${regions().map(r => `<option value="${r.id}"${r.id === state.regionId ? ' selected' : ''}>${esc(r.name)} · Levels ${r.range}${level() < r.level ? ' (Locked)' : ''}</option>`).join('')}</select>
        <p class="wl-hunt-intro">${esc(region.description)} ${locked() ? `Your robot must reach Level ${region.level} to enter.` : 'Your robot meets the minimum level requirement.'}</p>
      </section>
      ${state.data && hunt ? huntPanel() : ''}
    </div>`;
  }

  // ---------- rendering ----------
  function render() {
    if (state.tab === 'hunt' && !hunt) openHunt();
    const latest = state.data?.events?.[0];
    slot('announcement').innerHTML = latest ? `<section class="wl-announcement" role="region" aria-label="Latest server announcement">
      <div class="wl-announcement-tag">◉ WORLD SYSTEM / SERVER TRANSMISSION</div>
      <div class="wl-announcement-content"><div><strong>${esc(latest.title)}</strong><p>${esc(latest.body)}</p></div><span>WORLD FIRST</span></div></section>` : '';
    slot('tabs').innerHTML = tiles.map(([tab, icon, label, sub]) => `<button type="button" data-act="tab" data-id="${tab}" class="${state.tab === tab ? 'is-active' : ''}"${state.tab === tab ? ' aria-current="page"' : ''}><span class="wl-tab-icon">${icon}</span><strong>${label}</strong><small>${sub}</small></button>`).join('');
    slot('error').innerHTML = state.error ? `<div class="wl-error" role="alert">${esc(state.error)}</div>` : '';
    const log = root.querySelector('.wl-combat-log'), scrolled = log?.scrollTop;
    slot('body').innerHTML = tabBody();
    slot('news').innerHTML = newsColumn();
    const newLog = root.querySelector('.wl-combat-log');
    if (newLog) newLog.scrollTop = scrolled ?? newLog.scrollHeight;
    // A victory is claimed automatically, once.
    const battle = hunt?.battle;
    if (state.tab === 'hunt' && isClaimable(battle) && !hunt.busy) {
      const key = battle.id + ':' + battle.version;
      if (hunt.claimAttempted !== key) {
        hunt.claimAttempted = key;
        void command({ action: 'claim', battleId: battle.id, version: battle.version });
      }
    }
  }

  function setTab(tab) {
    if (tab !== state.tab) hunt = null;
    state.tab = tab;
    render();
  }
  function setRegion(id) { state.regionId = id; state.site = null; state.result = null; render(); }
  function enterSite(site, region) { state.regionId = region; state.site = site; setTab('hunt'); }

  root.addEventListener('change', event => {
    const kind = event.target.dataset.change;
    if (kind === 'region') setRegion(event.target.value);
    else if (kind === 'hunt-region') { state.regionId = event.target.value; state.site = null; render(); }
    else if (kind === 'path') hunt.path = event.target.value;
  });
  root.addEventListener('click', event => {
    const toggle = event.target.closest('.wl-menu-toggle');
    if (toggle) return toggle.setAttribute('aria-expanded', String(toggle.parentElement.classList.toggle('is-open')));
    const button = event.target.closest('button[data-act]');
    if (!button || button.disabled) return;
    const { act, id } = button.dataset, data = state.data;
    if (act === 'tab') setTab(id);
    else if (act === 'explore') void explore();
    else if (act === 'region') setRegion(id);
    else if (act === 'enter') {
      const loc = data.discoveries.find(l => l.id === id);
      enterSite({ id: loc.id, name: loc.name, kind: loc.kind }, loc.region);
    } else if (act === 'enter-found') {
      const loc = state.result.location;
      enterSite({ id: loc.id, name: loc.name, kind: loc.kind }, loc.region);
    } else if (act === 'linked') {
      const link = data.linkedDungeons.find(l => l.id === id);
      enterSite({ id: link.targetLocationId, name: link.targetName, kind: 'dungeon' }, link.targetRegion);
    } else if (act === 'secret') {
      const branch = data.secretBranches.find(b => b.id === id), loc = data.discoveries.find(l => l.id === branch.parentLocationId);
      enterSite({ id: loc.id, name: loc.name, kind: loc.kind, secretBranchId: branch.id, secretBranchName: branch.name }, loc.region);
    } else if (act === 'cancel-site') { state.site = null; render(); }
    else if (act === 'continue') { state.site = null; setTab('scan'); void refresh().catch(() => {}); }
    else if (act === 'start') {
      const site = siteDetail();
      Object.assign(hunt, { reward: null, extra: {} });
      void command({ action: 'start', source: 'wastelands', region: state.regionId, pilot: data.pilot,
        ...(site ? { locationId: site.id } : {}),
        ...(site?.secretBranchId ? { secretBranchId: site.secretBranchId } : site?.kind === 'dungeon' && site.stageCleared === 0 ? { dungeonPath: hunt.path } : {}) });
    } else if (act === 'fight') {
      const b = hunt.battle;
      if (b?.status !== 'active' || hunt.busy) return;
      const { command: action, choice } = button.dataset;
      if (action === 'run' && !window.confirm('Retreat from the Wastelands encounter? No rewards will be earned.')) return;
      void command({ action: 'turn', battleId: b.id, version: b.version, command: action, ...(choice ? { choice } : {}) });
    } else if (act === 'claim') void command({ action: 'claim', battleId: hunt.battle.id, version: hunt.battle.version });
  });

  setInterval(() => {
    const button = root.querySelector('[data-explore]');
    if (!button) return;
    button.disabled = Boolean(exploreDisabled());
    button.textContent = exploreLabel();
  }, 1000);
  setInterval(() => void refresh().catch(() => {}), 45000);
  render();
  void refresh().catch(reason => { state.error = reason.message; }).finally(() => { state.loading = false; render(); });
})();
