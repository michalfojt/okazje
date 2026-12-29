/* „Moje rzeczy”: spis, dodawanie, profil AI, znaczniki na kartach ofert. Tylko właściciel. Ładowany po app.js i ui.js. */
(() => {
'use strict';

const O = window.OKZ;
if (!O || O.LIMITED || O.GUEST) return;
const { el, icon, toast, api, ICON, view, safeHref, fmtShort } = O;
const here = () => (location.hash.replace(/^#\/?/, '') || 'oferty').split('?')[0];

const STATUS = { use: 'używam', idle: 'leży', replace: 'chcę wymienić', gone: 'sprzedane lub oddane' };
const FREQ = { '': 'nie podano', daily: 'codziennie', sometimes: 'czasem', rare: 'rzadko' };
const AGAIN = { '': 'nie wiem', yes: 'tak', no: 'nie' };
const KINDS = { interest: 'Zainteresowania', style: 'Jak korzystasz', unused: 'Leży nieużywane', gap: 'Czego może brakować', duplicate: 'Dublujące się' };

let data = null;
let wish = null;
const askedTab = () => location.hash.includes('?chce') ? 'wish' : null;
const F = { q: '', cat: '', status: 'own', tag: '', tab: 'list', mode: 'list', edit: null, skipped: new Set() };

Object.assign(ICON, {
  camera: '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/>',
  box: '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
});

const post = async (a, body) => {
  const r = await api(a, { method: 'POST', body: body || {} });
  if (r.state) { data = r.state; marks = null; }
  unwish(r.unwished);
  return r;
};
/* rzecz już jest w spisie: gaśnie serduszko i znika z „Chcę to mieć” oraz list życzeń */
function unwish(ids) {
  if (!ids?.length) return;
  ids.forEach(id => {
    O.S.fav.delete(id);
    document.querySelectorAll('article.card').forEach(c => { if (c.okzItem?.id === id) c.querySelector('.heart')?.setAttribute('aria-pressed', 'false'); });
  });
  const n = document.getElementById('nFav');
  if (n) { n.textContent = O.S.fav.size; n.hidden = O.S.fav.size === 0; }
  wish = null;
  toast('Masz to już, więc usunięte z „Chcę to mieć” i list życzeń');
}
const busy = async (btn, label, fn) => {
  const old = [...btn.childNodes];
  btn.disabled = true; btn.replaceChildren(label);
  try { await fn(); } catch (e) { toast(e.message, true); }
  btn.disabled = false; btn.replaceChildren(...old);
};
const button = (text, onclick, cls = '') => el('button', { class: 'btn ' + cls, type: 'button', text, onclick });
const select = (label, map, value) => {
  const s = el('select', { 'aria-label': label }, ...Object.entries(map).map(([v, t]) => el('option', { value: v, text: t })));
  s.value = value;
  return s;
};
const catName = k => (data.cats.find(c => c.key === k) || {}).name || 'Inne';
const imgUrl = it => 'api.php?a=thing_img&id=' + it.id + '&v=' + it.img;

/* zdjęcie zmniejszone w przeglądarce: przy okazji znikają dane EXIF (w tym lokalizacja) */
async function shrink(file) {
  const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
  const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
  const c = document.createElement('canvas');
  c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
  const g = c.getContext('2d');
  g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
  g.drawImage(bmp, 0, 0, c.width, c.height);
  return c.toDataURL('image/jpeg', 0.85);
}

/* zapis nowego przedmiotu; przy podobnym pyta, czy dodać mimo to */
async function saveItem(item, extra = {}) {
  let r = await post('thing_save', { item, ...extra });
  if (r.dup) {
    if (!confirm('Podobny przedmiot już jest: „' + r.dup.name + '”. Dodać mimo to?')) return null;
    r = await post('thing_save', { item, force: true, ...extra });
  }
  return r.id;
}

/* ---------- spis ---------- */
function quickAdd() {
  const input = el('input', { type: 'text', maxlength: '1000', placeholder: 'Nazwa przedmiotu albo link, Enter', 'aria-label': 'Nazwa przedmiotu albo link' });
  const add = el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj');
  const form = el('form', { class: 'th-add', novalidate: true }, input, add);
  form.addEventListener('submit', e => {
    e.preventDefault();
    const v = input.value.trim();
    if (!v) { input.focus(); return; }
    busy(add, 'Dodaję…', async () => {
      if (/^https?:\/\/\S+$/i.test(v)) { const r = await post('things_bulk', { text: v }); toast(r.added ? 'Dodano z linku' : 'Ten link już jest w spisie'); }
      else if (await saveItem({ name: v })) toast('Dodano: ' + v);
      else return;
      draw();
      const next = view.querySelector('.th-add input'); if (next) next.focus();
    });
  });
  return form;
}

function photoButton() {
  const file = el('input', { type: 'file', accept: 'image/*', hidden: true });
  const btn = el('button', { class: 'btn', type: 'button', onclick: () => file.click() }, icon('camera'), 'Ze zdjęcia');
  file.addEventListener('change', () => {
    if (!file.files[0]) return;
    busy(btn, 'Rozpoznaję…', async () => {
      const image = await shrink(file.files[0]);
      let s = {};
      if (data.ai) {
        try { s = (await post('thing_suggest', { image })).suggest; } catch (e) { toast(e.message + ' Wpisz nazwę ręcznie.', true); }
      }
      F.edit = { name: s.name || '', brand: s.brand || '', model: s.model || '', cat: s.cat || '', image };
      F.mode = 'edit'; draw();
    });
  });
  return el('span', {}, btn, file);
}

function bulkBox() {
  const area = el('textarea', { rows: '6', maxlength: '20000', placeholder: 'Jedna rzecz w linii. Opis po znaku „|”, np.\nQNAP TS-864eU | kopie zapasowe i Nextcloud\nVespa GTS 300', 'aria-label': 'Lista przedmiotów' });
  const go = el('button', { class: 'btn primary', type: 'button', text: 'Dodaj wszystkie' });
  go.addEventListener('click', () => busy(go, 'Dodaję…', async () => {
    if (!area.value.trim()) { area.focus(); return; }
    const r = await post('things_bulk', { text: area.value });
    toast('Dodano: ' + r.added + (r.dup ? ', pominięte duplikaty: ' + r.dup : ''));
    draw();
  }));
  return el('details', { class: 'th-more' }, el('summary', { text: 'Wklej listę' }), area, go);
}

function helpBox() {
  const url = location.origin + location.pathname.replace(/[^/]*$/, '') + 'add.php';
  return el('details', { class: 'th-more' }, el('summary', { text: 'Dodawanie z iPhone’a (skrót)' }),
    el('ol', {},
      el('li', { text: 'W aplikacji Shortcuts zduplikuj skrót „Do okazji” i nazwij go „Do moich rzeczy”.' }),
      el('li', { text: 'W akcji „Get Contents of URL” dodaj w Request Body pole mode o wartości thing. Adres (' + url + ') i token zostają.' }),
      el('li', { text: 'W ustawieniach skrótu włącz „Show in Share Sheet”. W Safari: Share, „Do moich rzeczy”.' }),
      el('li', { text: 'Skrót ma wysyłać tylko bieżący link: usuń z kopii przechodzenie po notatkach.' })));
}

function inbox() {
  if (!data.inbox.length) return null;
  const act = (name, add) => async () => { try { await post('thing_inbox', { name, add }); draw(); } catch (e) { toast(e.message, true); } };
  return el('details', { class: 'th-more' }, el('summary', { text: 'Z paragonów do dodania (' + data.inbox.length + ')' }),
    el('div', { class: 'ui-box' }, ...data.inbox.map(n => el('div', { class: 'ui-row' }, el('div', { class: 'ui-main' }, el('b', { text: n })),
      button('Dodaj', act(n, true), 'sm'), button('Pomiń', act(n, false), 'sm ghost')))));
}

const toFill = () => data.items.filter(it => !it.usage && it.status !== 'gone');

function filtered() {
  const q = F.q.trim().toLowerCase();
  return data.items.filter(it => (!F.cat || it.cat === F.cat)
    && (F.status === 'all' || (F.status === 'own' ? it.status !== 'gone' : it.status === F.status))
    && (!F.tag || it.tags.includes(F.tag))
    && (!q || [it.name, it.brand, it.model, it.usage, ...it.tags].join(' ').toLowerCase().includes(q)));
}

function tile(it) {
  const badges = [it.status !== 'use' ? STATUS[it.status] : null, it.freq ? FREQ[it.freq] : null, it.noai ? 'nie dla AI' : null, ...it.tags].filter(Boolean);
  return el('button', { class: 'th-tile' + (it.status === 'gone' ? ' gone' : ''), type: 'button', onclick: () => { F.edit = it; F.mode = 'edit'; draw(); window.scrollTo(0, 0); } },
    el('span', { class: 'th-pic' }, it.img ? el('img', { src: imgUrl(it), alt: '', loading: 'lazy' }) : icon('box')),
    el('span', { class: 'th-text' }, el('b', { text: it.name }),
      el('small', { class: it.usage ? '' : 'th-empty', text: it.usage || 'brak opisu' }),
      badges.length ? el('span', { class: 'th-badges' }, ...badges.map(b => el('i', { text: b }))) : null));
}

/* „Szukam teraz”: opis własnymi słowami, pozycje opracowane przez model */
function seekBox() {
  const s = data.seek || { text: '', items: [] };
  const area = el('textarea', { rows: '6', maxlength: '20000', 'aria-label': 'Czego teraz szukam',
    placeholder: 'Np. „Cichy mini PC na Proxmoxa, 32 GB RAM, do 1500 zł, bez używanych. Do tego robot koszący na 300 m2.”' });
  area.value = s.text;
  const go = el('button', { class: 'btn primary', type: 'button', text: 'Zapisz' });
  go.addEventListener('click', () => busy(go, data.ai ? 'Opracowuję…' : 'Zapisuję…', async () => {
    await post('thing_seek', { text: area.value });
    toast(area.value.trim() ? 'Zapisane. Trafi do najbliższego wyszukiwania.' : 'Wyczyszczone');
    draw();
  }));
  const drop = x => async () => { try { await post('thing_seek_drop', { id: x.id }); draw(); } catch (e) { toast(e.message, true); } };
  const rows = s.items.map(x => el('div', { class: 'ui-row' },
    el('div', { class: 'ui-main' }, el('b', { text: x.name + (x.max ? ' (do ' + x.max + ' zł)' : '') }),
      el('small', { text: [x.want.replace(/\.$/, ''), x.avoid ? 'bez: ' + x.avoid : ''].filter(Boolean).join('; ') })),
    button('Usuń', drop(x), 'sm ghost')));
  return el('section', { class: 'th-seek' }, el('h2', { text: 'Czego teraz szukam' }), area,
    el('div', { class: 'th-bar' }, go, el('small', { text: 'Wyszukiwane w pierwszej kolejności (6:00, 14:00, 20:00). Puste pole wyłącza. Opis czyta model przez OpenRouter, więc bez danych osobowych.' })),
    s.err ? el('p', { class: 'hint', text: 'Model nie opracował opisu, do wyszukiwania pójdzie sam tekst. ' + s.err }) : null,
    rows.length ? el('div', { class: 'ui-box' }, ...rows) : null);
}

function listView() {
  const holder = el('div', {});
  const chips = el('div', { class: 'ui-chips', role: 'group', 'aria-label': 'Kategoria' });
  const paint = () => {
    const rows = filtered();
    const used = data.cats.filter(c => data.items.some(it => it.cat === c.key));
    chips.replaceChildren(...[{ key: '', name: 'Wszystkie' }, ...used].map(c => el('button', { type: 'button', class: F.cat === c.key ? 'on' : '', 'aria-pressed': String(F.cat === c.key),
      text: c.name, onclick: () => { F.cat = c.key; paint(); } })));
    holder.replaceChildren(...(rows.length
      ? data.cats.filter(c => rows.some(it => it.cat === c.key)).concat(rows.some(it => !data.cats.some(c => c.key === it.cat)) ? [{ key: null, name: 'Bez kategorii' }] : [])
        .map(c => {
          const own = rows.filter(it => c.key === null ? !data.cats.some(x => x.key === it.cat) : it.cat === c.key);
          return el('section', { class: 'th-group' }, el('h2', {}, c.name + ' ', el('small', { text: String(own.length) })), el('div', { class: 'th-grid' }, ...own.map(tile)));
        })
      : [el('div', { class: 'ui-box' }, el('p', { class: 'ui-none', text: data.items.length ? 'Nic nie pasuje do filtrów.' : 'Spis jest pusty. Wpisz pierwszą rzecz powyżej albo wklej listę.' }))]));
  };
  const search = el('input', { type: 'search', maxlength: '80', value: F.q, placeholder: 'Szukaj w spisie', 'aria-label': 'Szukaj w spisie', oninput: e => { F.q = e.target.value; paint(); } });
  const status = select('Status', { own: 'wszystko, co mam', ...STATUS, all: 'łącznie ze sprzedanymi' }, F.status);
  status.addEventListener('change', () => { F.status = status.value; paint(); });
  const tags = [...new Set(data.items.flatMap(it => it.tags))].sort((a, b) => a.localeCompare(b, 'pl'));
  if (F.tag && !tags.includes(F.tag)) F.tag = '';
  const tag = tags.length ? select('Tag', { '': 'każdy tag', ...Object.fromEntries(tags.map(t => [t, t])) }, F.tag) : null;
  if (tag) tag.addEventListener('change', () => { F.tag = tag.value; paint(); });
  const fill = toFill().length;
  paint();
  return el('div', {}, quickAdd(),
    el('div', { class: 'th-bar' }, photoButton(), fill ? button('Do uzupełnienia (' + fill + ')', () => { F.mode = 'fill'; F.skipped.clear(); draw(); }) : null,
      el('a', { class: 'btn ghost', href: 'api.php?a=things_export&format=csv', text: 'CSV' }),
      el('a', { class: 'btn ghost', href: 'api.php?a=things_export&format=json', text: 'JSON' })),
    ...[bulkBox(), inbox(), helpBox()].filter(Boolean),
    data.items.length ? el('div', { class: 'th-filters' }, search, status, tag) : null, data.items.length ? chips : null, holder);
}

/* ---------- formularz ---------- */
function editView() {
  const it = F.edit;
  let image = it.image || null, removeImg = false;
  const back = () => { F.mode = 'list'; F.edit = null; draw(); };
  const input = (value, max, label, extra = {}) => el('input', { type: 'text', maxlength: String(max), value: value || '', 'aria-label': label, ...extra });
  const name = input(it.name, 160, 'Nazwa'), brand = input(it.brand, 60, 'Marka'), model = input(it.model, 60, 'Model');
  const cats = { '': 'dobierz po nazwie', ...Object.fromEntries(data.cats.map(c => [c.key, c.name])), '+': '+ nowa kategoria' };
  const cat = select('Kategoria', cats, it.cat in cats ? it.cat : '');
  const newcat = input('', 60, 'Nazwa nowej kategorii', { placeholder: 'np. Vespa, Kuchnia', hidden: true });
  cat.addEventListener('change', () => { newcat.hidden = cat.value !== '+'; if (!newcat.hidden) newcat.focus(); });
  const usage = el('textarea', { rows: '4', maxlength: '2000', 'aria-label': 'Do czego używam', placeholder: (it.ai && it.ai.q) || 'Do czego używasz tej rzeczy? Możesz dyktować.' });
  usage.value = it.usage || '';
  const status = select('Status', STATUS, it.status || 'use');
  const freq = select('Jak często', FREQ, it.freq || '');
  const again = select('Kupiłbym ponownie', AGAIN, it.again || '');
  const tags = input((it.tags || []).join(', '), 300, 'Tagi', { placeholder: 'np. homelab, Vespa' });
  const year = input(it.year ? String(it.year) : '', 4, 'Rok zakupu', { inputmode: 'numeric' });
  const price = input(it.price, 40, 'Cena');
  const url = el('input', { type: 'url', maxlength: '1000', value: it.url || '', 'aria-label': 'Link' });
  const noai = el('input', { type: 'checkbox' }); noai.checked = !!it.noai;

  const pic = el('div', { class: 'th-pic big' });
  const drawPic = () => pic.replaceChildren(image ? el('img', { src: image, alt: '' }) : it.img && !removeImg ? el('img', { src: imgUrl(it), alt: '' }) : icon('box'));
  const file = el('input', { type: 'file', accept: 'image/*', hidden: true });
  file.addEventListener('change', async () => {
    if (!file.files[0]) return;
    try { image = await shrink(file.files[0]); removeImg = false; drawPic(); } catch (e) { toast('Nie udało się odczytać zdjęcia', true); }
  });
  drawPic();

  const guess = el('button', { class: 'btn sm ghost', type: 'button', text: 'Uzupełnij z nazwy (AI)' });
  guess.addEventListener('click', () => busy(guess, 'Pytam model…', async () => {
    const s = (await post('thing_suggest', { name: name.value, image })).suggest;
    if (s.brand && !brand.value) brand.value = s.brand;
    if (s.model && !model.value) model.value = s.model;
    if (s.cat) { cat.value = s.cat; newcat.hidden = true; }
    if (image && s.name && !name.value) name.value = s.name;
    toast('Sprawdź propozycję i zapisz');
  }));

  const save = el('button', { class: 'btn primary', type: 'submit', text: 'Zapisz' });
  const row = (label, ...kids) => el('label', { class: 'th-field' }, el('span', { text: label }), ...kids);
  const form = el('form', { class: 'th-form', novalidate: true },
    el('div', { class: 'th-photo' }, pic,
      button(it.img || image ? 'Zmień zdjęcie' : 'Dodaj zdjęcie', () => file.click(), 'sm'), file,
      it.img || image ? button('Usuń zdjęcie', () => { image = null; removeImg = true; drawPic(); }, 'sm ghost') : null,
      data.ai ? guess : null),
    row('Nazwa', name), row('Do czego używam', usage),
    el('div', { class: 'th-cols' }, row('Kategoria', cat, newcat), row('Status', status), row('Jak często', freq), row('Kupiłbym ponownie', again),
      row('Marka', brand), row('Model', model), row('Tagi', tags), row('Rok zakupu', year), row('Cena', price), row('Link', url)),
    el('label', { class: 'th-check' }, noai, el('span', { text: 'Nie dla AI: nie wysyłaj tego przedmiotu do modelu' })),
    el('p', { class: 'sub', text: 'Nie wpisuj numerów seryjnych. Cena, rok i link nie są wysyłane do modelu przy budowaniu profilu.' }),
    el('div', { class: 'th-bar' }, save, button('Anuluj', back, 'ghost'),
      it.url ? el('a', { class: 'btn ghost', href: safeHref(it.url), target: '_blank', rel: 'noopener noreferrer', text: 'Otwórz link' }) : null,
      it.id ? button('Usuń', async e => {
        if (!confirm('Usunąć „' + it.name + '” ze spisu? Zdjęcie i opis też znikną.')) return;
        try { await post('thing_remove', { id: it.id }); toast('Usunięto'); back(); } catch (ex) { toast(ex.message, true); }
      }, 'ghost th-del') : null),
    (it.hist || []).length ? el('details', { class: 'th-more' }, el('summary', { text: 'Poprzednie opisy (' + it.hist.length + ')' }),
      ...it.hist.slice().reverse().map(h => el('p', { class: 'sub', text: fmtShort(h.t) + ': ' + h.usage }))) : null);
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!name.value.trim()) { name.focus(); toast('Podaj nazwę', true); return; }
    if (cat.value === '+' && !newcat.value.trim()) { newcat.focus(); toast('Podaj nazwę kategorii', true); return; }
    busy(save, 'Zapisuję…', async () => {
      const item = { name: name.value, brand: brand.value, model: model.value, usage: usage.value, status: status.value, freq: freq.value, again: again.value,
        tags: tags.value, year: year.value, price: price.value, url: url.value, noai: noai.checked };
      if (it.id) item.id = it.id;
      if (cat.value === '+') item.newcat = newcat.value; else if (cat.value) item.cat = cat.value;
      if (await saveItem(item, { image: image || undefined, image_remove: removeImg || undefined })) { toast('Zapisano'); back(); }
    });
  });
  return el('div', { class: 'th-narrow' }, el('h2', { text: it.id ? it.name : 'Nowy przedmiot' }), form);
}

/* ---------- uzupełnianie opisów po jednej rzeczy ---------- */
function fillView() {
  const left = toFill().filter(it => !F.skipped.has(it.id));
  const stop = () => { F.mode = 'list'; draw(); };
  const it = left[0];
  if (!it) return el('div', { class: 'th-narrow' }, el('p', { text: 'Nie ma więcej rzeczy do uzupełnienia.' }), button('Wróć do spisu', stop, 'primary'));
  const area = el('textarea', { rows: '4', maxlength: '2000', 'aria-label': 'Do czego używam' });
  const save = el('button', { class: 'btn primary', type: 'submit', text: 'Zapisz i dalej' });
  const form = el('form', { class: 'th-form', novalidate: true }, area,
    el('div', { class: 'th-bar' }, save, button('Pomiń', () => { F.skipped.add(it.id); draw(); }), button('Zakończ', stop, 'ghost')));
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!area.value.trim()) { area.focus(); return; }
    busy(save, 'Zapisuję…', async () => { await post('thing_save', { item: { id: it.id, usage: area.value } }); draw(); });
  });
  setTimeout(() => area.focus(), 0);
  return el('div', { class: 'th-narrow' }, el('p', { class: 'sub', text: 'Zostało: ' + left.length }), el('h2', { text: it.name }),
    el('p', { text: (it.ai && it.ai.q) || 'Do czego używasz tej rzeczy?' }), form);
}

