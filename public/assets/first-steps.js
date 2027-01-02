'use strict';
// New-player guide: one line under the header, hidden once finished or dismissed.
(() => {
  const anchor = document.getElementById('cloudBar') || document.querySelector('header');
  if (!anchor || window.self !== window.top || location.pathname.startsWith('/admin')) return; // the outer page shows it
  const style = document.createElement('style');
  style.textContent = '.first-steps{margin:10px 16px;padding:10px 14px;border:1px solid #775b3c;border-radius:6px;background:#1a212b;color:#e9eef4;font-size:14px}'
    + '.first-steps a{color:#ffb97d;font-weight:700}.first-steps summary{cursor:pointer;color:#b5c5d4;margin-top:6px}.first-steps ol{margin:8px 0 0;padding-left:20px}'
    + '.first-steps .done{color:#8ee36b}.first-steps button{float:right;background:none;border:0;color:#b5c5d4;cursor:pointer}';
  document.head.appendChild(style);
  const box = document.createElement('aside');
  box.className = 'first-steps'; box.hidden = true; box.setAttribute('aria-label', 'First steps');
  anchor.after(box);
  const hiddenKey = (id) => 'ironclad-first-steps-hidden-' + id;
  const hidden = (id) => { try { return localStorage.getItem(hiddenKey(id)) === '1'; } catch { return false; } };
  const link = (s) => { const a = document.createElement('a'); a.href = s.url; a.target = '_top'; a.textContent = s.label; return a; };
  let shown = '', timer;

  async function refresh() {
    let data;
    try {
      const response = await fetch('/api/first-steps', { credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok) return;
      data = await response.json();
    } catch { return; }
    const state = JSON.stringify(data);
    if (state === shown) return;
    shown = state;
    box.hidden = !data.show || hidden(data.character);
    if (box.hidden) return;
    const next = data.steps.find((s) => !s.done);
    const open = box.querySelector('details')?.open;
    const close = document.createElement('button');
    close.type = 'button'; close.textContent = 'Hide'; close.dataset.firstStepsHide = '';
    close.onclick = () => { try { localStorage.setItem(hiddenKey(data.character), '1'); } catch {} box.hidden = true; };
    const title = document.createElement('div');
    title.append('FIRST STEPS ' + data.done + '/' + data.steps.length + ' · Next: ', link(next));
    const details = document.createElement('details');
    details.open = Boolean(open);
    const summary = document.createElement('summary'); summary.textContent = 'All steps';
    const list = document.createElement('ol');
    for (const s of data.steps) {
      const item = document.createElement('li');
      if (s.done) { item.className = 'done'; item.textContent = '✓ ' + s.label; } else item.append(link(s));
      list.append(item);
    }
    details.append(summary, list);
    box.replaceChildren(close, title, details);
  }

  document.addEventListener('click', () => { clearTimeout(timer); timer = setTimeout(refresh, 2500); });
  setInterval(() => { if (!document.hidden) void refresh(); }, 15000);
  void refresh();
})();
