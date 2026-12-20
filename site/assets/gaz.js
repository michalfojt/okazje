/* Okno „Wgraj PDF” w Gazetkach: strony -> obrazy (pdf.js) -> model przez gaz.php -> podgląd -> import. */
(function () {
'use strict';
const O = window.OKZ;
if (!O || O.LIMITED || O.GUEST) return;
const { el, icon, toast } = O;
const CSRF = document.querySelector('meta[name="csrf"]').content;
const GAP = 3500; // darmowe modele: 20 zapytań na minutę
const jobs = [];
const autoSkip = new WeakSet(); // pozycje oznaczone na stronie jako „nie interesuje mnie” (odznaczone przy imporcie)
const skipChecked = new WeakSet();
let cfg = null, running = false, prefer = '', model = 'auto', onDone = null, root = null, lastCall = 0;
let paidOn = false, paidInfo = null, paidErr = '', paidLoading = false, paidPick = ''; // płatne modele: tylko na wyraźne życzenie
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function call(a, body) {
  const r = await fetch('gaz.php?a=' + a, {
    method: body ? 'POST' : 'GET', credentials: 'same-origin',
    headers: body ? { 'X-CSRF': CSRF, 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
  });
  let j = null;
  try { j = await r.json(); } catch (e) { /* np. strona błędu serwera */ }
  if (!r.ok || !j) throw new Error((j && j.error) || 'Błąd serwera (' + r.status + ')');
  return j;
}

let pdfjs = null;
async function loadPdfjs() {
  if (!pdfjs) {
    pdfjs = await import(new URL('pdfjs.php?f=pdf.min.mjs', location.href).href);
    pdfjs.GlobalWorkerOptions.workerSrc = 'pdfjs.php?f=pdf.worker.min.mjs';
  }
  return pdfjs;
}

async function render(doc, n, side, quality) {
  const page = await doc.getPage(n);
  const base = page.getViewport({ scale: 1 });
  const viewport = page.getViewport({ scale: side / Math.max(base.width, base.height) });
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(viewport.width);
  canvas.height = Math.round(viewport.height);
  await page.render({ canvas, canvasContext: canvas.getContext('2d'), viewport, background: '#fff', intent: 'print' }).promise;
  let url = canvas.toDataURL('image/jpeg', quality);
  if (url.length > 3500000) url = canvas.toDataURL('image/jpeg', 0.6);
  canvas.width = canvas.height = 0;
  page.cleanup();
  return url;
}

const usd = v => (v < 0.01 ? '<0,01' : v.toFixed(2).replace('.', ',')) + ' USD';
const clock = s => (s < 60 ? s + ' s' : Math.floor(s / 60) + ' min ' + (s % 60) + ' s');
const short = m => String(m || '').replace(/^.*\//, '').replace(/:free$/, '');

/* podgląd na żywo: czytana strona, pasek stron i to, co model już rozpoznał */
function liveView(job, busy) {
  if (!job.total) return null;
  const done = Object.keys(job.pages).map(Number);
  const reading = job.now && job.now.page;
  const last = Object.keys(job.log).map(Number).sort((a, b) => a - b).pop() || 0;
  const shown = job.view || reading || last || done[0] || 1;
  const res = job.pages[shown];
  const scanning = shown === reading && !res;

  const strip = el('div', { class: 'gz-strip' });
  for (let n = 1; n <= job.total; n++) {
    const state = job.pages[n] ? ' ok' : n === reading ? ' now' : '';
    const b = el('button', { type: 'button', class: 'gz-pg' + state + (n === shown ? ' sel' : ''), text: String(n), title: job.pages[n] ? 'pozycji: ' + job.pages[n].items.length : n === reading ? 'czytana teraz' : 'czeka' });
    b.disabled = !job.pages[n] && n !== reading;
    b.addEventListener('click', () => { job.view = n; draw(); });
    strip.append(b);
  }
  const follow = el('button', { type: 'button', class: 'btn sm', text: 'Śledź na bieżąco' });
  follow.addEventListener('click', () => { job.view = 0; draw(); });

  const pic = el('div', { class: 'gz-pic' + (scanning ? ' scan' : '') });
  if (job.images[shown]) pic.append(el('img', { src: job.images[shown], alt: 'Strona ' + shown }));
  else pic.append(el('p', { class: 'hint', text: res ? 'Stronę odczytano wcześniej, obraz nie jest przechowywany.' : 'Przygotowuję obraz strony…' }));

  const info = scanning
    ? el('p', { class: 'gz-wait' }, el('span', { text: 'Model czyta stronę ' + shown + ' · ' }), el('span', { 'data-since': String(job.now.since), text: clock(Math.round((Date.now() - job.now.since) / 1000)) }))
    : el('p', { class: 'sub', text: res ? 'Strona ' + shown + ': pozycji ' + res.items.length + (job.log[shown] ? ' · ' + short(job.log[shown].model) + ' · ' + clock(job.log[shown].secs) : '') : 'Strona ' + shown });
  const row = (it, n) => el('li', {}, el('b', { text: it.name }),
    el('span', { text: [it.price, it.old_price ? 'było ' + it.old_price : '', it.deal, n ? 'str. ' + n : ''].filter(Boolean).join(' · ') }));
  const side = el('div', { class: 'gz-side' }, info);
  if (res) side.append(res.items.length ? el('ul', { class: 'gz-found' }, ...res.items.map(it => row(it))) : el('p', { class: 'hint', text: 'Na tej stronie model nie znalazł promocji.' }));
  else {
    // w czasie czekania pokazujemy ostatnio rozpoznane
    const recent = done.filter(n => job.log[n]).sort((a, b) => b - a).flatMap(n => job.pages[n].items.map(it => row(it, n))).slice(0, 12);
    if (recent.length) side.append(el('p', { class: 'sub', text: 'Ostatnio rozpoznane' }), el('ul', { class: 'gz-found' }, ...recent));
  }

  const secs = Object.values(job.log).map(x => x.secs);
  const left = job.total - done.length;
  const eta = busy && secs.length && left ? ' · zostało ok. ' + clock(Math.round(left * Math.max(GAP / 1000, secs.reduce((a, b) => a + b, 0) / secs.length))) : '';
  const det = el('details', { class: 'gz-live' }, el('summary', { text: 'Podgląd odczytu' + eta }), strip, job.view ? follow : null, el('div', { class: 'gz-split' }, pic, side));
  det.open = job.live;
  det.addEventListener('toggle', () => { if (det.isConnected) job.live = det.open; });
  return det;
}

/* wyniki stron zostają w przeglądarce, więc po limicie lub odświeżeniu nie czytamy ich drugi raz */
const store = {
  get: h => { try { return JSON.parse(localStorage.getItem('okz-gaz-' + h)) || {}; } catch (e) { return {}; } },
  set: (h, v) => { try { localStorage.setItem('okz-gaz-' + h, JSON.stringify(v)); } catch (e) { /* brak miejsca */ } },
  del: h => { try { localStorage.removeItem('okz-gaz-' + h); } catch (e) { /* nic */ } },
};

const common = list => {
  const c = {};
  list.filter(Boolean).forEach(v => { c[v] = (c[v] || 0) + 1; });
  return Object.keys(c).sort((a, b) => c[b] - c[a])[0] || '';
};

async function addFiles(files) {
  for (const f of files) {
    if (!/\.pdf$/i.test(f.name)) { toast(f.name + ': to nie jest PDF', true); continue; }
    const digest = await crypto.subtle.digest('SHA-256', await f.arrayBuffer());
    const hash = [...new Uint8Array(digest)].map(b => b.toString(16).padStart(2, '0')).join('').slice(0, 16);
    if (jobs.some(j => j.hash === hash)) continue;
    jobs.push({ file: f, hash, pages: store.get(hash), total: 0, status: 'w kolejce', error: '', form: null, removed: new Set(), imported: false, images: {}, log: {}, now: null, view: 0, live: true });
  }
  draw();
  run();
}

async function readJob(job) {
  const lib = await loadPdfjs();
  const task = lib.getDocument({ data: new Uint8Array(await job.file.arrayBuffer()), wasmUrl: new URL('pdfjs.php?f=wasm/', location.href).href });
  try {
    const doc = await task.promise;
    job.total = doc.numPages;
    job.cover = await render(doc, 1, 480, 0.8);
    let failed = 0;
    for (let n = 1; n <= doc.numPages; n++) {
      if (job.pages[n]) continue;
      job.status = 'strona ' + n + ' z ' + doc.numPages;
      draw();
      const image = await render(doc, n, 2000, 0.85);
      let res = null;
      job.images[n] = image;
      job.now = { page: n, since: Date.now() };
      draw();
      for (let attempt = 0; attempt < 3; attempt++) {
        await sleep(Math.max(0, lastCall + (job.paid ? 0 : GAP) - Date.now()));
        lastCall = Date.now();
        try { res = await call('page', { image, page: n, model: job.paid || model, prefer: job.paid ? '' : prefer }); }
        catch (e) { res = { status: 'retry', wait: 10, error: e.message }; }
        if (res.status !== 'retry') break;
        job.error = res.error;
        job.status = 'strona ' + n + ': ponawiam za ' + res.wait + ' s';
        draw();
        await sleep(res.wait * 1000);
      }
      if (res.status === 'stop') { job.error = res.error; return false; }
      if (res.status === 'ok') {
        if (!job.paid) prefer = res.model;
        if (typeof res.cost === 'number') job.cost = (job.cost || 0) + res.cost;
        job.log[n] = { model: res.model, secs: Math.round((Date.now() - job.now.since) / 1000) };
        job.pages[n] = res;
        job.error = '';
        store.set(job.hash, job.pages);
      } else if (++failed >= 3) return false; // coś jest nie tak, nie zużywaj limitu
    }
    return true;
  } finally {
    job.now = null;
    await task.destroy();
  }
}

const itemsOf = job => Object.keys(job.pages).map(Number).sort((a, b) => a - b).flatMap(n => job.pages[n].items);

/* Pozycje, które na liście Gazetek oznaczyłeś jako „nie interesuje mnie”, są na starcie odznaczone w tabeli importu. */
async function markSkipped(job) {
  const items = itemsOf(job);
  const fresh = items.filter(it => !skipChecked.has(it));
  if (!fresh.length) return;
  try {
    const r = await call('skipmask', { names: fresh.map(it => it.name || '') });
    fresh.forEach((it, i) => {
      skipChecked.add(it);
      if (!r.mask[i]) return;
      autoSkip.add(it);
      const idx = items.indexOf(it);
      if (idx >= 0) job.removed.add(idx);
    });
  } catch (e) { /* bez tego import też działa, pozycje zostają zaznaczone */ }
}

async function run() {
  if (running) return;
  running = true;
  let job;
  while ((job = jobs.find(j => j.status === 'w kolejce'))) {
    try {
      // indeksy odznaczonych pozycji zmieniają się, gdy dopisują się brakujące strony, więc pilnujemy samych pozycji
      const before = itemsOf(job), off = [...job.removed].map(i => before[i]);
      const ok = await readJob(job);
      const after = itemsOf(job);
      job.removed = new Set(after.map((it, i) => (off.includes(it) ? i : -1)).filter(i => i >= 0));
      await markSkipped(job);
      const missing = job.total - Object.keys(job.pages).length;
      job.paid = '';
      job.status = missing ? 'nieodczytane strony: ' + missing : 'gotowe do sprawdzenia';
      if (!ok) { jobs.filter(j => j.status === 'w kolejce').forEach(j => { j.status = 'wstrzymane'; }); }
    } catch (e) {
      job.paid = '';
      job.status = 'błąd';
      job.error = e.message || String(e);
    }
    draw();
  }
  running = false;
  draw();
}

function card(job) {
  const items = itemsOf(job);
  const busy = job.status === 'w kolejce' || job.status.startsWith('strona');
  const done = Object.keys(job.pages).length;
  const subText = () => job.status + (job.total ? ' · odczytane ' + done + '/' + job.total : '') + ' · pozycji ' + (items.length - job.removed.size)
    + (job.paid ? ' · płatny model: ' + short(job.paid) : '') + (job.cost ? ' · koszt ok. ' + usd(job.cost) : '');
  const sub = el('span', { class: 'sub', text: subText() });
  const box = el('div', { class: 'gz-job' }, el('div', { class: 'gz-head' }, el('b', { text: job.file.name }), sub));
  if (job.total) box.append(el('progress', { max: job.total, value: done }));
  if (job.error) box.append(el('p', { class: 'form-err', text: job.error }));
  if (job.imported) return box;
  const live = liveView(job, busy);
  if (live) box.append(live);
  if (busy) return box;

  if (!job.total || done < job.total) {
    const again = el('button', { class: 'btn sm', type: 'button', text: job.total ? 'Odczytaj brakujące strony' : 'Spróbuj ponownie' });
    again.addEventListener('click', () => { job.status = 'w kolejce'; job.error = ''; draw(); run(); });
    box.append(again);
  }
  if (!items.length) return box;

  if (!job.form) {
    const res = Object.values(job.pages);
    const shop = common(res.map(r => r.shop));
    job.form = {
      shop: cfg.shops.find(s => s.toLowerCase() === shop.toLowerCase()) || shop,
      valid_from: common(res.map(r => r.valid_from)), valid_to: common(res.map(r => r.valid_to)), url: '',
    };
  }
  const field = (label, key, type, extra) => {
    const i = el('input', { type, value: job.form[key], ...extra });
    i.addEventListener('input', () => { job.form[key] = i.value; });
    return el('label', {}, el('span', { text: label }), i);
  };
  const list = el('datalist', { id: 'gz-shops' }, ...cfg.shops.map(s => el('option', { value: s })));
  box.append(el('div', { class: 'gz-form' }, list,
    field('Sklep', 'shop', 'text', { list: 'gz-shops' }), field('Od', 'valid_from', 'date'), field('Do', 'valid_to', 'date'),
    field('Adres gazetki (opcjonalnie)', 'url', 'url')));

  const nSkip = items.filter(it => autoSkip.has(it)).length;
  const rows = items.map((it, i) => {
    const x = el('input', { type: 'checkbox', 'aria-label': 'Importuj ' + it.name });
    x.checked = !job.removed.has(i);
    // bez przerysowania panelu, żeby lista nie wracała na początek
    x.addEventListener('change', () => { x.checked ? job.removed.delete(i) : job.removed.add(i); sub.textContent = subText(); });
    return el('tr', { class: autoSkip.has(it) ? 'gz-skip' : '' }, el('td', {}, x), el('td', { text: String(it.page || '') }),
      el('td', {}, it.name + (it.size ? ' · ' + it.size : ''), autoSkip.has(it) ? el('small', { class: 'gz-skiptag', text: ' nie interesuje mnie' }) : null),
      el('td', { text: it.price || '' }), el('td', { text: it.old_price || '' }), el('td', { text: it.deal || '' }));
  });
  const det = el('details', {}, el('summary', { text: 'Pozycje (odznacz błędne)' }),
    el('div', { class: 'gz-scroll' }, el('table', {}, el('thead', {}, el('tr', {}, ...['', 'str.', 'Nazwa', 'Cena', 'Regularna', 'Warunek'].map(t => el('th', { text: t })))), el('tbody', {}, ...rows))));
  det.open = !!job.open;
  det.addEventListener('toggle', () => { job.open = det.open; });

  const err = el('p', { class: 'form-err', hidden: true });
  const imp = el('button', { class: 'btn primary', type: 'button', text: 'Importuj' });
  imp.addEventListener('click', async () => {
    imp.disabled = true; err.hidden = true;
    try {
      const r = await call('import', { ...job.form, hash: job.hash, cover: job.cover, items: items.filter((_, i) => !job.removed.has(i)) });
      job.imported = true;
      job.status = 'zaimportowano: pozycji ' + r.items + ', nowych trafień w Twoich produktach ' + r.hits;
      store.del(job.hash);
      draw();
      if (onDone) await onDone();
    } catch (e) {
      err.textContent = e.message; err.hidden = false; imp.disabled = false;
    }
  });
  if (live && !job.view) live.open = false; // po odczycie najważniejsza jest tabela
  if (nSkip) box.append(el('p', { class: 'hint', text: 'Odznaczono ' + nSkip + ' ' + (nSkip === 1 ? 'pozycję' : 'pozycji') + ' oznaczonych wcześniej jako „nie interesuje mnie”. Zaznacz je w tabeli, jeśli jednak mają się zaimportować.' }));
  box.append(det, err, imp);
  return box;
}

function settings() {
  const key = el('input', { type: 'password', autocomplete: 'off', placeholder: cfg.has_key ? 'zapisany (wpisz, aby zmienić)' : 'sk-or-...' });
  const paid = el('input', { type: 'text', value: cfg.paid_model, placeholder: 'puste = tylko darmowe', spellcheck: 'false' });
  const btn = el('button', { class: 'btn sm', type: 'button', text: 'Zapisz' });
  btn.addEventListener('click', async () => {
    try {
      await call('save', { key: key.value, paid_model: paid.value });
      cfg = await call('state'); model = 'auto'; toast('Zapisano'); draw();
    } catch (e) { toast(e.message, true); }
  });
  const d = el('details', {}, el('summary', { text: 'Ustawienia OpenRouter' }),
    el('div', { class: 'gz-form' }, el('label', {}, el('span', { text: 'Klucz API' }), key), el('label', {}, el('span', { text: 'Płatny model (opcjonalnie)' }), paid), btn));
  d.open = !cfg.has_key;
  return d;
}

const money = (usdVal, rate) => usd(usdVal) + (rate ? ' (ok. ' + (usdVal * rate).toFixed(2).replace('.', ',') + ' zł)' : '');

async function loadPaid() {
  paidLoading = true; paidErr = ''; draw();
  try { paidInfo = await call('paid'); if (!paidPick || !paidInfo.models.some(m => m.id === paidPick)) paidPick = ''; }
  catch (e) { paidErr = e.message; }
  paidLoading = false; draw();
}

/* Płatne modele: lista pojawia się po zaznaczeniu pola, a płatny odczyt zaczyna się dopiero po kliknięciu przycisku. */
function paidBox() {
  const chk = el('input', { type: 'checkbox' });
  chk.checked = paidOn;
  chk.addEventListener('change', () => { paidOn = chk.checked; if (paidOn && !paidInfo) loadPaid(); else draw(); });
  const box = el('div', { class: 'gz-paid' },
    el('label', { class: 'gz-chk' }, chk, el('span', { text: 'Włącz płatne modele (koszt z salda OpenRouter)' })));
  if (!paidOn) return box;
  if (paidLoading) return (box.append(el('p', { class: 'sub', text: 'Pobieram listę modeli i cennik z OpenRoutera…' })), box);
  if (paidErr) return (box.append(el('p', { class: 'form-err', text: paidErr })), box);
  if (!paidInfo || !paidInfo.models.length) return (box.append(el('p', { class: 'sub', text: 'OpenRouter nie podał teraz cennika modeli z obsługą obrazów. Spróbuj za chwilę.' })), box);
  const rate = paidInfo.usd_pln;
  const rows = paidInfo.models.map(m => {
    const r = el('input', { type: 'radio', name: 'gz-paid', value: m.id });
    r.checked = paidPick === m.id;
    r.addEventListener('change', () => { paidPick = m.id; draw(); });
    return el('label', { class: 'gz-opt' + (paidPick === m.id ? ' sel' : '') }, r,
      el('span', { class: 'gz-opt-name' }, el('b', { text: m.name }), el('small', { text: m.id })),
      el('span', { class: 'gz-opt-cost' }, el('b', { text: m.est100 ? 'ok. ' + money(m.est100, rate) : 'brak ceny' }), el('small', { text: 'za gazetkę 100 stron' })));
  });
  const jobsToRead = jobs.filter(j => !j.imported && (!j.total || Object.keys(j.pages).length < j.total));
  const go = el('button', { class: 'btn primary', type: 'button', text: 'Rozpoznaj gazetkę płatnym modelem' });
  go.disabled = !paidPick || !jobsToRead.length;
  go.title = !jobsToRead.length ? 'Najpierw wybierz plik PDF' : !paidPick ? 'Wybierz model z listy' : '';
  go.addEventListener('click', () => {
    const m = paidInfo.models.find(x => x.id === paidPick);
    if (!m) return;
    jobsToRead.forEach(j => {
      j.paid = m.id; j.error = '';
      if (!(j.status === 'w kolejce' || j.status.startsWith('strona'))) j.status = 'w kolejce'; // trwający odczyt przejdzie na płatny model przy następnej próbie
    });
    toast('Płatny odczyt: ' + m.name);
    draw(); run();
  });
  box.append(el('div', { class: 'gz-opts' }, ...rows),
    el('p', { class: 'hint', text: (paidInfo.balance != null ? 'Saldo OpenRouter: ' + money(paidInfo.balance, rate) + '. ' : '')
      + 'Koszt jest szacunkiem (ok. ' + paidInfo.est_in + ' tokenów wejścia i ' + paidInfo.est_out + ' wyjścia na stronę). Rzeczywisty bywa niższy lub wyższy, bo obrazy liczą się u modeli różnie. Po odczycie przy gazetce pokaże się faktyczny koszt.' }),
    go);
  return box;
}

function draw() {
  const job = jobs.find(j => j.now);
  document.title = job ? '(' + Object.keys(job.pages).length + '/' + job.total + ') okazje' : 'okazje';
  if (!root || !cfg) return;
  const scroll = [...root.querySelectorAll('.gz-found')].map(x => x.scrollTop);
  const sel = el('select', { 'aria-label': 'Model' }, el('option', { value: 'auto', text: 'Darmowe (automatycznie)' }),
    ...cfg.free.map(m => el('option', { value: m, text: m })),
    cfg.paid_model ? el('option', { value: cfg.paid_model, text: cfg.paid_model + ' (płatny)' }) : null);
  sel.value = model;
  sel.addEventListener('change', () => { model = sel.value; });
  const input = el('input', { type: 'file', accept: 'application/pdf,.pdf', multiple: true, hidden: true });
  input.addEventListener('change', () => addFiles([...input.files]));
  const pick = el('button', { class: 'btn primary', type: 'button' }, icon('plus'), 'Wybierz pliki PDF');
  pick.disabled = !cfg.has_key;
  pick.addEventListener('click', () => input.click());
  const drop = el('div', { class: 'gz-drop' }, pick, input, el('span', { class: 'sub', text: 'albo przeciągnij je tutaj. Nie zamykaj karty podczas odczytu.' }));
  drop.addEventListener('dragover', e => e.preventDefault());
  drop.addEventListener('drop', e => { e.preventDefault(); if (cfg.has_key) addFiles([...e.dataTransfer.files]); });
  root.replaceChildren(drop, el('label', { class: 'gz-model' }, el('span', { text: 'Model' }), sel), paidBox(), ...jobs.map(card), settings());
  root.querySelectorAll('.gz-found').forEach((x, i) => { x.scrollTop = scroll[i] || 0; });
}

/* licznik czekania odświeżamy bez przerysowywania całego panelu */
setInterval(() => {
  document.querySelectorAll('.gz [data-since]').forEach(x => { x.textContent = clock(Math.round((Date.now() - Number(x.dataset.since)) / 1000)); });
}, 1000);

/* przycisk i panel do nagłówka widoku Gazetki; stan zadań przeżywa przerysowanie widoku */
O.pdfUpload = function (reload) {
  onDone = reload;
  const panel = el('div', { class: 'panel gz', hidden: !jobs.length });
  const btn = el('button', { class: 'btn sm', type: 'button' }, icon('plus'), 'Wgraj PDF');
  const show = async () => {
    root = panel;
    try { cfg = cfg || await call('state'); draw(); }
    catch (e) { panel.replaceChildren(el('p', { class: 'form-err', text: e.message })); }
  };
  btn.addEventListener('click', () => { panel.hidden = !panel.hidden; if (!panel.hidden) show(); });
  if (!panel.hidden) show();
  return { btn, panel };
};

window.addEventListener('beforeunload', e => { if (running) e.preventDefault(); });
})();
