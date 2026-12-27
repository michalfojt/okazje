/* Ekrany „Dziś”, „Lista zakupów”, „Więcej” i „Szukaj”. Ładowany po app.js, przed app3.js. */
(() => {
'use strict';

const O = window.OKZ;
if (!O) return;
const { el, icon, toast, api, S, safeHref, plural, view, ICON, LIMITED, GUEST, listAdd, listSync, loadState, fmtShort, trackTabs } = O;
const OWNER = !LIMITED && !GUEST;
const here = () => (location.hash.replace(/^#\/?/, '') || (OWNER ? 'oferty' : '')).split('?')[0];

const WEEKDAY = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];
const MONTH = ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
const dm = d => d.slice(8, 10) + '.' + d.slice(5, 7);
const num = s => { const m = /(\d[\d \u00a0]*(?:[.,]\d{1,2})?)\s*zł/i.exec(s || ''); return m ? parseFloat(m[1].replace(/[ \u00a0]/g, '').replace(',', '.')) : null; };
const money = v => v.toFixed(2).replace('.', ',') + ' zł';
const clock = iso => { const d = new Date(iso), t = d.toLocaleTimeString('pl-PL', { hour: '2-digit', minute: '2-digit' }); return d.toDateString() === new Date().toDateString() ? 'o ' + t : fmtShort(iso) + ' ' + t; };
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
const promoLine = (r, today, grouped, skip) => {
  const until = r.ends === today ? 'tylko dziś' : r.why && r.ends ? 'do ' + dm(r.ends) : null;
  const shop = [grouped ? null : r.shop || 'gazetka', r.notes, r.deal, until].filter(Boolean).join(', ');
  const add = el('button', { class: 'ui-add-btn', type: 'button', 'aria-label': 'Dodaj do listy zakupów: ' + r.name, title: 'Dodaj do listy zakupów' }, icon('plus'));
  add.addEventListener('click', async () => {
    add.disabled = true;
    try {
      await listAdd({ name: r.name, shop: r.shop, price: r.price, old_price: r.old_price, note: [r.deal, r.notes].filter(Boolean).join(', '), ends: r.ends });
      add.classList.add('done'); add.replaceChildren(icon('check'));
    } catch (e) { add.disabled = false; toast(e.message, true); }
  });
  if (r.listed) { add.disabled = true; add.classList.add('done'); add.replaceChildren(icon('check')); add.title = 'Już na liście'; }
  const row = el('div', { class: 'ui-row' },
    el('div', { class: 'ui-main' }, el('b', { text: r.name }), el('small', { text: shop }),
      r.why ? el('small', { class: 'ui-mine', text: r.why }) : null,
      skip ? el('button', { class: 'ui-skip', type: 'button', text: 'Nie interesuje mnie', onclick: async () => {
        try { await api('promo_skip', { names: [r.name], skip: true }); row.hidden = true; toast('Nie pokażę więcej: ' + r.name); } catch (e) { toast(e.message, true); }
      } }) : null,
      r.mine ? el('small', { class: 'ui-mine', text: 'Twój produkt' }) : null, r.check ? el('small', { class: 'ui-warn', text: 'Sprawdź cenę: ' + r.check }) : null),
    el('div', { class: 'ui-price' }, el('b', { text: r.price }), r.old_price ? el('s', { text: r.old_price }) : null),
    add);
  return row;
};

/* Grupy tematyczne w kolejności z „Więcej”. W grupie pierwsze są wiersze z początku listy, reszta pod przyciskiem. */
const byCat = (cats, items, limit) => cats.flatMap(c => {
  const own = items.filter(x => x.cat === c.id);
  if (!own.length) return [];
  const rest = limit(own);
  rest.forEach(x => { x.line.hidden = true; });
  const more = rest.length ? el('button', { class: 'ui-more ui-catmore', type: 'button', text: 'Pokaż więcej: ' + c.name + ' (' + rest.length + ')' }) : null;
  if (more) more.addEventListener('click', () => { rest.forEach(x => { x.line.hidden = false; }); more.remove(); });
  return [el('div', { class: 'ui-subhead', text: c.name }), ...own.map(x => x.line), more].filter(Boolean);
});

/* Warto dodać do listy: sklep, w nim grupy tematyczne; w grupie najpierw Twoje (3), potem podpowiedzi (2) */
const worthSection = (d) => {
  if (!d.worth) return null;
  const shop = g => {
    const items = [
      ...g.mine.map(r => ({ cat: r.cat, mine: true, line: promoLine(r, d.today, true) })),
      ...g.suggest.map(r => ({ cat: r.cat, line: promoLine({ ...r, why: 'Może Ci się spodobać. ' + r.why }, d.today, true, true) })),
    ];
    const rows = byCat(d.cats, items, own => [...own.filter(x => x.mine).slice(3), ...own.filter(x => !x.mine).slice(2)]);
    return el('div', { class: 'ui-shop' }, el('h3', {}, g.shop), box(...rows));
  };
  const p = d.profile;
  const line = (title, list) => list.length ? el('p', {}, el('b', { text: title + ': ' }), list.join(', ')) : null;
  const about = el('details', { class: 'ui-profile' }, el('summary', { text: 'Twój profil zakupowy' }),
    el('p', { text: 'Z paragonów: ' + p.receipts + ', produktów: ' + p.products + '. Im częściej coś kupujesz, tym wyżej. Profil uczy się z kolejnych paragonów, listy zakupów i przycisku „Nie interesuje mnie”.' }),
    line('Najczęściej', p.top.map(x => x.name + ' (' + x.n + ')')), line('Rodzaje', p.types), line('Marki', p.brands), line('Grupy', p.cats));
  const sec = section('Warto dodać do listy', moreLink('#/dziskat', 'Kategorie'),
    d.worth.length ? el('div', { class: 'ui-shops' }, ...d.worth.map(shop)) : box(none('Nic z Twoich produktów nie jest teraz w promocji.')));
  sec.append(about);
  return sec;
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
    if (d.cats) return el('div', { class: 'ui-shop' }, el('h3', {}, g.shop, el('span', { text: String(g.total) })),
      box(...byCat(d.cats, g.rows.map(r => ({ cat: r.cat, line: promoLine(r, d.today, true) })), own => own.slice(3))));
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
      el('div', { class: 'ui-col' }, worthSection(d), ending, drops),
      el('div', { class: 'ui-col ui-side' }, addForm(() => { if (here() === 'dzis') viewToday().catch(e => toast(e.message, true)); }), decide)));
}

/* ---------- Lista zakupów ---------- */
async function viewList() {
  view.replaceChildren(el('div', { class: 'skel' }));
  let { items, todoist } = await api('list_get');
  if (here() !== 'lista') return;
  const holder = el('div', { class: 'ui-col' });

  const change = async (a, body) => {
    try {
      const r = await api(a, { method: 'POST', body });
      items = r.items; draw();
      if (r.sync) { syncText('zapisuję w Todoist…'); listSync(); }
    } catch (e) { toast(e.message, true); draw(); }
  };

  /* stan połączenia z Todoist nad listą */
  const syncInfo = el('small', {});
  const syncText = text => { syncInfo.className = ''; syncInfo.textContent = text; };
  const syncBar = el('div', { class: 'ui-box ui-sync' });
  const syncDraw = () => {
    syncBar.hidden = !todoist.on;
    if (!todoist.on) return;
    syncInfo.className = todoist.msg ? 'ui-warn' : '';
    syncInfo.textContent = todoist.msg || (todoist.last ? 'zsynchronizowano ' + clock(todoist.last) : 'jeszcze nie zsynchronizowano');
    syncBar.replaceChildren(el('div', { class: 'ui-main' }, el('b', { text: 'Todoist: ' + todoist.label }), syncInfo),
      todoist.msg ? el('a', { class: 'btn sm ghost', href: '#/integracje', text: 'Integracje' }) : '',
      el('button', { class: 'btn sm ghost', type: 'button', text: 'Synchronizuj', onclick: () => { syncText('synchronizuję…'); listSync(0); } }));
  };
  const alive = () => here() === 'lista' && holder.isConnected;
  const onSync = e => {
    if (!alive()) { stop(); return; }
    if (e.detail.error) { syncInfo.className = 'ui-warn'; syncInfo.textContent = e.detail.error; return; }
    items = e.detail.items; todoist = e.detail.todoist;
    syncDraw(); draw();
  };
  const onShow = () => { if (!alive()) stop(); else if (!document.hidden && todoist.on) listSync(0); };
  const stop = () => { window.removeEventListener('okz-list', onSync); document.removeEventListener('visibilitychange', onShow); };
  const row = x => {
    const cb = el('input', { type: 'checkbox', 'aria-label': 'Kupione: ' + x.name });
    cb.checked = !!x.done;
    cb.addEventListener('change', () => change('list_done', { id: x.id, done: cb.checked }));
    const late = x.ends && x.ends < S.today;
    return el('div', { class: 'ui-row ui-item' + (x.done ? ' done' : '') },
      el('label', { class: 'ui-check' }, cb),
      el('div', { class: 'ui-main' }, el('b', { text: x.name }), x.note ? el('small', { text: x.note }) : null,
        x.ends ? el('small', { class: late ? 'ui-warn' : '', text: late ? 'promocja skończyła się ' + dm(x.ends) : 'do ' + dm(x.ends) }) : null,
        ...(x.more || []).map(o => el('small', { class: 'ui-also', text: 'także ' + [o.shop, o.price && o.size ? o.price + ' (' + o.size + ')' : o.price, o.note, o.ends ? 'do ' + dm(o.ends) : null].filter(Boolean).join(', ') }))),
      el('div', { class: 'ui-price' }, x.price ? el('b', { text: x.price }) : null, x.old_price ? el('s', { text: x.old_price }) : null),
      el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń z listy: ' + x.name, title: 'Usuń', onclick: () => change('list_remove', { id: x.id }) }, icon('trash')));
  };
  const share = async () => {
    const open = items.filter(x => !x.done);
    const text = open.map((x, i) => (x.rec && (!i || open[i - 1].rec?.id !== x.rec.id) ? x.rec.title + ':\n' : (!x.rec && i && open[i - 1].rec ? '\nPozostałe:\n' : ''))
      + '- ' + [x.name, x.shop, x.price].filter(Boolean).join(', ')).join('\n');
    if (!text) { toast('Lista jest pusta'); return; }
    try {
      if (navigator.share) await navigator.share({ title: 'Lista zakupów', text });
      else { await navigator.clipboard.writeText(text); toast('Skopiowano listę'); }
    } catch (e) { if (e.name !== 'AbortError') toast('Nie udało się udostępnić', true); }
  };
  /* serwer oddaje pozycje ułożone wg grup towarowych; nagłówek grupy tylko, gdy w sklepie jest ich kilka */
  const byGroup = list => {
    const many = new Set(list.map(x => x.group)).size > 1;
    return list.flatMap((x, i) => [many && (!i || list[i - 1].group !== x.group) ? el('div', { class: 'ui-group', text: x.group }) : null, row(x)]).filter(Boolean);
  };
  /* pole „Dodaj” jest stałe: odświeżenie po synchronizacji nie kasuje wpisywanej nazwy */
  const adder = addForm(async () => { items = (await api('list_get')).items; draw(); });
  function draw() {
    const typing = adder.contains(document.activeElement) ? document.activeElement : null;
    const plain = items.filter(x => !x.rec);
    const recipes = [...new Map(items.filter(x => x.rec).map(x => [x.rec.id, x.rec])).values()];
    const recipe = r => section(r.title, el('span', { class: 'ui-rec-act' },
      r.url ? el('a', { class: 'ui-list-link', href: safeHref(r.url), target: '_blank', rel: 'noopener noreferrer', text: 'przepis' }) : '',
      el('button', { class: 'btn sm ghost', type: 'button', text: 'Usuń przepis', onclick: () => change('list_remove', { rec: r.id }) })),
      box(...byGroup(items.filter(x => x.rec && x.rec.id === r.id))));
    const shops = [...new Set(plain.map(x => x.shop || ''))].sort((a, b) => (a === '') - (b === '') || a.localeCompare(b, 'pl'));
    let now = 0, before = 0;
    items.forEach(x => { const p = num(x.price); if (p == null) return; const o = num(x.old_price); now += p; before += o && o > p ? o : p; });
    const done = items.filter(x => x.done).length;
    holder.replaceChildren(...[
      ...recipes.map(recipe),
      ...shops.map(s => section(s || 'Bez sklepu', null, box(...byGroup(plain.filter(x => (x.shop || '') === s))))),
      items.length ? null : box(none('Lista jest pusta. Dodaj pozycje z gazetek albo wpisz nazwę poniżej.')),
      adder,
      now ? el('div', { class: 'ui-box ui-sum' }, el('div', {}, el('span', { text: 'Razem, po 1 szt.' }), el('b', { text: money(now) })),
        before > now ? el('small', { text: 'Bez promocji ' + money(before) + ', oszczędzasz ' + money(before - now) }) : null) : null,
      done ? el('button', { class: 'btn ghost', type: 'button', text: 'Usuń kupione (' + done + ')', onclick: () => change('list_clear', {}) }) : null,
    ].filter(Boolean));
    if (typing) typing.focus();
  }
  draw(); syncDraw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Lista zakupów', null, el('a', { class: 'btn ghost', href: '#/gazetki', text: 'Gazetki' }), el('button', { class: 'btn', type: 'button', text: 'Udostępnij', onclick: share })),
    syncBar, holder));
  if (todoist.on) {
    window.addEventListener('okz-list', onSync);
    document.addEventListener('visibilitychange', onShow);
    syncText('synchronizuję…'); listSync(0);
  }
}

