/* Staff panel behaviour: live status, notes, announcements, grants, ranking tools and Wastelands editors. */
(() => {
  'use strict';
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const el = (tag, props = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
      if (key === 'style') node.style.cssText = value;
      else node[key] = value;
    }
    node.append(...children);
    return node;
  };
  async function api(path, method = 'GET', body, fallback = 'Request failed.') {
    const options = { method, credentials: 'same-origin', cache: 'no-store' };
    if (body !== undefined) Object.assign(options, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const response = await fetch('/api/admin/' + path, options);
    let result = {};
    try { result = await response.json(); } catch {}
    if (!response.ok) throw new Error(result.error || fallback);
    return result;
  }
  function localize(root = document) {
    $$('time[data-local]', root).forEach(node => {
      const date = new Date(node.dateTime);
      node.textContent = node.dataset.local === 'date' ? date.toLocaleDateString()
        : node.dataset.local === 'time' ? date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : date.toLocaleString();
    });
  }
  localize();

  // ---- Live server status rail ----
  function uptime(since) {
    if (!since) return '—';
    const s = Math.max(0, Math.floor((Date.now() - new Date(since).getTime()) / 1000));
    const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
    return d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : `${m}m`;
  }
  setInterval(async () => {
    try {
      const status = await api('status');
      $('[data-status-total]').textContent = status.playersOnline;
      for (const server of status.servers) {
        const box = $(`[data-status-server="${CSS.escape(server.id)}"]`);
        if (!box) continue;
        const training = server.agencyPilots < 6 ? 'SETUP' : server.agencyNextTickAt && server.agencyLastActionAt && Date.now() - Date.parse(server.agencyLastActionAt) < 900000 ? 'TRAINING' : 'WAITING';
        $('[data-status="players"]', box).textContent = server.playersOnline;
        $('[data-status="uptime"]', box).textContent = uptime(server.onlineSince);
        $('[data-status="agency"]', box).textContent = `${server.agencyPilots}/6 · ${training}`;
      }
      $('[data-status-sampled]').textContent = new Date(status.sampledAt).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {}
  }, 30000);

  // ---- Staff forms: <form data-send="METHOD route"> sends its fields as JSON. ----
  $$('form[data-send]').forEach(form => {
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const status = $('[role="status"]', form), button = $('button[type="submit"]', form);
      const [method, route] = form.dataset.send.split(' ');
      const body = {};
      for (const field of form.elements) {
        if (!field.name) continue;
        if (field.name.endsWith('[]')) {
          const key = field.name.slice(0, -2);
          body[key] ??= [];
          if (field.checked) body[key].push(field.value);
        } else {
          body[field.name] = 'int' in field.dataset ? Number(field.value) : field.value;
        }
      }
      if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
      if (form.dataset.ask) {
        const answer = prompt('Reason (kept in the audit log):');
        if (answer === null) return;
        body[form.dataset.ask] = answer;
      }
      button.disabled = true;
      status.classList.remove('error');
      status.textContent = 'Saving…';
      try {
        await api(route, method, body);
        if (form.dataset.done) location.assign(form.dataset.done);
        else location.reload();
      } catch (error) {
        status.classList.add('error');
        status.textContent = error.message;
        button.disabled = false;
      }
    });
  });

  // ---- Account notes ----
  const notes = $('[data-notes]');
  if (notes) {
    const list = $('[data-note-list]', notes), form = $('form', notes), area = $('textarea', form), submit = $('button', form), status = $('[role="status"]', notes);
    const say = text => { status.textContent = text; status.hidden = !text; };
    const empty = () => { if (!$('article', list)) list.replaceChildren(el('p', { textContent: 'No administrative notes.' })); };
    form.addEventListener('submit', async event => {
      event.preventDefault();
      submit.disabled = true; submit.textContent = 'SAVING…'; say('');
      try {
        const { note } = await api('users/notes', 'POST', { targetUserId: Number(notes.dataset.notes), body: area.value }, 'Account note request failed.');
        const article = el('article', {}, el('p', { textContent: note.body }), el('footer', {},
          el('span', { textContent: `${note.authorCallsign ?? note.authorUserId} · ${new Date(note.createdAt).toLocaleString()}` }),
          el('button', { type: 'button', textContent: 'REMOVE' })));
        article.dataset.note = note.id;
        $('button', article).dataset.remove = '';
        if (!$('article', list)) list.replaceChildren();
        list.prepend(article);
        area.value = ''; say('Note saved.');
      } catch (error) { say(error.message); }
      finally { submit.disabled = false; submit.textContent = 'ADD NOTE'; }
    });
    list.addEventListener('click', async event => {
      const button = event.target.closest('[data-remove]');
      if (!button || !confirm('Remove this administrative note?')) return;
      const article = button.closest('article');
      button.disabled = true; say('');
      try {
        await api('users/notes', 'DELETE', { id: article.dataset.note }, 'Account note request failed.');
        article.remove(); empty(); say('Note removed.');
      } catch (error) { say(error.message); button.disabled = false; }
    });
  }

  // ---- Announcements ----
  const announce = $('[data-announce]');
  if (announce) {
    const list = $('.announcement-list'), status = $('[role="status"]', announce), submit = $('button', announce);
    let busy = false;
    announce.addEventListener('submit', async event => {
      event.preventDefault();
      if (busy) return;
      busy = true; submit.disabled = true; submit.textContent = 'SAVING…'; status.textContent = '';
      const { serverId, title, body } = announce.elements;
      try {
        const { announcement } = await api('announcements', 'POST', { serverId: serverId.value === 'all' ? null : serverId.value, title: title.value, body: body.value }, 'Could not publish.');
        const audience = announcement.serverId ? [...serverId.options].find(o => o.value === announcement.serverId)?.textContent : 'All worlds';
        const remove = el('button', { type: 'button', textContent: 'REMOVE' });
        remove.dataset.remove = '';
        const article = el('article', {}, el('div', {},
          el('span', { textContent: `${audience} · ${new Date(announcement.publishedAt).toLocaleDateString()}` }),
          el('h3', { textContent: announcement.title }), el('p', { textContent: announcement.body })), remove);
        article.dataset.announcement = announcement.id;
        $(':scope > p', list)?.remove();
        $('h2', list).after(article);
        title.value = ''; body.value = ''; status.textContent = 'Announcement published.';
      } catch (error) { status.textContent = error.message; }
      finally { busy = false; submit.disabled = false; submit.textContent = 'PUBLISH ANNOUNCEMENT'; }
    });
    list.addEventListener('click', async event => {
      const button = event.target.closest('[data-remove]');
      if (!button || busy || !confirm('Remove this announcement from the newspaper?')) return;
      const article = button.closest('article');
      busy = true; button.disabled = true; status.textContent = '';
      try {
        await api('announcements', 'DELETE', { id: article.dataset.announcement }, 'Could not remove.');
        article.remove(); status.textContent = 'Announcement removed.';
        if (!$('article', list)) list.append(el('p', { textContent: 'No announcements have been published.' }));
      } catch (error) { status.textContent = error.message; button.disabled = false; }
      finally { busy = false; }
    });
  }

  // ---- Item grants ----
  $$('[data-grant]').forEach(section => {
    const button = $('button', section), status = $('[role="status"]', section), label = button.textContent, mythic = section.dataset.grant === 'kingdru-mythic';
    button.addEventListener('click', async () => {
      button.disabled = true; button.textContent = 'GRANTING…'; status.textContent = '';
      try {
        const result = await api('items/' + section.dataset.grant, 'POST', { confirm: true }, mythic ? 'Could not grant weapon.' : 'Could not grant item.');
        status.textContent = result.alreadyPresent
          ? `${result.itemName} is already in ${mythic ? 'your' : 'this server’s'} inventory or vault.`
          : mythic ? `${result.itemName} was added to ${result.character}'s backpack. Equip it in the Garage.`
            : `${result.itemName} added to ${result.character}’s backpack. Open the Garage to inspect it.`;
      } catch (error) { status.textContent = error.message; }
      finally { button.disabled = false; button.textContent = label; }
    });
  });

  // ---- Hall of Fame reconciliation ----
  const hall = $('[data-hall-ops]');
  if (hall) {
    const message = $('.admin-hof-message', hall), run = $('[data-run]', hall), pause = $('[data-pause]', hall), again = $('[data-refresh]', hall);
    const progress = $('.admin-hof-progress', hall), worlds = $('.admin-hof-worlds', hall);
    const format = value => value ? new Date(value).toLocaleString() : 'Not calculated';
    let cancelled = false;
    async function refresh() {
      const status = await api('hall-of-fame/backfill', 'GET', undefined, 'Could not load projection status.');
      $('[data-hof="saves"]', hall).textContent = status.sourceSaves;
      $('[data-hof="characters"]', hall).textContent = status.projectedCharacters;
      $('[data-hof="calculated"]', hall).textContent = format(status.lastCalculatedAt);
      worlds.replaceChildren(...status.worlds.map(world => el('div', {},
        el('span', { textContent: `${world.mode.toUpperCase()} · ${world.is_active ? 'ACTIVE' : 'ARCHIVED'}` }),
        el('strong', { textContent: world.name }),
        el('small', { textContent: `${Number(world.entries) || 0} ranked characters · ${format(world.updated_at)}` }))));
      worlds.hidden = !status.worlds.length;
    }
    const fail = error => { message.textContent = error.message; };
    refresh().catch(fail);
    again.addEventListener('click', () => refresh().catch(fail));
    pause.addEventListener('click', () => { cancelled = true; });
    run.addEventListener('click', async () => {
      cancelled = false; run.disabled = again.disabled = true; run.textContent = 'RECONCILING…'; pause.hidden = progress.hidden = false;
      message.textContent = 'Reconciliation started. Keep this page open.';
      let cursor;
      const totals = { saves: 0, characters: 0, skipped: 0, batches: 0 };
      const draw = () => progress.replaceChildren(...Object.entries(totals).map(([key, value]) => el('span', { textContent: `${key.toUpperCase()} ${value}` })));
      draw();
      try {
        for (let batch = 0; batch < 10000 && !cancelled; batch++) {
          const result = await api('hall-of-fame/backfill', 'POST', { limit: 50, ...(cursor ? { cursor } : {}) }, 'Reconciliation could not continue.');
          totals.saves += result.processed; totals.characters += result.projected; totals.skipped += result.skipped; totals.batches++;
          draw();
          if (result.done) {
            message.textContent = `Reconciliation complete. ${totals.saves} saves inspected and ${totals.characters} characters projected${totals.skipped ? `; ${totals.skipped} malformed or conflicting saves skipped` : ''}.`;
            break;
          }
          if (!result.nextCursor || JSON.stringify(result.nextCursor) === JSON.stringify(cursor)) throw new Error('Reconciliation stopped because the server cursor did not advance.');
          cursor = result.nextCursor;
        }
        if (cancelled) message.textContent = `Reconciliation paused after ${totals.saves} saves. Running it again safely restarts the idempotent scan.`;
        await refresh();
      } catch (error) { fail(error); }
      finally { run.disabled = again.disabled = false; run.textContent = 'RECONCILE ALL SAVES'; pause.hidden = progress.hidden = true; }
    });
  }

  // ---- Wastelands management ----
  const wastelands = $('[data-wastelands]');
  if (!wastelands) return;
  let locations = [], busy = false, cursor;
  const resetRequests = new Map();
  const pageError = $('[data-page-error]', wastelands), pageMessage = $('[data-page-message]', wastelands);
  const show = (node, text) => { node.textContent = text; node.hidden = !text; };
  const report = (message, error = '') => { show(pageMessage, message); show(pageError, error); };
  const button = (text, action) => el('button', { type: 'button', textContent: text, disabled: busy, onclick: action });

  /** Runs one change at a time and reports the outcome under the form. */
  async function change(work, fallback) {
    if (busy) return;
    busy = true; report(''); draw();
    try { report(await work()); } catch (error) { report('', error.message || fallback); }
    finally { busy = false; draw(); }
  }
  async function refresh() {
    locations = (await api('wastelands')).locations;
    draw();
    editors.forEach(editor => editor.options());
  }
  const update = (id, visibility, revealMode) => change(async () => {
    await api('wastelands', 'PATCH', { id, visibility, revealMode }, 'Could not update location.');
    await refresh();
    return 'Location status updated.';
  });
  function reset(location) {
    if (busy || !confirm(`Open a new manual clear cycle for ${location.name}? Previous battles, rewards and first-clear records will be preserved.`)) return;
    const requestId = resetRequests.get(location.id) || (crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)));
    resetRequests.set(location.id, requestId);
    change(async () => {
      const result = await api('wastelands/reset', 'POST', { locationId: location.id, requestId, confirmed: true }, 'Manual reset failed. Retry the same action.');
      resetRequests.delete(location.id);
      return result.applied ? `${location.name} is open for a new clear cycle.` : `${location.name} was already reset by this request.`;
    });
  }
  function draw() {
    const list = $('[data-locations]', wastelands);
    list.replaceChildren(...(locations.length ? locations.map(loc => {
      const actions = el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
      if (loc.visibility !== 'published') actions.append(button('PUBLISH', () => update(loc.id, 'published')));
      if (loc.visibility !== 'disabled') actions.append(button('DISABLE', () => update(loc.id, 'disabled')));
      if (loc.visibility !== 'draft') actions.append(button('SET DRAFT', () => update(loc.id, 'draft')));
      if (loc.revealMode !== 'global') actions.append(button('PUBLICLY REVEAL', () => update(loc.id, loc.visibility, 'global')));
      if (loc.resetMode === 'manual' && loc.visibility === 'published' && ['raider-camp', 'dungeon'].includes(loc.kind)) actions.append(button('OPEN NEW CLEAR CYCLE', () => reset(loc)));
      return el('article', { style: 'padding:18px;border:1px solid #43506a;border-radius:8px;display:grid;gap:10px;background:#152031' },
        el('div', { style: 'display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap' }, el('strong', { textContent: loc.name }), el('span', { textContent: loc.visibility.toUpperCase() })),
        el('p', { textContent: loc.description, style: 'margin:0' }),
        el('small', { textContent: `${loc.serverId} / ${loc.region} / ${loc.kind} / Level ${loc.minimumLevel}+ / ${loc.discoveryChance / 100}% selected-scan chance / Reveal: ${loc.revealMode}` }),
        ...(loc.firstCallsign ? [el('small', { textContent: `WORLD FIRST: ${loc.firstCallsign} (${loc.firstCharacter})` })] : []),
        actions);
    }) : [el('p', { textContent: 'No custom locations yet.' })]));
  }

  const first = $('[data-first-clears]', wastelands);
  first.addEventListener('click', () => change(async () => {
    first.disabled = true; first.textContent = 'CHECKING…';
    try {
      let next = cursor, processed = 0, recorded = 0, done = false;
      for (let batch = 0; batch < 40 && !done; batch++) {
        const result = await api('wastelands/first-clears', 'POST', { cursor: next }, 'Could not reconcile first clears.');
        processed += result.processed; recorded += result.recorded; done = result.done; next = result.nextCursor || undefined;
      }
      cursor = done ? undefined : next;
      return `Checked ${processed} public camp and dungeon locations; ${recorded} historical first-clear records added or corrected.${done ? '' : ' Run again to continue.'}`;
    } finally { first.disabled = false; first.textContent = 'RECONCILE FIRST CLEARS'; }
  }));

  const create = $('[data-create]', wastelands);
  create.addEventListener('submit', event => {
    event.preventDefault();
    const f = create.elements;
    change(async () => {
      await api('wastelands', 'POST', {
        serverId: f.serverId.value, name: f.name.value, description: f.description.value, kind: f.kind.value, region: f.region.value,
        minimumLevel: Number(f.minimumLevel.value), discoveryChance: Number(f.discoveryChance.value), revealMode: f.revealMode.value, resetMode: f.resetMode.value
      }, 'Could not create location.');
      f.name.value = ''; f.description.value = '';
      await refresh();
      return 'Draft location created. Review it below and publish when ready.';
    });
  });

  const text = value => value === null || value === undefined ? '' : String(value);
  const number = value => value === '' ? null : Number(value);
  /** One of the three optional-reward editors: pick a dungeon, fill its settings, save with a revision check. */
  function editor(type, config) {
    const root = $(`[data-editor="${type}"]`, wastelands);
    const parent = $('[data-parent]', root), fields = $('[data-fields]', root), save = $('[data-save]', root);
    const alert = $('[role="alert"]', root), status = $('[role="status"]', root);
    const field = name => $(`[name="${name}"]`, fields);
    let records = [], saving = false;
    const find = () => records.find(record => record[config.key] === parent.value);
    const dungeons = () => locations.filter(location => location.kind === 'dungeon');
    const gate = () => { const state = config.gate(field); field('enabled').disabled = !state.canEnable; save.disabled = saving || !state.canSave; };
    const load = async () => { records = (await api(config.path))[config.list]; };
    function fill() {
      fields.hidden = !parent.value;
      show(alert, ''); show(status, '');
      if (!parent.value) return;
      config.fill(field, find(), parent.value, dungeons(), root);
      gate();
    }
    parent.addEventListener('change', fill);
    fields.addEventListener('input', gate);
    fields.addEventListener('change', gate);
    save.addEventListener('click', async () => {
      if (saving || !parent.value) return;
      saving = true; const label = save.textContent; save.disabled = true; save.textContent = 'SAVING…'; show(alert, ''); show(status, '');
      const enabled = field('enabled').checked;
      try {
        await api(config.path, 'POST', { ...config.body(field, parent.value), enabled, revision: find()?.revision ?? null }, config.fail);
        await load();
        show(status, enabled ? config.on : config.off);
      } catch (error) { show(alert, error.message); }
      finally { saving = false; save.textContent = label; gate(); }
    });
    load().catch(error => show(alert, error.message));
    return {
      options() {
        const all = dungeons(), chosen = parent.value;
        $('[data-none]', root).hidden = all.length > 0;
        $('[data-body]', root).hidden = !all.length;
        parent.replaceChildren(el('option', { value: '', textContent: 'Choose a dungeon' }),
          ...all.map(d => el('option', { value: d.id, textContent: `${d.name} · ${d.serverId} · ${d.visibility}` })));
        parent.value = all.some(d => d.id === chosen) ? chosen : '';
        if (!parent.value) fields.hidden = true;
      }
    };
  }

  const editors = [
    editor('branch', {
      path: 'wastelands/secret-branches', list: 'branches', key: 'parentLocationId', fail: 'Unable to save secret boss.',
      on: 'Secret boss enabled. Eligible room-one claims will roll its configured chance.', off: 'Secret boss saved disabled. No discovery rolls will occur.',
      fill(field, record, id, all, root) {
        field('name').value = record?.name || 'Hidden Guardian';
        field('chance').value = text(record?.chanceBasisPoints);
        field('requirement').value = record?.accessRequirement || 'none';
        field('requirement').disabled = Boolean(record?.hasOutcomes);
        $('[data-locked]', root).hidden = !record?.hasOutcomes;
        field('enabled').checked = Boolean(record?.enabled);
      },
      gate: field => ({ canEnable: Boolean(field('chance').value), canSave: Boolean(field('name').value.trim()) && !(field('enabled').checked && !field('chance').value) }),
      body: (field, id) => ({ parentLocationId: id, name: field('name').value, chanceBasisPoints: number(field('chance').value), accessRequirement: field('requirement').value })
    }),
    editor('link', {
      path: 'wastelands/dungeon-links', list: 'links', key: 'sourceLocationId', fail: 'Unable to save dungeon link.',
      on: 'Link enabled. Eligible guardian claims will roll its configured chance.', off: 'Link saved disabled. No reveal rolls will occur.',
      fill(field, record, id, all) {
        const source = all.find(d => d.id === id);
        field('target').replaceChildren(el('option', { value: '', textContent: 'Choose a different dungeon' }),
          ...all.filter(d => d.id !== id && d.serverId === source?.serverId && d.revealMode === 'secret').map(d => el('option', { value: d.id, textContent: `${d.name} · ${d.visibility}` })));
        field('target').value = record?.targetLocationId || '';
        field('chance').value = text(record?.chanceBasisPoints);
        field('enabled').checked = Boolean(record?.enabled);
      },
      gate: field => { const ready = Boolean(field('chance').value && field('target').value); return { canEnable: ready, canSave: Boolean(field('target').value) && !(field('enabled').checked && !field('chance').value) }; },
      body: (field, id) => ({ sourceLocationId: id, targetLocationId: field('target').value, chanceBasisPoints: number(field('chance').value) })
    }),
    editor('cache', {
      path: 'wastelands/secret-caches', list: 'caches', key: 'locationId', fail: 'Unable to save secret cache.',
      on: 'Cache enabled. Eligible room-one claims will roll its configured chance.', off: 'Cache saved disabled. It will not award rewards.',
      fill(field, record) {
        field('chance').value = text(record?.chanceBasisPoints);
        field('amount').value = text(record?.scrapAmount);
        field('equipment').checked = Boolean(record?.grantEquipment);
        field('enabled').checked = Boolean(record?.enabled);
      },
      gate: field => { const ready = Boolean(field('chance').value && field('amount').value); return { canEnable: ready, canSave: !(field('enabled').checked && !ready) }; },
      body: (field, id) => ({ locationId: id, chanceBasisPoints: number(field('chance').value), scrapAmount: number(field('amount').value), grantEquipment: field('equipment').checked })
    })
  ];
  refresh().catch(error => report('', error.message));
})();
