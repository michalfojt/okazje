importScripts('extract.js');

const DEFAULTS = { site: 'https://michalfojt.pl/okazje/', token: '', on: true, every: 20, batch: 4 };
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

async function imageBase64(url, cfg) {
  if (!url || !allowed(url, cfg)) return '';
  try {
    const r = await fetch(url, { credentials: 'omit', headers: { Accept: 'image/webp,image/jpeg,image/png,image/*;q=0.8' } });
    if (!r.ok) return '';
    const blob = await r.blob();
    if (!blob.type.startsWith('image/') || blob.size > 3000000) return '';
    const bytes = new Uint8Array(await blob.arrayBuffer());
    let bin = '';
    for (let i = 0; i < bytes.length; i += 32768) bin += String.fromCharCode(...bytes.subarray(i, i + 32768));
    return btoa(bin);
  } catch (e) { return ''; }
}

async function run() {
  if (running) return;
  running = true;
  try {
    const cfg = await settings();
    if (!cfg.token) { await log('Brak tokenu: wpisz go w okienku rozszerzenia.'); return; }
    const { items, left } = await api(cfg, { action: 'list', limit: cfg.batch });
    if (!items.length) { await log('Nie ma nic do uzupełnienia.'); return; }
    await log(`Start: ${items.length} z ${left} czekających.`);
    const blockedHosts = new Set();
    for (const it of items) {
      if (!allowed(it.url, cfg)) continue;
      const host = new URL(it.url).hostname;
      if (blockedHosts.has(host)) continue;
      let data;
      try { data = await readPage(it.url); } catch (e) { data = { status: 'error' }; }
      if (data.status === 'blocked') blockedHosts.add(host); // CAPTCHA i blokad nie obchodzimy
      const image_b64 = it.need_image ? await imageBase64(data.image, cfg) : '';
      const saved = await api(cfg, { action: 'save', key: it.key, status: data.status,
        price: it.need_price ? data.price || '' : '', currency: data.currency || '', image_b64 });
      const got = [saved.price && 'cena', saved.image && 'zdjęcie'].filter(Boolean).join(' i ');
      await log(`${it.title.slice(0, 45)}: ${got || (data.status === 'blocked' ? 'sklep zablokował' : 'nic nie odczytano')}`);
      await sleep(4000);
    }
  } catch (e) {
    await log('Błąd: ' + e.message);
  } finally {
    running = false;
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
  if (m === 'schedule') schedule();
});