/* ---------- Integracje ---------- */
async function viewIntegrations() {
  view.replaceChildren(el('div', { class: 'skel' }));
  let st = await api('td_state');
  if (here() !== 'integracje') return;
  let lists = null, listErr = '', edit = false;
  const card = el('div', { class: 'ui-box ui-int' });
  const post = (a, body = {}) => api(a, { method: 'POST', body });
  const run = async (btn, busy, fn) => {
    const old = btn.textContent;
    btn.disabled = true; btn.textContent = busy;
    try { await fn(); } catch (e) { toast(e.message, true); }
    if (btn.isConnected) { btn.disabled = false; btn.textContent = old; }
  };
  const loadLists = async () => {
    try { lists = (await api('td_lists')).lists; listErr = ''; } catch (e) { listErr = e.message; }
    if (card.isConnected) draw();
  };

  const tokenForm = () => {
    const input = el('input', { type: 'password', maxlength: '300', autocomplete: 'off', spellcheck: 'false', placeholder: 'Wklej token API', id: 'tdToken' });
    const btn = el('button', { class: 'btn primary', type: 'submit', text: 'Sprawdź i zapisz' });
    const form = el('form', { class: 'ui-add', novalidate: true }, input, btn, st.has_token ? el('button', { class: 'btn ghost', type: 'button', text: 'Anuluj', onclick: () => { edit = false; draw(); } }) : '');
    form.addEventListener('submit', e => {
      e.preventDefault();
      const token = input.value.trim();
      if (!token) { input.focus(); return; }
      run(btn, 'Sprawdzam…', async () => {
        const r = await post('td_token', { token });
        lists = r.lists; listErr = ''; st = r.todoist; edit = false;
        toast('Token działa i jest zapisany'); draw();
      });
    });
    return el('div', { class: 'ui-int-part' }, el('label', { for: 'tdToken', text: 'Token API' }), form,
      el('small', {}, 'Skopiujesz go w Todoist: Ustawienia, Integracje, zakładka „Dla deweloperów” (Developer). ',
        el('a', { href: 'https://app.todoist.com/app/settings/integrations/developer', target: '_blank', rel: 'noopener noreferrer', text: 'Otwórz tę stronę' }),
        '. Token zostaje na serwerze i nie jest później pokazywany.'));
  };

  const listForm = () => {
    if (listErr) return el('div', { class: 'ui-int-part' }, el('small', { class: 'ui-warn', text: listErr }), el('button', { class: 'btn sm', type: 'button', text: 'Spróbuj ponownie', onclick: loadLists }));
    if (!lists) return el('div', { class: 'ui-int-part' }, el('small', { text: 'Pobieram listy z Todoist…' }));
    const guess = lists.find(l => /zakup|shopping|grocer/i.test(l.name));
    const select = el('select', { id: 'tdList' }, el('option', { value: '', text: 'Wybierz listę' }), ...lists.map(l => el('option', { value: l.id, text: l.name })));
    const start = lists.some(l => l.id === st.list) ? st.list : !st.on && guess ? guess.id : '';
    select.value = start;
    const info = el('small', { role: 'status' });
    const btn = el('button', { class: 'btn primary', type: 'button', text: st.on ? 'Zmień listę' : 'Połącz' });
    let no = 0;
    const check = async () => {
      const list = select.value, my = ++no;
      btn.disabled = true; info.textContent = '';
      if (!list || (st.on && list === st.list)) return;
      info.textContent = 'Sprawdzam…';
      try {
        const p = await post('td_preview', { list });
        if (my !== no) return;
        info.textContent = 'Po połączeniu: z Todoist przyjdzie ' + p.in + ', do Todoist trafi ' + p.out + (p.same ? ', wspólnych już jest ' + p.same : '') + '.'
          + (st.on ? ' Zadania z obecnej listy zostaną w Todoist, a tutaj znikną te, które tam wpisano.' : '');
        btn.disabled = false;
      } catch (e) { if (my === no) info.textContent = e.message; }
    };
    select.addEventListener('change', check);
    btn.addEventListener('click', () => run(btn, 'Łączę…', async () => {
      st = (await post('td_select', { list: select.value })).todoist;
      if (st.msg) toast(st.msg, true); else toast('Połączono z listą: ' + st.label);
      draw();
    }));
    check();
    return el('div', { class: 'ui-int-part' }, el('label', { for: 'tdList', text: 'Lista zakupów w Todoist' }), el('div', { class: 'ui-add' }, select, btn), info);
  };

  function draw() {
    const status = !st.has_token ? 'niepołączone' : !st.on ? 'token zapisany, wybierz listę' : 'połączone z listą: ' + st.label;
    const off = el('button', { class: 'btn sm ghost', type: 'button', text: 'Rozłącz' });
    off.addEventListener('click', () => {
      if (!off.classList.contains('danger-confirm')) { off.classList.add('danger-confirm'); off.textContent = 'Na pewno rozłączyć?'; return; }
      run(off, 'Rozłączam…', async () => { st = (await post('td_off')).todoist; lists = null; edit = false; toast('Rozłączono. Zadania w Todoist zostały bez zmian.'); draw(); });
    });
    card.replaceChildren(...[
      el('div', { class: 'ui-int-part' }, el('b', { text: 'Todoist' }), el('small', { class: st.on && !st.msg ? 'ui-good' : '', text: status }),
        st.msg ? el('small', { class: 'ui-warn', text: st.msg }) : null, st.on && st.last ? el('small', { text: 'ostatnia synchronizacja: ' + clock(st.last) }) : null),
      !st.has_token || edit ? tokenForm() : null,
      st.has_token && !edit ? listForm() : null,
      st.has_token && !edit ? el('div', { class: 'ui-int-part ui-int-row' },
        st.url ? el('a', { class: 'btn sm', href: st.url, target: '_blank', rel: 'noopener noreferrer', text: 'Otwórz w Todoist' }) : null,
        el('button', { class: 'btn sm ghost', type: 'button', text: 'Zmień token', onclick: () => { edit = true; draw(); } }), off) : null,
    ].filter(Boolean));
  }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' }, head('Integracje', 'Połączenia z innymi usługami. Każde konto ma własne.'), card,
    el('p', { class: 'sub ui-int-note', text: 'Dodanie, odhaczenie i usunięcie działa w obie strony. Zmiany ze strony trafiają do Todoist od razu, zmiany z Todoist widać po otwarciu listy zakupów, a w tle co 15 minut. Sklep, cena i data końca promocji są w opisie zadania i zmieniają się razem z gazetkami; opisu poprawionego ręcznie w Todoist program nie rusza. Zadania ze strony są ułożone wg sklepu i grupy towarowej. Zadanie wpisane w Todoist, a usunięte tutaj, zostaje tam odhaczone, więc można je przywrócić.' })));
  if (st.has_token) loadLists();
}