/* ---------- profil ---------- */
function claimRow(c) {
  const names = c.items.map(id => data.items.find(it => it.id === id)).filter(Boolean);
  const row = el('div', { class: 'th-claim' });
  const act = (action, text) => async () => { try { await post('things_claim', { id: c.id, action, text }); draw(); } catch (e) { toast(e.message, true); } };
  const fix = () => {
    const area = el('textarea', { rows: '2', maxlength: '300', 'aria-label': 'Popraw wniosek' }); area.value = c.text;
    row.replaceChildren(area, el('div', { class: 'th-bar' }, button('Zapisz', () => act('fix', area.value)(), 'sm primary'), button('Anuluj', draw, 'sm ghost')));
    area.focus();
  };
  row.append(el('p', { text: c.text }),
    el('div', { class: 'th-from' }, 'Na podstawie: ', ...names.map(it => el('button', { type: 'button', text: it.name, onclick: () => { F.edit = it; F.mode = 'edit'; draw(); window.scrollTo(0, 0); } }))),
    el('div', { class: 'th-bar' }, c.st === 'ok' ? el('span', { class: 'th-ok', text: 'potwierdzone' }) : button('Zgadza się', act('ok'), 'sm'),
      button('Popraw', fix, 'sm ghost'), button('Nie', act('no'), 'sm ghost')));
  return row;
}

