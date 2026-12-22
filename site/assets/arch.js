(() => {
'use strict';
// Podstrona „Archiwum”: historia cen ofert i gazetek. Tylko właściciel.
// Liczby (cena zwykła, najniższa, ocena wiarygodności) liczy serwer: lib21.php. Tu jest widok i decyzje o wątpliwych cenach.
const O = window.OKZ;
const { el, api, view, icon, safeHref, plural, toast } = O;
if (O.LIMITED || O.GUEST) return;

const PAGE = 100;
const SRC = [['leaflets', 'Gazetki'], ['offers', 'Oferty'], ['brands', 'Promocje na marki'], ['review', 'Do sprawdzenia']];
const A = { src: 'leaflets', q: '', group: '', shop: '', period: '0', mode: 'multi', sort: 'vs', dir: 1, shown: PAGE, sel: null, data: {}, rk: 'bad' };
// zapis: [id, od, do, sklep, cena, tekst, nazwa, stan, powód, propozycja, decyzja, warunki, adres]
const P = { id: 0, from: 1, to: 2, shop: 3, v: 4, txt: 5, name: 6, st: 7, why: 8, sug: 9, fix: 10, cond: 11, url: 12 };

const nf = v => v.toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (v, u) => v == null ? '—' : u === '%' ? Math.round(v) + '%' : nf(v) + ' ' + u;
const day = d => d ? d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4) : '';
const dm = d => d ? d.slice(8, 10) + '.' + d.slice(5, 7) : '';
const range = (a, b) => b && b !== a ? dm(a) + ' – ' + day(b) : day(a);
const time = d => Date.parse(d + 'T12:00:00Z');
const best = it => it.unit === '%' ? it.max : it.min;
const per = (it, v) => it.pu && v != null ? nf(v / it.pu.q) + ' zł/' + it.pu.u : '';
const full = it => it.name + (it.pack ? ', ' + it.pack : '');

const good = it => it.verdict === 'best' || it.verdict === 'good';
const MODES = [['multi', 'Z historią', it => it.n > 1], ['deal', 'Dobra cena teraz', it => it.state === 'now' && good(it)], ['now', 'Trwają teraz', it => it.state === 'now'],
  ['worse', 'Drożej niż zwykle', it => it.state !== 'past' && it.verdict === 'worse'], ['', 'Wszystkie', () => true]];
const REL = ['Brak pewnej ceny', 'Jedna promocja, nie ma z czym porównać', 'Dwie lub trzy promocje, porównanie orientacyjne', 'Co najmniej cztery promocje z trzech tygodni'];
// stały kolor sklepu, niezależnie od filtrów; pozostałe sklepy są szare i podpisane
const SHOPS = ['biedronka', 'lidl', 'kaufland', 'netto'];
const shopCls = s => { const i = SHOPS.indexOf(String(s || '').trim().toLowerCase()); return A.src === 'offers' ? 'sh0' : 'sh' + (i + 1 || 5); };

function svg(tag, attrs = {}, ...kids) {
  const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
  for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v);
  n.append(...kids);
  return n;
}

/* ---------- mały wykres w tabeli: każda promocja to kreska na wysokości ceny ---------- */
function spark(it) {
  const s = it.terms.slice(-20);
  if (s.length < 2) return el('span', { class: 'ar-none', text: !s.length ? '—' : A.src === 'offers' ? 'jedna oferta' : 'jedna promocja' });
  const W = 120, H = 30, t0 = time(s[0].from), span = Math.max(...s.map(t => time(t.to))) - t0 || 1;
  const lo = Math.min(...s.map(t => t.v)), rg = Math.max(...s.map(t => t.v)) - lo;
  const x = d => 3 + (time(d) - t0) / span * (W - 6), y = v => rg ? H - 5 - (v - lo) / rg * (H - 10) : H / 2;
  const root = svg('svg', { class: 'ar-spark', viewBox: `0 0 ${W} ${H}`, width: W, height: H, 'aria-hidden': 'true' });
  if (it.typ != null && rg) root.append(svg('line', { class: 'typ', x1: 0, x2: W, y1: y(Math.min(lo + rg, Math.max(lo, it.typ))), y2: y(Math.min(lo + rg, Math.max(lo, it.typ))) }));
  s.forEach((t, i) => root.append(svg('line', { class: 'bar' + (it.terms.length - s.length + i === it.curT ? ' cur' : ''), x1: x(t.from), x2: Math.max(x(t.from) + 4, x(t.to)), y1: y(t.v), y2: y(t.v) })));
  return root;
}

