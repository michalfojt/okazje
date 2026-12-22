/* Ekrany „Dziś”, „Lista zakupów”, „Więcej” i „Szukaj”. Ładowany po app.js, przed app3.js. */
(() => {
'use strict';

const O = window.OKZ;
if (!O) return;
const { el, icon, toast, api, S, safeHref, plural, view, ICON, LIMITED, GUEST, listAdd, loadState, fmtShort, trackTabs } = O;
const OWNER = !LIMITED && !GUEST;
const here = () => (location.hash.replace(/^#\/?/, '') || (OWNER ? 'oferty' : '')).split('?')[0];

const WEEKDAY = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];
const MONTH = ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
const dm = d => d.slice(8, 10) + '.' + d.slice(5, 7);
const num = s => { const m = /(\d[\d \u00a0]*(?:[.,]\d{1,2})?)\s*zł/i.exec(s || ''); return m ? parseFloat(m[1].replace(/[ \u00a0]/g, '').replace(',', '.')) : null; };
const money = v => v.toFixed(2).replace('.', ',') + ' zł';
const has = (text, q) => String(text || '').toLowerCase().includes(q);

const box = (...rows) => el('div', { class: 'ui-box' }, ...rows.filter(Boolean));
const none = text => el('p', { class: 'ui-none', text });
const section = (title, link, body) => el('section', { class: 'ui-sec' }, el('div', { class: 'ui-sec-h' }, el('h2', { text: title }), link), body);
const moreLink = (hash, text) => el('a', { class: 'ui-link', href: hash, text });
const head = (title, sub, ...tools) => el('div', { class: 'ui-head' }, el('div', {}, el('h1', { text: title }), sub ? el('p', { class: 'sub', text: sub }) : null),
  tools.length ? el('div', { class: 'ui-tools' }, ...tools) : null);

/* pole „dodaj”: link trafia do śledzonych, sama nazwa na listę zakupów */
function addForm(done) {
  const input = el('input', { type: 'text', maxlength: '500', placeholder: 'Dopisz produkt do listy albo wklej link', 'aria-label': 'Dopisz produkt do listy albo wklej link' });
  const form = el('form', { class: 'ui-add', novalidate: true }, input, el('button', { class: 'btn', type: 'submit' }, icon('plus'), 'Dodaj'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    try {
      if (OWNER && /^https?:\/\//i.test(text)) {
        const r = await api('note_add', { method: 'POST', body: { text } });
        toast(r.added ? 'Dodano link do śledzonych' : 'Ten link już jest w śledzonych');
      } else await listAdd({ name: text });
      input.value = '';
      if (done) done();
    } catch (ex) { toast(ex.message, true); }
  });
  return form;
}

/* ---------- Dziś ---------- */
const promoLine = (r, today, grouped) => {
  const shop = [grouped ? null : r.shop || 'gazetka', r.notes, r.deal, r.ends === today ? 'tylko dziś' : null].filter(Boolean).join(', ');
  const add = el('button', { class: 'ui-add-btn', type: 'button', 'aria-label': 'Dodaj do listy zakupów: ' + r.name, title: 'Dodaj do listy zakupów' }, icon('plus'));
  add.addEventListener('click', async () => {
    add.disabled = true;
    try {
      await listAdd({ name: r.name, shop: r.shop, price: r.price, old_price: r.old_price, note: [r.deal, r.notes].filter(Boolean).join(', '), ends: r.ends });
      add.classList.add('done'); add.replaceChildren(icon('check'));
    } catch (e) { add.disabled = false; toast(e.message, true); }
  });
  return el('div', { class: 'ui-row' },
    el('div', { class: 'ui-main' }, el('b', { text: r.name }), el('small', { text: shop }),
      r.mine ? el('small', { class: 'ui-mine', text: 'Twój produkt' }) : null, r.check ? el('small', { class: 'ui-warn', text: 'Sprawdź cenę: ' + r.check }) : null),
    el('div', { class: 'ui-price' }, el('b', { text: r.price }), r.old_price ? el('s', { text: r.old_price }) : null),
    add);
};

async function viewToday() {
  view.replaceChildren(el('div', { class: 'skel' }));
  const d = await api('today');
  if (here() !== 'dzis') return;
  const run = S.runs[0];
  const now = new Date();
  const wd = WEEKDAY[new Date(d.today + 'T12:00:00').getDay()];
  const when = wd + ' ' + Number(d.today.slice(8, 10)) + ' ' + MONTH[Number(d.today.slice(5, 7)) - 1];
  const hour = now.getHours();
  const next = [6, 14, 20].find(h => h > hour);
  const sub = [when, run ? 'ceny z ' + (run.day === d.today ? '' : dm(run.day) + ' ') + run.time : null,
    'następne sprawdzenie o ' + (next ?? 6) + ':00'].filter(Boolean).join(', ');

  /* jeden sklep: nagłówek, 5 pozycji, reszta po kliknięciu */
  const shopGroup = g => {
    const lines = g.rows.map(r => promoLine(r, d.today, true));
    lines.slice(5).forEach(x => { x.hidden = true; });
    const list = box(...lines);
    const more = lines.length > 5 ? el('button', { class: 'ui-more', type: 'button', text: 'Pokaż wszystkie z: ' + g.shop + ' (' + g.total + ')' }) : null;
    if (more) more.addEventListener('click', () => { lines.forEach(x => { x.hidden = false; }); more.remove(); });
    return el('div', { class: 'ui-shop' }, el('h3', {}, g.shop, el('span', { text: String(g.total) })), list, more);
  };
  const ending = section('W gazetkach tylko do jutra', moreLink('#/lista', 'Lista (' + d.list_open + ')'),
    d.ending.length ? el('div', { class: 'ui-shops' }, ...d.ending.map(shopGroup)) : box(none('Dziś i jutro nie kończy się żadna promocja z ceną.')));
  if (d.ending_total > d.ending.length) ending.append(moreLink('#/gazetki', 'Wszystkie promocje w gazetkach'));

  const drops = section('Staniało od ostatniego razu', d.drops_total > d.drops.length ? moreLink('#/oferty', 'Wszystkie (' + d.drops_total + ')') : null,
    d.drops.length ? box(...d.drops.map(x => el('a', { class: 'ui-row', href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer' },
      el('div', { class: 'ui-main' }, el('b', { class: 'ui-cut', text: x.title }), el('small', { text: x.shop || 'sklep nieznany' })),
      el('div', { class: 'ui-price' }, el('b', { text: x.price || '' }), el('small', { class: 'ui-good', text: String(x.pct).replace('.', ',') + '% mniej' })))))
      : box(none('Żadna oferta z ostatniego wyszukiwania nie jest tańsza niż wcześniej.')));

  const names = d.decide.leaflet_names + d.decide.note_names + d.decide.merges, total = names + d.decide.matches;
  const todo = (hash, title, sub) => el('a', { class: 'ui-row', href: hash }, el('div', { class: 'ui-main' }, el('b', { text: title }), el('small', { text: sub })), icon('next'));
  const decide = total ? section(total + ' ' + plural(total, 'sprawa czeka', 'sprawy czekają', 'spraw czeka') + ' na decyzję', null, box(
    names ? todo('#/kategorie?notatki', 'Nazwy i duplikaty: ' + names, [d.decide.leaflet_names ? 'nazwy z gazetek: ' + d.decide.leaflet_names : null,
      d.decide.note_names ? 'nazwy produktów: ' + d.decide.note_names : null, d.decide.merges ? 'duplikaty notatek: ' + d.decide.merges : null].filter(Boolean).join(', ')) : '',
    d.decide.matches ? todo('#/gazetki', 'Połączenia produktów: ' + d.decide.matches, 'Gazetki, zakładka „Połączone produkty”') : '')) : null;

  view.replaceChildren(
    head('Dziś', sub, el('a', { class: 'icon-btn ui-mob', href: '#/szukaj', 'aria-label': 'Szukaj wszędzie' }, icon('search'))),
    el('div', { class: 'ui-cols' },
      el('div', { class: 'ui-col' }, ending, drops),
      el('div', { class: 'ui-col ui-side' }, addForm(() => { if (here() === 'dzis') viewToday().catch(e => toast(e.message, true)); }), decide)));
}

/* ---------- Lista zakupów ---------- */
async function viewList() {
  view.replaceChildren(el('div', { class: 'skel' }));
  let { items } = await api('list_get');
  if (here() !== 'lista') return;
  const holder = el('div', { class: 'ui-col' });

  const change = async (a, body) => {
    try { items = (await api(a, { method: 'POST', body })).items; draw(); }
    catch (e) { toast(e.message, true); draw(); }
  };
  const row = x => {
    const cb = el('input', { type: 'checkbox', 'aria-label': 'Kupione: ' + x.name });
    cb.checked = !!x.done;
    cb.addEventListener('change', () => change('list_done', { id: x.id, done: cb.checked }));
    const late = x.ends && x.ends < S.today;
    return el('div', { class: 'ui-row ui-item' + (x.done ? ' done' : '') },
      el('label', { class: 'ui-check' }, cb),
      el('div', { class: 'ui-main' }, el('b', { text: x.name }), x.note ? el('small', { text: x.note }) : null,
        x.ends ? el('small', { class: late ? 'ui-warn' : '', text: late ? 'promocja skończyła się ' + dm(x.ends) : 'do ' + dm(x.ends) }) : null),
      el('div', { class: 'ui-price' }, x.price ? el('b', { text: x.price }) : null, x.old_price ? el('s', { text: x.old_price }) : null),
      el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń z listy: ' + x.name, title: 'Usuń', onclick: () => change('list_remove', { id: x.id }) }, icon('trash')));
  };
  const share = async () => {
    const text = items.filter(x => !x.done).map(x => '- ' + [x.name, x.shop, x.price].filter(Boolean).join(', ')).join('\n');
    if (!text) { toast('Lista jest pusta'); return; }
    try {
      if (navigator.share) await navigator.share({ title: 'Lista zakupów', text });
      else { await navigator.clipboard.writeText(text); toast('Skopiowano listę'); }
    } catch (e) { if (e.name !== 'AbortError') toast('Nie udało się udostępnić', true); }
  };
  function draw() {
    const shops = [...new Set(items.map(x => x.shop || ''))].sort((a, b) => (a === '') - (b === '') || a.localeCompare(b, 'pl'));
    let now = 0, before = 0;
    items.forEach(x => { const p = num(x.price); if (p == null) return; const o = num(x.old_price); now += p; before += o && o > p ? o : p; });
    const done = items.filter(x => x.done).length;
    holder.replaceChildren(...[
      ...shops.map(s => section(s || 'Bez sklepu', null, box(...items.filter(x => (x.shop || '') === s).map(row)))),
      items.length ? null : box(none('Lista jest pusta. Dodaj pozycje z gazetek albo wpisz nazwę poniżej.')),
      addForm(async () => { items = (await api('list_get')).items; draw(); }),
      now ? el('div', { class: 'ui-box ui-sum' }, el('div', {}, el('span', { text: 'Razem, po 1 szt.' }), el('b', { text: money(now) })),
        before > now ? el('small', { text: 'Bez promocji ' + money(before) + ', oszczędzasz ' + money(before - now) }) : null) : null,
      done ? el('button', { class: 'btn ghost', type: 'button', text: 'Usuń kupione (' + done + ')', onclick: () => change('list_clear', {}) }) : null,
    ].filter(Boolean));
  }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Lista zakupów', null, el('a', { class: 'btn ghost', href: '#/gazetki', text: 'Gazetki' }), el('button', { class: 'btn', type: 'button', text: 'Udostępnij', onclick: share })),
    holder));
}

/* ---------- Więcej ---------- */
async function viewMore() {
  const link = (href, title, sub) => el('a', { class: 'ui-row', href }, el('div', { class: 'ui-main' }, el('b', { text: title }), sub ? el('small', { text: sub }) : null), icon('next'));
  const act = (title, sub, onclick) => el('button', { class: 'ui-row', type: 'button', onclick }, el('div', { class: 'ui-main' }, el('b', { text: title }), sub ? el('small', { text: sub }) : null), icon('next'));
  const ai = document.getElementById('aiMode');
  const rows = [];
  if (OWNER) rows.push(
    link('#/archiwum', 'Archiwum cen', 'Historia cen z ofert i gazetek'),
    link('#/kategorie?notatki', 'Do decyzji', 'Nazwy, duplikaty i połączenie z iPhonem'),
    link('#/kategorie', 'Kategorie i ustawienia', 'Kategorie, strony do przeszukiwania, raporty, zdjęcia'),
    link('#/marki', 'Marki własne marketów', 'Nazwy marek, po których program rozpoznaje produkty'),
    ai ? act('AI', ai.textContent, () => ai.click()) : null,
    link('users.php', 'Użytkownicy'));
  if (LIMITED) rows.push(link('#/kategorie', 'Kategorie'));
  rows.push(
    act('Motyw', document.documentElement.getAttribute('data-theme') === 'dark' ? 'ciemny' : 'jasny', () => { document.getElementById('theme').click(); viewMore(); }),
    act('Wyloguj', (document.querySelector('.who') || {}).textContent, () => document.querySelector('.logout').submit()));
  view.replaceChildren(el('div', { class: 'ui-narrow' }, head('Więcej'), box(...rows.filter(Boolean))));
}

/* ---------- Marki własne marketów ---------- */
async function viewBrands() {
  view.replaceChildren(el('div', { class: 'skel' }));
  let data = await api('brands');
  if (here() !== 'marki') return;
  let shop = '*';
  const holder = el('div', { class: 'ui-col' });
  const change = async (a, body, done) => {
    try { data = await api(a, { method: 'POST', body }); if (done) done(); draw(); }
    catch (e) { toast(e.message, true); }
  };
  const name = el('input', { type: 'text', maxlength: '60', placeholder: 'np. Mleczna Dolina', 'aria-label': 'Nazwa marki' });
  const market = el('select', { 'aria-label': 'Sieć' }, el('option', { value: '', text: 'Bez sieci' }), ...data.shops.map(s => el('option', { value: s, text: s })));
  const cats = el('datalist', { id: 'brandCats' });
  const cat = el('input', { type: 'text', maxlength: '60', list: 'brandCats', placeholder: 'Kategoria, np. Nabiał', 'aria-label': 'Kategoria' });
  const alias = el('input', { type: 'text', maxlength: '300', placeholder: 'Inne zapisy (opcjonalnie)', 'aria-label': 'Inne zapisy marki, po przecinku' });
  const form = el('form', { class: 'ui-brand-add', novalidate: true }, name, market, cat, cats, alias, el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj markę'));
  form.addEventListener('submit', e => {
    e.preventDefault();
    const n = name.value.trim();
    if (!n) { name.focus(); return; }
    change('brand_add', { name: n, shop: market.value, cat: cat.value, alias: alias.value }, () => { toast('Zapisano markę: ' + n); name.value = ''; cat.value = ''; alias.value = ''; });
  });
  const find = el('input', { type: 'search', maxlength: '60', placeholder: 'Szukaj marki lub kategorii', 'aria-label': 'Szukaj marki lub kategorii' });
  find.addEventListener('input', () => draw());
  const chips = el('div', { class: 'ui-chips', role: 'group', 'aria-label': 'Sieć' });

  const row = b => el('tr', {},
    el('td', { class: 'ui-net', text: b.shop || '-' }),
    el('td', {}, el('b', { text: b.name }),
      b.alias.length ? el('small', { text: 'także: ' + b.alias.join(', ') }) : null,
      b.custom ? el('small', { text: 'dodana przez Ciebie' }) : null,
      b.generic ? el('small', { text: 'zwykłe słowo: nie sprawdzane w nazwach' }) : null),
    el('td', { text: b.cat || '-' }),
    el('td', {}, el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń markę: ' + b.name, title: 'Usuń', onclick: () => change('brand_remove', { name: b.name }, () => toast('Usunięto: ' + b.name)) }, icon('trash'))));
  function draw() {
    const rank = s => s === '' ? 99 : data.shops.includes(s) ? data.shops.indexOf(s) : 50;
    const names = [...new Set(data.brands.map(b => b.shop))].sort((a, b) => rank(a) - rank(b) || a.localeCompare(b, 'pl'));
    if (shop !== '*' && !names.includes(shop)) shop = '*';
    chips.replaceChildren(...['*', ...names].map(s => el('button', { type: 'button', class: s === shop ? 'on' : '', 'aria-pressed': String(s === shop),
      text: (s === '*' ? 'Wszystkie' : (s || 'Bez sieci')) + ' (' + data.brands.filter(b => s === '*' || b.shop === s).length + ')', onclick: () => { shop = s; draw(); } })));
    cats.replaceChildren(...[...new Set(data.brands.map(b => b.cat).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'pl')).map(c => el('option', { value: c })));
    const q = find.value.trim().toLowerCase();
    const rows = names.filter(s => shop === '*' || s === shop)
      .flatMap(s => data.brands.filter(b => b.shop === s && (!q || has([b.name, b.cat, ...b.alias].join(' '), q))));
    holder.replaceChildren(
      rows.length ? box(el('table', { class: 'ui-brands' + (shop === '*' ? '' : ' one') },
        el('thead', {}, el('tr', {}, el('th', { class: 'ui-net', text: 'Sieć' }), el('th', { text: 'Marka własna' }), el('th', { text: 'Kategoria' }), el('th', { 'aria-label': 'Usuń' }))),
        el('tbody', {}, ...rows.map(row)))) : box(none('Nie ma takiej marki. Możesz ją dodać powyżej.')),
      ...(data.hidden.length ? [section('Usunięte z listy (' + data.hidden.length + ')', null, box(...data.hidden.map(h => el('div', { class: 'ui-row' },
        el('div', { class: 'ui-main' }, el('b', { text: h })), el('button', { class: 'btn sm ghost', type: 'button', text: 'Przywróć', onclick: () => change('brand_restore', { name: h }) })))))] : []));
  }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Marki własne marketów', 'Program traktuje te nazwy jako marki: nie zmienia ich przy poprawianiu nazw z gazetek.'),
    form, find, chips, holder));
}

/* ---------- Szukaj ---------- */
let pendingQuery = '';
async function viewSearch() {
  const q0 = new URLSearchParams(location.hash.split('?')[1] || '').get('q') || pendingQuery;
  const input = el('input', { type: 'search', maxlength: '80', value: q0, placeholder: 'Szukaj w okazjach, śledzonych i gazetkach', 'aria-label': 'Szukaj wszędzie' });
  const holder = el('div', { class: 'ui-col' });
  let data = null, no = 0, timer = 0;
  const run = async () => {
    const q = input.value.trim().toLowerCase();
    pendingQuery = input.value;
    const my = ++no;
    if (q.length < 2) { holder.replaceChildren(none('Wpisz co najmniej 2 znaki.')); return; }
    try {
      data ??= await Promise.all([OWNER ? api('offers', { params: { run: 'all' } }) : { offers: [] }, OWNER ? api('notes') : { notes: [] }, api('products')]);
      const leaf = (await api('leaflet_search', { params: { q } })).results;
      if (my !== no) return;
      const [off, notes, prods] = data;
      const line = (title, sub, price, url) => el(url ? 'a' : 'div', url ? { class: 'ui-row', href: safeHref(url), target: '_blank', rel: 'noopener noreferrer' } : { class: 'ui-row' },
        el('div', { class: 'ui-main' }, el('b', { text: title }), sub ? el('small', { text: sub }) : null), el('div', { class: 'ui-price' }, el('b', { text: price || '' })));
      const groups = [
        ['Okazje', off.offers.filter(o => has(o.title + ' ' + (o.shop || ''), q)).map(o => line(o.title, o.shop, o.price, o.url))],
        ['Gazetki', leaf.map(r => line(r.item.name, [r.shop, r.item.deal, r.valid_to ? 'do ' + dm(r.valid_to) : null].filter(Boolean).join(', '), r.item.price))],
        ['Śledzone', [...prods.products.filter(p => has(p.name, q)).map(p => line(p.name, p.best ? p.best.shop : 'brak ofert', p.best ? p.best.price : '', p.best && p.best.url)),
          ...notes.notes.filter(n => has(n.title, q)).map(n => line(n.title, n.shop || 'z notatek iPhone', n.price || (n.found && n.found.price), n.url))]],
      ].filter(g => g[1].length);
      holder.replaceChildren(...(groups.length ? groups.map(([t, rows]) => section(t + ' (' + rows.length + ')', null, box(...rows.slice(0, 30)))) : [box(none('Nic nie znaleziono.'))]),
        ...(OWNER ? [moreLink('#/archiwum', 'Szukaj starszych cen w Archiwum')] : []));
    } catch (e) { if (my === no) holder.replaceChildren(none(e.message)); }
  };
  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 250); });
  view.replaceChildren(el('div', { class: 'ui-narrow' }, head('Szukaj'), input, holder));
  run();
  input.focus();
}

Object.assign(ICON, {
  check: '<path d="M20 6 9 17l-5-5"/>',
  next: '<path d="m9 6 6 6-6 6"/>',
});

/* ---------- trasy ---------- */
O.routes.wiecej = viewMore;
if (!GUEST) { O.routes.lista = viewList; O.routes.szukaj = viewSearch; }
if (OWNER) { O.routes.dzis = viewToday; O.routes.marki = viewBrands; }

const top = document.getElementById('topSearch');
if (top) top.addEventListener('submit', e => {
  e.preventDefault();
  pendingQuery = top.elements.q.value;
  top.elements.q.value = '';
  if (here() === 'szukaj') O.route(); else location.hash = '#/szukaj';
});

if (O.routes[here()] && ['dzis', 'lista', 'wiecej', 'szukaj', 'marki'].includes(here())) O.route();
})();
