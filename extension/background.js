importScripts('extract.js');

const DEFAULTS = { site: 'https://michalfojt.pl/okazje/', token: '', on: true, every: 20, batch: 4, bing: 'https://www.bing.com/images/search' };
const CAND_MAX = 5;            // obrazów wysyłanych do wyboru
const CAND_BYTES = 600000;     // bajtów jednego obrazu
const CAND_TOTAL = 3000000;    // bajtów wszystkich obrazów w jednym żądaniu
const sleep = ms => new Promise(r => setTimeout(r, ms));
let running = false;

const settings = async () => ({ ...DEFAULTS, ...(await chrome.storage.local.get(Object.keys(DEFAULTS))) });

async function log(line) {
  const { log: old = [] } = await chrome.storage.local.get('log');
  const at = new Date().toLocaleString('pl-PL', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  await chrome.storage.local.set({ log: [`${at} ${line}`, ...old].slice(0, 40) });
}

async function api(cfg, body) {
  const r = await fetch(new URL('ext.php', cfg.site), { method: 'POST', headers: { 'Content-Type': 'application/json' },
    credentials: 'omit', body: JSON.stringify({ token: cfg.token, ...body }) });
  const j = await r.json().catch(() => null);
  if (!r.ok || !j) throw new Error(j?.error || `strona odpowiedziała ${r.status} (czy ext.php jest wdrożony?)`);
  return j;
}

// adresy w sieci domowej pomijamy; wyjątek tylko przy testach, gdy sama strona jest lokalna
const isLocal = h => h === 'localhost' || h.endsWith('.local') || /^(\d{1,3}\.){3}\d{1,3}$/.test(h) || h.includes(':') || !h.includes('.');
function allowed(url, cfg) {
  try {
    const u = new URL(url);
    return /^https?:$/.test(u.protocol) && (!isLocal(u.hostname) || isLocal(new URL(cfg.site).hostname));
  } catch (e) { return false; }
}

async function readPage(url) {
  const tab = await chrome.tabs.create({ url, active: false });
  try {
    for (let i = 0; i < 60; i++) { // do 30 s na załadowanie
      if ((await chrome.tabs.get(tab.id)).status === 'complete') break;
      await sleep(500);
    }
    let data = { status: 'error' };
    for (let i = 0; i < 3; i++) { // sklepy dorysowują cenę po załadowaniu
      await sleep(3000);
      const [res] = await chrome.scripting.executeScript({ target: { tabId: tab.id }, func: okzExtract });
      data = res?.result || data;
      if (data.price && data.image) break;
    }
    return data;
  } finally {
    await chrome.tabs.remove(tab.id).catch(() => {});
  }
}

async function fetchB64(url, cfg, max) {
  if (!url || !allowed(url, cfg)) return '';
  try {
    const r = await fetch(url, { credentials: 'omit', headers: { Accept: 'image/webp,image/jpeg,image/png,image/*;q=0.8' } });
    if (!r.ok) return '';
    const blob = await r.blob();
    if (!blob.type.startsWith('image/') || blob.size > max) return '';
    const bytes = new Uint8Array(await blob.arrayBuffer());
    let bin = '';
    for (let i = 0; i < bytes.length; i += 32768) bin += String.fromCharCode(...bytes.subarray(i, i + 32768));
    return btoa(bin);
  } catch (e) { return ''; }
}
const imageBase64 = (url, cfg) => fetchB64(url, cfg, 3000000);

// Bing Images w karcie w tle: adresy obrazów z wyników. CAPTCHA i blokad nie obchodzimy.
async function searchImages(query, cfg) {
  const u = new URL(cfg.bing);
  u.searchParams.set('q', query);
  u.searchParams.set('adlt', 'strict');
  u.searchParams.set('first', '1');
  const tab = await chrome.tabs.create({ url: u.href, active: false });
  try {
    for (let i = 0; i < 60; i++) {
      if ((await chrome.tabs.get(tab.id)).status === 'complete') break;
      await sleep(500);
    }
    let out = { status: 'error', items: [] };
    for (let i = 0; i < 3; i++) {
      await sleep(i ? 2000 : 1500);
      const [res] = await chrome.scripting.executeScript({ target: { tabId: tab.id }, func: okzSearch });
      out = res?.result || out;
      if (out.status === 'ok' || out.status === 'blocked') break;
    }
    return out;
  } finally {
    await chrome.tabs.remove(tab.id).catch(() => {});
  }
}

// Pobiera obrazy z wyników: pełny, a gdy hotlink jest zablokowany albo plik za duży, miniaturę Bing.
async function collectCandidates(found, cfg) {
  const out = [];
  let total = 0;
  for (const f of found) {
    if (out.length >= CAND_MAX) break;
    for (const u of [f.full, f.thumb]) {
      if (!u) continue;
      const b64 = await fetchB64(u, cfg, CAND_BYTES);
      if (b64 && total + b64.length <= CAND_TOTAL * 1.4) { out.push({ url: f.full || f.thumb, b64 }); total += b64.length; break; }
    }
  }
  return out;
}

async function run() {
  if (running) return 0;
  running = true;
  let count = 0;
  try {
    const cfg = await settings();
    if (!cfg.token) { await log('Brak tokenu: wpisz go w okienku rozszerzenia.'); return 0; }
    const { items, left } = await api(cfg, { action: 'list', limit: cfg.batch });
    if (!items.length) { await log('Nie ma nic do uzupełnienia.'); return 0; }
    count = items.length;
    await log(`Start: ${items.length} z ${left} czekających.`);
    const blockedHosts = new Set();
    let searchBlocked = false;
    for (const it of items) {
      // pozycja bez zdjęcia, której stronę już czytaliśmy: od razu wyszukiwarka obrazów
      let data = { status: 'nodata' };
      if (!it.skip_page) {
        if (!allowed(it.url, cfg)) continue;
        const host = new URL(it.url).hostname;
        if (blockedHosts.has(host)) continue;
        try { data = await readPage(it.url); } catch (e) { data = { status: 'error' }; }
        if (data.status === 'blocked') blockedHosts.add(host); // CAPTCHA i blokad nie obchodzimy
      }
      const image_b64 = it.need_image ? await imageBase64(data.image, cfg) : '';
      const saved = await api(cfg, { action: 'save', key: it.key, status: data.status,
        price: it.need_price ? data.price || '' : '', currency: data.currency || '', image_b64 });
      let got = [saved.price && 'cena', saved.image && 'zdjęcie'].filter(Boolean).join(' i ');
      let note = '';
      if (it.need_image && !saved.image && it.query && !searchBlocked) {
        try {
          const found = await searchImages(it.query, cfg);
          if (found.status === 'blocked') { searchBlocked = true; note = 'Bing zablokował wyszukiwanie'; }
          else if (!found.items.length) note = 'Bing bez wyników';
          else {
            const cands = await collectCandidates(found.items, cfg);
            if (!cands.length) note = 'nie pobrano żadnego obrazu z wyników';
            else {
              const res = await api(cfg, { action: 'candidates', key: it.key, items: cands });
              if (res.image) got = (got ? got + ' i ' : '') + 'zdjęcie z wyszukiwarki';
              else note = res.status === 'none' ? 'model: żaden obraz nie pasuje' : `wyszukiwarka: ${res.status}`;
            }
          }
        } catch (e) { note = 'błąd wyszukiwania: ' + e.message; }
        await sleep(2000);
      }
      await log(`${it.title.slice(0, 45)}: ${got || note || (data.status === 'blocked' ? 'sklep zablokował' : 'nic nie odczytano')}`);
      await sleep(4000);
    }
  } catch (e) {
    await log('Błąd: ' + e.message);
  } finally {
    running = false;
  }
  return count;
}

// „Ponów wszystkie bez zdjęcia”: serwer zeruje próby, potem przebiegi jeden za drugim, aż lista się opróżni (najwyżej 15)
async function retryImages() {
  if (running) { await log('Przebieg już trwa, spróbuj za chwilę.'); return; }
  try {
    const cfg = await settings();
    if (!cfg.token) { await log('Brak tokenu: wpisz go w okienku rozszerzenia.'); return; }
    const { reset } = await api(cfg, { action: 'reset_images' });
    await log(`Ponawiam: ${reset} pozycji bez zdjęcia.`);
    for (let i = 0; i < 15; i++) if (!(await run())) break;
    await log('Ponawianie zakończone.');
  } catch (e) {
    await log('Błąd: ' + e.message);
  }
}

async function schedule() {
  const cfg = await settings();
  await chrome.alarms.clear('okz');
  if (cfg.on) chrome.alarms.create('okz', { delayInMinutes: 1, periodInMinutes: Math.max(5, Number(cfg.every) || 20) });
}

chrome.runtime.onInstalled.addListener(schedule);
chrome.runtime.onStartup.addListener(schedule);
chrome.alarms.onAlarm.addListener(a => { if (a.name === 'okz') run(); });
chrome.runtime.onMessage.addListener(m => {
  if (m === 'run') run();
  if (m === 'retry') retryImages();
  if (m === 'schedule') schedule();
});