function profileView() {
  const own = data.items.filter(it => it.status !== 'gone');
  const build = el('button', { class: 'btn primary', type: 'button', text: data.claims.length ? 'Odśwież profil' : 'Zbuduj profil' });
  build.addEventListener('click', () => busy(build, 'Model czyta spis, to może potrwać do 3 minut…', async () => {
    const r = await post('things_profile');
    toast('Nowe wnioski: ' + r.new);
    draw();
  }));
  const stat = (n, label) => el('div', { class: 'th-stat' }, el('b', { text: String(n) }), el('small', { text: label }));
  const byCat = data.cats.map(c => [c.name, own.filter(it => it.cat === c.key).length]).filter(x => x[1]).sort((a, b) => b[1] - a[1]);
  const feed = el('input', { type: 'checkbox' }); feed.checked = data.feed;
  feed.addEventListener('change', async () => { try { await post('things_feed', { on: feed.checked }); toast(feed.checked ? 'Włączone' : 'Wyłączone'); } catch (e) { toast(e.message, true); } });
  return el('div', { class: 'th-narrow' },
    el('div', { class: 'th-stats' }, stat(own.length, 'rzeczy'), stat(own.filter(it => it.usage).length, 'z opisem'),
      stat(own.filter(it => it.status === 'idle').length, 'leży'), stat(own.filter(it => it.status === 'replace').length, 'do wymiany')),
    byCat.length ? el('p', { class: 'sub', text: byCat.map(x => x[0] + ': ' + x[1]).join(' · ') }) : null,
    data.ai ? el('div', { class: 'th-bar' }, build, data.profile_at ? el('span', { class: 'sub', text: 'ostatnio: ' + fmtShort(data.profile_at) }) : null)
      : el('p', { class: 'sub', text: 'Profil wymaga klucza OpenRouter (Gazetki, „Ustawienia OpenRouter”).' }),
    ...Object.entries(KINDS).map(([k, title]) => {
      const list = data.claims.filter(c => c.kind === k);
      return list.length ? el('section', { class: 'th-group' }, el('h2', { text: title }), el('div', { class: 'ui-box' }, ...list.map(claimRow))) : null;
    }),
    el('label', { class: 'th-check' }, feed, el('span', { text: 'Przekazuj krótki profil zainteresowań zadaniu, które szuka okazji. Trafia do zaszyfrowanego feedu w repozytorium; spis, ceny i zdjęcia nie są wysyłane.' })),
    el('p', { class: 'sub', text: 'Darmowi dostawcy modeli mogą zapisywać zapytania. Rzeczy oznaczone „nie dla AI” nie są wysyłane.' }));
}

