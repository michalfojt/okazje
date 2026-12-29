(() => {
'use strict';

const CSRF = document.querySelector('meta[name=csrf]').content;
const $ = (s, r = document) => r.querySelector(s);
const view = $('#view');
const LIMITED = document.body.hasAttribute('data-limited');
const GUEST = document.body.hasAttribute('data-guest'); // tylko odczyt: Oferty i Gazetki
const HOME = LIMITED ? 'gazetki' : 'oferty';

/* ---------- ikony (statyczne ścieżki, lucide) ---------- */
const ICON = {
  heart: '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
  moon: '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
  sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
  search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
  ext: '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
  trash: '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
  edit: '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  news: '<path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2M18 14h-8M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/>',
  eyeoff: '<path d="M9.9 4.24A9.1 9.1 0 0 1 12 4c7 0 10 8 10 8a13 13 0 0 1-1.67 2.68M6.61 6.61A13.5 13.5 0 0 0 2 12s3 8 10 8a9.7 9.7 0 0 0 5.39-1.61M14.12 14.12a3 3 0 1 1-4.24-4.24M2 2l20 20"/>',
};
function icon(n, cls = '') {
  const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  s.setAttribute('viewBox', '0 0 24 24');
  s.setAttribute('class', ('i ' + cls).trim());
  s.setAttribute('aria-hidden', 'true');
  s.innerHTML = ICON[n];
  return s;
}

/* ---------- DOM ---------- */
function el(tag, props = {}, ...kids) {
  const n = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (v == null || v === false) continue;
    if (k === 'class') n.className = v;
    else if (k === 'text') n.textContent = v;
    else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
    else n.setAttribute(k, v === true ? '' : v);
  }
  for (const c of kids.flat()) if (c != null && c !== false) n.append(c.nodeType ? c : document.createTextNode(String(c)));
  return n;
}

function toast(msg, err = false) {
  const t = el('div', { class: 'toast' + (err ? ' err' : ''), text: msg });
  $('#toasts').append(t);
  setTimeout(() => t.remove(), err ? 5000 : 2600);
}

async function api(a, { method = 'GET', body, params } = {}) {
  const q = new URLSearchParams({ a, ...(params || {}) });
  const r = await fetch('api.php?' + q, {
    method, credentials: 'same-origin',
    headers: { 'X-CSRF': CSRF, ...(body ? { 'Content-Type': 'application/json' } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  let j = {};
  try { j = await r.json(); } catch (e) { /* pusta odpowiedź */ }
  if (r.status === 401) { location.reload(); throw new Error('Sesja wygasła'); }
  if (!r.ok) throw new Error(j.error || 'Błąd serwera');
  return j;
}

/* ---------- stan ---------- */
const S = {
  runs: [], cats: [], fav: new Set(), today: '', retention: 14,
  off: { run: 'recent', cat: '', q: '', sort: 'new', list: [], meta: null },
  fv: { cat: '', q: '', sort: 'added', list: [] },
  na: { sel: new Set() }, // filtry listy „notatki iPhone” w Kategoriach
};
const catName = k => (S.cats.find(c => c.key === k) || {}).name || 'Inne';

async function loadState() {
  const st = await api('state');
  S.runs = st.runs; S.cats = st.categories; S.fav = new Set(st.fav_ids);
  S.today = st.today; S.retention = st.retention;
  updateFavCount();
}
function updateFavCount() {
  const n = $('#nFav');
  if (!n) return;
  n.textContent = S.fav.size;
  n.hidden = S.fav.size === 0;
}

/* ---------- zakładki ekranu i lista zakupów ---------- */
function segLinks(items, on) {
  return el('div', { class: 'seg', role: 'group', 'aria-label': 'Widok' },
    // adres bywa ten sam (np. po wyborze dnia nadal #/oferty), a wtedy przeglądarka nie zgłasza zmiany: odświeżamy sami
    ...items.map(([key, text, hash]) => el('a', { href: hash, class: key === on ? 'on' : '', 'aria-current': key === on ? 'page' : null, text,
      onclick: () => { if (location.hash === hash) route(); } })));
}
const dealTabs = on => segLinks([['recent', 'Nowe', '#/oferty'], ['all', S.retention + ' dni', '#/oferty?dni'], ['wraca', 'W dobrej cenie', '#/oferty?wraca'], ['wybrane', 'Wybrane', '#/wybrane']], on);
const trackTabs = on => segLinks([['produkty', 'Moje produkty', '#/produkty'], ['notatki', 'Z iPhone’a', '#/notatki'], ['chce', 'Chcę to mieć', '#/rzeczy?chce']], on);
async function listAdd(item) {
  const r = await api('list_add', { method: 'POST', body: item });
  toast(r.existed ? 'Już jest na liście: ' + item.name : 'Dodano do listy: ' + item.name);
  if (r.sync) listSync();
}
/* wysłanie zmian do Todoist chwilę po ostatniej z nich; wynik odbiera ekran listy (zdarzenie okz-list) */
let syncTimer = 0, syncing = false, syncAgain = false;
function listSync(wait = 700) {
  clearTimeout(syncTimer);
  syncTimer = setTimeout(async () => {
    if (syncing) { syncAgain = true; return; }
    syncing = true;
    let detail;
    try { detail = await api('td_sync', { method: 'POST', body: {} }); } catch (e) { detail = { error: e.message }; }
    syncing = false;
    if (syncAgain) { syncAgain = false; listSync(0); return; }
    window.dispatchEvent(new CustomEvent('okz-list', { detail }));
  }, wait);
}

/* ---------- daty ---------- */
const WD = ['niedz.', 'pon.', 'wt.', 'śr.', 'czw.', 'pt.', 'sob.'];
function dayParts(day) {
  const [y, m, d] = day.split('-').map(Number);
  return { y, m, d, wd: WD[new Date(Date.UTC(y, m - 1, d)).getUTCDay()] };
}
function dayDiff(a, b) {
  const t = s => { const p = dayParts(s); return Date.UTC(p.y, p.m - 1, p.d); };
  return Math.round((t(a) - t(b)) / 86400000);
}
function dayLabel(day) {
  const diff = dayDiff(S.today, day);
  const p = dayParts(day);
  const dm = String(p.d).padStart(2, '0') + '.' + String(p.m).padStart(2, '0');
  if (diff === 0) return { top: 'Dziś', sub: dm };
  if (diff === 1) return { top: 'Wczoraj', sub: dm };
  return { top: p.wd + ' ' + dm, sub: '' };
}
function fmtIso(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleString('pl-PL', { timeZone: 'Europe/Warsaw', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
function fmtShort(iso) {
  return iso ? new Date(iso).toLocaleDateString('pl-PL', { timeZone: 'Europe/Warsaw', day: '2-digit', month: '2-digit' }) : '';
}
const safeHref = u => (/^https?:\/\//i.test(u) ? u : '#');

/* ---------- „gazeta”: opis techniczny rzeczy ---------- */
const canDesc = !GUEST && !LIMITED;
const descCache = new Map();
let descDlg = null, descOpen = null;
function descButton(o) {
  if (!canDesc) return null;
  return el('button', { class: 'icon-btn desc-btn', type: 'button', title: 'Opis: co to jest i jak działa', 'aria-label': 'Opis: ' + o.title, onclick: () => showDesc(o) }, icon('news'));
}
function descBody(o, d) {
  const block = (name, text) => (text ? [el('h3', { text: name }), el('p', { text })] : []);
  const list = (name, rows) => (rows && rows.length ? [el('h3', { text: name }), el('ul', {}, ...rows.map(t => el('li', { text: t })))] : []);
  return [el('p', { class: 'desc-lead', text: d.co }), ...block('Która wersja', d.wariant), ...block('Jak działa', d.jak),
    ...list('Funkcje i parametry', d.funkcje), ...list('Zalety', d.zalety), ...list('Na co uważać', d.minusy),
    el('p', { class: 'desc-src', text: 'Opis napisał model AI (' + d.model + ', ' + fmtShort(d.at) + '). ' + (d.page ? 'Korzystał ze strony oferty.' : 'Strony oferty nie udało się pobrać, więc to wiedza modelu i dane z karty.') + ' Przed zakupem sprawdź parametry u sprzedawcy.' }),
    el('button', { class: 'btn sm', type: 'button', text: 'Napisz od nowa', onclick: () => loadDesc(o, true) })];
}
async function loadDesc(o, force) {
  const body = descDlg.querySelector('.desc-body');
  const key = o.title;
  const live = () => descOpen === key;
  if (!force && descCache.has(key)) { body.replaceChildren(...descBody(o, descCache.get(key))); return; }
  body.replaceChildren(el('p', { class: 'desc-wait', text: 'Piszę opis, to może potrwać do minuty…' }));
  try {
    const r = await api('desc', { method: 'POST', body: { title: o.title, url: o.url, shop: o.shop || '', price: o.price || '', notes: o.notes || '', force } });
    descCache.set(key, r.desc);
    if (live()) body.replaceChildren(...descBody(o, r.desc));
  } catch (e) {
    if (live()) body.replaceChildren(el('p', { class: 'form-err', text: e.message }),
      el('button', { class: 'btn sm', type: 'button', text: 'Spróbuj ponownie', onclick: () => loadDesc(o, force) }));
  }
}
function showDesc(o) {
  if (!descDlg) {
    descDlg = el('dialog', { class: 'desc-dlg', 'aria-labelledby': 'desc-title' },
      el('div', { class: 'desc-head' }, el('h2', { id: 'desc-title' }), el('button', { class: 'btn sm', type: 'button', text: 'Zamknij', onclick: () => descDlg.close() })),
      el('div', { class: 'desc-body' }));
    descDlg.addEventListener('click', e => { if (e.target === descDlg) descDlg.close(); });
    descDlg.addEventListener('close', () => { descOpen = null; });
    window.addEventListener('hashchange', () => descDlg.close());
    document.body.append(descDlg);
  }
  descOpen = o.title;
  descDlg.querySelector('h2').textContent = o.title;
  descDlg.showModal();
  loadDesc(o, false);
}

/* ---------- karta oferty ---------- */
function discount(o) {
  if (o.price_num && o.original_num && o.original_num > o.price_num) return Math.round(100 * (1 - o.price_num / o.original_num));
  return 0;
}

/* zdjęcia produktów z filmów pobieramy po jednym */
let ytQueue = Promise.resolve();
function ytImage(media, o, ph) {
  const i = o.yt_img;
  o.yt_img = null;
  o.ytWait = o.ytWait || ytQueue.then(() => api('yt_img', { method: 'POST', body: { id: o.yt.id, i } })).catch(() => ({ image: null }));
  ytQueue = o.ytWait;
  o.ytWait.then(r => {
    if (r.image) { o.image = r.image; mountImage(media, o); }
    else ph.textContent = 'brak zdjęcia';
  });
}

/* zdjęcie albo miejsce na zdjęcie z przyciskiem „Znajdź zdjęcie" */
function mountImage(media, o) {
  media.querySelectorAll('img, .ph, .find-img, .via').forEach(n => n.remove());
  media.classList.remove('noimg');
  if (o.image) {
    const img = el('img', { src: o.image, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' });
    img.addEventListener('error', () => { img.remove(); o.image = null; mountImage(media, o); });
    media.prepend(img);
    if (o.image_via === 'search') media.append(el('span', { class: 'via', text: 'zdjęcie poglądowe', title: 'Znalezione w wyszukiwarce obrazów, może przedstawiać inny model' }));
    if (o.image_via === 'ai' && !GUEST && !LIMITED) {
      media.append(el('button', { class: 'via', type: 'button', text: 'złe zdjęcie?', title: 'Dobrane przez model AI z wyszukiwarki obrazów. Kliknij, żeby usunąć i szukać innego.', onclick: async () => {
        try { await api('img_reject', { method: 'POST', body: { id: o.id } }); o.image = null; o.image_via = null; mountImage(media, o); toast('Usunięto, poszukam innego'); }
        catch (e) { toast(e.message, true); }
      } }));
    }
    return;
  }
  media.classList.add('noimg');
  // produktu z filmu nie ma w bazie ofert: zdjęcie bierzemy tylko ze strony, do której prowadzi link
  if (GUEST || o.virtual) {
    const ph = el('span', { class: 'ph', text: 'brak zdjęcia' });
    media.prepend(ph);
    if (o.virtual && o.yt_img != null) { ph.textContent = 'szukam zdjęcia…'; ytImage(media, o, ph); }
    return;
  }
  const btn = el('button', { class: 'btn sm find-img', type: 'button', text: 'Znajdź zdjęcie' });
  btn.addEventListener('click', async () => {
    btn.disabled = true; btn.textContent = 'Szukam…';
    try {
      const r = await api('img_find', { method: 'POST', body: { id: o.id } });
      o.image = r.image + '?t=' + Date.now(); o.image_via = r.via;
      mountImage(media, o);
    } catch (e) {
      btn.disabled = false; btn.textContent = 'Znajdź zdjęcie';
      toast(e.message, true);
    }
  });
  media.prepend(el('span', { class: 'ph', text: 'brak zdjęcia' }), btn);
}

/* znaczek „z YouTube”: otwiera film w nowej karcie od chwili, w której mowa o produkcie */
function ytBadge(y) {
  const at = y.sec ? ' od ' + Math.floor(y.sec / 60) + ':' + String(y.sec % 60).padStart(2, '0') : '';
  return el('a', { class: 'yt-badge', href: 'https://www.youtube.com/watch?v=' + encodeURIComponent(y.id) + (y.sec ? '&t=' + y.sec + 's' : ''),
    target: '_blank', rel: 'noopener noreferrer', title: 'Zobacz w filmie' + at, 'aria-label': 'Zobacz w filmie na YouTube' + at });
}

function card(o, onUnfav, onHide) {
  const media = el('div', { class: 'media' });
  mountImage(media, o);

  const flags = el('div', { class: 'flags' });
  if (o.new) flags.append(el('span', { class: 'flag', text: 'nowa' }));
  if (o.confidence === 'low') flags.append(el('span', { class: 'flag warn', text: 'niepewna cena' }));
  const h = o.hist;
  if (h && h.state !== 'worse') flags.append(el('span', { class: 'flag back', text: h.state === 'best' ? 'wraca taniej' : 'wraca w najlepszej cenie' }));
  if (flags.children.length) media.append(flags);

  const fid = o.fav_id || o.id; // produkt z filmu zapisuje się pod samym skrótem linku
  const heart = el('button', { class: 'heart', type: 'button', 'aria-pressed': String(S.fav.has(fid)), 'aria-label': 'Chcę to mieć (dodaj do wybranych)', title: 'Chcę to mieć' }, icon('heart'));
  heart.addEventListener('click', async () => {
    const on = heart.getAttribute('aria-pressed') !== 'true';
    heart.setAttribute('aria-pressed', String(on));
    heart.classList.remove('pop'); void heart.offsetWidth; if (on) heart.classList.add('pop');
    on ? S.fav.add(fid) : S.fav.delete(fid);
    updateFavCount();
    try {
      await api('fav', { method: 'POST', body: { id: fid, on } });
      if (!on && onUnfav) onUnfav(o, art);
    } catch (e) {
      heart.setAttribute('aria-pressed', String(!on));
      on ? S.fav.delete(fid) : S.fav.add(fid);
      updateFavCount();
      toast(e.message, true);
    }
  });
  if (!GUEST) media.append(heart);

  const d = discount(o);
  const priceRow = el('div', { class: 'price-row' },
    el('span', { class: 'price', text: o.price || 'brak ceny' }),
    o.original_price ? el('span', { class: 'orig', text: o.original_price }) : null,
    d ? el('span', { class: 'off', text: '−' + d + '%' }) : null,
    o.promo_end ? el('span', { class: 'until', text: 'do ' + o.promo_end }) : null,
  );

  const notes = o.notes ? el('p', { class: 'notes', text: o.notes }) : null;
  const more = notes && o.notes.length > 130 ? el('button', { class: 'more', type: 'button', text: 'Więcej', onclick: e => {
    const open = notes.classList.toggle('open');
    e.target.textContent = open ? 'Mniej' : 'Więcej';
  } }) : null;

  const when = o.added ? 'dodano ' + fmtShort(o.added) : (o.last_seen ? 'widziana ' + fmtShort(o.last_seen) : '');
  const art = el('article', { class: 'card' + (o.confidence === 'low' ? ' low' : '') },
    media,
    el('div', { class: 'body' },
      el('div', { class: 'meta' }, el('span', { class: 'tag', text: catName(o.category) }), el('span', { class: 'shop', text: o.shop || 'sklep nieznany' }), o.yt ? ytBadge(o.yt) : null, descButton(o)),
      el('h3', { class: 'title' }, el('a', { href: safeHref(o.url), target: '_blank', rel: 'noopener noreferrer', text: o.title })),
      priceRow, h ? historyBox(h) : o.first ? el('span', { class: 'first-seen', text: 'Pierwszy zapis, brak historii' }) : null, notes, more,
      el('div', { class: 'foot' }, el('span', { text: when }),
        el('span', { class: 'foot-act' },
          onHide && o.category !== 'chce-to' ? el('button', { class: 'icon-btn noint-btn', type: 'button', title: 'Nie interesuje mnie', 'aria-label': 'Nie interesuje mnie: ' + o.title, onclick: () => onHide(o) }, icon('eyeoff')) : null,
          el('a', { class: 'open-link', href: safeHref(o.url), target: '_blank', rel: 'noopener noreferrer' }, 'Otwórz', icon('ext')))),
    ),
  );
  art.okzItem = { id: o.id, title: o.title, url: o.url, price: o.price || '', image: o.image || '' };
  return art;
}

/* ---------- historia ceny ---------- */
const money = v => v.toFixed(2).replace('.', ',') + ' zł';
const dayShort = d => d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4);
function historyBox(h) {
  const text = h.state === 'best' ? 'Taniej o ' + money(-h.diff) + ' niż wcześniej (' + money(h.min) + ')'
    : h.state === 'same' ? 'Jak najtaniej dotąd (' + money(h.min) + ')'
    : 'Bywało taniej: ' + money(h.min) + ' (teraz +' + money(h.diff) + ')';
  return el('details', { class: 'hist ' + h.state },
    el('summary', { text }),
    el('ul', {}, ...h.list.map(x => el('li', {},
      dayShort(x.day) + ', ',
      el('a', { href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer', title: x.title, text: (x.price || money(x.p)) + (x.shop ? ', ' + x.shop : '') }),
      x.exact ? null : el('span', { class: 'alt', text: ' podobna nazwa: ' + x.title })))));
}
const isBack = o => !!o.hist && o.hist.state !== 'worse';

/* ---------- filtr „Kwota do” ---------- */
/* cena w zł z opisu ceny; przed przeliczeniem waluty stoi kwota w złotych, np. „855,70 zł (199 €)” */
function zlValue(s) {
  const num = '\\d{1,3}(?:[ \\u00a0\\u202f.]\\d{3})+(?!\\d)(?:,\\d{1,2})?|\\d+(?:[.,]\\d{1,2})?';
  const m = new RegExp('(' + num + ')\\s*(?:zł|pln)', 'i').exec(s || '') || new RegExp('(' + num + ')').exec(s || '');
  if (!m) return null;
  const v = parseFloat(m[1].replace(/[ \u00a0\u202f]|\.(?=\d{3})/g, '').replace(',', '.'));
  if (!(v > 0)) return null;
  return /zł|pln/i.test(s) ? v : v * (/€|eur/i.test(s) ? 4.3 : /\$|usd/i.test(s) ? 3.7 : 1);
}
const maxValue = f => { const v = parseFloat(String(f.max || '').replace(/\s|zł/gi, '').replace(',', '.')); return v >= 0 ? v : null; };
/* bez ustalonej ceny pozycja nie przechodzi, gdy filtr jest włączony */
const underMax = (max, price) => max == null || (price != null && price <= max);
const maxInput = (f, repaint) => el('label', { class: 'max-price' }, 'Kwota do',
  el('input', { type: 'text', inputmode: 'decimal', value: f.max || '', oninput: e => { f.max = e.target.value; repaint(); } }), 'zł');

/* ---------- wspólne: filtry i siatka ---------- */
const byName = (a, b) => String(a || '').localeCompare(String(b || ''), 'pl', { sensitivity: 'base', numeric: true });
// w obrębie kategorii domyślnie po nazwie, dopóki nie wybierzesz innego sortowania
const effSort = f => (f.sortPicked || !f.cat ? f.sort : 'name');
function applyFilters(list, f) {
  const q = f.q.trim().toLowerCase();
  const max = maxValue(f);
  let out = list.filter(o => (!f.cat || o.category === f.cat) && (!f.back || isBack(o)) && underMax(max, o.price ? zlValue(o.price) : o.price_num) &&
    (!q || (o.title + ' ' + (o.shop || '') + ' ' + (o.notes || '')).toLowerCase().includes(q)));
  const num = (o, k) => (o[k] == null ? Infinity : o[k]);
  const sorters = {
    new: (a, b) => (b.last_seen || '').localeCompare(a.last_seen || ''),
    added: (a, b) => (b.added || '').localeCompare(a.added || ''),
    asc: (a, b) => num(a, 'price_num') - num(b, 'price_num'),
    desc: (a, b) => (b.price_num || -1) - (a.price_num || -1),
    off: (a, b) => discount(b) - discount(a),
    name: (a, b) => byName(a.title, b.title),
    mine: (a, b) => (window.OKZ.fit ? window.OKZ.fit(b.title) - window.OKZ.fit(a.title) : 0) || sorters.new(a, b),
  };
  return out.sort(sorters[effSort(f)] || sorters.new);
}

const searchBox = (f, repaint) => el('div', { class: 'search' }, icon('search'),
  el('input', { type: 'text', placeholder: 'Szukaj w ofertach', 'aria-label': 'Szukaj w ofertach', value: f.q, oninput: e => { f.q = e.target.value; repaint(); } }));
const offerCount = (n, all) => (n === all ? n + ' ' + plural(n, 'oferta', 'oferty', 'ofert') : n + ' z ' + all + (all === 1 ? ' oferty' : ' ofert'));

function filterBar(f, list, repaint, sortOpts, withMax, noSearch) {
  const counts = {};
  list.forEach(o => { counts[o.category] = (counts[o.category] || 0) + 1; });
  const catRow = el('div', { class: 'cats' });
  const mk = (key, name, n) => el('button', { class: 'chip' + (f.cat === key ? ' on' : ''), type: 'button', onclick: () => { f.cat = key; renderChips(); sort.value = effSort(f); repaint(); } }, name, el('small', { text: String(n) }));
  const renderChips = () => {
    catRow.replaceChildren(mk('', 'Wszystkie', list.length), ...S.cats.filter(c => counts[c.key]).map(c => mk(c.key, c.name, counts[c.key])));
  };
  renderChips();
  const sort = el('select', { class: 'sort', 'aria-label': 'Sortowanie', onchange: e => { f.sort = e.target.value; f.sortPicked = true; repaint(); } },
    ...[...sortOpts, ['name', 'Nazwa A-Z']].map(([v, t]) => el('option', { value: v, text: t, selected: effSort(f) === v })));
  // przełącznik tylko tam, gdzie są powroty (albo gdy już włączony, żeby dało się go wyłączyć)
  const backs = list.filter(isBack).length;
  const back = (backs || f.back) ? el('button', { class: 'chip back-toggle' + (f.back ? ' on' : ''), type: 'button', 'aria-pressed': String(!!f.back), onclick: e => {
    f.back = !f.back; back.classList.toggle('on', f.back); back.setAttribute('aria-pressed', String(f.back)); repaint();
  } }, 'Wracają w dobrej cenie', el('small', { text: String(backs) })) : null;
  return el('div', { class: 'filters' }, ...(noSearch ? [] : [searchBox(f, repaint)]), ...(withMax ? [maxInput(f, repaint)] : []), catRow, ...(back ? [back] : []), sort);
}

function grid(list, emptyMsg, onUnfav, cls = '', onHide) {
  if (!list.length) return el('div', { class: 'empty' }, el('h2', { text: emptyMsg[0] }), el('p', { text: emptyMsg[1] }));
  return el('div', { class: 'grid compact' + cls }, ...list.map(o => card(o, onUnfav, onHide)));
}

/* ---------- Oferty ---------- */
function runDay(runId) {
  const r = S.runs.find(x => x.id === runId);
  return r ? r.day : null;
}

async function viewOffers() {
  view.replaceChildren(el('div', { class: 'grid' }, ...Array.from({ length: 6 }, () => el('div', { class: 'skel' }))));
  const o = S.off;
  if (GUEST && o.run === 'notes') o.run = 'recent';
  const asked = o.run, nav = navId;
  const stale = () => nav !== navId || o.run !== asked; // w trakcie wczytywania otwarto inny ekran albo zakres
  const notesOnly = asked === 'notes'; // ten widok: tylko oferty z listy „notatki iPhone” z całego okresu
  const data = await api('offers', { params: { run: notesOnly ? 'all' : asked } });
  if (stale()) return;
  o.list = notesOnly ? data.offers.filter(isNote) : data.offers; o.meta = data.meta;
  if (!GUEST) o.list = o.list.map(x => (!x.hist && x.price_num > 0 && !/^\s*od\b|€|\$|£/i.test(x.price || '') ? { ...x, first: !x.virtual } : x));
  const mine = notesOnly ? (await api('notes')).notes : [];
  if (stale()) return;
  if (notesOnly) o.list = o.list.map(f => {
    const x = mine.find(n => ['Z notatki: ', 'Konkurent dla: ', 'Zamiennik dla: '].some(p => offerFor(f, p, n)));
    return x ? { ...f, category: x.cat } : f;
  });

  const days = [...new Set(S.runs.map(r => r.day))];
  const curDay = o.run.startsWith('day:') ? o.run.slice(4) : runDay(o.run);

  const go = run => { o.run = run; o.cat = ''; viewOffers(); };
  const seg = GUEST ? el('div', { class: 'seg', role: 'group', 'aria-label': 'Zakres' },
    el('button', { type: 'button', class: o.run === 'recent' ? 'on' : '', text: 'Nowe', onclick: () => go('recent') }),
    el('button', { type: 'button', class: o.run === 'all' ? 'on' : '', text: S.retention + ' dni', onclick: () => go('all') })) : dealTabs(o.wraca ? 'wraca' : o.run);

  const dayEls = [];
  const win = [];
  for (let i = 0; i < S.retention; i++) {
    const p = dayParts(S.today);
    const t = new Date(Date.UTC(p.y, p.m - 1, p.d - i));
    win.push(t.toISOString().slice(0, 10));
  }
  for (const day of win) {
    const runs = S.runs.filter(r => r.day === day);
    const lb = dayLabel(day);
    const b = el('button', { type: 'button', class: 'day' + (curDay === day ? ' on' : '') + (runs.length ? '' : ' none'), disabled: runs.length ? null : true,
      'aria-label': lb.top + ' ' + lb.sub + ', wyszukiwań: ' + runs.length, onclick: () => go('day:' + day) },
      el('span', { class: 'd', text: lb.top }),
      el('span', { class: 'n', text: runs.length ? runs.length + (runs.length === 1 ? ' wyszukiwanie' : runs.length < 5 ? ' wyszukiwania' : ' wyszukiwań') : 'brak' }),
      el('span', { class: 'pips' }, ...runs.map(() => el('i'))));
    dayEls.push(b);
  }

  const bar = el('div', { class: 'timeline' }, el('div', { class: 'days' }, ...dayEls));

  let runRow = null;
  if (curDay) {
    const runs = S.runs.filter(r => r.day === curDay).slice().reverse();
    runRow = el('div', { class: 'runs' },
      el('button', { type: 'button', class: 'chip' + (o.run === 'day:' + curDay ? ' on' : ''), onclick: () => go('day:' + curDay) }, 'Cały dzień'),
      ...runs.map(r => el('button', { type: 'button', class: 'chip' + (o.run === r.id ? ' on' : ''), onclick: () => go(r.id) }, r.time, el('small', { text: r.count + ' ' + plural(r.count, 'oferta', 'oferty', 'ofert') }))));
  }

  const head = el('div', { class: 'page-head' }, el('h1', { text: notesOnly ? 'Śledzone' : 'Okazje' }), el('span', { class: 'sub', id: 'sub' }));
  const holder = el('div');
  let shown = 60;
  /* „nie interesuje mnie”: oferta znika od razu, a serwer mówi, które podobne też mają zniknąć */
  const canHide = !GUEST && !LIMITED;
  const hide = async x => {
    try {
      const r = await api('noint_add', { method: 'POST', body: { id: x.id, offer: x.virtual ? { title: x.title, url: x.url, shop: x.shop || '', price: x.price || '', image: x.image || '', category: x.category } : null,
        shown: o.list.map(y => ({ id: y.id, title: y.title, category: y.category })) } });
      const gone = new Set([x.id, ...r.hide]);
      o.list = o.list.filter(y => !gone.has(y.id));
      paint();
      const more = gone.size - 1;
      const t = el('div', { class: 'toast' }, 'Ukryto' + (more ? ' (i ' + more + ' podobnych)' : '') + '. ',
        el('button', { class: 'btn sm', type: 'button', text: 'Cofnij', onclick: async () => {
          t.remove();
          try { await api('noint_remove', { method: 'POST', body: { id: x.id } }); viewOffers(); }
          catch (e) { toast(e.message, true); }
        } }));
      $('#toasts').append(t);
      setTimeout(() => t.remove(), 7000);
    } catch (e) { toast(e.message, true); }
  };
  const paint = () => {
    const found = applyFilters(o.list, o);
    const rank = x => (x.category === 'szukam' ? 0 : isNote(x) ? 1 : 2);
    const rows = [...found].sort((a, b) => rank(a) - rank(b)); // „Szukam teraz”, potem „notatki iPhone”; sortowanie stabilne
    $('#sub').textContent = offerCount(rows.length, o.list.length) + subRange(o.meta);
    const rest = rows.length - shown;
    holder.replaceChildren(grid(rows.slice(0, shown), o.list.length
      ? ['Nic nie pasuje do filtrów', 'Zmień kategorię albo wyczyść wyszukiwanie.']
      : notesOnly ? ['Jeszcze brak ofert', 'Pojawią się po najbliższym wyszukiwaniu (6:00, 14:00, 20:00). Listę produktów edytujesz w „Więcej”, „Do decyzji i iPhone”.']
      : S.runs.length ? ['Brak ofert w tym zakresie', 'Wybierz inny dzień albo wyszukiwanie.']
        : ['Brak danych', 'Pierwsze oferty pojawią się po uruchomieniu importu (ingest.php).'], undefined, '', canHide ? hide : undefined));
    if (o.q.trim() && o.run !== 'all' && !notesOnly) holder.append(el('p', { class: 'more-range' }, 'Szukasz tylko w wybranym zakresie. ',
      el('button', { class: 'ui-link', type: 'button', text: 'Szukaj w ' + S.retention + ' dniach', onclick: () => (GUEST ? go('all') : location.hash = '#/oferty?dni') })));
    if (rest > 0) holder.append(el('div', { class: 'ui-more' }, el('button', { class: 'btn', type: 'button', text: 'Pokaż więcej (' + rest + ')', onclick: () => { shown += 60; paint(); } })));
  };
  const filters = o.list.length ? filterBar(o, o.list, paint, [['new', 'Najnowsze'], ['asc', 'Cena rosnąco'], ['desc', 'Cena malejąco'], ['off', 'Największy rabat'], ...(window.OKZ.fit ? [['mine', 'Pod mój profil']] : [])], true, !notesOnly) : null;
  if (!notesOnly) {
    const search = o.list.length ? searchBox(o, paint) : null; // szukanie zawsze widoczne, reszta pod „Filtry”
    const panel = el('div', { class: 'ui-filters' + (o.open ? ' open' : '') }, ...[bar, runRow, filters].filter(Boolean));
    const active = !!(o.cat || o.max || o.back || curDay);
    if (active) { o.open = true; panel.classList.add('open'); }
    const toggle = el('button', { class: 'chip' + (o.open ? ' on' : ''), type: 'button', 'aria-expanded': String(!!o.open), text: 'Filtry', onclick: () => {
      o.open = panel.classList.toggle('open'); toggle.classList.toggle('on', o.open); toggle.setAttribute('aria-expanded', String(o.open));
    } });
    view.replaceChildren(head, el('div', { class: 'ui-tabs' }, seg, search, toggle), panel, holder);
    paint();
    return;
  }
  // widok „notatki iPhone”: karty produktów z listy albo znalezione dla nich oferty
  const body = el('div');
  const chip = (key, name, n) => el('button', { type: 'button', class: 'chip' + ((o.noteTab || 'mine') === key ? ' on' : ''), onclick: () => { o.noteTab = key; show(); } }, name, el('small', { text: String(n) }));
  const tabs = el('div', { class: 'cats note-tabs' });
  const show = () => {
    tabs.replaceChildren(chip('mine', 'Z notatek', mine.length), chip('found', 'Znalezione okazje', o.list.length));
    if (o.noteTab === 'found') { body.replaceChildren(...[filters, holder].filter(Boolean)); paint(); return; }
    body.replaceChildren(noteBoard(mine, o.list, o, n => {
      $('#sub').textContent = n + (n === mine.length ? '' : ' z ' + mine.length) + ' ' + plural(mine.length, 'produkt', 'produkty', 'produktów') + ' z notatek';
    }));
  };
  view.replaceChildren(head, el('div', { class: 'ui-tabs' }, trackTabs('notatki')), tabs, body);
  show();
}
function subRange(m) {
  if (!m || !m.to) return '';
  if (m.batches === 1) return ', wyszukiwanie ' + fmtIso(m.to);
  const a = fmtShort(m.from), b = fmtShort(m.to);
  return ', z ' + m.batches + ' wyszukiwań (' + (a === b ? a : a + ' do ' + b) + ')';
}

/* ---------- karty produktów z notatek ---------- */
const zl = s => { const m = /^\s*(\d[\d ]*(?:[.,]\d{1,2})?)\s*zł/i.exec(s || ''); return m ? parseFloat(m[1].replace(/ /g, '').replace(',', '.')) : null; };
/* nazwy, pod którymi mogły przyjść oferty: obecna i wcześniejsze */
const noteNames = n => [n.title, ...(n.title_old || []), ...(n.aliases || []).map(a => a.title)];
const offerFor = (f, p, n) => noteNames(n).some(t => (f.notes || '').startsWith(p + t + '.'));
/* cena pozycji: z notatki, a gdy jej nie ma, znaleziona (najniższa z wyszukiwania albo ze sklepu z linku) */
const notePrice = n => n.price || (n.found && n.found.price) || '';
const hostName = u => { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return u; } };

function noteCard(x, offers) {
  const starts = p => offers.filter(f => offerFor(f, p, x));
  const cheap = list => list.slice().sort((a, b) => (a.price_num ?? Infinity) - (b.price_num ?? Infinity))[0];
  const same = cheap(starts('Z notatki: ')), other = cheap(starts('Konkurent dla: '));
  // najświeższy zamiennik, przy tej samej dacie tańszy
  const swap = starts('Zamiennik dla: ').sort((a, b) => String(b.last_seen || '').localeCompare(String(a.last_seen || '')) || (a.price_num ?? Infinity) - (b.price_num ?? Infinity))[0];
  const src = x.image || (same && same.image);
  const got = x.price ? null : x.found;
  const media = src ? el('div', { class: 'media' }, el('img', { src, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' })) : null; // bez zdjęcia karta jest niska
  const line = (label, f) => {
    if (!f || (got && label === 'Najtaniej znalezione' && f.url === got.url)) return null; // ta sama cena jest już na górze
    const a = zl(x.price), b = zl(f.price);
    const diff = a && b && label === 'Najtaniej znalezione' && Math.abs(a - b) >= 0.5 ? (b < a ? ' (taniej o ' : ' (drożej o ') + Math.abs(a - b).toFixed(2).replace('.', ',') + ' zł)' : '';
    return el('p', { class: 'found' + (a && b && b < a ? ' good' : '') }, label + ': ',
      el('a', { href: safeHref(f.url), target: '_blank', rel: 'noopener noreferrer', text: (f.price || 'cena na stronie') + (f.shop ? ', ' + f.shop : '') }), diff,
      label === 'Konkurent' || label === 'Zamiennik' ? el('span', { class: 'alt', text: f.title }) : null);
  };
  const art = el('article', { class: 'card' }, ...(media ? [media] : []),
    el('div', { class: 'body' },
      el('div', { class: 'meta' }, el('span', { class: 'tag', text: catName(x.cat) }), el('span', { class: 'shop', text: x.shop || hostName(x.url) }), descButton({ ...x, price: notePrice(x), notes: '' })),
      el('h3', { class: 'title' }, el('a', { href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer', text: x.title })),
      el('div', { class: 'price-row' }, el('span', { class: 'price' + (notePrice(x) ? '' : ' wait'), text: notePrice(x) || 'ustalam cenę' }),
        x.price ? el('span', { class: 'until', text: 'cena z notatki' }) : null),
      got ? el('p', { class: 'found' }, (got.via === 'search' ? 'najniższa znaleziona: ' : 'cena w sklepie: '),
        el('a', { href: safeHref(got.url), target: '_blank', rel: 'noopener noreferrer', text: got.shop || hostName(got.url) }), ', ' + fmtShort(got.at)) : null,
      line('Najtaniej znalezione', same), line('Konkurent', other), line('Zamiennik', swap),
      (x.aliases || []).length ? el('p', { class: 'found' }, 'Ten sam produkt w innych sklepach: ',
        ...x.aliases.flatMap((a, i) => [i ? ', ' : '', el('a', { href: safeHref(a.url), target: '_blank', rel: 'noopener noreferrer', text: (a.shop || hostName(a.url)) + (a.price ? ' ' + a.price : '') })])) : null,
      el('div', { class: 'foot' }, el('span', { text: 'dodano ' + fmtShort(x.added) }),
        el('span', { class: 'foot-act' }, noteTrash(x),
          el('a', { class: 'open-link', href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer' }, 'Otwórz', icon('ext'))))));
  art.okzItem = { title: x.title, url: x.url, price: x.price || '', image: src || '' };
  return art;
}

/* mały kosz na karcie: pierwsze kliknięcie prosi o potwierdzenie, drugie usuwa pozycję z listy */
function noteTrash(x) {
  let armed = null;
  const b = el('button', { class: 'icon-btn trash-mini', type: 'button', 'aria-label': 'Usuń z listy: ' + x.title, title: 'Usuń z listy' }, icon('trash'));
  b.addEventListener('click', async () => {
    if (!armed) {
      b.classList.add('armed'); b.replaceChildren(el('span', { text: 'Usunąć?' }));
      armed = setTimeout(() => { armed = null; b.classList.remove('armed'); b.replaceChildren(icon('trash')); }, 3500);
      return;
    }
    clearTimeout(armed);
    try { await api('note_delete', { method: 'POST', body: { id: x.id } }); toast('Usunięto z listy'); viewOffers(); }
    catch (ex) { toast(ex.message, true); }
  });
  return b;
}

/* cena z notatki jako liczba do sortowania; euro i dolary przeliczone orientacyjnie, tylko dla kolejności */
function noteNum(s) {
  const m = /\d+(?:[  ]\d{3})*(?:[.,]\d{1,2})?/.exec(s || '');
  if (!m) return null;
  const v = parseFloat(m[0].replace(/[  ]/g, '').replace(',', '.'));
  return v * (/zł|pln/i.test(s) ? 1 : /€|eur/i.test(s) ? 4.3 : /\$|usd/i.test(s) ? 3.7 : 1);
}

/* najniższa znana cena pozycji: z karty, z ofert tego samego produktu i z innych sklepów (bez zamienników) */
function noteLowest(x, offers) {
  const all = [zlValue(notePrice(x)), ...(x.aliases || []).map(a => zlValue(a.price)),
    ...offers.filter(f => offerFor(f, 'Z notatki: ', x)).map(f => zlValue(f.price))].filter(v => v != null);
  return all.length ? Math.min(...all) : null;
}

/* lista z filtrem kategorii, szukaniem i sortowaniem; draw dostaje wybrane pozycje.
   opt.price włącza filtr „Kwota do”, opt.count dostaje liczbę pokazanych pozycji */
function noteList(notes, state, draw, opt = {}) {
  const keys = [...S.cats.filter(c => !c.virtual && c.key !== 'notatki-iphone').map(c => c.key), 'inne'];
  const used = [...new Set(keys)].filter(k => notes.some(x => x.cat === k));
  if (!used.includes(state.ncat)) state.ncat = '';
  const chips = el('div', { class: 'cats' });
  const holder = el('div');
  const price = dir => (a, b) => {
    const x = noteNum(notePrice(a)), y = noteNum(notePrice(b));
    if (x == null || y == null) return (x == null) - (y == null) || byName(a.title, b.title); // bez ceny na końcu
    return dir * (x - y) || byName(a.title, b.title);
  };
  const sorters = {
    name: (a, b) => byName(a.title, b.title),
    new: (a, b) => (b.added || '').localeCompare(a.added || '') || byName(a.title, b.title),
    old: (a, b) => (a.added || '').localeCompare(b.added || '') || byName(a.title, b.title),
    asc: price(1), desc: price(-1),
  };
  const paint = () => {
    const q = (state.nq || '').trim().toLowerCase();
    const max = opt.price ? maxValue(state) : null;
    const rows = notes.filter(x => (!state.ncat || x.cat === state.ncat) && (max == null || underMax(max, opt.price(x))) && (!q || (x.title + ' ' + (x.shop || '') + ' ' + x.url).toLowerCase().includes(q)))
      .sort(sorters[state.nsort] || sorters.name);
    if (opt.count) opt.count(rows.length);
    chips.replaceChildren(...[['', 'Wszystkie', notes.length], ...used.map(k => [k, catName(k), notes.filter(x => x.cat === k).length])].map(([k, name, count]) =>
      el('button', { type: 'button', class: 'chip' + ((state.ncat || '') === k ? ' on' : ''), onclick: () => { state.ncat = k; paint(); } }, name, el('small', { text: String(count) }))));
    holder.replaceChildren(rows.length ? draw(rows)
      : el('div', { class: 'empty' }, el('h2', { text: notes.length ? 'Nic nie pasuje' : 'Lista jest pusta' }),
        el('p', { text: notes.length ? 'Zmień kategorię albo wyczyść wyszukiwanie.' : 'Wyślij notatkę albo link skrótem z iPhone’a.' })));
  };
  const search = el('div', { class: 'search' }, icon('search'),
    el('input', { type: 'text', placeholder: 'Szukaj na liście', 'aria-label': 'Szukaj na liście', value: state.nq || '', oninput: e => { state.nq = e.target.value; paint(); } }));
  const sort = el('select', { class: 'sort', 'aria-label': 'Sortowanie listy', onchange: e => { state.nsort = e.target.value; paint(); } },
    ...[['name', 'Nazwa A-Z'], ['new', 'Ostatnio dodane'], ['old', 'Najstarsze'], ['asc', 'Cena rosnąco'], ['desc', 'Cena malejąco']]
      .map(([v, label]) => el('option', { value: v, text: label, selected: (state.nsort || 'name') === v })));
  paint();
  return el('div', {}, el('div', { class: 'filters' }, search, ...(opt.price ? [maxInput(state, paint)] : []), chips, sort), holder);
}

const noteBoard = (notes, offers, state, count) => noteList(notes, state, rows => el('div', { class: 'grid' }, ...rows.map(x => noteCard(x, offers))),
  { price: x => noteLowest(x, offers), count });

/* ---------- Wybrane ---------- */
async function viewFav() {
  view.replaceChildren(el('div', { class: 'grid' }, ...Array.from({ length: 3 }, () => el('div', { class: 'skel' }))));
  const f = S.fv, nav = navId;
  f.list = (await api('favorites')).offers;
  if (nav !== navId) return;
  const head = el('div', { class: 'page-head' }, el('h1', { text: 'Okazje' }), el('span', { class: 'sub', id: 'sub' }));
  const holder = el('div');
  const paint = () => {
    const rows = applyFilters(f.list, f);
    $('#sub').textContent = offerCount(rows.length, f.list.length);
    holder.replaceChildren(grid(rows, f.list.length
      ? ['Nic nie pasuje do filtrów', 'Zmień kategorię albo wyczyść wyszukiwanie.']
      : ['Nie masz jeszcze wybranych ofert', 'Kliknij serduszko przy ofercie, a trafi tutaj i zostanie nawet po 14 dniach.'],
      (o, art) => {
        f.list = f.list.filter(x => x.id !== o.id);
        art.classList.add('gone');
        setTimeout(() => { art.remove(); paint(); }, 220);
      }));
  };
  const filters = f.list.length ? filterBar(f, f.list, paint, [['added', 'Ostatnio dodane'], ['asc', 'Cena rosnąco'], ['desc', 'Cena malejąco'], ['off', 'Największy rabat'], ...(window.OKZ.fit ? [['mine', 'Pod mój profil']] : [])]) : null;
  view.replaceChildren(...[head, el('div', { class: 'ui-tabs' }, dealTabs('wybrane')), filters, holder].filter(Boolean));
  paint();
}

/* ---------- Kategorie: raporty e-mail ---------- */
function reportsPanel() {
  const box = el('details', { class: 'panel note-connect' }, el('summary', { text: 'Raporty e-mail' }));
  const load = async () => {
    let s;
    try { s = await api('reports'); } catch (e) { box.remove(); return; }
    const on = el('input', { type: 'checkbox', checked: s.on });
    const mail = el('input', { type: 'email', value: s.email, 'aria-label': 'Adres e-mail raportów' });
    const save = el('button', { class: 'btn sm', type: 'button', text: 'Zapisz' });
    save.addEventListener('click', async () => {
      try { await api('reports_save', { method: 'POST', body: { email: mail.value, on: on.checked } }); toast('Zapisano'); } catch (e) { toast(e.message, true); }
    });
    const send = el('button', { class: 'btn sm', type: 'button', text: 'Wyślij teraz' });
    send.addEventListener('click', async () => {
      send.disabled = true; send.textContent = 'Wysyłam…';
      try { await api('reports_send', { method: 'POST' }); toast('Raport wysłany'); } catch (e) { toast(e.message, true); }
      load();
    });
    box.replaceChildren(el('summary', { text: 'Raporty e-mail' }),
      el('div', { class: 'note-row' }, el('label', { class: 'note' }, on, ' Wysyłaj raporty o ' + s.times.join(', ') + ' (ostatni to raport dnia).')),
      el('div', { class: 'note-row' }, mail, save, send),
      el('div', { class: 'note-row' }, el('div', { class: 'note', text: s.info || 'Jeszcze nic nie wysłano.' })));
  };
  load();
  return box;
}

/* ---------- Kategorie: automatyczne zdjęcia ---------- */
function imgaiPanel() {
  const box = el('details', { class: 'panel note-connect' }, el('summary', { text: 'Zdjęcia AI' }));
  const load = async () => {
    let s;
    try { s = await api('imgai'); } catch (e) { return; }
    const on = el('input', { type: 'checkbox', checked: s.on });
    on.addEventListener('change', async () => {
      try { await api('imgai_on', { method: 'POST', body: { on: on.checked } }); toast('Zapisano'); } catch (e) { toast(e.message, true); }
    });
    const run = el('button', { class: 'btn sm', type: 'button', text: 'Szukaj teraz' });
    run.addEventListener('click', async () => {
      run.disabled = true; run.textContent = 'Szukam…';
      try { const r = (await api('imgai_run', { method: 'POST' })).run; toast(r.error && !r.found ? r.error : 'Znalezione: ' + r.found + ' z ' + r.tried, !!r.error && !r.found); }
      catch (e) { toast(e.message, true); }
      load();
    });
    const l = s.last;
    const info = [s.key ? '' : 'Brak klucza OpenRouter (Gazetki, „Ustawienia OpenRouter”).',
      l ? 'Ostatni przebieg ' + fmtIso(l.at) + ': ' + l.found + ' z ' + l.tried + '.' : 'Jeszcze nie było przebiegu.', l && l.error ? l.error : ''].filter(Boolean).join(' ');
    box.replaceChildren(el('summary', { text: 'Zdjęcia AI: bez zdjęcia ' + (s.waiting + s.gave_up) + (s.gave_up ? ', z tego po 20 próbach ' + s.gave_up : '') }),
      el('div', { class: 'note-row' }, el('label', { class: 'note' }, on, ' Szukaj brakujących zdjęć w tle (co godzinę).'), run),
      el('div', { class: 'note-row' }, el('div', { class: 'note', text: info })),
      el('div', { class: 'note-row' }, el('div', { class: 'note', text: 'Model dnia (pierwszy w kolejce): ' + (s.model_today || '-') + '. ' + (s.verdict || '')
        + (Object.keys(s.cool || {}).length ? ' Przerwa po 429 / złym JSON: ' + Object.entries(s.cool).map(([m, min]) => m + ' (jeszcze ' + min + ' min)').join(', ') + '.' : '') })),
      ...(s.models || []).map(m => el('div', { class: 'note-row' }, el('div', { class: 'note', text: m.model + ': zapytań ' + m.calls + ', dobre zdjęcia ' + m.good + ' (' + m.rate_pct + '%), 429: ' + m.rate + ', zły JSON: ' + m.json + ', inne błędy: ' + m.http + ', dni jako pierwszy: ' + m.days_first }))),
      ...s.rows.map(r => el('div', { class: 'note-row' }, el('div', { class: 'note', text: r.title + ' (próby: ' + r.n + ', ' + r.last + ')' }))));
  };
  load();
  return box;
}

/* ---------- Kategorie: lista „notatki iPhone” ---------- */
const isNote = x => x.category === 'notatki-iphone';
const NOTES_HASH = '#/kategorie?notatki';

function catTabs(notes) {
  const btn = (on, text, hash) => el('button', { type: 'button', class: on ? 'on' : '', text, onclick: () => { location.hash = hash; } });
  return el('div', { class: 'timeline' }, el('div', { class: 'seg', role: 'group', 'aria-label': 'Sekcja' },
    btn(!notes, 'Kategorie', '#/kategorie'), btn(notes, 'Do decyzji i iPhone', NOTES_HASH)));
}

async function viewNotesAdmin() {
  const n = await api('notes');
  if (location.hash !== NOTES_HASH) return;
  const reload = () => viewNotesAdmin().catch(e => toast(e.message, true));
  const host = u => { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return u; } };

  const head = el('div', { class: 'page-head' }, el('h1', { text: 'Do decyzji i iPhone' }),
    el('span', { class: 'sub', text: n.notes.length + ' ' + plural(n.notes.length, 'link', 'linki', 'linków') + ' na liście' }));
  const hint = el('p', { class: 'hint', text: 'Nazwy do zatwierdzenia, duplikaty i produkty wysłane z iPhone’a. Produkty z listy są wyszukiwane, dopóki ich nie usuniesz; znalezione oferty są w „Śledzone”, „Z iPhone’a”.' });

  const input = el('input', { type: 'url', placeholder: 'Wklej link do produktu', 'aria-label': 'Link do produktu', autocapitalize: 'none', spellcheck: 'false' });
  const form = el('form', { class: 'note-add', novalidate: true }, input, el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    try { const r = await api('note_add', { method: 'POST', body: { text: input.value } }); toast(r.added ? 'Dodano link' : 'Ten link już jest na liście'); reload(); }
    catch (ex) { toast(ex.message, true); }
  });

  const catSelect = x => el('select', { class: 'note-cat', 'aria-label': 'Kategoria: ' + x.title, onchange: async e => {
    try { await api('note_cat', { method: 'POST', body: { id: x.id, cat: e.target.value } }); x.cat = e.target.value; reload(); toast('Zmieniono kategorię'); }
    catch (ex) { toast(ex.message, true); reload(); }
  } }, ...[...S.cats.filter(c => !c.virtual && c.key !== 'notatki-iphone' && c.key !== 'inne'), { key: 'inne', name: 'Inne' }]
    .map(c => el('option', { value: c.key, text: c.name, selected: x.cat === c.key })));
  /* karta „było / będzie”: zmienione słowa wyróżnione, propozycję można poprawić przed zapisem */
  const diffParts = (a, b) => {
    const x = a.split(/\s+/).filter(Boolean), y = b.split(/\s+/).filter(Boolean);
    const t = Array.from({ length: x.length + 1 }, () => new Array(y.length + 1).fill(0));
    for (let i = x.length - 1; i >= 0; i--) for (let j = y.length - 1; j >= 0; j--) t[i][j] = x[i] === y[j] ? t[i + 1][j + 1] + 1 : Math.max(t[i + 1][j], t[i][j + 1]);
    const keepX = new Set(), keepY = new Set();
    for (let i = 0, j = 0; i < x.length && j < y.length;) {
      if (x[i] === y[j]) { keepX.add(i++); keepY.add(j++); } else if (t[i + 1][j] >= t[i][j + 1]) i++; else j++;
    }
    const paint = (words, keep, tag) => words.flatMap((w, i) => [i ? ' ' : '', keep.has(i) ? w : el(tag, { text: w })]);
    return [paint(x, keepX, 'del'), paint(y, keepY, 'ins')];
  };
  const fixCard = ({ meta, old, suggest, reason, save, keep }) => {
    const card = el('div', { class: 'fix' });
    const line = (label, ...nodes) => el('div', { class: 'fix-line' }, el('span', { class: 'fix-lab', text: label }), el('div', { class: 'fix-val' }, ...nodes));
    const show = () => {
      const [was, will] = diffParts(old, suggest || old);
      card.replaceChildren(el('div', { class: 'fix-meta', text: meta }), line('Było', ...was),
        line('Będzie', ...(suggest ? will : [el('span', { class: 'note', text: 'brak propozycji' })])),
        reason ? el('div', { class: 'note', text: reason }) : '',
        el('div', { class: 'fix-act' }, suggest ? btn('Przyjmij', () => save(suggest, card), 'primary') : '', btn('Popraw ręcznie', edit), btn('Zostaw jak było', () => keep(card))));
    };
    const edit = () => {
      const field = el('textarea', { rows: '2', maxlength: '200', 'aria-label': 'Nowa nazwa' });
      field.value = suggest || old;
      const f = el('form', { class: 'fix-edit' }, field, el('div', { class: 'fix-act' }, el('button', { class: 'btn sm primary', type: 'submit', text: 'Zapisz' }), btn('Anuluj', show)));
      f.addEventListener('submit', e => { e.preventDefault(); if (field.value.trim()) save(field.value.trim(), card); });
      card.replaceChildren(el('div', { class: 'fix-meta', text: meta }), line('Było', old), f);
      field.focus();
    };
    show();
    return card;
  };
  const rename = async (x, name) => {
    try { await api('note_rename', { method: 'POST', body: { id: x.id, name } }); toast('Zapisano nazwę'); reload(); }
    catch (ex) { toast(ex.message, true); }
  };
  const btn = (text, onclick, cls = 'ghost') => el('button', { class: 'btn sm ' + cls, type: 'button', text, onclick });
  /* pole edycji zamiast okna przeglądarki; start: nazwa do poprawienia */
  const editName = (box, x, start) => {
    const field = el('input', { type: 'text', maxlength: '160', value: start, 'aria-label': 'Nazwa produktu' });
    const f = el('form', { class: 'note-edit' }, field, el('button', { class: 'btn sm primary', type: 'submit', text: 'Zapisz' }), btn('Anuluj', reload));
    f.addEventListener('submit', e => { e.preventDefault(); rename(x, field.value); });
    box.replaceChildren(f);
    field.focus();
  };
  const nameBox = x => {
    const box = el('div', { class: 'note-name' });
    const m = x.nm || {};
    if (m.st === 'review') box.append(fixCard({ meta: 'Do sprawdzenia' + (m.score != null ? ' · pewność ' + m.score + '%' : ''), old: x.title,
      suggest: m.suggest && m.suggest !== x.title ? m.suggest : '', reason: m.reason, save: name => rename(x, name), keep: () => rename(x, x.title) }));
    else box.append(btn('Zmień nazwę', () => editName(box, x, x.title)),
      el('span', { class: 'note', text: x.title_src && x.title_src !== x.title ? 'było: ' + x.title_src : '' }));
    return box;
  };
  /* zaznaczanie pozycji do połączenia w jedną */
  const sel = S.na.sel;
  for (const id of [...sel]) if (!n.notes.some(x => x.id === id)) sel.delete(id);
  const mergeBar = el('div', { class: 'merge-bar' });
  const drawBar = () => {
    mergeBar.hidden = sel.size < 2;
    mergeBar.replaceChildren(el('span', { text: 'Zaznaczone: ' + sel.size }),
      btn('Połącz w jedną', async () => {
        try { const r = await api('note_merge', { method: 'POST', body: { ids: [...sel] } }); sel.clear(); toast('Połączono: ' + (r.merged + 1) + ' pozycje w jedną'); reload(); }
        catch (ex) { toast(ex.message, true); }
      }, 'primary'), btn('Odznacz', () => { sel.clear(); reload(); }));
  };
  drawBar();
  const unmerge = x => btn('Rozdziel', async () => {
    try { await api('note_unmerge', { method: 'POST', body: { id: x.id } }); reload(); } catch (ex) { toast(ex.message, true); }
  });
  const row = x => el('div', { class: 'note-row' },
    el('input', { type: 'checkbox', class: 'note-pick', 'aria-label': 'Zaznacz do połączenia: ' + x.title, checked: sel.has(x.id),
      onchange: e => { e.target.checked ? sel.add(x.id) : sel.delete(x.id); drawBar(); } }),
    el('div', { class: 'src-main' },
      el('a', { class: 'host', href: safeHref(x.url), target: '_blank', rel: 'noopener noreferrer', text: x.title }),
      el('div', { class: 'note', text: [notePrice(x), x.shop || host(x.url), 'dodano ' + fmtShort(x.added)].filter(Boolean).join(', ') }),
      (x.aliases || []).length ? el('div', { class: 'note' }, 'Połączone z: ',
        ...x.aliases.flatMap((a, i) => [i ? ', ' : '', el('a', { href: safeHref(a.url), target: '_blank', rel: 'noopener noreferrer', text: a.title })]), ' ', unmerge(x)) : null,
      nameBox(x),
      catSelect(x)),
    el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń z listy', title: 'Usuń z listy', onclick: async () => {
      try { await api('note_delete', { method: 'POST', body: { id: x.id } }); reload(); } catch (ex) { toast(ex.message, true); }
    } }, icon('trash')));
  const addPanel = el('div', { class: 'panel' }, form);
  const list = noteList(n.notes, S.na, rows => el('div', { class: 'panel' }, ...rows.map(row)));

  /* duplikaty: propozycje do decyzji i ustawienia automatu */
  const d = n.dups;
  const decide = (p, action) => btn(action === 'accept' ? 'Połącz' : 'To różne produkty', async () => {
    try { await api('note_dups_decide', { method: 'POST', body: { id: p.id, action } }); reload(); } catch (ex) { toast(ex.message, true); }
  }, action === 'accept' ? 'primary' : 'ghost');
  const dupRows = d.proposals.map(p => el('div', { class: 'note-row dup' },
    el('div', { class: 'src-main' },
      ...p.items.map(i => el('div', {}, el('a', { class: 'host', href: safeHref(i.url), target: '_blank', rel: 'noopener noreferrer', text: i.title }),
        el('span', { class: 'note', text: ' ' + [i.price, i.shop || host(i.url)].filter(Boolean).join(', ') }))),
      el('div', { class: 'note', text: (p.score != null ? 'Ocena ' + p.score + '%. ' : '') + (p.reason || '') })),
    el('div', { class: 'dup-act' }, decide(p, 'accept'), decide(p, 'reject'))));
  const dupOn = el('input', { type: 'checkbox', checked: d.on });
  dupOn.addEventListener('change', async () => {
    try { await api('note_dups_save', { method: 'POST', body: { on: dupOn.checked } }); toast('Zapisano'); } catch (ex) { toast(ex.message, true); }
  });
  const dupRun = el('button', { class: 'btn sm', type: 'button', text: 'Szukaj duplikatów teraz' });
  dupRun.addEventListener('click', async () => {
    dupRun.disabled = true; dupRun.textContent = 'Szukam…';
    try { const r = (await api('note_dups_run', { method: 'POST' })).result; toast(r.error || 'Połączone: ' + r.merged + ', do sprawdzenia: ' + r.proposed, !!r.error); }
    catch (ex) { toast(ex.message, true); }
    reload();
  });
  const dups = el('details', { class: 'panel note-connect', open: d.proposals.length > 0 },
    el('summary', { text: 'Duplikaty: do sprawdzenia ' + d.proposals.length }),
    el('div', { class: 'note-row' }, el('label', { class: 'note' }, dupOn, ' Łącz duplikaty automatycznie raz na dobę (pewne od ' + d.threshold + '%, resztę pokażę tutaj). Możesz też zaznaczyć pozycje na liście i połączyć je ręcznie.'), dupRun),
    ...dupRows,
    (d.info || d.error) ? el('div', { class: 'note-row' }, el('div', { class: 'note', text: [d.info, d.error].filter(Boolean).join(' ') })) : null);

  const copyRow = (label, value) => el('div', { class: 'note-row' },
    el('div', { class: 'src-main' }, el('div', { class: 'note', text: label }), el('code', { class: 'wrap', text: value })),
    el('button', { class: 'btn sm', type: 'button', text: 'Kopiuj', onclick: () => navigator.clipboard.writeText(value).then(() => toast('Skopiowano'), () => toast('Nie udało się skopiować', true)) }));
  let armed = null;
  const renew = el('button', { class: 'btn sm ghost', type: 'button', text: 'Nowy token' });
  renew.addEventListener('click', async () => {
    if (!armed) { renew.textContent = 'Stary przestanie działać. Na pewno?'; armed = setTimeout(() => { armed = null; renew.textContent = 'Nowy token'; }, 3500); return; }
    try { await api('note_token', { method: 'POST' }); reload(); } catch (ex) { toast(ex.message, true); }
  });
  const connect = el('details', { class: 'panel note-connect' }, el('summary', { text: 'Połącz iPhone (adres i token do skrótu)' }),
    copyRow('Adres', new URL('add.php', location.href).href), copyRow('Token (nie udostępniaj)', n.token),
    el('div', { class: 'note-row' }, renew));

  const s = n.names;
  const mail = el('input', { type: 'email', value: s.email, placeholder: 'Adres na raporty o niepewnych nazwach', 'aria-label': 'E-mail na raporty' });
  const on = el('input', { type: 'checkbox', checked: s.on });
  const save = async () => {
    try { await api('note_names_save', { method: 'POST', body: { email: mail.value, on: on.checked } }); toast('Zapisano'); reload(); }
    catch (ex) { toast(ex.message, true); }
  };
  const run = el('button', { class: 'btn sm', type: 'button', text: 'Sprawdź teraz' });
  run.addEventListener('click', async () => {
    run.disabled = true; run.textContent = 'Sprawdzam…';
    try { const r = (await api('note_names_run', { method: 'POST' })).result; toast(r.error || 'Poprawione: ' + r.applied + ', do sprawdzenia: ' + r.review, !!r.error); }
    catch (ex) { toast(ex.message, true); }
    reload();
  });
  const form2 = el('form', { class: 'note-add', novalidate: true }, mail, el('button', { class: 'btn', type: 'submit', text: 'Zapisz' }));
  form2.addEventListener('submit', e => { e.preventDefault(); save(); });
  on.addEventListener('change', save);
  const info = [s.key ? '' : 'Brak klucza OpenRouter (Gazetki, „Ustawienia OpenRouter”).', s.email ? s.mail_info : 'Bez adresu maile nie wychodzą.', s.error].filter(Boolean).join(' ');
  const names = el('details', { class: 'panel note-connect', open: !s.email || s.review > 0 },
    el('summary', { text: 'Czytelne nazwy: czeka ' + s.waiting + ', poprawione ' + s.applied + ', do sprawdzenia ' + s.review }),
    el('div', { class: 'note-row' }, el('label', { class: 'note' }, on, ' Poprawiaj nazwy w tle (co 15 min). Zmiana sama tylko przy ocenie powyżej ' + s.threshold + '%.'), run),
    form2, info ? el('div', { class: 'note-row' }, el('div', { class: 'note', text: info })) : null);

  /* --- nazwy pozycji gazetek --- */
  const lf = n.lfnames;
  const lfOn = el('input', { type: 'checkbox', checked: lf.on });
  lfOn.addEventListener('change', async () => {
    try { await api('lf_names_save', { method: 'POST', body: { on: lfOn.checked } }); toast('Zapisano'); reload(); } catch (ex) { toast(ex.message, true); }
  });
  const lfRun = el('button', { class: 'btn sm', type: 'button', text: 'Sprawdź teraz' });
  lfRun.addEventListener('click', async () => {
    lfRun.disabled = true; lfRun.textContent = 'Sprawdzam…';
    try {
      const r = (await api('lf_names_run', { method: 'POST' })).result;
      toast(r.error || 'Reguły: ' + r.rules + ', model: ' + r.applied + ', do sprawdzenia: ' + r.review, !!r.error);
    } catch (ex) { toast(ex.message, true); }
    reload();
  });
  /* po decyzji znika sama karta, bez przeładowania i przewijania na górę */
  let left = lf.review_rows.length;
  const lfDecide = async (key, accept, name, card) => {
    try {
      await api('lf_names_decide', { method: 'POST', body: { key, accept, name } });
      card.remove();
      if (--left === 0) reload(); else toast(accept ? 'Zapisano nazwę' : 'Zostaje bez zmian');
    } catch (ex) { toast(ex.message, true); }
  };
  const lfRows = lf.review_rows.map(r => fixCard({ meta: [r.shop, r.score != null ? 'pewność ' + r.score + '%' : ''].filter(Boolean).join(' · '), old: r.name,
    suggest: r.suggest, reason: r.reason, save: (name, card) => lfDecide(r.key, true, name, card), keep: card => lfDecide(r.key, false, '', card) }));
  const lfInfo = [lf.key ? '' : 'Brak klucza OpenRouter (Gazetki, „Ustawienia OpenRouter”).', lf.error].filter(Boolean).join(' ');
  const lfNames = el('details', { class: 'panel note-connect', open: lf.review > 0 },
    el('summary', { text: 'Nazwy z gazetek: czeka ' + lf.waiting + ', poprawione ' + lf.applied + ', do sprawdzenia ' + lf.review }),
    el('div', { class: 'note-row' }, el('label', { class: 'note' }, lfOn, ' Poprawiaj w tle nazwy pozycji gazetek i opisy promocji. Reguły i słownik marek działają przy każdym imporcie, model zmienia nazwę sam tylko przy ocenie powyżej ' + lf.threshold + '%.'), lfRun),
    lfInfo ? el('div', { class: 'note-row' }, el('div', { class: 'note', text: lfInfo })) : null,
    ...lfRows,
    el('div', { class: 'note-row' }, el('a', { class: 'ui-link', href: '#/marki', text: 'Marki własne marketów' })));

  view.replaceChildren(head, catTabs(true), hint, lfNames, names, dups, addPanel, connect, mergeBar, list);
}

/* ---------- Kategorie ---------- */
function plural(n, a, b, c) { return n === 1 ? a : (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 > 20)) ? b : c; }

async function viewCats() {
  if (!LIMITED && location.hash === NOTES_HASH) return viewNotesAdmin();
  const nav = navId;
  view.replaceChildren(el('div', { class: 'skel', style: 'height:240px' }));
  const [, src, mine] = await Promise.all([loadState(), api('sources'), LIMITED ? { notes: [] } : api('notes')]);
  if (nav !== navId) return;
  let sources = src.sources;

  const nCats = S.cats.filter(c => !c.virtual).length;
  const head = el('div', { class: 'page-head' }, el('h1', { text: 'Kategorie okazji' }),
    el('span', { class: 'sub', text: nCats + ' ' + plural(nCats, 'kategoria', 'kategorie', 'kategorii') }));

  /* --- lista kategorii --- */
  const list = el('div', { class: 'panel' });
  const drawCats = () => list.replaceChildren(...S.cats.filter(c => !c.virtual).map(catRow), addCatRow());

  const noteCount = k => mine.notes.filter(x => x.cat === k).length;

  function catRow(c) {
    const row = el('section', { class: 'cat' });
    const show = () => {
      row.replaceChildren(
        el('div', { class: 'cat-h' },
          el('h3', { text: c.name }), el('code', { text: c.key }), c.search === false ? el('small', { text: 'bez szukania okazji' }) : null,
          LIMITED ? null : el('div', { class: 'stats' },
            el('span', {}, el('b', { text: String(c.count) }), ' ' + plural(c.count, 'oferta', 'oferty', 'ofert') + ' z ' + S.retention + ' dni'),
            el('span', {}, el('b', { text: String(c.fav) }), ' ' + plural(c.fav, 'wybrana', 'wybrane', 'wybranych')),
            noteCount(c.key) ? el('a', { href: NOTES_HASH, onclick: () => { S.na.ncat = c.key; } }, el('b', { text: String(noteCount(c.key)) }), ' z notatek') : null)),
        el('div', { class: 'cat-b' },
          el('div', {}, el('h4', { text: 'Co to jest' }), el('p', { text: c.what || 'Brak opisu.' })),
          el('div', {}, el('h4', { text: 'Jak działa' }), el('p', { text: c.how || 'Brak opisu.' }))),
        el('div', { class: 'cat-actions' },
          el('button', { class: 'btn sm', type: 'button', onclick: edit }, icon('edit'), 'Edytuj opis'),
          c.custom ? delBtn() : null));
    };
    const delBtn = () => {
      const b = el('button', { class: 'btn sm ghost', type: 'button' }, icon('trash'), 'Usuń kategorię');
      let armed = null;
      b.addEventListener('click', async () => {
        if (!armed) { b.classList.add('danger-confirm'); b.lastChild.textContent = 'Na pewno usunąć?'; armed = setTimeout(() => { armed = null; b.classList.remove('danger-confirm'); b.lastChild.textContent = 'Usuń kategorię'; }, 3500); return; }
        try { await api('cat_delete', { method: 'POST', body: { key: c.key } }); await loadState(); drawCats(); toast('Kategoria usunięta'); } catch (e) { toast(e.message, true); }
      });
      return b;
    };
    const edit = () => {
      const name = c.custom ? el('input', { type: 'text', value: c.name, maxlength: '60', 'aria-label': 'Nazwa kategorii' }) : null;
      const what = el('textarea', { maxlength: '1500', 'aria-label': 'Co to jest' }); what.value = c.what || '';
      const how = el('textarea', { maxlength: '1500', 'aria-label': 'Jak działa' }); how.value = c.how || '';
      const search = el('input', { type: 'checkbox' }); search.checked = c.search !== false;
      row.replaceChildren(
        el('div', { class: 'cat-h' }, el('h3', { text: c.name }), el('code', { text: c.key })),
        el('div', { class: 'cat-form' },
          name ? el('div', { class: 'full' }, el('label', { text: 'Nazwa' }), name) : null,
          el('div', {}, el('label', { text: 'Co to jest' }), what),
          el('div', {}, el('label', { text: 'Jak działa' }), how),
          LIMITED ? null : el('div', { class: 'full' }, el('label', {}, search, ' Szukaj okazji dla tej kategorii'))),
        el('div', { class: 'cat-actions' },
          el('button', { class: 'btn sm primary', type: 'button', onclick: async () => {
            try {
              await api('cat_save', { method: 'POST', body: { key: c.key, name: name ? name.value : '', what: what.value, how: how.value, ...(LIMITED ? {} : { search: search.checked }) } });
              if (!LIMITED) c.search = search.checked;
              c.what = what.value.trim(); c.how = how.value.trim(); if (name && name.value.trim()) c.name = name.value.trim();
              show(); toast('Zapisano opis');
            } catch (e) { toast(e.message, true); }
          } }, 'Zapisz'),
          el('button', { class: 'btn sm ghost', type: 'button', onclick: show }, 'Anuluj')));
      what.focus();
    };
    show();
    return row;
  }

  function addCatRow() {
    const row = el('div', { class: 'cat' });
    const closed = () => row.replaceChildren(el('div', { class: 'cat-actions' }, el('button', { class: 'btn sm', type: 'button', onclick: open }, icon('plus'), 'Dodaj kategorię')));
    const open = () => {
      const name = el('input', { type: 'text', maxlength: '60', placeholder: 'np. Rowery', 'aria-label': 'Nazwa kategorii' });
      const what = el('textarea', { maxlength: '1500', placeholder: 'Jakie produkty obejmuje kategoria', 'aria-label': 'Co to jest' });
      const how = el('textarea', { maxlength: '1500', placeholder: 'Skąd i jak są wyszukiwane oferty', 'aria-label': 'Jak działa' });
      row.replaceChildren(
        el('div', { class: 'cat-form' },
          el('div', { class: 'full' }, el('label', { text: 'Nazwa' }), name),
          el('div', {}, el('label', { text: 'Co to jest' }), what),
          el('div', {}, el('label', { text: 'Jak działa' }), how)),
        el('div', { class: 'cat-actions' },
          el('button', { class: 'btn sm primary', type: 'button', onclick: async () => {
            try { await api('cat_add', { method: 'POST', body: { name: name.value, what: what.value, how: how.value } }); await loadState(); drawCats(); toast('Dodano kategorię'); }
            catch (e) { toast(e.message, true); }
          } }, 'Dodaj'),
          el('button', { class: 'btn sm ghost', type: 'button', onclick: closed }, 'Anuluj')));
      name.focus();
    };
    closed();
    return row;
  }
  drawCats();

  /* --- strony do przeszukiwania --- */
  const srcPanel = el('div', { class: 'panel' });
  const url = el('input', { type: 'url', placeholder: 'https://sklep.pl/promocje', 'aria-label': 'Adres strony', required: true, spellcheck: 'false', autocapitalize: 'none' });
  const cat = el('select', { 'aria-label': 'Kategoria' }, el('option', { value: '', text: 'Wszystkie kategorie' }),
    ...S.cats.filter(c => !c.virtual).map(c => el('option', { value: c.key, text: c.name })));
  const note = el('input', { type: 'text', placeholder: 'Notatka (opcjonalnie)', maxlength: '200', 'aria-label': 'Notatka' });
  const err = el('p', { class: 'form-err', hidden: true, role: 'alert' });
  const form = el('form', { class: 'src-form', novalidate: true }, url, cat, note, el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    err.hidden = true;
    if (!url.value.trim()) { err.textContent = 'Wpisz adres strony.'; err.hidden = false; return; }
    try {
      const r = await api('src_add', { method: 'POST', body: { url: url.value, category: cat.value, note: note.value } });
      sources.unshift(r.item); url.value = ''; note.value = ''; drawSources(); toast('Dodano stronę');
    } catch (ex) { err.textContent = ex.message; err.hidden = false; }
  });
  const srcList = el('div');
  const host = u => { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return u; } };
  function drawSources() {
    sub.textContent = sources.length ? sources.filter(s => s.active).length + ' aktywnych z ' + sources.length : 'brak';
    if (!sources.length) { srcList.replaceChildren(el('div', { class: 'empty', style: 'border:0' }, el('h2', { text: 'Lista jest pusta' }), el('p', { text: 'Wklej adres sklepu, bloga albo strony z promocjami. Pojawi się tutaj i będzie przeszukiwany jako dodatkowe źródło.' }))); return; }
    srcList.replaceChildren(...sources.map(s => {
      const sw = el('input', { type: 'checkbox', 'aria-label': 'Aktywna' }); sw.checked = !!s.active;
      const row = el('div', { class: 'src' + (s.active ? '' : ' off') });
      sw.addEventListener('change', async () => {
        try { await api('src_toggle', { method: 'POST', body: { id: s.id, active: sw.checked } }); s.active = sw.checked; row.classList.toggle('off', !s.active); sub.textContent = sources.filter(x => x.active).length + ' aktywnych z ' + sources.length; }
        catch (ex) { sw.checked = !sw.checked; toast(ex.message, true); }
      });
      const del = el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Usuń stronę', title: 'Usuń' }, icon('trash'));
      let armed = null;
      del.addEventListener('click', async () => {
        if (!armed) { del.style.color = 'var(--heart)'; del.title = 'Kliknij ponownie, aby usunąć'; armed = setTimeout(() => { armed = null; del.style.color = ''; del.title = 'Usuń'; }, 3000); return; }
        try { await api('src_delete', { method: 'POST', body: { id: s.id } }); sources = sources.filter(x => x.id !== s.id); drawSources(); } catch (ex) { toast(ex.message, true); }
      });
      row.append(el('label', { class: 'switch' }, sw, el('span')),
        el('div', { class: 'src-main' }, el('div', { class: 'host', text: host(s.url) }), el('code', { text: s.url }), s.note ? el('div', { class: 'note', text: s.note }) : null),
        s.category ? el('span', { class: 'tag', text: catName(s.category) }) : el('span'),
        del);
      return row;
    }));
  }
  const sub = el('span', { class: 'sub' });
  srcPanel.append(form, err, srcList);
  drawSources();

  if (location.hash === NOTES_HASH) return;
  view.replaceChildren(...(LIMITED ? [head] : [head, catTabs(false), imgaiPanel(), reportsPanel()]), list,
    el('div', { class: 'section-title' }, el('h2', { text: 'Strony do przeszukiwania' }), sub),
    el('p', { class: 'hint', text: 'Adresy z tej listy trafiają do zadania wyszukującego jako dodatkowe źródła obok standardowych sklepów i serwisów. Wyłączona strona zostaje na liście, ale nie jest przeszukiwana.' }),
    srcPanel);
}

/* ---------- router i start ---------- */
/* „Okazje”: zakres z adresu; „notatki” to druga zakładka „Śledzonych” */
function viewDeals() {
  const query = location.hash.split('?')[1] || '';
  S.off.run = query === 'dni' || query === 'wraca' ? 'all' : 'recent';
  // z „Dziś”: tylko oferty, które wróciły w dobrej cenie; filtr znika razem z tym adresem
  if (query === 'wraca') { S.off.back = true; S.off.cat = ''; S.off.q = ''; } else if (S.off.wraca) S.off.back = false;
  S.off.wraca = query === 'wraca';
  return viewOffers();
}
function viewIphone() { S.off.run = 'notes'; S.off.cat = ''; return viewOffers(); }
/* pozycja menu, pod którą leży dana trasa */
const TAB = { wybrane: 'oferty', notatki: 'produkty', dzis: 'gazetki', lista: 'gazetki', archiwum: 'wiecej', kategorie: 'wiecej', rzeczy: 'wiecej', youtube: 'wiecej', marki: 'wiecej', pomijane: 'wiecej', dziskat: 'wiecej', nieciekawe: 'wiecej', integracje: 'wiecej' };
const routes = GUEST ? { oferty: viewDeals } : LIMITED ? { kategorie: viewCats } : { oferty: viewDeals, notatki: viewIphone, wybrane: viewFav, kategorie: viewCats };
let navId = 0;
async function route() {
  const asked = (location.hash.replace(/^#\/?/, '') || HOME).split('?')[0];
  const name = routes[asked] ? asked : HOME;
  // widoki z app3.js sprawdzają adres, więc dla konta ograniczonego musi on wskazywać otwartą zakładkę
  if (LIMITED && routes[name] && location.hash !== '#/' + name) history.replaceState(null, '', '#/' + name);
  const fn = routes[name];
  const own = document.querySelector('.tabs a[data-tab=' + name + ']');
  const tab = name === 'rzeczy' && location.hash.includes('?chce') ? 'produkty' : own && (!TAB[name] || getComputedStyle(own).display !== 'none') ? name : TAB[name] || name;
  document.querySelectorAll('.tabs a').forEach(a => {
    a.classList.toggle('on', a.dataset.tab === tab);
    if (a.dataset.tab === tab) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  });
  const my = ++navId;
  window.scrollTo(0, 0);
  try {
    if (name !== 'kategorie') await loadState();
    if (my === navId) await fn();
    if (my === navId) setTitle();
  } catch (e) {
    if (my === navId) view.replaceChildren(el('div', { class: 'empty' }, el('h2', { text: 'Nie udało się wczytać danych' }), el('p', { text: e.message })));
  }
}
/* tytuł karty przeglądarki; w trakcie odczytu PDF gaz.js pokazuje tam postęp */
function setTitle() {
  const h = view.querySelector('h1');
  if (!document.title.startsWith('(')) document.title = h ? h.textContent + ' - okazje' : 'okazje';
}

/* motyw */
function setTheme(t) {
  document.documentElement.setAttribute('data-theme', t);
  try { localStorage.setItem('okz-theme', t); } catch (e) { /* brak dostępu do storage */ }
  const b = $('#theme');
  b.replaceChildren(icon(t === 'dark' ? 'sun' : 'moon'));
  b.title = t === 'dark' ? 'Jasny motyw' : 'Ciemny motyw';
}
$('#theme').addEventListener('click', () => setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark'));
setTheme(document.documentElement.getAttribute('data-theme') || 'dark');

window.OKZ = { listAdd, listSync, trackTabs, LIMITED, GUEST, api, el, icon, ICON, toast, S, loadState, catName, card, fmtIso, fmtShort, safeHref, plural, discount, routes, route, view };
window.addEventListener('hashchange', route);
// pierwszy ekran dopiero po wczytaniu wszystkich skryptów: trasy rejestrują też ui.js, app3.js, things.js, yt.js i arch.js
document.addEventListener('DOMContentLoaded', route, { once: true });
})();
