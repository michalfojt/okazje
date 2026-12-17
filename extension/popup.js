const $ = id => document.getElementById(id);
const DEFAULTS = { site: 'https://michalfojt.pl/okazje/', token: '', on: true, every: 20, batch: 4 };

async function show() {
  const { log = [] } = await chrome.storage.local.get('log');
  $('log').textContent = log.join('\n');
}
async function save() {
  let site = $('site').value.trim() || DEFAULTS.site;
  if (!site.endsWith('/')) site += '/';
  await chrome.storage.local.set({ site, token: $('token').value.trim(), on: $('on').checked,
    every: Number($('every').value) || 20, batch: Number($('batch').value) || 4 });
  await chrome.runtime.sendMessage('schedule').catch(() => {});
}
(async () => {
  const cfg = { ...DEFAULTS, ...(await chrome.storage.local.get(Object.keys(DEFAULTS))) };
  for (const k of ['site', 'token', 'every', 'batch']) $(k).value = cfg[k];
  $('on').checked = cfg.on;
  show();
})();
$('save').onclick = async () => { await save(); $('save').textContent = 'Zapisano'; };
$('run').onclick = async () => { await save(); chrome.runtime.sendMessage('run').catch(() => {}); };
$('retry').onclick = async () => { await save(); chrome.runtime.sendMessage('retry').catch(() => {}); };
chrome.storage.onChanged.addListener(show);