/* ---------- Więcej ---------- */
async function viewMore() {
  const link = (href, title, sub) => el('a', { class: 'ui-row', href }, el('div', { class: 'ui-main' }, el('b', { text: title }), sub ? el('small', { text: sub }) : null), icon('next'));
  const act = (title, sub, onclick) => el('button', { class: 'ui-row', type: 'button', onclick }, el('div', { class: 'ui-main' }, el('b', { text: title }), sub ? el('small', { text: sub }) : null), icon('next'));
  const ai = document.getElementById('aiMode');
  const rows = [];
  if (OWNER) rows.push(
    link('#/youtube', 'YouTube', 'Filmy z okazjami: streszczenia, produkty, ceny'),
    link('#/rzeczy', 'Moje rzeczy', 'Spis sprzętu i gadżetów oraz profil zainteresowań'),
    link('#/archiwum', 'Archiwum cen', 'Historia cen z ofert i gazetek'),
    link('#/kategorie?notatki', 'Do decyzji', 'Nazwy, duplikaty i połączenie z iPhonem'),
    link('#/kategorie', 'Kategorie i ustawienia', 'Kategorie, strony do przeszukiwania, raporty, zdjęcia'),
    link('#/marki', 'Marki własne marketów', 'Nazwy marek, po których program rozpoznaje produkty'),
    link('#/dziskat', 'Kategorie na „Dziś”', 'Grupy produktów na ekranie „Dziś” i ich kolejność'),
    link('#/nieciekawe', 'Nie interesuje mnie', 'Ukryte okazje: przywracanie i „nie proponuj więcej”'),
    link('#/pomijane', 'Pomijane kategorie', 'Produkty z gazetek odznaczone przy imporcie, np. karma dla zwierząt'),
    ai ? act('AI', ai.textContent, () => ai.click()) : null,
    link('users.php', 'Użytkownicy'));
  if (LIMITED) rows.push(link('#/kategorie', 'Kategorie'));
  if (!GUEST) rows.push(link('#/integracje', 'Integracje', 'Todoist: token i lista zakupów'));
  rows.push(
    act('Motyw', document.documentElement.getAttribute('data-theme') === 'dark' ? 'ciemny' : 'jasny', () => { document.getElementById('theme').click(); viewMore(); }),
    act('Wyloguj', (document.querySelector('.who') || {}).textContent, () => document.querySelector('.logout').submit()));
  view.replaceChildren(el('div', { class: 'ui-narrow' }, head('Więcej'), box(...rows.filter(Boolean))));
}

