// Test całości: atrapa sklepów + ext.php + prawdziwe rozszerzenie w Chromium. node extension/test/run.mjs
import { createRequire } from 'module';
import { execFileSync, spawn } from 'child_process';
import http from 'http';
import fs from 'fs';
import os from 'os';
import path from 'path';
const require = createRequire(import.meta.url);
let pw;
try { pw = require('playwright'); } catch { pw = require(process.env.PLAYWRIGHT || '/opt/npm-tools/node_modules/playwright'); }

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), '../..');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'okz-ext-'));
const site = path.join(tmp, 'site'), data = path.join(tmp, 'data');
fs.cpSync(path.join(root, 'site'), site, { recursive: true });
fs.mkdirSync(data);
fs.writeFileSync(path.join(site, 'config.php'),
  `<?php\nreturn ['user'=>'michal','pass_hash'=>'x','feed_token'=>'tok','data_dir'=>'${data}','retention_days'=>14,'github_inbox'=>null,'fx_url'=>'http://127.0.0.1:9/'];\n`);
const php = code => execFileSync('php', ['-r',
  `define('OKZ',1); require '${site}/lib.php'; require '${site}/lib3.php'; require '${site}/lib4.php'; require '${site}/lib7.php'; ${code}`]).toString();

const jpg = execFileSync('php', ['-r', '$i=imagecreatetruecolor(400,400); for($n=0;$n<300;$n++) imagefilledellipse($i,rand(0,400),rand(0,400),40,40,imagecolorallocate($i,rand(0,255),rand(0,255),rand(0,255))); imagejpeg($i);']);
const ld = JSON.stringify({ '@type': 'Product', image: '/foto.jpg', offers: { price: '498.00', priceCurrency: 'PLN' } });
const pages = {
  '/ld': `<title>A</title><h1>Produkt A</h1><script type="application/ld+json">${ld}</script>`,
  '/micro': '<title>B</title><meta property="og:image" content="/foto.jpg"><h1>Produkt B</h1><span itemprop="price" content="6199.00"></span><span itemprop="priceCurrency" content="PLN"></span>',
  '/blok': '<title>Just a moment...</title><h1>Just a moment...</h1>',
  '/brak': '<title>Kategoria</title><meta property="og:image" content="/logo.jpg"><h1>Kategoria</h1>',
};
const shop = http.createServer((q, s) => {
  if (q.url === '/foto.jpg') { s.writeHead(200, { 'Content-Type': 'image/jpeg' }); return s.end(jpg); }
  s.writeHead(pages[q.url] ? 200 : 404, { 'Content-Type': 'text/html; charset=utf-8' });
  s.end(pages[q.url] || '');
});
await new Promise(r => shop.listen(8795, r));
const server = spawn('php', ['-S', '127.0.0.1:8796', '-t', site], { stdio: 'ignore' });

let fail = 0;
const ok = (c, m) => { if (!c) { fail++; console.log('BŁĄD: ' + m); } };
let ctx;
try {
  php(`notes_add("http://127.0.0.1:8795/ld\\nhttp://127.0.0.2:8795/micro", false); notes_add("http://127.0.0.3:8795/blok", false); notes_add("http://127.0.0.1:8795/brak", false);`);
  const token = php('echo notes_token();');
  const post = body => fetch('http://127.0.0.1:8796/ext.php', { method: 'POST', body: JSON.stringify(body) });
  await new Promise(r => setTimeout(r, 800));
  ok((await post({ token: 'zly', action: 'list' })).status === 403, 'zły token');
  ok((await fetch('http://127.0.0.1:8796/ext.php')).status === 405, 'GET odrzucony');

  const ext = path.join(root, 'extension');
  ctx = await pw.chromium.launchPersistentContext(path.join(tmp, 'profile'), {
    channel: 'chromium', args: [`--disable-extensions-except=${ext}`, `--load-extension=${ext}`, '--no-proxy-server'],
  });
  const sw = ctx.serviceWorkers()[0] || await ctx.waitForEvent('serviceworker');
  const page = await ctx.newPage();
  await page.goto(`chrome-extension://${new URL(sw.url()).host}/popup.html`);
  await page.fill('#site', 'http://127.0.0.1:8796');
  await page.fill('#token', token);
  await page.uncheck('#on');
  await page.click('#run');
  const notes = () => JSON.parse(fs.readFileSync(path.join(data, 'notes.json')));
  const done = () => { try { return Object.keys(JSON.parse(fs.readFileSync(path.join(data, 'ext.json'))).items).length; } catch { return 0; } };
  for (let i = 0; i < 180 && done() < 4; i++) await new Promise(r => setTimeout(r, 1000));
  await new Promise(r => setTimeout(r, 6000));
  console.log(await page.textContent('#log'));
  const by = p => notes().find(n => n.url.endsWith(p));
  ok(by('/ld')?.found?.price === '498,00 zł' && by('/ld')?.image, 'JSON-LD: cena i zdjęcie');
  ok(by('/micro')?.found?.price === '6 199,00 zł' && by('/micro')?.image, 'mikrodane: cena i zdjęcie');
  ok(!by('/brak')?.image && !by('/brak')?.found, 'strona bez produktu: nic nie zapisane');
  ok(by('/ld')?.image && fs.existsSync(path.join(site, by('/ld').image)), 'plik zdjęcia zapisany');
  const list = await (await post({ token, action: 'list', limit: 10 })).json();
  ok(!list.items.some(x => x.url.endsWith('/ld') || x.url.endsWith('/brak')), 'po próbie pozycja czeka 20 h');
} catch (e) { fail++; console.log(e); }
finally { await ctx?.close(); server.kill(); shop.close(); fs.rmSync(tmp, { recursive: true, force: true }); }
console.log(fail ? `ext_test: ${fail} błędów` : 'ext_test: OK');
process.exit(fail ? 1 : 0);
