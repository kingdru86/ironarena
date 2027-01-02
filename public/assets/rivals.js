(() => {
  const root = document.querySelector('[data-rivals]');
  if (!root) return;
  const serverId = root.dataset.rivals, pilot = Number(root.dataset.pilot);
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n) => Number(n).toLocaleString();
  let rivals = [], battle = null, busy = false, error = '', reward = null, myPower = null;

  const claimable = () => Boolean(battle && battle.mode === 'agency-rival' && battle.status === 'finished' && battle.outcome === 'victory' && !battle.claimed);
  const fighting = () => Boolean(battle && battle.mode === 'agency-rival' && battle.status === 'active');
  const blocked = () => Boolean(battle && battle.mode !== 'agency-rival' && (battle.status === 'active' || (battle.outcome === 'victory' && !battle.claimed)));

  // A rival well above your Battle Power is very likely to win.
  const outmatched = (r) => myPower !== null && r.battlePower !== null && r.battlePower >= myPower * 1.5 && r.battlePower - myPower >= 25;

  function render() {
    root.querySelector('[data-notices]').innerHTML = (error ? `<p class="wl-error" role="alert">${esc(error)}</p>` : '')
      + (blocked() ? '<p class="wl-error">You have another active battle or unclaimed victory. Finish it before challenging a rival.</p>' : '');
    const locked = busy || blocked() || fighting() || claimable();
    root.querySelector('[data-roster]').innerHTML = rivals.map((r) => `<article class="wl-panel" style="padding:16px">
      <small>${esc(r.agency)} · ${r.name.includes('Headquarters') ? 'HEADQUARTERS' : 'FIELD OPERATIVE'}</small>
      <h3 style="margin:8px 0">${esc(r.name)}</h3>
      <p style="margin:8px 0">Battle Power: <strong>${r.battlePower === null ? 'Deploying...' : num(r.battlePower)}</strong></p>
      <p style="margin:8px 0">Level ${r.level ?? '—'} · PvE ${r.wins} wins / ${r.losses} losses</p>
      <p style="margin:8px 0">Player challenges: ${r.challengeWins} wins / ${r.challengeLosses} losses${r.challengeDraws ? ` / ${r.challengeDraws} draws` : ''}</p>
      ${outmatched(r) ? `<p class="wl-error">Far stronger than you: ${num(r.battlePower)} Battle Power against your ${num(myPower)}.</p>` : ''}
      ${r.publicCharacterId ? `<p><a href="/robots/${encodeURIComponent(r.publicCharacterId)}">Inspect equipment</a></p>` : ''}
      <button class="wl-primary" data-start="${r.slot}" ${!r.ready || locked ? 'disabled' : ''}>${busy ? 'PREPARING…' : 'CHALLENGE ' + esc(r.agency)}</button>
    </article>`).join('');

    const box = root.querySelector('[data-challenge]');
    if (!battle || battle.mode !== 'agency-rival') { box.innerHTML = ''; return; }
    const button = (label, command, choice, off) => `<button data-command="${command}" ${choice ? `data-choice="${choice}"` : ''} ${busy || off ? 'disabled' : ''}>${label}</button>`;
    const me = battle.player;
    box.innerHTML = `<div class="wl-panel" style="margin-top:18px">
      <div class="wl-panel-heading"><span>LIVE TURN-BASED CHALLENGE</span><h2>${esc(me.name)} vs ${esc(battle.enemy.name)}</h2></div>
      <p>Turn ${battle.turn} · ${esc(battle.status.toUpperCase())}</p>
      <div class="wl-fighters">${[me, battle.enemy].map((u, i) => `<article class="wl-fighter ${i ? 'is-enemy' : 'is-player'}">
        <strong>${esc(u.name)}</strong>
        <p>HP: ${num(Math.round(u.hp))} / ${num(Math.round(u.maxHp))}</p>
        <progress value="${u.hp}" max="${u.maxHp}" style="width:100%"></progress>
        <p>Energy: ${u.energy} / ${u.maxEnergy}</p></article>`).join('')}</div>
      <div class="wl-combat-log" role="log" aria-live="polite">${battle.log.slice(-12).map((l) => `<p><span>T${l.turn}</span> ${esc(l.text)}</p>`).join('')}</div>
      ${fighting() ? `<div class="wl-combat-controls">
        ${button('Attack', 'attack')}
        ${button('Class Skill', 'skill', 'class-technique', !me.classTechnique || me.energy < me.classTechnique.cost)}
        ${button('Shock Burst', 'skill', 'shock-burst', me.energy < 25)}
        ${button('Repair', 'skill', 'repair-pulse', me.energy < 20)}
        ${button('Phase Drive', 'skill', 'phase-drive', me.energy < 15)}
        ${button('Guard', 'skill', 'guard')}
        ${button(`Repair Kit (${me.supplies.repair})`, 'item', 'repair', me.supplies.repair < 1)}
        ${button(`Energy Cell (${me.supplies.energy})`, 'item', 'energy', me.supplies.energy < 1)}
        ${button('Retreat', 'run')}
      </div>` : ''}
      ${claimable() ? `<button class="wl-primary" data-claim ${busy ? 'disabled' : ''}>Claim XP &amp; Credits</button>` : ''}
      ${battle.status === 'finished' && !claimable() ? `<p>${battle.outcome === 'victory' ? 'Victory!' : battle.outcome === 'defeat' ? 'Defeat.' : 'Encounter concluded.'} You may challenge another rival.</p>` : ''}
      ${reward ? `<p role="status">+${num(reward.xp)} XP · +${num(reward.credits)} Credits · ${reward.levelsGained} levels</p>` : ''}
    </div>`;
    const log = box.querySelector('.wl-combat-log');
    log.scrollTop = log.scrollHeight;
  }

  async function get(url, fallback) {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
    const data = await response.json();
    if (!response.ok) throw Error(data.error || fallback);
    return data;
  }

  async function load() {
    const [roster, active] = await Promise.all([
      get('/api/agency-rivals', 'Unable to load agency rivals.'),
      get('/api/turn-battle?serverId=' + encodeURIComponent(serverId), 'Unable to load battle.'),
    ]);
    rivals = roster.rivals || [];
    myPower = roster.yourBattlePower ?? null;
    battle = active.battle || null;
    render();
  }

  async function command(input) {
    if (busy) return;
    busy = true; error = ''; render();
    try {
      const response = await fetch('/api/turn-battle', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...input, serverId }) });
      const data = await response.json();
      if (!response.ok) {
        if (response.status === 409) await load().catch(() => {});
        throw Error(data.error || 'Rival challenge failed.');
      }
      if (data.battle) battle = data.battle;
      if (data.reward) { reward = data.reward; await load(); }
    } catch (e) {
      error = e.message || 'Rival challenge failed.';
    } finally {
      busy = false; render();
    }
  }

  root.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button || button.disabled) return;
    if (button.dataset.start) {
      const rival = rivals.find((r) => r.slot === Number(button.dataset.start));
      if (rival && outmatched(rival) && !window.confirm(`${rival.name} has ${num(rival.battlePower)} Battle Power. You have ${num(myPower)}. You will very likely lose. Challenge anyway?`)) return;
      reward = null;
      command({ action: 'start', source: 'agency-rival', aiSlot: Number(button.dataset.start), pilot });
    } else if (button.dataset.command) {
      command({ action: 'turn', battleId: battle.id, version: battle.version, command: button.dataset.command, ...(button.dataset.choice ? { choice: button.dataset.choice } : {}) });
    } else if (button.hasAttribute('data-claim')) {
      command({ action: 'claim', battleId: battle.id, version: battle.version });
    }
  });

  load().catch((e) => { error = e.message || 'Unable to load rivals.'; render(); });
})();