/* ---------- „Chcę to mieć” ---------- */
let wishLoading = false;
async function loadWish() {
  if (wishLoading) return;
  wishLoading = true;
  try { wish = await api('wish'); draw(); } catch (e) { toast(e.message, true); }
  wishLoading = false;
}
// nie przez post(): r.state to tutaj lista życzeń, nie spis
const wishPost = async (a, body) => { const r = await api(a, { method: 'POST', body }); wish = r.state; return r; };
const zl = v => v.toLocaleString('pl-PL', { maximumFractionDigits: 2 }) + ' zł';
const targetInput = value => el('input', { type: 'text', inputmode: 'decimal', maxlength: '20', value: value == null ? '' : String(value).replace('.', ','),
  placeholder: 'Cena docelowa (zł)', 'aria-label': 'Cena docelowa w złotych' });

function wishRow(w) {
  const row = el('div', { class: 'th-wish' });
  const link = (url, text) => el('a', { href: safeHref(url), target: '_blank', rel: 'noopener noreferrer', text });
  const drop = async () => {
    if (!w.manual) {
      await api('fav', { method: 'POST', body: { id: w.id, on: false } });
      O.S.fav.delete(w.id);
    }
    await wishPost('wish_remove', { id: w.id });
  };
  const run = fn => async () => { try { await fn(); draw(); } catch (e) { toast(e.message, true); } };
  const edit = () => {
    const name = el('input', { type: 'text', maxlength: '200', value: w.name, 'aria-label': 'Nazwa do szukania' });
    const target = targetInput(w.target);
    const c = w.card.own;
    const title = el('input', { type: 'text', maxlength: '200', value: c.title, placeholder: 'Nazwa dla bliskich (domyślnie jak wyżej)', 'aria-label': 'Nazwa dla bliskich' });
    const desc = el('textarea', { maxlength: '600', rows: '3', placeholder: 'Opis dla bliskich, np. kolor, rozmiar', 'aria-label': 'Opis dla bliskich' });
    desc.value = c.desc;
    const url = el('input', { type: 'url', maxlength: '1000', value: c.url, placeholder: 'Inny link do sklepu (opcjonalnie)', 'aria-label': 'Link do sklepu dla bliskich' });
    const form = el('form', { class: 'th-wish-edit', novalidate: true }, name, target,
      el('small', { text: 'Na liście życzeń:' }), title, desc, url,
      el('div', { class: 'th-bar' }, el('button', { class: 'btn sm primary', type: 'submit', text: 'Zapisz' }), button('Anuluj', draw, 'sm ghost')));
    form.addEventListener('submit', e => { e.preventDefault(); run(async () => {
      await wishPost('wish_save', { id: w.id, name: name.value, target: target.value });
      await wishPost('wish_card', { id: w.id, title: title.value, desc: desc.value, url: url.value });
    })(); });
    row.replaceChildren(form);
    name.focus();
  };
  const b = w.best;
  const facts = [w.price ? 'przy zapisaniu: ' + w.price + (w.shop ? ', ' + w.shop : '') : null,
    w.target != null ? 'cel: ' + zl(w.target) : null, w.added ? 'dodano ' + fmtShort(w.added) : null].filter(Boolean).join(' · ');
  row.append(el('span', { class: 'th-pic' }, w.image ? el('img', { src: w.image, alt: '', loading: 'lazy' }) : icon('box')),
    el('div', { class: 'th-wish-main' },
      el('b', {}, w.url ? link(w.url, w.name) : w.name),
      w.reserved ? el('small', { class: 'th-res', text: 'Zarezerwowane: ' + w.reserved.name + ' (' + fmtShort(w.reserved.at) + ')' }) : null,
      el('small', { text: facts }),
      b ? el('small', { class: b.good ? 'th-ok' : '' }, (b.good ? 'Okazja: ' : 'Ostatnio znalezione: '), link(b.url, (b.price || '') + (b.shop ? ', ' + b.shop : '')), b.good ? ' (' + b.good + ')' : '')
        : el('small', { class: 'th-empty', text: 'jeszcze nic nie znaleziono' }),
      w.alerted ? el('small', { text: 'ALERT wysłany ' + fmtShort(w.alerted) }) : null,
      w.card.desc ? el('small', { text: 'Opis: ' + w.card.desc }) : null,
      wish.lists.length ? el('div', { class: 'ui-chips th-wish-lists', role: 'group', 'aria-label': 'Listy życzeń z tą rzeczą' }, ...wish.lists.map(l => {
        const on = l.items.includes(w.id);
        return el('button', { type: 'button', class: 'ui-chip' + (on ? ' on' : ''), 'aria-pressed': String(on), text: (on ? '✓ ' : '+ ') + l.name,
          onclick: run(() => wishPost('wish_list_item', { id: l.id, item: w.id, on: !on })) });
      })) : null,
      !w.card.url && wish.lists.some(l => l.items.includes(w.id)) ? el('small', { class: 'th-warn', text: 'Brak linku do sklepu. Dodaj go w „Edytuj”.' }) : null),
    el('div', { class: 'th-wish-acts' },
      el('a', { class: 'btn sm th-ceneo', href: safeHref(w.ceneo), target: '_blank', rel: 'noopener noreferrer', title: 'Szukaj w Ceneo', 'aria-label': 'Szukaj w Ceneo: ' + w.name + ' (nowe okno)' }),
      button('Edytuj', edit, 'sm'),
      button('Mam to', run(async () => {
        await post('thing_save', { item: { name: w.name.slice(0, 160), url: w.url, price: w.price || '' }, image_from: w.image ? w.image.split('?')[0] : undefined });
        await drop();
        toast('Przeniesione do spisu');
      }), 'sm ghost'),
      button('Usuń', run(async () => { if (confirm('Usunąć „' + w.name + '” z listy?' + (w.manual ? '' : ' Zniknie też z Wybranych.'))) await drop(); }), 'sm ghost')));
  return row;
}

