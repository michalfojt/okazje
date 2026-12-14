/* Łączenie produktów w Gazetkach (tylko właściciel): wybór pozycji, okno łączenia i raport „Połączone produkty”. */
(() => {
'use strict';
const O = window.OKZ;
if (!O || O.GUEST || O.LIMITED) return;
const { api, el, icon, toast, plural, fmtShort } = O;

const sel = new Map(); // klucz wyboru => { row } albo { group }
let filter = 'all';
let running = false;

function armButton(label, onConfirm) {
  const b = el('button', { class: 'btn sm ghost', type: 'button', text: label });
  let armed = false, t = null;
  b.addEventListener('click', async () => {
    if (!armed) {
      armed = true; b.textContent = 'Na pewno?'; b.classList.add('danger-confirm');
      t = setTimeout(() => { armed = false; b.textContent = label; b.classList.remove('danger-confirm'); }, 3500);
      return;
    }
    clearTimeout(t); b.disabled = true;
    await onConfirm(); b.disabled = false;
  });
  return b;
}

/** @param {{refresh: () => Promise<void>, onSelect: () => void, main: Node}} ctx */
function create(ctx) {
  sel.clear();
  let tab = 'promos';
  let data = null;

  /* --- pasek wyboru --- */
  const count = el('span');
  const mergeBtn = el('button', { class: 'btn primary', type: 'button', text: 'Połącz w 1 produkt' });
  const clearBtn = el('button', { class: 'btn', type: 'button', text: 'Wyczyść' });
  const bar = el('div', { class: 'gr-bar', hidden: true }, count, mergeBtn, clearBtn);
  const drawBar = () => {
    bar.hidden = !sel.size || tab !== 'promos';
    count.textContent = 'Zaznaczone: ' + sel.size;
    const one = sel.size === 1 && [...sel.values()][0].group;
    mergeBtn.disabled = sel.size < 2 || !!one;
  };
  clearBtn.addEventListener('click', () => { sel.clear(); drawBar(); ctx.onSelect(); });

  function checkbox(key, value, label) {
    const cb = el('input', { type: 'checkbox', class: 'gr-cb', 'aria-label': 'Zaznacz: ' + label });
    cb.checked = sel.has(key);
    cb.addEventListener('change', () => { if (cb.checked) sel.set(key, value); else sel.delete(key); drawBar(); });
    return cb;
  }

  /* --- okno łączenia --- */
  function openMerge() {
    const items = [...sel.values()];
    const groups = items.filter(x => x.group).map(x => x.group);
    const rows = items.filter(x => x.row).map(x => x.row);
    rows.forEach(r => { if (r.group && !groups.some(g => g.id === r.group.id)) groups.push(r.group); });
    const names = [...new Set([...groups.map(g => g.name), ...rows.map(r => r.name)])];
    const radios = names.map((n, i) => {
      const rb = el('input', { type: 'radio', name: 'gr-name', value: n });
      rb.checked = i === 0;
      const isGroup = groups.some(g => g.name === n);
      return el('label', { class: 'gr-opt' }, rb, el('span', { text: n }), isGroup ? el('span', { class: 'pr-tag', text: 'istniejący' }) : null);
    });
    const own = el('input', { type: 'text', placeholder: 'albo wpisz własną nazwę', maxlength: '160', 'aria-label': 'Własna nazwa' });
    const auto = el('input', { type: 'checkbox' });
    const ok = el('button', { class: 'btn primary', type: 'submit', text: 'Połącz' });
    const cancel = el('button', { class: 'btn', type: 'button', text: 'Anuluj' });
    const form = el('form', { method: 'dialog' },
      el('h2', { text: 'Połącz w 1 produkt' }),
      el('p', { class: 'hint', text: 'Wybierz nazwę. Nazwy źródłowe zostaną zapamiętane i w kolejnych gazetkach trafią tu same.' }),
      el('div', { class: 'gr-opts' }, ...radios), own,
      el('label', { class: 'gr-opt gr-auto' }, auto, el('span', { text: 'Agreguj przyszłe podobne produkty (dopasowanie przez AI)' })),
      el('div', { class: 'gr-actions' }, cancel, ok));
    const dlg = el('dialog', { class: 'gr-dlg' }, form);
    const close = () => { dlg.close(); dlg.remove(); };
    cancel.addEventListener('click', close);
    dlg.addEventListener('cancel', () => setTimeout(() => dlg.remove(), 0));
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const picked = form.querySelector('input[name="gr-name"]:checked');
      const name = own.value.trim() || (picked && picked.value) || '';
      ok.disabled = true;
      try {
        await api('group_merge', { method: 'POST', body: {
          name, auto: auto.checked,
          rows: rows.map(r => ({ leaflet_id: r.leaflet_id, name: r.name })),
          groups: items.filter(x => x.group).map(x => x.group.id),
        } });
      } catch (err) { ok.disabled = false; toast(err.message, true); return; }
      close(); sel.clear(); drawBar(); toast('Połączono');
      await ctx.refresh();
      await loadReport();
      if (auto.checked || groups.length) runAuto(false);
    });
    document.body.append(dlg);
    dlg.showModal();
  }
  mergeBtn.addEventListener('click', openMerge);

  async function runAuto(manual) {
    if (running) return;
    running = true; draw();
    try {
      const { run } = await api('group_run', { method: 'POST', body: {} });
      if (run.added || run.pending) toast('AI: dodano ' + run.added + ', do sprawdzenia ' + run.pending);
      else if (run.error) toast(run.error, true);
      else if (manual) toast('AI nie znalazło nowych dopasowań');
      if (run.added) await ctx.refresh();
    } catch (e) { toast(e.message, true); }
    running = false;
    await loadReport();
  }

  /* --- zakładki i raport --- */
  const tabPromos = el('button', { class: 'btn sm on', type: 'button', text: 'Promocje' });
  const tabReport = el('button', { class: 'btn sm', type: 'button', text: 'Połączone produkty' });
  const tabs = el('div', { class: 'gr-tabs' }, tabPromos, tabReport);
  const report = el('div', { class: 'gr-report', hidden: true });
  const setTab = t => {
    tab = t;
    tabPromos.classList.toggle('on', t === 'promos');
    tabReport.classList.toggle('on', t === 'report');
    ctx.main.hidden = t !== 'promos';
    report.hidden = t !== 'report';
    drawBar();
    if (t === 'report') loadReport();
  };
  tabPromos.addEventListener('click', () => setTab('promos'));
  tabReport.addEventListener('click', () => setTab('report'));

  async function loadReport() {
    try { data = await api('groups'); } catch (e) { toast(e.message, true); return; }
    draw();
  }

  async function act(action, body, msg) {
    try { await api(action, { method: 'POST', body }); } catch (e) { toast(e.message, true); return; }
    if (msg) toast(msg);
    await ctx.refresh();
    await loadReport();
  }

  const unchecked = m => m.method === 'ai' && !m.checked;

  function memberRow(g, m, pending) {
    const extra = m.names.filter(n => n !== m.name);
    const info = [m.shops.join(', ') || 'sklep nieznany', m.added ? 'dodano ' + fmtShort(m.added.slice(0, 10)) : '', m.current ? 'w aktualnych gazetkach' : ''];
    const buttons = el('div', { class: 'gr-btns' });
    if (pending || unchecked(m)) {
      const b = el('button', { class: 'btn sm', type: 'button', text: pending ? 'Dodaj' : 'Zatwierdź' });
      b.addEventListener('click', () => { b.disabled = true; act('group_member', { id: g.id, key: m.key, action: 'approve' }); });
      buttons.append(b);
    }
    buttons.append(armButton(pending ? 'Odrzuć' : 'Usuń z grupy', () => act('group_member', { id: g.id, key: m.key, action: 'remove' })));
    return el('div', { class: 'gr-m' + (pending ? ' pending' : '') },
      el('span', { class: 'gr-how ' + (m.method === 'ai' ? 'ai' : 'man'), text: m.method === 'ai' ? 'AI' : 'ręcznie' }),
      el('div', { class: 'gr-mmain' },
        el('b', { text: m.name + (m.size ? ' · ' + m.size : '') }),
        pending ? el('span', { class: 'pr-tag', text: 'do sprawdzenia' }) : unchecked(m) ? el('span', { class: 'pr-tag', text: 'niezatwierdzone' }) : null,
        el('small', { text: info.filter(Boolean).join(' · ') }),
        extra.length ? el('small', { text: 'Inne pisownie: ' + extra.join('; ') }) : null,
        m.method === 'ai' ? el('small', { text: [m.reason, m.model].filter(Boolean).join(' · ') }) : null),
      buttons);
  }

  function groupPanel(g) {
    const members = g.members.filter(m => filter === 'all' || (filter === 'ai' && m.method === 'ai') || (filter === 'manual' && m.method === 'manual') || (filter === 'check' && unchecked(m)));
    const pending = filter === 'manual' ? [] : g.pending;
    if (filter !== 'all' && !members.length && !pending.length) return null;
    const name = el('input', { type: 'text', value: g.name, maxlength: '160', 'aria-label': 'Nazwa produktu' });
    name.addEventListener('change', () => { if (name.value.trim()) act('group_update', { id: g.id, name: name.value.trim() }, 'Zmieniono nazwę'); });
    const auto = el('input', { type: 'checkbox' });
    auto.checked = g.auto;
    auto.addEventListener('change', () => act('group_update', { id: g.id, auto: auto.checked }, auto.checked ? 'Automat włączony' : 'Automat wyłączony'));
    return el('article', { class: 'panel gr-group' },
      el('div', { class: 'gr-head' }, name,
        el('label', { class: 'gr-opt' }, auto, el('span', { text: 'agreguj przyszłe' })),
        armButton('Rozłącz grupę', () => act('group_delete', { id: g.id }, 'Rozłączono'))),
      ...members.map(m => memberRow(g, m, false)),
      ...pending.map(m => memberRow(g, m, true)));
  }

  function draw() {
    if (!data) return;
    const all = data.groups.flatMap(g => g.members);
    const nAi = all.filter(m => m.method === 'ai').length;
    const nCheck = data.groups.reduce((n, g) => n + g.pending.length + g.members.filter(unchecked).length, 0);
    tabReport.textContent = 'Połączone produkty' + (nCheck ? ' (' + nCheck + ' do sprawdzenia)' : '');
    const chips = [['all', 'Wszystkie'], ['ai', 'AI (' + nAi + ')'], ['manual', 'Ręcznie (' + (all.length - nAi) + ')'], ['check', 'Do sprawdzenia (' + nCheck + ')']]
      .map(([v, t]) => {
        const b = el('button', { class: 'btn sm' + (filter === v ? ' on' : ''), type: 'button', text: t });
        b.addEventListener('click', () => { filter = v; draw(); });
        return b;
      });
    const run = el('button', { class: 'btn sm', type: 'button', text: running ? 'AI sprawdza…' : 'Dopasuj teraz' });
    run.disabled = running || !data.groups.some(g => g.auto);
    run.addEventListener('click', () => runAuto(true));
    const panels = data.groups.map(groupPanel).filter(Boolean);
    const n = data.groups.length;
    report.replaceChildren(
      el('div', { class: 'gr-tools' }, ...chips, run),
      el('p', { class: 'hint', text: n ? n + ' ' + plural(n, 'połączony produkt', 'połączone produkty', 'połączonych produktów') + '. Automat działa po nowych gazetkach (co 15 minut) i po kliknięciu „Dopasuj teraz”.'
        : 'Nie ma jeszcze połączonych produktów. Zaznacz co najmniej dwie pozycje w Promocjach i kliknij „Połącz w 1 produkt”.' }),
      ...(panels.length ? panels : n ? [el('p', { class: 'hint', text: 'Nic nie pasuje do tego filtra.' })] : []),
      ...(data.log.length ? [el('details', { class: 'gr-log' }, el('summary', { text: 'Dziennik AI (' + data.log.length + ')' }),
        el('ul', {}, ...data.log.map(l => el('li', { text: l.at.slice(0, 16).replace('T', ' ') + ' · ' + l.text }))))] : []));
  }

  loadReport();
  return { tabs, report, bar, checkbox };
}

O.groupsUI = create;
})();