/* ---------- Okazje oznaczone „nie interesuje mnie” ---------- */
async function viewNoInterest() {
  if (here() !== 'nieciekawe') return;
  view.replaceChildren(el('div', { class: 'skel' }));
  let data;
  try { data = await api('noint'); } catch (e) { view.replaceChildren(el('div', { class: 'ui-narrow' }, none(e.message))); return; }
  if (here() !== 'nieciekawe') return;
  const holder = el('div', { class: 'ui-col' });
  const change = async (a, body, done) => {
    try { data = await api(a, { method: 'POST', body }); toast(done); draw(); }
    catch (e) { toast(e.message, true); }
  };
  const row = x => {
    const what = x.type || 'podobne nazwy';
    const never = el('input', { type: 'checkbox', 'aria-label': 'Nie proponuj tego więcej: ' + x.title });
    never.checked = x.never;
    never.addEventListener('change', () => change('noint_never', { id: x.id, never: never.checked },
      never.checked ? 'Nie będę proponować: ' + what : 'Zdjęto blokadę'));
    const state = x.never ? 'zablokowane na stałe' : x.days_left ? 'rzadziej jeszcze przez ' + x.days_left + ' ' + plural(x.days_left, 'dzień', 'dni', 'dni') : 'podobne pokazują się już normalnie';
    return el('div', { class: 'ui-row noint-row' },
      el('div', { class: 'ui-main' },
        x.url ? el('a', { href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer' }, el('b', { text: x.title })) : el('b', { text: x.title }),
        el('small', { text: [x.price, x.shop, 'oznaczone ' + fmtShort(x.t)].filter(Boolean).join(', ') }),
        el('small', { text: 'Rodzaj: ' + what + ' · ' + state }),
        el('label', { class: 'noint-never' }, never, ' Nie proponuj tego więcej')),
      el('button', { class: 'btn sm ghost', type: 'button', text: 'Przywróć', onclick: () => change('noint_remove', { id: x.id }, 'Przywrócono') }));
  };
  function draw() {
    holder.replaceChildren(data.items.length ? box(...data.items.map(row)) : box(none('Nic tu nie ma. Ofertę ukryjesz ikoną przekreślonego oka na karcie w Okazjach.')));
  }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Nie interesuje mnie', 'Ukryte okazje. Przez ' + data.days + ' dni podobne pokazują się o połowę rzadziej (po kilku oznaczeniach co czwarta). „Nie proponuj tego więcej” wycina cały rodzaj na stałe.'),
    holder));
}

