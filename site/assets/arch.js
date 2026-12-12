(() => {
'use strict';
// Podstrona „Archiwum”: historia cen ofert i gazetek. Tylko właściciel.
const O = window.OKZ;
const { el, api, view, icon, safeHref, plural } = O;
if (O.LIMITED || O.GUEST) return;

const PAGE = 100;
const A = { src: 'offers', q: '', group: '', shop: '', period: '0', mode: '', sort: 'last', dir: -1, shown: PAGE, sel: null, data: {} };

const num = (v, u) => v == null ? '—' : u === '%' ? Math.round(v) + '%' : v.toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' zł';
const day = d => d ? d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4) : '';
const time = d => Date.parse(d + 'T12:00:00Z');
// dla gazetek z promocją procentową wyższa wartość jest lepsza
const sign = it => it.unit === '%' ? -1 : 1;
const best = it => it.unit === '%' ? it.max : it.min;
const change = it => it.cur != null && it.prev ? (it.cur - it.prev) / it.prev * 100 : null;
const atBest = it => it.series.length > 1 && it.max - it.min > it.min * 0.02 && Math.abs(it.cur - best(it)) <= best(it) * 0.02;
const better = it => change(it) != null && change(it) * sign(it) < -0.5;
const worse = it => change(it) != null && change(it) * sign(it) > 0.5;

const MODES = [['', 'Wszystkie', () => true], ['multi', 'Z historią', it => it.days > 1], ['best', 'Teraz najlepsza cena', atBest],
  ['down', 'Lepiej niż ostatnio', better], ['up', 'Gorzej niż ostatnio', worse]];

function svg(tag, attrs = {}, ...kids) {
  const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
  for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v);
  n.append(...kids);
  return n;
}

function spark(it) {
  const s = it.series.slice(-30);
  if (s.length < 2) return el('span', { class: 'ar-none', text: 'jeden zapis' });
  const W = 120, H = 30, t0 = time(s[0][0]), span = time(s[s.length - 1][0]) - t0 || 1;
  const lo = Math.min(...s.map(p => p[1])), range = Math.max(...s.map(p => p[1])) - lo;
  const xy = s.map(p => [3 + (time(p[0]) - t0) / span * (W - 6), range ? H - 4 - (p[1] - lo) / range * (H - 8) : H / 2]);
  const end = xy[xy.length - 1];
  return svg('svg', { class: 'ar-spark', viewBox: `0 0 ${W} ${H}`, width: W, height: H, 'aria-hidden': 'true' },
    svg('polyline', { points: xy.map(p => p.join(',')).join(' ') }), svg('circle', { cx: end[0], cy: end[1], r: 3 }));
}