const listUrl = l => new URL('zyczenia.php?k=' + l.token, location.href.split('#')[0]).href;

function wishLists() {
  const name = el('input', { type: 'text', maxlength: '40', placeholder: 'Nazwa listy, np. imię', 'aria-label': 'Nazwa nowej listy życzeń' });
  const add = el('button', { class: 'btn', type: 'submit' }, icon('plus'), 'Utwórz listę');
  const form = el('form', { class: 'th-add th-wish-add', novalidate: true }, name, add);
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!name.value.trim()) { name.focus(); return; }
    busy(add, 'Tworzę…', async () => { await wishPost('wish_list_new', { name: name.value }); draw(); });
  });
  const copy = async l => {
    try { await navigator.clipboard.writeText(listUrl(l)); toast('Link skopiowany'); } catch (e) { prompt('Skopiuj link:', listUrl(l)); }
  };
  const copyPass = async p => {
    try { await navigator.clipboard.writeText(p); toast('Hasło skopiowane'); } catch (e) { prompt('Skopiuj hasło:', p); }
  };
  const newPass = async l => {
    if (l.pass && !confirm('Wygenerować nowe hasło dla listy „' + l.name + '”? Stare przestanie działać.')) return;
    try { await wishPost('wish_list_pass', { id: l.id }); draw(); toast('Nowe hasło jest przy liście'); } catch (e) { toast(e.message, true); }
  };
  const rows = wish.lists.map(l => {
    const n = l.items.filter(id => wish.items.some(w => w.id === id)).length;
    const got = wish.items.filter(w => w.reserved?.list === l.id).map(w => w.name);
    return el('div', { class: 'th-wish' },
      el('div', { class: 'th-wish-main' }, el('b', { text: l.name }), el('small', { text: 'pozycji: ' + n + (l.pass ? '' : ' · hasło: ' + l.name) }),
        l.pass ? el('small', {}, 'hasło: ', el('code', { class: 'th-pass', text: l.pass })) : null,
        got.length ? el('small', { class: 'th-res', text: 'Zarezerwowane: ' + got.join(', ') }) : null),
      el('div', { class: 'th-wish-acts' },
        button('Kopiuj link', () => copy(l), 'sm primary'),
        l.pass ? button('Kopiuj hasło', () => copyPass(l.pass), 'sm') : null,
        button(l.pass ? 'Nowe hasło' : 'Wygeneruj hasło', () => newPass(l), 'sm ghost'),
        n < wish.items.length ? button('Dodaj wszystkie', async () => {
          try { await wishPost('wish_list_all', { id: l.id }); draw(); toast('Na liście „' + l.name + '” są wszystkie rzeczy'); } catch (e) { toast(e.message, true); }
        }, 'sm') : null,
        el('a', { class: 'btn sm ghost', href: listUrl(l), target: '_blank', rel: 'noopener', text: 'Podgląd' }),
        button('Usuń listę', async () => {
          if (!confirm('Usunąć listę „' + l.name + '”? Link przestanie działać, a jej rezerwacje znikną.')) return;
          try { await wishPost('wish_list_del', { id: l.id }); draw(); } catch (e) { toast(e.message, true); }
        }, 'sm ghost')));
  });
  return el('section', { class: 'th-group' }, el('h2', { text: 'Listy życzeń dla bliskich' }),
    el('p', { class: 'sub', text: 'Utwórz listę, zaznacz przy rzeczach, co ma na niej być, i wyślij link. Hasłem jest nazwa listy, chyba że wygenerujesz trudniejsze. Przy zarezerwowanej rzeczy zobaczysz, z której listy ją zarezerwowano.' }),
    form, rows.length ? el('div', { class: 'ui-box' }, ...rows) : null);
}