/* ---------- Kategorie na „Dziś” ---------- */
async function viewDayCats() {
  if (here() !== 'dziskat') return;
  let data;
  try { data = await api('daycats'); } catch (e) { view.replaceChildren(el('div', { class: 'ui-narrow' }, none(e.message))); return; }
  const holder = el('div', { class: 'ui-col' });
  let busy = false;
  const change = async (a, body, done) => {
    if (busy) return;
    busy = true;
    try { data = await api(a, { method: 'POST', body }); if (done) done(); }
    catch (e) { toast(e.message, true); }
    busy = false;
    draw();
  };
  const save = list => change('daycat_order', { order: list.map(c => c.id), off: list.filter(c => !c.on).map(c => c.id) });
  const move = (i, by) => { const list = data.cats.slice(); const [c] = list.splice(i, 1); list.splice(i + by, 0, c); save(list); };
  const row = (c, i) => {
    const on = el('input', { type: 'checkbox', 'aria-label': 'Pokazuj grupę: ' + c.name });
    on.checked = c.on;
    on.addEventListener('change', () => save(data.cats.map(x => x.id === c.id ? { ...x, on: on.checked } : x)));
    const arrow = (by, sign, label) => el('button', { class: 'icon-btn', type: 'button', text: sign, 'aria-label': label + ': ' + c.name, title: label,
      disabled: i + by < 0 || i + by >= data.cats.length, onclick: () => move(i, by) });
    return el('div', { class: 'ui-row' }, on,
      el('div', { class: 'ui-main' }, el('b', { text: (i + 1) + '. ' + c.name }), c.words ? el('small', { text: 'Własna: ' + c.words.join(', ') }) : (c.on ? null : el('small', { text: 'w „Pozostałych”' }))),
      arrow(-1, '↑', 'Wyżej'), arrow(1, '↓', 'Niżej'),
      c.words ? el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń kategorię: ' + c.name, title: 'Usuń', onclick: () => {
        if (confirm('Usunąć kategorię „' + c.name + '”?')) change('daycat_remove', { id: c.id });
      } }, icon('trash')) : null);
  };
  const name = el('input', { type: 'text', maxlength: '40', placeholder: 'Nazwa, np. Kawa', 'aria-label': 'Nazwa własnej kategorii' });
  const words = el('textarea', { rows: '2', maxlength: '2000', placeholder: 'Słowa po przecinku, np. kawa, espresso', 'aria-label': 'Słowa, po których program rozpoznaje kategorię' });
  const form = el('form', { class: 'ui-brand-add', novalidate: true }, name, words, el('div', { class: 'ui-tools' }, el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj własną kategorię')));
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!name.value.trim()) { name.focus(); return; }
    change('daycat_add', { name: name.value.trim(), words: words.value }, () => { toast('Dodano: ' + name.value.trim()); name.value = ''; words.value = ''; });
  });
  function draw() { holder.replaceChildren(box(...data.cats.map(row))); }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Kategorie na „Dziś”', 'Od góry najważniejsze. Odznaczone grupy trafiają do „Pozostałych” na końcu.'),
    holder, form));
}