/* ---------- wykres ceny wybranego produktu ---------- */
function chart(it) {
  const s = it.series;
  if (!s.length) return el('p', { class: 'ar-none', text: 'Brak pewnej ceny do narysowania wykresu.' });
  const W = 560, H = 250, L = 64, R = 14, T = 14, B = 28;
  let lo = it.min, hi = it.max;
  const pad = (hi - lo) * 0.12 || Math.max(1, hi * 0.05);
  lo = Math.max(0, lo - pad); hi += pad;
  const t0 = time(s[0][0]), span = time(s[s.length - 1][0]) - t0;
  const x = d => span ? L + (time(d) - t0) / span * (W - L - R) : (L + W - R) / 2;
  const y = v => T + (hi - v) / (hi - lo) * (H - T - B);
  const root = svg('svg', { class: 'ar-chart', viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': 'Cena w czasie, dane także w tabeli poniżej' });
  for (let i = 0; i <= 3; i++) {
    const v = lo + (hi - lo) * i / 3;
    const label = svg('text', { x: L - 8, y: y(v) + 4, 'text-anchor': 'end' });
    label.textContent = it.unit === '%' ? Math.round(v) + '%' : v.toLocaleString('pl-PL', { maximumFractionDigits: hi < 50 ? 2 : 0 }) + ' zł';
    root.append(svg('line', { class: 'grid-l', x1: L, x2: W - R, y1: y(v), y2: y(v) }), label);
  }
  for (const [d, anchor] of span ? [[s[0][0], 'start'], [s[s.length - 1][0], 'end']] : [[s[0][0], 'middle']]) {
    const t = svg('text', { x: x(d), y: H - 8, 'text-anchor': anchor }); t.textContent = day(d); root.append(t);
  }
  const cross = svg('line', { class: 'cross', x1: 0, x2: 0, y1: T, y2: H - B, visibility: 'hidden' });
  root.append(cross);
  if (s.length > 1) root.append(svg('polyline', { class: 'line', points: s.map(p => x(p[0]) + ',' + y(p[1])).join(' ') }));
  const dots = s.map(p => svg('circle', { class: 'dot' + (p[1] === best(it) ? ' best' : ''), cx: x(p[0]), cy: y(p[1]), r: s.length > 60 ? 2.5 : 4.5 }));
  root.append(...dots);
  const tip = el('div', { class: 'ar-tip', hidden: true });
  const box = el('div', { class: 'ar-chartbox' }, root, tip);
  root.addEventListener('pointermove', e => {
    const r = root.getBoundingClientRect(), px = (e.clientX - r.left) / r.width * W;
    let i = 0;
    s.forEach((p, j) => { if (Math.abs(x(p[0]) - px) < Math.abs(x(s[i][0]) - px)) i = j; });
    const [d, v] = s[i];
    cross.setAttribute('x1', x(d)); cross.setAttribute('x2', x(d)); cross.setAttribute('visibility', 'visible');
    dots.forEach((c, j) => c.classList.toggle('on', j === i));
    tip.replaceChildren(el('b', { text: num(v, it.unit) }), el('span', { text: day(d) }));
    tip.hidden = false;
    tip.style.left = (x(d) / W * 100) + '%';
    tip.style.top = (y(v) / H * 100) + '%';
    tip.classList.toggle('left', x(d) > W * 0.7);
  });
  root.addEventListener('pointerleave', () => { tip.hidden = true; cross.setAttribute('visibility', 'hidden'); dots.forEach(c => c.classList.remove('on')); });
  return box;
}

/* ---------- liczba zapisanych cen na dzień ---------- */
function activity(items) {
  const count = new Map();
  items.forEach(it => it.pts.forEach(p => count.set(p[0], (count.get(p[0]) || 0) + 1)));
  if (!count.size) return null;
  const last = [...count.keys()].sort().pop();
  // od pierwszego zapisu, co najmniej 14 i najwyżej 90 dni: bez pustego pola na początku historii
  const len = Math.min(90, Math.max(14, Math.round((time(last) - time([...count.keys()].sort()[0])) / 86400000) + 1));
  const days = Array.from({ length: len }, (_, i) => new Date(time(last) - (len - 1 - i) * 86400000).toISOString().slice(0, 10));
  const max = Math.max(...days.map(d => count.get(d) || 0));
  return el('section', { class: 'panel ar-activity' },
    el('div', { class: 'ar-cap' }, el('b', { text: A.src === 'offers' ? 'Zapisane ceny na dzień' : 'Promocje według dnia startu' }),
      el('span', { text: day(days[0]) + ' – ' + day(last) + ', najwięcej: ' + max })),
    el('div', { class: 'ar-bars' }, ...days.map(d => el('span', { title: day(d) + ': ' + (count.get(d) || 0) },
      el('i', { style: 'height:' + (count.get(d) ? Math.max(4, count.get(d) / max * 100) : 0) + '%' })))));
}

/* ---------- filtrowanie, tabela, szczegóły ---------- */
function filtered(data) {
  const q = A.q.trim().toLowerCase();
  const floor = A.period === '0' ? '' : new Date(Date.now() - Number(A.period) * 86400000).toISOString().slice(0, 10);
  const mode = MODES.find(m => m[0] === A.mode)[2];
  const rows = data.items.filter(it => (!A.group || it.group === A.group) && (!A.shop || it.shops.includes(A.shop)) && it.last >= floor &&
    (!q || (it.name + ' ' + it.shops.join(' ') + ' ' + it.pts.map(p => p[5]).join(' ')).toLowerCase().includes(q)) && mode(it));
  const key = { name: it => it.name.toLowerCase(), group: it => label(it.group).toLowerCase(), cur: it => it.cur, min: it => it.min, max: it => it.max,
    change: change, days: it => it.days, last: it => it.last }[A.sort];
  return rows.sort((a, b) => {
    const x = key(a), y = key(b);
    if (x == null || y == null) return (x == null) - (y == null); // braki zawsze na końcu
    return (typeof x === 'string' ? x.localeCompare(y, 'pl') : x - y) * A.dir || a.name.localeCompare(b.name, 'pl');
  });
}
const label = g => (A.data[A.src].groups || {})[g] || g;

function delta(it) {
  const c = change(it);
  if (c == null) return el('span', { class: 'ar-none', text: '—' });
  if (Math.abs(c) < 0.5) return el('span', { class: 'ar-none', text: 'bez zmian' });
  return el('span', { class: 'ar-delta ' + (c * sign(it) < 0 ? 'good' : 'bad'), text: (c > 0 ? '▲ ' : '▼ ') + Math.abs(c).toFixed(1).replace('.', ',') + '%' });
}

function detail(it, close) {
  if (!it) return el('div', { class: 'ar-pick' }, el('h2', { text: 'Wybierz produkt' }), el('p', { text: 'Kliknij wiersz w tabeli, a zobaczysz wykres ceny i wszystkie zapisy.' }));
  const stat = (name, v, cls) => el('div', { class: cls || null }, el('span', { text: name }), el('b', { text: v }));
  const rows = it.pts.slice().reverse().map(p => el('tr', {},
    el('td', { text: day(p[0]) + (p[6] ? ' – ' + day(p[6]) : '') }),
    el('td', { class: 'r', text: p[3] || num(p[1], it.unit) }),
    el('td', { text: p[2] || '—' }),
    el('td', { class: 'ttl' }, p[4] ? el('a', { href: safeHref(p[4]), target: '_blank', rel: 'noopener noreferrer', text: p[5] }) : p[5])));
  return el('div', {},
    el('div', { class: 'ar-dhead' }, el('div', {},
      el('div', { class: 'meta' }, el('span', { class: 'tag', text: label(it.group) }), atBest(it) ? el('span', { class: 'ar-badge', text: 'teraz najlepsza cena' }) : null),
      el('h2', { text: it.name })), el('button', { class: 'btn sm ar-close', type: 'button', text: 'Zamknij', onclick: close })),
    el('div', { class: 'ar-stats' }, stat('Ostatnio', num(it.cur, it.unit)), stat('Najniżej', num(it.min, it.unit), it.unit === 'zł' ? 'good' : ''),
      stat('Najwyżej', num(it.max, it.unit), it.unit === '%' ? 'good' : ''), stat('Od', day(it.first))),
    chart(it),
    el('div', { class: 'ar-scroll' }, el('table', { class: 'ar-pts' },
      el('thead', {}, el('tr', {}, ...[A.src === 'offers' ? 'Dzień' : 'Obowiązuje', 'Cena', 'Sklep', 'Nazwa w zapisie'].map(t => el('th', { text: t })))),
      el('tbody', {}, ...rows))));
}

function exportCsv(rows) {
  // apostrof przed =+-@ : arkusz nie potraktuje nazwy jako formuły
  const cell = v => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
  const lines = [['Produkt', 'Kategoria/sklep grupy', 'Dzień', 'Wartość', 'Jednostka', 'Cena w zapisie', 'Sklep', 'Nazwa w zapisie', 'Adres']];
  rows.forEach(it => it.pts.forEach(p => lines.push([it.name, label(it.group), p[0], p[1] == null ? '' : String(p[1]).replace('.', ','), it.unit, p[3], p[2], p[5], p[4]])));
  const url = URL.createObjectURL(new Blob(['﻿' + lines.map(l => l.map(cell).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
  const a = el('a', { href: url, download: 'archiwum-' + (A.src === 'offers' ? 'oferty' : 'gazetki') + '-' + O.S.today + '.csv' });
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function draw() {
  const data = A.data[A.src];
  const items = data.items;
  const seg = el('div', { class: 'seg', role: 'group', 'aria-label': 'Źródło' }, ...[['offers', 'Oferty'], ['leaflets', 'Gazetki']].map(([k, t]) =>
    el('button', { type: 'button', class: A.src === k ? 'on' : '', text: t, onclick: () => { if (A.src === k) return; Object.assign(A, { src: k, group: '', shop: '', mode: '', sel: null, shown: PAGE }); viewArchive(); } })));
  let rows = [];
  const head = el('div', { class: 'page-head ar-head' }, el('h1', { text: 'Archiwum' }), seg,
    el('button', { class: 'btn sm ar-csv', type: 'button', text: 'Pobierz CSV', onclick: () => exportCsv(rows) }));
  if (!items.length) {
    view.replaceChildren(head, el('div', { class: 'empty' }, el('h2', { text: 'Archiwum jest jeszcze puste' }),
      el('p', { text: A.src === 'offers' ? 'Ceny pojawią się po najbliższym imporcie (co 15 minut).' : 'Pozycje pojawią się po wczytaniu gazetek.' })));
    return;
  }
  const shops = [...new Set(items.flatMap(i => i.shops))].sort((a, b) => a.localeCompare(b, 'pl'));
  const points = items.reduce((n, i) => n + i.pts.length, 0);
  const tile = (name, v, sub, mode) => el(mode ? 'button' : 'div', { class: 'ar-tile', type: mode ? 'button' : null, onclick: mode ? () => { A.mode = A.mode === mode ? '' : mode; A.shown = PAGE; paint(); } : null },
    el('span', { text: name }), el('b', { text: v }), el('small', { text: sub }));
  const count = f => items.filter(f).length.toLocaleString('pl-PL');
  const tiles = el('div', { class: 'ar-tiles' },
    tile('Produkty', items.length.toLocaleString('pl-PL'), shops.length + ' ' + plural(shops.length, 'sklep', 'sklepy', 'sklepów')),
    tile(A.src === 'offers' ? 'Zapisane ceny' : 'Zapisane promocje', points.toLocaleString('pl-PL'), 'od ' + day(items.reduce((m, i) => i.first < m ? i.first : m, items[0].first))),
    tile('Z historią', count(i => i.days > 1), 'co najmniej dwa terminy', 'multi'),
    tile('Teraz najlepsza cena', count(atBest), 'wcześniej było gorzej', 'best'),
    tile('Lepiej niż ostatnio', count(better), 'od poprzedniego zapisu', 'down'));

  const select = (aria, value, options, set) => el('select', { class: 'ar-select', 'aria-label': aria, onchange: e => { set(e.target.value); A.shown = PAGE; paint(); } },
    ...options.map(([v, t]) => el('option', { value: v, text: t, selected: v === value })));
  const groups = [...new Set(items.map(i => i.group))].sort((a, b) => label(a).localeCompare(label(b), 'pl'));
  const chips = el('div', { class: 'cats' });
  const filters = el('div', { class: 'filters ar-filters' },
    el('div', { class: 'search' }, icon('search'), el('input', { type: 'text', placeholder: 'Szukaj produktu', 'aria-label': 'Szukaj produktu', value: A.q, oninput: e => { A.q = e.target.value; A.shown = PAGE; paint(); } })),
    A.src === 'offers' ? select('Kategoria', A.group, [['', 'Wszystkie kategorie'], ...groups.map(g => [g, label(g)])], v => { A.group = v; }) : null,
    select('Sklep', A.shop, [['', 'Wszystkie sklepy'], ...shops.map(s => [s, s])], v => { A.shop = v; }),
    select('Okres', A.period, [['0', 'Cały okres'], ['30', 'Ostatnie 30 dni'], ['90', 'Ostatnie 90 dni'], ['365', 'Ostatni rok']], v => { A.period = v; }),
    chips);

  const tbody = el('tbody');
  const thead = el('thead');
  const foot = el('div', { class: 'ar-foot' });
  const side = el('aside', { class: 'panel ar-side' });
  const cols = [['name', 'Produkt'], ['group', A.src === 'offers' ? 'Kategoria' : 'Sklep', 'c-group'], ['cur', 'Ostatnio', 'r'], ['min', 'Najniżej', 'r c-min'],
    ['max', 'Najwyżej', 'r c-max'], ['change', 'Zmiana', 'r'], [null, 'Przebieg', 'c-spark'], ['days', 'Terminy', 'r c-days'], ['last', 'Ostatni zapis', 'r c-last']];
  const showSide = () => {
    side.classList.toggle('open', !!A.sel);
    side.replaceChildren(detail(A.sel, () => { A.sel = null; showSide(); tbody.querySelectorAll('tr.on').forEach(t => t.classList.remove('on')); }));
  };
  function paint() {
    rows = filtered(data);
    chips.replaceChildren(...MODES.map(([k, t, f]) => el('button', { type: 'button', class: 'chip' + (A.mode === k ? ' on' : ''), onclick: () => { A.mode = k; A.shown = PAGE; paint(); } }, t)));
    thead.replaceChildren(el('tr', {}, ...cols.map(([k, t, c]) => el('th', { class: c || null, 'aria-sort': k === A.sort ? (A.dir > 0 ? 'ascending' : 'descending') : null },
      k ? el('button', { type: 'button', text: t + (k === A.sort ? (A.dir > 0 ? ' ↑' : ' ↓') : ''), onclick: () => { A.dir = A.sort === k ? -A.dir : (k === 'name' || k === 'group' || k === 'change' ? 1 : -1); A.sort = k; paint(); } }) : t))));
    tbody.replaceChildren(...rows.slice(0, A.shown).map(it => {
      const pick = () => { A.sel = it; tbody.querySelectorAll('tr.on').forEach(t => t.classList.remove('on')); tr.classList.add('on'); showSide(); };
      const tr = el('tr', { class: A.sel === it ? 'on' : '', tabindex: '0', onclick: pick, onkeydown: e => { if (e.key === 'Enter') pick(); } },
        el('td', { class: 'c-name' }, el('b', { text: it.name }), el('small', { text: it.shops.join(', ') || 'sklep nieznany' })),
        el('td', { class: 'c-group', text: label(it.group) }),
        el('td', { class: 'r strong', text: num(it.cur, it.unit) }),
        el('td', { class: 'r c-min', text: num(it.min, it.unit) }),
        el('td', { class: 'r c-max', text: num(it.max, it.unit) }),
        el('td', { class: 'r' }, delta(it)),
        el('td', { class: 'c-spark' }, spark(it)),
        el('td', { class: 'r c-days', text: String(it.days) }),
        el('td', { class: 'r c-last', text: day(it.last) }));
      return tr;
    }));
    foot.replaceChildren(el('span', { text: rows.length ? 'Pokazane ' + Math.min(A.shown, rows.length) + ' z ' + rows.length : 'Nic nie pasuje do filtrów.' }),
      rows.length > A.shown ? el('button', { class: 'btn sm', type: 'button', text: 'Pokaż więcej', onclick: () => { A.shown += PAGE; paint(); } }) : null);
  }
  paint();
  showSide();
  view.replaceChildren(...[head, tiles, activity(items), filters,
    el('div', { class: 'ar-body' }, el('div', { class: 'panel ar-tablebox' }, el('table', { class: 'ar-table' }, thead, tbody), foot), side)].filter(Boolean));
}

async function viewArchive() {
  view.classList.add('arch');
  const src = A.src;
  view.replaceChildren(el('div', { class: 'skel', style: 'height:420px' }));
  const data = await api('archive', { params: { src } });
  if (A.src !== src || !/^#\/?archiwum/.test(location.hash)) return;
  A.data[src] = data;
  A.sel = null;
  draw();
}

window.addEventListener('hashchange', () => { if (!/^#\/?archiwum/.test(location.hash)) view.classList.remove('arch'); });
O.routes.archiwum = viewArchive;
if (/^#\/?archiwum/.test(location.hash)) O.route();
})();
