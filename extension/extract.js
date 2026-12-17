// Funkcja wstrzykiwana na stronę sklepu. Musi być samodzielna (bez zmiennych z zewnątrz).
function okzExtract() {
  const host = location.hostname.replace(/^www\./, '');
  const h1 = (document.querySelector('h1')?.textContent || '').trim();
  const bodyText = (document.body?.innerText || '').slice(0, 3000);
  const blockedRe = /access denied|just a moment|captcha|are you a robot|verify you are|potwierdź, że jesteś człowiekiem|nie jestem robotem|zostałeś zablokowany/i;
  if (blockedRe.test(document.title) || blockedRe.test(h1) || (!h1 && blockedRe.test(bodyText))) return { status: 'blocked' };

  const num = v => {
    let s = String(v ?? '').replace(/[^\d.,]/g, '');
    const m = /[.,](\d{1,2})$/.exec(s);
    const dec = m ? m[1] : '';
    if (m) s = s.slice(0, -m[0].length);
    const out = s.replace(/[.,]/g, '') + (dec ? '.' + dec : '');
    return Number(out) >= 1 ? out : '';
  };
  const curOf = s => /zł|PLN/i.test(s) ? 'PLN' : /€|EUR/i.test(s) ? 'EUR' : /£|GBP/i.test(s) ? 'GBP' : /\$|USD/i.test(s) ? 'USD' : '';
  let price = '', currency = '', image = '', product = false;

  // 1. dane strukturalne produktu (bez list „podobne produkty”)
  const skip = ['itemListElement', 'isRelatedTo', 'isSimilarTo', 'isAccessoryOrSparePartFor', 'review'];
  for (const s of document.querySelectorAll('script[type="application/ld+json"]')) {
    let root;
    try { root = JSON.parse(s.textContent); } catch (e) { continue; }
    const queue = [root];
    for (let i = 0; i < queue.length && i < 400; i++) {
      const n = queue[i];
      if (!n || typeof n !== 'object') continue;
      if ([].concat(n['@type'] || []).some(t => t === 'Product' || t === 'ProductGroup')) {
        product = true;
        const im = [].concat(n.image || [])[0];
        if (!image && im) image = typeof im === 'string' ? im : im.url || im.contentUrl || '';
        for (const o of [].concat(n.offers || [])) {
          const spec = [].concat(o.priceSpecification || [])[0] || {};
          const p = num(o.price ?? o.lowPrice ?? spec.price);
          const c = String(o.priceCurrency || spec.priceCurrency || '').toUpperCase();
          if (!price && p && c) { price = p; currency = c; }
        }
      }
      for (const [k, v] of Object.entries(n)) if (v && typeof v === 'object' && !skip.includes(k)) queue.push(v);
    }
  }

  const meta = k => document.querySelector(`meta[property="${k}"],meta[name="${k}"],meta[itemprop="${k}"]`)?.content || '';

  // 2. reguły sklepów
  if (host.startsWith('amazon.')) {
    const t = document.querySelector('#corePrice_feature_div .a-offscreen, #corePriceDisplay_desktop_feature_div .a-offscreen, #apex_desktop .a-price .a-offscreen')?.textContent || '';
    if (!price && num(t)) { price = num(t); currency = curOf(t); }
    const img = document.querySelector('#landingImage');
    if (img) { image = img.getAttribute('data-old-hires') || img.src; product = true; }
  }
  if (!price && host === 'allegro.pl') {
    for (const el of document.querySelectorAll('div, span')) {
      const m = /^cena\s+([\d\s]+,\d{2})\s*zł$/i.exec((el.textContent || '').trim());
      if (m) { price = num(m[1]); currency = 'PLN'; product = true; break; }
    }
  }

  // 3. znaczniki meta i mikrodane
  if (!price) {
    for (const [a, c] of [['product:price:amount', 'product:price:currency'], ['og:price:amount', 'og:price:currency']]) {
      if (num(meta(a)) && meta(c)) { price = num(meta(a)); currency = meta(c).toUpperCase(); break; }
    }
  }
  if (!price) {
    const el = document.querySelector('[itemprop="price"]');
    const raw = el?.getAttribute('content') || el?.textContent || '';
    if (num(raw)) {
      price = num(raw);
      const c = document.querySelector('[itemprop="priceCurrency"]');
      currency = (c?.getAttribute('content') || c?.textContent || curOf(raw) || (host.endsWith('.pl') ? 'PLN' : '')).trim().toUpperCase();
    }
  }
  if (price) product = true;

  // og:image tylko na stronie produktu: na stronie błędu albo kategorii byłoby to logo sklepu
  if (!image && (product || meta('og:type').startsWith('product'))) image = meta('og:image');
  try { image = image ? new URL(image, location.href).href : ''; } catch (e) { image = ''; }
  return { status: price || image ? 'ok' : 'nodata', price, currency, image };
}

// Wstrzykiwana na stronę wyników Bing Images. Samodzielna. Zwraca adresy pełnych obrazów (murl) i miniatur (turl).
function okzSearch() {
  const blockedRe = /access denied|captcha|are you a robot|verify you are|potwierdź, że jesteś człowiekiem|nie jestem robotem|unusual traffic/i;
  const text = (document.title + ' ' + (document.body?.innerText || '').slice(0, 600));
  const items = [];
  const seen = new Set();
  for (const a of document.querySelectorAll('a.iusc')) {
    let m;
    try { m = JSON.parse(a.getAttribute('m') || '{}'); } catch (e) { continue; }
    const full = /^https?:/i.test(m.murl || '') ? m.murl : '';
    const thumb = /^https?:/i.test(m.turl || '') ? m.turl : '';
    const url = full || thumb;
    if (!url || seen.has(url) || /(logo|sprite|placeholder|pinterest|facebook|instagram)/i.test(url)) continue;
    seen.add(url);
    items.push({ full, thumb });
    if (items.length >= 12) break;
  }
  if (!items.length && blockedRe.test(text)) return { status: 'blocked', items };
  return { status: items.length ? 'ok' : 'nodata', items };
}