function wishView() {
  if (!wish) return el('div', { class: 'skel', style: 'height:160px' });
  const text = el('input', { type: 'text', maxlength: '1200', placeholder: 'Nazwa z modelem albo link', 'aria-label': 'Nazwa albo link' });
  const target = targetInput(null);
  const add = el('button', { class: 'btn primary', type: 'submit' }, icon('plus'), 'Dodaj');
  const form = el('form', { class: 'th-add th-wish-add', novalidate: true }, text, target, add);
  form.addEventListener('submit', e => {
    e.preventDefault();
    if (!text.value.trim()) { text.focus(); return; }
    busy(add, 'Dodaję…', async () => { await wishPost('wish_add', { text: text.value, target: target.value }); draw(); });
  });
  return el('div', {},
    el('p', { class: 'sub', text: 'Tu trafia wszystko z serduszkiem. ALERT na ' + wish.mail + ' przychodzi, gdy cena spadnie do docelowej, a bez niej o co najmniej ' + wish.drop + '% względem ceny z chwili zapisania.' }),
    form,
    wishLists(),
    el('h2', { class: 'th-wish-h', text: 'Twoje rzeczy' }),
    wish.items.length ? el('div', { class: 'ui-box' }, ...wish.items.map(wishRow))
      : el('div', { class: 'ui-box' }, el('p', { class: 'ui-none', text: 'Lista jest pusta. Kliknij serduszko przy ofercie albo dopisz rzecz powyżej.' })));
}