/* ---------- Pomijane kategorie ---------- */
async function viewSkipCats() {
  if (here() !== 'pomijane') return;
  let data;
  try { data = await api('skipcats'); } catch (e) { view.replaceChildren(el('div', { class: 'ui-narrow' }, none(e.message))); return; }
  let editing = '';
  const holder = el('div', { class: 'ui-col' });
  const change = async (a, body, done) => {
    try { data = await api(a, { method: 'POST', body }); if (done) done(); draw(); }
    catch (e) { toast(e.message, true); }
  };
  const name = el('input', { type: 'text', maxlength: '60', placeholder: 'Nazwa, np. Karma dla zwierząt', 'aria-label': 'Nazwa kategorii' });
  const words = el('textarea', { rows: '3', maxlength: '3000', placeholder: 'Słowa po przecinku, np. karma, dla kota, dla psa, whiskas', 'aria-label': 'Słowa, po których program rozpoznaje kategorię' });
  const save = el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj kategorię');
  const cancel = el('button', { class: 'btn ghost', type: 'button', text: 'Anuluj', hidden: true });
  const reset = () => { editing = ''; name.value = ''; words.value = ''; save.replaceChildren(icon('plus'), 'Dodaj kategorię'); cancel.hidden = true; };
  cancel.addEventListener('click', reset);
  const form = el('form', { class: 'ui-brand-add', novalidate: true }, name, words, el('div', { class: 'ui-tools' }, save, cancel));
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!name.value.trim()) { name.focus(); return; }
    const n = name.value.trim();
    change('skipcat_save', { id: editing, name: n, words: words.value }, () => { toast('Zapisano: ' + n); reset(); });
  });
  const row = c => {
    const on = el('input', { type: 'checkbox', 'aria-label': 'Pomijaj: ' + c.name });
    on.checked = c.on;
    on.addEventListener('change', () => change('skipcat_toggle', { id: c.id, on: on.checked }));
    return el('div', { class: 'ui-row' }, on,
      el('div', { class: 'ui-main' }, el('b', { text: c.name }), el('small', { text: (c.on ? '' : 'wyłączona · ') + c.words.join(', ') })),
      el('button', { class: 'btn sm ghost', type: 'button', text: 'Edytuj', onclick: () => {
        editing = c.id; name.value = c.name; words.value = c.words.join(', ');
        save.replaceChildren(icon('check'), 'Zapisz zmiany'); cancel.hidden = false; name.focus();
      } }),
      el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń kategorię: ' + c.name, title: 'Usuń', onclick: () => {
        if (confirm('Usunąć kategorię „' + c.name + '”?')) change('skipcat_remove', { id: c.id }, () => { if (editing === c.id) reset(); toast('Usunięto: ' + c.name); });
      } }, icon('trash')));
  };
  function draw() {
    holder.replaceChildren(data.cats.length ? box(...data.cats.map(row)) : box(none('Brak kategorii. Dodaj pierwszą powyżej.')));
  }
  draw();
  view.replaceChildren(el('div', { class: 'ui-narrow' },
    head('Pomijane kategorie', 'Pozycje z tych kategorii są odznaczone na starcie w tabeli importu PDF. Słowo pasuje do początku słowa w nazwie, bez względu na ogonki.'),
    form, holder));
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
if (!GUEST) { O.routes.lista = viewList; O.routes.integracje = viewIntegrations; O.routes.szukaj = viewSearch; }
if (OWNER) { O.routes.dzis = viewToday; O.routes.marki = viewBrands; O.routes.pomijane = viewSkipCats; O.routes.nieciekawe = viewNoInterest; O.routes.dziskat = viewDayCats; }

const top = document.getElementById('topSearch');
if (top) top.addEventListener('submit', e => {
  e.preventDefault();
  pendingQuery = top.elements.q.value;
  top.elements.q.value = '';
  if (here() === 'szukaj') O.route(); else location.hash = '#/szukaj';
});

if (O.routes[here()] && ['dzis', 'lista', 'wiecej', 'szukaj', 'marki', 'integracje', 'pomijane', 'dziskat', 'nieciekawe'].includes(here())) O.route();
})();