/* ---------- wykres wybranego produktu ---------- */
function chart(it) {
  const s = it.terms;
  if (s.length < 2) return null; // jedna promocja to nie przebieg
  const W = 560, H = 250, L = 64, R = 14, T = 14, B = 28;
  let lo = Math.min(...s.map(t => t.v)), hi = Math.max(...s.map(t => t.v));
  const pad = (hi - lo) * 0.15 || Math.max(0.5, hi * 0.08);
  lo = Math.max(0, lo - pad); hi += pad;
  const t0 = time(s[0].from), t1 = Math.max(...s.map(t => time(t.to))), span = t1 - t0;
  const x = ms => span ? L + (ms - t0) / span * (W - L - R) : (L + W - R) / 2;
  const y = v => T + (hi - v) / (hi - lo) * (H - T - B);
  const root = svg('svg', { class: 'ar-chart', viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': 'Promocje w czasie, dane także w tabeli poniżej' });
  const txt = (attrs, t) => { const n = svg('text', attrs); n.textContent = t; return n; };
  for (let i = 0; i <= 3; i++) {
    const v = lo + (hi - lo) * i / 3;
    root.append(svg('line', { class: 'grid-l', x1: L, x2: W - R, y1: y(v), y2: y(v) }), txt({ x: L - 8, y: y(v) + 4, 'text-anchor': 'end' }, it.unit === '%' ? Math.round(v) + '%' : (hi < 100 ? nf(v) : Math.round(v).toLocaleString('pl-PL')) + ' zł'));
  }
  const iso = ms => new Date(ms).toISOString().slice(0, 10);
  if (span) root.append(txt({ x: L, y: H - 8, 'text-anchor': 'start' }, day(iso(t0))), txt({ x: W - R, y: H - 8, 'text-anchor': 'end' }, day(iso(t1))));
  else root.append(txt({ x: x(t0), y: H - 8, 'text-anchor': 'middle' }, day(iso(t0))));
  if (it.typ != null) root.append(svg('line', { class: 'typ', x1: L, x2: W - R, y1: y(it.typ), y2: y(it.typ) }));
  const tip = el('div', { class: 'ar-tip', hidden: true });
  s.forEach((t, i) => {
    const a = x(time(t.from)), b = Math.max(a + 8, x(time(t.to)));
    const mark = svg('line', { class: 'term ' + shopCls(t.shop) + (i === it.curT ? ' cur' : ''), x1: a, x2: Math.min(b, W - R), y1: y(t.v), y2: y(t.v) });
    const hit = svg('rect', { class: 'hit', x: a - 6, y: y(t.v) - 12, width: b - a + 12, height: 24 });
    hit.addEventListener('pointerenter', () => {
      tip.replaceChildren(el('b', { text: num(t.v, it.unit) }), el('span', { text: [t.shop, range(t.from, t.to), ...t.cond].filter(Boolean).join(', ') }));
      tip.hidden = false;
      tip.style.left = ((a + b) / 2 / W * 100) + '%'; tip.style.top = (y(t.v) / H * 100) + '%';
      tip.classList.toggle('left', (a + b) / 2 > W * 0.6);
      mark.classList.add('on');
    });
    hit.addEventListener('pointerleave', () => { tip.hidden = true; mark.classList.remove('on'); });
    root.append(mark, hit);
  });
  const names = [...new Set(s.map(t => t.shop || 'sklep nieznany'))];
  const legend = A.src === 'offers' ? [] : names.map(n => el('span', {}, el('i', { class: shopCls(n) }), n));
  if (it.typ != null) legend.push(el('span', {}, el('i', { class: 'typ' }), 'zwykle ' + num(it.typ, it.unit)));
  return el('div', {}, el('div', { class: 'ar-chartbox' }, root, tip), legend.length ? el('div', { class: 'ar-legend' }, ...legend) : null);
}

/* ---------- liczba zapisanych cen na dzień ---------- */
function activity(items) {
  const count = new Map();
  items.forEach(it => it.pts.forEach(p => count.set(p[1], (count.get(p[1]) || 0) + 1)));
  if (!count.size) return null;
  const last = [...count.keys()].sort().pop();
  // od pierwszego zapisu, co najmniej 14 i najwyżej 90 dni: bez pustego pola na początku historii
  const len = Math.min(90, Math.max(14, Math.round((time(last) - time([...count.keys()].sort()[0])) / 86400000) + 1));
  const days = Array.from({ length: len }, (_, i) => new Date(time(last) - (len - 1 - i) * 86400000).toISOString().slice(0, 10));
  const max = Math.max(...days.map(d => count.get(d) || 0));
  return el('section', { class: 'panel ar-activity' },
    el('div', { class: 'ar-cap' }, el('b', { text: A.src === 'offers' ? 'Zapisane ceny na dzień' : 'Zapisy według dnia startu promocji' }),
      el('span', { text: day(days[0]) + ' – ' + day(last) + ', najwięcej: ' + max })),
    el('div', { class: 'ar-bars' }, ...days.map(d => el('span', { title: day(d) + ': ' + (count.get(d) || 0) },
      el('i', { style: 'height:' + (count.get(d) ? Math.max(4, count.get(d) / max * 100) : 0) + '%' })))));
}

/* ---------- filtrowanie i tabela ---------- */
const label = g => (A.data[A.src].groups || {})[g] || g;

function filtered(data) {
  const q = A.q.trim().toLowerCase();
  const floor = A.period === '0' ? '' : new Date(Date.now() - Number(A.period) * 86400000).toISOString().slice(0, 10);
  const mode = MODES.find(m => m[0] === A.mode)[2];
  const rows = data.items.filter(it => (!A.group || it.group === A.group) && (!A.shop || it.shops.includes(A.shop)) && it.last >= floor &&
    (!q || (full(it) + ' ' + it.shops.join(' ') + ' ' + it.pts.map(p => p[P.name]).join(' ')).toLowerCase().includes(q)) && mode(it));
  // „na tle zwykłej”: dla rabatów wyższa liczba jest lepsza, więc znak się odwraca
  const key = { name: it => it.name.toLowerCase(), cur: it => it.cur, typ: it => it.typ, best, vs: it => it.vs == null ? null : it.unit === '%' ? -it.vs : it.vs, n: it => it.n, last: it => it.last }[A.sort];
  const live = it => it.state === 'past' ? 1 : 0;
  return rows.sort((a, b) => {
    if (A.sort === 'vs' && live(a) !== live(b)) return live(a) - live(b); // trwające najpierw
    const x = key(a), y = key(b);
    if (x == null || y == null) return (x == null) - (y == null) || a.name.localeCompare(b.name, 'pl'); // braki zawsze na końcu
    return (typeof x === 'string' ? x.localeCompare(y, 'pl') : x < y ? -1 : x > y ? 1 : 0) * A.dir || b.n - a.n || a.name.localeCompare(b.name, 'pl');
  });
}

const VERDICT = { best: ['good', 'najlepsza cena'], good: ['good', 'taniej niż zwykle'], same: ['same', 'jak zwykle'], worse: ['bad', 'drożej niż zwykle'] };
const VERDICT_PCT = { best: ['good', 'najwyższy rabat'], good: ['good', 'wyższy niż zwykle'], same: ['same', 'jak zwykle'], worse: ['bad', 'niższy niż zwykle'] };
const verdict = it => (it.unit === '%' ? VERDICT_PCT : VERDICT)[it.verdict];

function versus(it) {
  const v = verdict(it);
  if (!v) return el('span', { class: 'ar-none', text: 'brak porównania' });
  const diff = it.unit === '%' ? Math.round(it.cur - it.typ) + ' p.p.' : Math.round(it.vs) + '%';
  const up = it.cur > it.typ;
  return el('span', { class: 'ar-delta ' + (it.state === 'past' ? 'same' : v[0]) }, el('b', { text: v[0] === 'same' ? 'jak zwykle' : (up ? '▲ +' : '▼ ') + diff.replace('-', '−') }), v[0] === 'same' ? null : el('small', { text: v[1] }));
}

const rel = it => el('span', { class: 'ar-rel r' + it.rel, title: REL[it.rel], role: 'img', 'aria-label': REL[it.rel] }, el('i'), el('i'), el('i'));

function when(it) {
  const t = it.terms[it.curT];
  if (!t) return '';
  if (A.src === 'offers') return 'widziane ' + dm(t.to);
  return it.state === 'now' ? 'do ' + dm(t.to) : it.state === 'soon' ? 'od ' + dm(t.from) : 'było ' + dm(t.to);
}

/* ---------- szczegóły ---------- */
function summary(it) {
  const t = it.terms[it.curT];
  if (!t) return 'Żaden zapis nie ma pewnej ceny. Poniżej widać, co odczytano i dlaczego zostało pominięte.';
  const v = num(it.cur, it.unit), shop = t.shop ? ' (' + t.shop + ')' : '';
  const off = A.src === 'offers';
  let s = off ? (it.state === 'now' ? 'Teraz ' : 'Ostatnio ') + v + shop + ', widziane ' + day(t.to) + '.' : it.state === 'now' ? 'Teraz ' + v + shop + ', do ' + day(t.to) + '.' : it.state === 'soon' ? 'Od ' + day(t.from) + ' ' + v + shop + '.' : 'Teraz bez promocji. Ostatnio ' + v + shop + ', do ' + day(t.to) + '.';
  if (t.cond.length) s += ' Warunek: ' + t.cond.join(', ').replace(/\.$/, '') + '.';
  if (it.typ == null) return s + (off ? ' To jedyna zapisana cena, więc nie ma z czym jej porównać.' : ' To jedyna zapisana promocja, więc nie ma z czym jej porównać.');
  const rest = it.n - 1;
  s += ' ' + (off ? 'Zwykle ' : it.unit === '%' ? 'Zwykły rabat ' : 'Zwykła cena w promocji ') + num(it.typ, it.unit) + ' (' + (rest === 1 ? (off ? 'jedna inna oferta' : 'jedna inna promocja') : 'mediana z ' + rest + ' innych') + ').';
  if (it.every && !off) s += ' Promocja trafia się średnio co ' + it.every + ' ' + plural(it.every, 'dzień', 'dni', 'dni') + '.';
  return s;
}

const med = a => { const s = a.slice().sort((x, y) => x - y), n = s.length; return n % 2 ? s[(n - 1) / 2] : (s[n / 2 - 1] + s[n / 2]) / 2; };

function byShop(it) {
  const m = new Map();
  it.terms.forEach(t => { const k = t.shop || 'sklep nieznany'; m.set(k, [...(m.get(k) || []), t]); });
  if (m.size < 2) return null;
  const pct = it.unit === '%', top = l => (pct ? Math.max : Math.min)(...l.map(t => t.v));
  const rows = [...m].sort((a, b) => (top(a[1]) - top(b[1])) * (pct ? -1 : 1));
  return el('section', { class: 'ar-sec' }, el('h3', { text: 'Według sklepu' }), el('table', { class: 'ar-mini' },
    el('thead', {}, el('tr', {}, ...['Sklep', A.src === 'offers' ? 'Oferty' : 'Promocje', 'Zwykle', pct ? 'Najwyżej' : 'Najniżej', 'Ostatnio'].map((t, i) => el('th', { class: i ? 'r' : null, text: t })))),
    el('tbody', {}, ...rows.map(([k, l]) => el('tr', {}, el('td', {}, el('i', { class: 'dot ' + shopCls(k) }), k), el('td', { class: 'r', text: String(l.length) }), el('td', { class: 'r', text: num(med(l.map(t => t.v)), it.unit) }),
      el('td', { class: 'r', text: num(top(l), it.unit) }), el('td', { class: 'r', text: day(l[l.length - 1].from) }))))));
}

function otherPacks(it, pick) {
  if (!it.fam || !it.pu && !/\/(kg|l)$/.test(it.unit)) return null;
  const unit = x => x.cur == null ? null : x.pu ? x.cur / x.pu.q : /\/(kg|l)$/.test(x.unit) || x.pack === '1 kg' || x.pack === '1 l' ? x.cur : null;
  const list = A.data[A.src].items.filter(x => x !== it && x.fam === it.fam && unit(x) != null).sort((a, b) => unit(a) - unit(b)).slice(0, 8);
  if (!list.length) return null;
  const u = it.pu ? it.pu.u : it.unit.slice(3);
  return el('section', { class: 'ar-sec' }, el('h3', { text: 'Inne opakowania, cena za ' + (u === 'szt' ? 'sztukę' : u === 'l' ? 'litr' : 'kilogram') }), el('table', { class: 'ar-mini' }, el('tbody', {},
    ...[it, ...list].sort((a, b) => (unit(a) ?? 1e9) - (unit(b) ?? 1e9)).map(x => el('tr', { class: x === it ? 'me' : 'go', onclick: x === it ? null : () => pick(x) },
      el('td', {}, x === it ? el('b', { text: x.pack || 'to opakowanie' }) : el('button', { type: 'button', class: 'ar-link', text: x.pack || x.name })),
      el('td', { class: 'r', text: num(x.cur, x.unit) }), el('td', { class: 'r' }, el('b', { text: unit(x) == null ? '—' : nf(unit(x)) + ' zł/' + u })), el('td', { class: 'r', text: when(x) }))))));
}

/** Decyzja o cenie zapisu; serwer przelicza całe archiwum. */
async function decide(id, action, price) {
  await api('arch_fix', { method: 'POST', body: { id, action, price } });
  delete A.data.brands;
}

function priceForm(p, unit, done, base = p[P.v]) {
  const run = async (btn, action, price) => {
    btn.disabled = true;
    try { await decide(p[P.id], action, price); done(action, price); }
    catch (e) { btn.disabled = false; toast(e.message, true); }
  };
  const b = (text, action, price, cls = '') => el('button', { type: 'button', class: 'btn sm ' + cls, text, onclick: e => run(e.currentTarget, action, price) });
  if (p[P.fix]) return el('div', { class: 'ar-act' }, b('Cofnij moją decyzję', 'reset'));
  const inp = el('input', { type: 'text', inputmode: 'decimal', placeholder: 'inna cena', 'aria-label': 'Właściwa cena, ' + unit });
  return el('form', { class: 'ar-act', onsubmit: e => { e.preventDefault(); run(e.submitter || e.target.querySelector('[type=submit]'), 'set', inp.value); } },
    p[P.sug] != null ? b('Przyjmij ' + nf(p[P.sug]) + ' zł', 'set', String(p[P.sug]), 'primary') : null,
    p[P.st] === 'est' ? b('Zostaw ' + nf(base) + ' zł', 'set', String(base), 'primary') : null,
    p[P.st] === 'bad' && base != null ? b(nf(base) + ' zł jest dobrze', 'ok') : null,
    inp, el('button', { type: 'submit', class: 'btn sm', text: 'Zapisz' }), b('Nie licz', 'drop'));
}

function detail(it, close, pick) {
  if (!it) return el('div', { class: 'ar-pick' }, el('h2', { text: 'Wybierz produkt' }), el('p', { text: 'Kliknij wiersz, a zobaczysz, czy cena jest dobra na tle wcześniejszych promocji, w którym sklepie bywa najtaniej i wszystkie zapisy.' }));
  const pct = it.unit === '%', v = verdict(it), m = it.terms[it.minT];
  const stat = (name, val, sub, cls) => el('div', { class: cls || null }, el('span', { text: name }), el('b', { text: val }), sub ? el('small', { text: sub }) : null);
  const rows = it.pts.slice().reverse().flatMap(p => {
    const st = p[P.st];
    const tr = el('tr', { class: st === 'bad' ? 'out' : null },
      el('td', { text: range(p[P.from], p[P.to]) }),
      el('td', { class: 'r' }, el('b', { text: num(p[P.v], it.unit) })),
      el('td', { text: p[P.shop] || '—' }),
      el('td', { class: 'ttl' }, p[P.url] ? el('a', { href: safeHref(p[P.url]), target: '_blank', rel: 'noopener noreferrer', text: p[P.name] }) : p[P.name], p[P.txt] && !pct && A.src !== 'offers' || pct ? el('small', { text: 'W gazetce: ' + (p[P.txt] || 'bez ceny') }) : null));
    if (A.src === 'offers' || pct || st === 'ok' && !p[P.fix]) return p[P.why] ? [tr, el('tr', { class: 'why' }, el('td', { colspan: '4', text: p[P.why] }))] : [tr];
    return [tr, el('tr', { class: 'why' }, el('td', { colspan: '4' }, el('span', { class: st, text: (st === 'bad' ? 'Pominięte. ' : p[P.fix] === 'ok' ? 'Cena potwierdzona przez Ciebie. ' : 'Poprawione. ') + p[P.why] }), priceForm(p, it.unit, () => { toast('Zapisane, przeliczam'); viewArchive(it.key); })))];
  });
  return el('div', {},
    el('div', { class: 'ar-dhead' }, el('div', {},
      el('div', { class: 'ar-meta' }, ...it.shops.slice(0, 4).map(s => el('span', { class: 'tag', text: s })), it.merged ? el('span', { class: 'tag', text: 'połączony produkt' }) : null, v && it.state !== 'past' ? el('span', { class: 'ar-badge ' + v[0], text: v[1] }) : null),
      el('h2', {}, it.name, it.pack ? el('span', { class: 'ar-pack', text: it.pack }) : null)), el('button', { class: 'btn sm ar-close', type: 'button', text: 'Zamknij', onclick: close })),
    el('p', { class: 'ar-sum' }, rel(it), summary(it)),
    el('div', { class: 'ar-stats' }, stat(it.state === 'now' ? 'Teraz' : it.state === 'soon' ? 'Wkrótce' : 'Ostatnio', num(it.cur, it.unit), per(it, it.cur) || when(it)),
      stat(A.src === 'offers' ? 'Zwykle' : 'Zwykle w promocji', num(it.typ, it.unit), per(it, it.typ)),
      stat(pct ? 'Najwyżej' : 'Najniżej', num(best(it), it.unit), m ? (m.shop || '') + ' ' + dm(m.from) : '', 'good'),
      pct || A.src === 'offers' ? stat(pct ? 'Promocje' : 'Oferty', String(it.n), 'od ' + day(it.first)) : stat('Cena regularna', num(it.reg, it.unit), it.reg && it.cur ? 'teraz −' + Math.max(0, Math.round((1 - it.cur / it.reg) * 100)) + '%' : 'nie podano')),
    chart(it), byShop(it), otherPacks(it, pick),
    el('section', { class: 'ar-sec' }, el('h3', { text: 'Zapisy' }), el('div', { class: 'ar-scroll' }, el('table', { class: 'ar-pts' },
      el('thead', {}, el('tr', {}, el('th', { text: A.src === 'offers' ? 'Dzień' : 'Obowiązuje' }), el('th', { class: 'r', text: 'Cena' }), el('th', { text: 'Sklep' }), el('th', { text: 'Nazwa' }))),
      el('tbody', {}, ...rows)))));
}

/* ---------- do sprawdzenia ---------- */
const reviewRows = (items, st) => items.flatMap(it => it.pts.filter(p => p[P.st] === st && !p[P.fix]).map(p => ({ it, p }))).sort((a, b) => b.p[P.from].localeCompare(a.p[P.from]) || a.it.name.localeCompare(b.it.name, 'pl'));

function drawReview(items, head) {
  const lists = { bad: reviewRows(items, 'bad'), est: reviewRows(items, 'est') };
  let shown = 60;
  const tabs = el('div', { class: 'cats' }), list = el('div', { class: 'ar-review' }), foot = el('div', { class: 'ar-foot' });
  const paint = () => {
    const q = A.q.trim().toLowerCase();
    const rows = lists[A.rk].filter(r => !q || (r.it.name + ' ' + r.p[P.name] + ' ' + (r.p[P.shop] || '')).toLowerCase().includes(q));
    tabs.replaceChildren(...[['bad', 'Pominięte'], ['est', 'Poprawione automatycznie']].map(([k, t]) => el('button', { type: 'button', class: 'chip' + (A.rk === k ? ' on' : ''), onclick: () => { A.rk = k; shown = 60; paint(); } }, t + ' ', el('small', { text: String(lists[k].length) }))));
    list.replaceChildren(...rows.slice(0, shown).map(r => {
      const { it, p } = r;
      return el('article', { class: 'panel' },
        el('div', {}, el('b', { text: p[P.name] }), el('small', { text: [p[P.shop], range(p[P.from], p[P.to])].filter(Boolean).join(', ') })),
        el('div', { class: 'raw' }, el('span', { text: 'W gazetce: ' + (p[P.txt] || 'bez ceny') }), el('small', { text: p[P.why] })),
        priceForm(p, it.unit, () => { lists[A.rk] = lists[A.rk].filter(x => x !== r); delete A.data.leaflets; paint(); }));
    }));
    foot.replaceChildren(el('span', { text: rows.length ? 'Pokazane ' + Math.min(shown, rows.length) + ' z ' + rows.length : 'Nic do sprawdzenia.' }),
      ...(rows.length > shown ? [el('button', { class: 'btn sm', type: 'button', text: 'Pokaż więcej', onclick: () => { shown += 60; paint(); } })] : []));
  };
  paint();
  view.replaceChildren(head,
    el('p', { class: 'ar-lead', text: 'Pominięte zapisy nie wchodzą do cen ani wykresów, a poprawione liczą się po poprawce. Nic nie musisz tu robić. Zmień decyzję tylko tam, gdzie automat się pomylił.' }),
    el('div', { class: 'filters ar-filters' }, el('div', { class: 'search' }, icon('search'), el('input', { type: 'text', placeholder: 'Szukaj', 'aria-label': 'Szukaj', value: A.q, oninput: e => { A.q = e.target.value; shown = 60; paint(); } })), tabs),
    list, foot);
}

function exportCsv(rows) {
  // apostrof przed =+-@ : arkusz nie potraktuje nazwy jako formuły
  const cell = v => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
  const n = v => v == null ? '' : String(v).replace('.', ',');
  const st = { ok: 'liczy się', est: 'poprawiona', bad: 'pominięta' };
  const lines = [['Produkt', 'Opakowanie', 'Od', 'Do', 'Sklep', 'Cena', 'Jednostka', 'Cena za kg/l/szt.', 'Zwykle w promocji', 'Najlepiej', 'Liczba promocji', 'Stan zapisu', 'Powód', 'Warunki', 'Cena w zapisie', 'Nazwa w zapisie', 'Adres']];
  rows.forEach(it => it.pts.forEach(p => lines.push([it.name, it.pack, p[P.from], p[P.to], p[P.shop], n(p[P.v]), it.unit, it.pu && p[P.v] != null ? n((p[P.v] / it.pu.q).toFixed(2)) : '', n(it.typ), n(best(it)), it.n, st[p[P.st]], p[P.why], (p[P.cond] || []).join(', '), p[P.txt], p[P.name], p[P.url]])));
  const url = URL.createObjectURL(new Blob(['﻿' + lines.map(l => l.map(cell).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
  const a = el('a', { href: url, download: 'archiwum-' + { offers: 'oferty', leaflets: 'gazetki', brands: 'marki' }[A.src] + '-' + O.S.today + '.csv' });
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function draw() {
  const review = A.src === 'review';
  const items = A.data[review ? 'leaflets' : A.src].items;
  const seg = el('div', { class: 'seg', role: 'group', 'aria-label': 'Źródło' }, ...SRC.map(([k, t]) =>
    el('button', { type: 'button', class: A.src === k ? 'on' : '', text: t, onclick: () => { if (A.src === k) return; Object.assign(A, { src: k, q: '', group: '', shop: '', mode: 'multi', sort: 'vs', dir: 1, sel: null, shown: PAGE }); viewArchive(); } })));
  let rows = [];
  const head = el('div', { class: 'page-head ar-head' }, el('h1', { text: 'Archiwum' }), seg, review ? null : el('button', { class: 'btn sm ar-csv', type: 'button', text: 'Pobierz CSV', onclick: () => exportCsv(rows) }));
  if (!items.length) {
    view.replaceChildren(head, el('div', { class: 'empty' }, el('h2', { text: 'Archiwum jest jeszcze puste' }),
      el('p', { text: A.src === 'offers' ? 'Ceny pojawią się po najbliższym imporcie (co 15 minut).' : 'Pozycje pojawią się po wczytaniu gazetek.' })));
    return;
  }
  if (review) { drawReview(items, head); return; }
  const pct = A.src === 'brands';
  const shops = [...new Set(items.flatMap(i => i.shops))].sort((a, b) => a.localeCompare(b, 'pl'));
  const sum = f => items.reduce((n, i) => n + f(i), 0);
  const L = n => n.toLocaleString('pl-PL');
  const tile = (name, v, sub, go) => el(go ? 'button' : 'div', { class: 'ar-tile', type: go ? 'button' : null, onclick: go || null }, el('span', { text: name }), el('b', { text: v }), el('small', { text: sub }));
  const mode = m => () => { A.mode = m; A.shown = PAGE; paint(); };
  const count = m => L(items.filter(MODES.find(x => x[0] === m)[2]).length);
  const fixed = sum(i => i.fixed), bad = sum(i => i.bad);
  const tiles = el('div', { class: 'ar-tiles' },
    tile(pct ? 'Marki i kategorie' : 'Produkty', L(items.length), shops.length + ' ' + plural(shops.length, 'sklep', 'sklepy', 'sklepów')),
    tile(A.src === 'offers' ? 'Oferty w czasie' : 'Promocje', L(sum(i => i.n)), 'z ' + L(sum(i => i.pts.length)) + ' zapisów od ' + day(items.reduce((m, i) => i.first < m ? i.first : m, items[0].first))),
    tile('Z historią', count('multi'), A.src === 'offers' ? 'co najmniej dwie oferty' : 'co najmniej dwie promocje', mode('multi')),
    tile('Dobra cena teraz', count('deal'), 'co najmniej 3% lepiej niż zwykle', mode('deal')),
    A.src === 'leaflets' ? tile('Wątpliwe ceny', L(bad + fixed), L(bad) + ' pominiętych, ' + L(fixed) + ' poprawionych', () => { Object.assign(A, { src: 'review', q: '', sel: null }); viewArchive(); })
      : tile('Trwają teraz', count('now'), A.src === 'offers' ? 'widziane w ostatnich 3 dniach' : 'bieżące promocje', mode('now')));

  const select = (aria, value, options, set) => el('select', { class: 'ar-select', 'aria-label': aria, onchange: e => { set(e.target.value); A.shown = PAGE; paint(); } },
    ...options.map(([v, t]) => el('option', { value: v, text: t, selected: v === value })));
  const groups = [...new Set(items.map(i => i.group))].sort((a, b) => label(a).localeCompare(label(b), 'pl'));
  const chips = el('div', { class: 'cats' });
  const filters = el('div', { class: 'filters ar-filters' },
    el('div', { class: 'search' }, icon('search'), el('input', { type: 'text', placeholder: pct ? 'Szukaj marki' : 'Szukaj produktu', 'aria-label': 'Szukaj', value: A.q, oninput: e => { A.q = e.target.value; A.shown = PAGE; paint(); } })),
    A.src === 'offers' ? select('Kategoria', A.group, [['', 'Wszystkie kategorie'], ...groups.map(g => [g, label(g)])], v => { A.group = v; }) : null,
    select('Sklep', A.shop, [['', 'Wszystkie sklepy'], ...shops.map(s => [s, s])], v => { A.shop = v; }),
    select('Okres', A.period, [['0', 'Cały okres'], ['30', 'Ostatnie 30 dni'], ['90', 'Ostatnie 90 dni'], ['365', 'Ostatni rok']], v => { A.period = v; }),
    chips);

  const tbody = el('tbody'), thead = el('thead'), foot = el('div', { class: 'ar-foot' }), side = el('aside', { class: 'panel ar-side' });
  const cols = [['name', pct ? 'Marka' : 'Produkt'], ['cur', pct ? 'Rabat' : 'Cena', 'r'], ['typ', 'Zwykle', 'r c-typ'], ['best', pct ? 'Najwyżej' : 'Najniżej', 'r c-min'], ['vs', 'Na tle zwykłej', 'r'],
    [null, 'Przebieg', 'c-spark'], ['n', A.src === 'offers' ? 'Oferty' : 'Promocje', 'r c-days'], ['last', 'Ostatni zapis', 'r c-last']];
  const showSide = () => {
    side.classList.toggle('open', !!A.sel);
    side.replaceChildren(detail(A.sel, () => { A.sel = null; mark(); showSide(); }, it => { A.sel = it; mark(); showSide(); }));
    side.scrollTop = 0;
  };
  const mark = () => tbody.querySelectorAll('tr').forEach(t => t.classList.toggle('on', !!A.sel && t.dataset.k === A.sel.key));
  function paint() {
    rows = filtered(A.data[A.src]);
    chips.replaceChildren(...MODES.map(([k, t]) => el('button', { type: 'button', class: 'chip' + (A.mode === k ? ' on' : ''), onclick: mode(k) }, t)));
    thead.replaceChildren(el('tr', {}, ...cols.map(([k, t, c]) => el('th', { class: c || null, 'aria-sort': k === A.sort ? (A.dir > 0 ? 'ascending' : 'descending') : null },
      k ? el('button', { type: 'button', text: t + (k === A.sort ? (A.dir > 0 ? ' ↑' : ' ↓') : ''), onclick: () => { A.dir = A.sort === k ? -A.dir : (k === 'name' || k === 'vs' ? 1 : -1); A.sort = k; paint(); } }) : t))));
    tbody.replaceChildren(...rows.slice(0, A.shown).map(it => {
      const pick = () => { A.sel = it; mark(); showSide(); };
      const c = it.terms[it.curT], cond = c && c.cond.length ? c.cond.join(', ') : '';
      return el('tr', { class: A.sel && A.sel.key === it.key ? 'on' : '', tabindex: '0', 'data-k': it.key, onclick: pick, onkeydown: e => { if (e.key === 'Enter') pick(); } },
        el('td', { class: 'c-name' }, el('b', {}, it.name, it.pack ? el('span', { class: 'ar-pack', text: it.pack }) : null), el('small', { text: (A.src === 'offers' ? label(it.group) + ', ' : '') + (it.shops.join(', ') || 'sklep nieznany') + (cond ? ', ' + cond : '') })),
        el('td', { class: 'r strong ' + it.state }, num(it.cur, it.unit), el('small', { text: [per(it, it.cur), when(it)].filter(Boolean).join(', ') })),
        el('td', { class: 'r c-typ', text: num(it.typ, it.unit) }),
        el('td', { class: 'r c-min', text: num(best(it), it.unit) }),
        el('td', { class: 'r' }, versus(it)),
        el('td', { class: 'c-spark' }, spark(it)),
        el('td', { class: 'r c-days' }, rel(it), String(it.n)),
        el('td', { class: 'r c-last', text: day(it.last) }));
    }));
    foot.replaceChildren(el('span', { text: rows.length ? 'Pokazane ' + Math.min(A.shown, rows.length) + ' z ' + rows.length : 'Nic nie pasuje do filtrów.' }),
      ...(rows.length > A.shown ? [el('button', { class: 'btn sm', type: 'button', text: 'Pokaż więcej', onclick: () => { A.shown += PAGE; paint(); } })] : []));
  }
  paint();
  showSide();
  view.replaceChildren(...[head, tiles, activity(items), filters,
    el('div', { class: 'ar-body' }, el('div', { class: 'panel ar-tablebox' }, el('table', { class: 'ar-table' }, thead, tbody), foot), side)].filter(Boolean));
}

/** keep: klucz produktu, który ma zostać otwarty po przeliczeniu. */
async function viewArchive(keep) {
  view.classList.add('arch');
  const src = A.src, load = src === 'review' ? 'leaflets' : src;
  const y = scrollY;
  if (typeof keep !== 'string') view.replaceChildren(el('div', { class: 'skel', style: 'height:420px' }));
  const data = src === 'review' && A.data.leaflets ? A.data.leaflets : await api('archive', { params: { src: load } });
  if (A.src !== src || !/^#\/?archiwum/.test(location.hash)) return;
  A.data[load] = data;
  A.sel = typeof keep === 'string' ? data.items.find(i => i.key === keep) || null : null;
  draw();
  if (typeof keep === 'string') scrollTo(0, y);
}

window.addEventListener('hashchange', () => { if (!/^#\/?archiwum/.test(location.hash)) view.classList.remove('arch'); });
O.routes.archiwum = () => viewArchive();
if (/^#\/?archiwum/.test(location.hash)) O.route();
})();