/* ---------- ekran ---------- */
function draw() {
  if (here() !== 'rzeczy' || !data) return;
  if (F.mode === 'edit') { view.replaceChildren(el('div', { class: 'th-page' }, editView())); return; }
  if (F.mode === 'fill') { view.replaceChildren(el('div', { class: 'th-page' }, fillView())); return; }
  const tab = (key, text) => el('button', { type: 'button', class: F.tab === key ? 'on' : '', 'aria-pressed': String(F.tab === key), text, onclick: () => { F.tab = key; draw(); } });
  if (F.tab === 'wish' && !wish) { loadWish(); }
  view.replaceChildren(el('div', { class: 'th-page' },
    el('div', { class: 'ui-head' }, el('div', {}, el('h1', { text: F.tab === 'wish' ? 'Śledzone' : 'Moje rzeczy' }), el('p', { class: 'sub', text: 'Widoczne tylko dla Ciebie' }))),
    F.tab === 'wish' ? el('div', { class: 'ui-tabs' }, O.trackTabs('chce'))
      : el('div', { class: 'ui-chips', role: 'group', 'aria-label': 'Widok' }, tab('list', 'Spis'), tab('profile', 'Profil')),
    F.tab === 'wish' ? null : seekBox(),
    F.tab === 'list' ? listView() : F.tab === 'wish' ? wishView() : profileView()));
}

async function viewThings() {
  if (here() !== 'rzeczy') return;
  view.replaceChildren(el('div', { class: 'skel', style: 'height:240px' }));
  data = await api('things');
  wish = null;
  F.mode = 'list'; F.edit = null;
  F.tab = askedTab() || (F.tab === 'wish' ? 'list' : F.tab);
  draw();
}
O.routes.rzeczy = viewThings;

/* ---------- znaczniki i „Mam to” na kartach ofert ---------- */
let marks = null, loading = null;
const words = s => String(s || '').toLowerCase().replace(/ł/g, 'l').normalize('NFD').replace(/[\u0300-\u036f]/g, '').split(/[^a-z0-9]+/).filter(Boolean);
const stem = (word, have) => word.length >= 5 ? have.startsWith(word.slice(0, -1)) : have === word;
const FOR = new Set(['do', 'dla', 'pod', 'for']);

/* słowa, po których widać, że oferta to dodatek do rzeczy, a nie ona sama */
const PARTS = new Set(['etui', 'pokrowiec', 'zasilacz', 'ladowarka', 'kabel', 'przewod', 'dysk', 'pamiec', 'bateria', 'akumulator', 'filtr', 'uchwyt', 'szklo', 'folia', 'adapter', 'pasek', 'wklad', 'koncowka', 'kask', 'torba', 'bagaznik', 'mocowanie', 'stojak', 'ramka', 'obudowa']);

/* „masz już”: ta sama oferta, ta sama nazwa albo kod modelu; reszta to „pasuje do” */
function match(o) {
  const t = words(o.title), line = t.join(' ');
  let has = null, fits = null, topic = 0;
  for (const m of marks || []) {
    const name = words(m.name);
    const addon = t.some(w => (FOR.has(w) || PARTS.has(w)) && !name.includes(w));
    let own = (o.id && m.ids.includes(o.id)) || (o.url && m.url === o.url) || m.names.some(n => words(n).join(' ') === line);
    if (!own && name.length >= 3 && (name.length >= 4 || name.some(w => w.length >= 4 && /\d/.test(w) && /[a-z]/.test(w)))) {
      // długie nazwy ze sklepów: większość słów i wszystkie z cyframi
      const hit = name.filter(w => t.includes(w)).length;
      if (hit >= 3 && hit >= 0.8 * name.length && name.every(w => !/\d/.test(w) || t.includes(w))) { if (addon) fits = fits || m; else own = true; }
    }
    if (own) has = has || m;
    else for (const set of m.own) {
      if (!set.every(w => t.includes(w))) continue;
      if (addon) fits = fits || m; else has = has || m;
    }
    if (m.acc.some(a => a.every(w => t.some(x => stem(w, x))))) fits = fits || m;
    if (m.topics.some(x => t.includes(x))) topic = 1;
  }
  return { has, fits: has ? null : fits, score: has ? 0 : (fits ? 3 : 0) + topic };
}
O.fit = title => match({ title }).score;

const loadMarks = () => loading ||= api('things_marks').then(r => { marks = r.marks; unwish(r.unwished); }).catch(() => { marks = []; }).finally(() => { loading = null; });

/* posiadana rzecz: wyraźny znaczek, bez serduszka i bez „Mam to”; przy „chcę wymienić” serduszko zostaje */
function mark(card) {
  const o = card.okzItem, m = match(o), foot = card.querySelector('.foot');
  card.querySelectorAll('.th-mark, .th-own, .th-badge').forEach(x => x.remove());
  const owned = !!m.has && m.has.status !== 'replace';
  card.classList.toggle('th-owned', owned);
  if (!foot) return;
  if (owned) (card.querySelector('.media') || card.querySelector('.body') || card).prepend(el('span', { class: 'th-badge', text: '✓ Mam to już' }));
  if (m.has || m.fits) foot.before(el('p', { class: 'th-mark' + (m.has ? ' has' : ''),
    text: m.has ? (owned ? 'Mam to już: ' : 'Mam to (chcę wymienić): ') + m.has.name : 'Pasuje do: ' + m.fits.name }));
  if (m.has) return;
  const btn = el('button', { class: 'th-own', type: 'button', text: 'Mam to', title: 'Dodaj do Moich rzeczy' });
  btn.addEventListener('click', () => busy(btn, 'Dodaję…', async () => {
    const r = await post('thing_save', { item: { name: o.title.slice(0, 160), url: o.url, price: o.price }, image_from: o.image ? o.image.split('?')[0] : undefined });
    toast(r.dup ? 'Mam to już: ' + r.dup.name : 'Dodano do Moich rzeczy');
    marks = null;
    await loadMarks();
    view.querySelectorAll('article.card').forEach(c => { if (c.okzItem) mark(c); });
  }));
  foot.insertBefore(btn, foot.lastElementChild);
}

async function decorate() {
  const cards = [...view.querySelectorAll('article.card')].filter(c => c.okzItem && !c.okzDone);
  if (!cards.length) return;
  cards.forEach(c => { c.okzDone = true; });
  if (!marks) await loadMarks();
  cards.forEach(mark);
}
new MutationObserver(() => { decorate(); }).observe(view, { childList: true, subtree: true });

})();
