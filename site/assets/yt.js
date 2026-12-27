/* Zakładka „YouTube”: filmy z okazjami, streszczenia, produkty z linkami, źródła, profil, ustawienia i test modeli. */
(() => {
'use strict';

const O = window.OKZ;
if (!O || O.LIMITED || O.GUEST) return;
const { el, api, toast, view, safeHref, listAdd } = O;

const route = () => location.hash.replace(/^#\/?/, '');
const here = () => route().split('?')[0] === 'youtube';
const param = k => new URLSearchParams(route().split('?')[1] || '').get(k);
const day = s => s ? s.slice(8, 10) + '.' + s.slice(5, 7) : '';
const mins = s => s ? Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') : '';
const usd = v => Number(v || 0).toFixed(3).replace('.', ',') + ' USD';
const thumb = id => 'https://i.ytimg.com/vi/' + encodeURIComponent(id) + '/mqdefault.jpg';
const ORIGIN = { channel: 'kanał', phrase: 'fraza', profile: 'profil', user: 'Twój link' };
const STATUS = { new: 'czeka na ocenę', queued: 'w kolejce do analizy', done: 'przeanalizowany', skipped: 'odrzucony', error: 'błąd' };
const filt = { status: 'done', origin: '', score: 0, age: 0 };
let data = null;

const post = (a, body) => api(a, { method: 'POST', body });
/* przycisk z zapytaniem: blokada na czas pracy i komunikat błędu */
function btn(text, fn, cls = 'btn sm ghost', busy = 'pracuję…') {
  const b = el('button', { class: cls, type: 'button', text });
  b.addEventListener('click', async () => {
    b.disabled = true; b.textContent = busy;
    try { await fn(b); } catch (e) { toast(e.message, true); }
    b.disabled = false; b.textContent = text;
  });
  return b;
}
const box = (...rows) => el('div', { class: 'ui-box' }, ...rows.filter(Boolean));
const none = text => el('p', { class: 'ui-none', text });
const field = (label, input) => el('label', { class: 'yt-field' }, el('span', { text: label }), input);
const select = (options, value, on, label) => {
  const s = el('select', { 'aria-label': label }, ...options.map(([v, t]) => el('option', { value: v, text: t })));
  s.value = String(value);
  if (on) s.addEventListener('change', () => on(s.value));
  return s;
};

function tabs(on) {
  return el('div', { class: 'seg yt-tabs', role: 'group', 'aria-label': 'Widok YouTube' },
    ...[['filmy', 'Filmy'], ['zrodla', 'Źródła i profil'], ['ustawienia', 'Ustawienia'], ['test', 'Test modeli']]
      .map(([k, t]) => el('a', { href: '#/youtube' + (k === 'filmy' ? '' : '?w=' + k), class: k === on ? 'on' : '', text: t })));
}

function page(on, ...body) {
  const s = data.settings;
  const sub = 'Budżet w tym miesiącu: ' + usd(data.spent) + ' z ' + Number(s.budget).toFixed(2).replace('.', ',') + ' USD' + ' · automat ' + (s.on ? 'włączony' : 'wyłączony')
    + (data.last.at ? ' · ostatni przebieg ' + day(data.last.at) + ' ' + data.last.at.slice(11, 16) : '');
  const missing = [data.has_or ? null : 'klucz OpenRouter (Gazetki → „Ustawienia OpenRouter”)', data.has_key ? null : 'klucz YouTube Data API (Ustawienia)'].filter(Boolean);
  view.replaceChildren(el('div', { class: 'yt' },
    el('div', { class: 'ui-head' }, el('div', {}, el('h1', { text: 'YouTube' }), el('p', { class: 'sub', text: sub }))),
    tabs(on),
    missing.length ? el('p', { class: 'yt-warn', text: 'Brakuje: ' + missing.join(' oraz ') + '.' }) : null,
    ...body.filter(Boolean)));
}

/* ---------- lista filmów ---------- */
function addBox() {
  const link = el('input', { type: 'text', maxlength: '300', placeholder: 'Wklej link do filmu', 'aria-label': 'Link do filmu' });
  const note = el('input', { type: 'text', maxlength: '500', placeholder: 'Co Ci się w nim podoba (opcjonalnie)', 'aria-label': 'Co Ci się podoba' });
  const add = async example => {
    if (!link.value.trim()) return;
    const r = await post('yt_add', { text: link.value.trim(), note: note.value.trim(), example });
    toast('Dodano. Analizuję film, to może potrwać 2 minuty.');
    link.value = ''; note.value = '';
    try { await post('yt_analyze', { id: r.id }); }
    catch (e) { toast(e.message + ' Film zostaje w kolejce.', true); }
    location.hash = '#/youtube?v=' + r.id;
  };
  return box(el('div', { class: 'yt-pad' }, link, note,
    el('div', { class: 'yt-actions' },
      btn('Dobry przykład (uczy profil)', () => add(true), 'btn sm'),
      btn('Tylko przeanalizuj', () => add(false)))));
}

function videoRow(v) {
  const meta = [v.channel, day(v.published), mins(v.dur), ORIGIN[v.origin] + (v.origin === 'user' ? '' : ': ' + v.source) + (v.explore ? ' (poza profilem)' : '')].filter(Boolean).join(' · ');
  const state = v.status === 'done' ? 'przydatność ' + v.useful + '/10 · produkty: ' + v.products
    : STATUS[v.status] + (v.score != null ? ' · ocena ' + v.score + '/10' : '');
  return el('div', { class: 'ui-row yt-video' },
    el('a', { class: 'yt-thumb', href: '#/youtube?v=' + v.id, tabindex: '-1', 'aria-hidden': 'true' }, el('img', { src: thumb(v.id), alt: '', loading: 'lazy' })),
    el('div', { class: 'ui-main' },
      el('a', { href: '#/youtube?v=' + v.id }, el('b', { class: 'ui-cut', text: v.title || 'film ' + v.id })),
      el('small', { text: meta }),
      el('small', { class: v.status === 'error' ? 'ui-warn' : 'ui-mine', text: state + (v.example ? ' · wzorzec' : '') + (v.bad ? ' · „nie to”' : '') }),
      v.reason && v.status !== 'done' ? el('small', { text: v.reason }) : null,
      v.status === 'skipped' || v.status === 'error' || v.status === 'queued' ? el('div', { class: 'yt-actions' },
        btn(v.status === 'queued' ? 'Analizuj teraz' : 'Analizuj mimo to', async () => {
          await post('yt_analyze', { id: v.id }); location.hash = '#/youtube?v=' + v.id;
        }, 'btn sm ghost', 'analizuję, do 2 min…')) : null));
}

function viewVideos() {
  const list = el('div', {});
  const draw = () => {
    const since = filt.age ? Date.now() - filt.age * 86400000 : 0;
    const rows = data.videos.filter(v => !v.hidden && (!filt.status || v.status === filt.status) && (!filt.origin || v.origin === filt.origin)
      && (!filt.score || (v.useful || v.score || 0) >= filt.score) && (!since || Date.parse(v.published || v.found) >= since));
    list.replaceChildren(box(...(rows.length ? rows.slice(0, 150).map(videoRow) : [none(data.videos.length ? 'Żaden film nie pasuje do filtrów.' : 'Nie ma jeszcze filmów. Wklej link powyżej albo dodaj kanały i frazy w „Źródła i profil”.')])));
  };
  const set = k => v => { filt[k] = k === 'score' || k === 'age' ? Number(v) : v; draw(); };
  const filters = el('div', { class: 'yt-filters' },
    select([['done', 'przeanalizowane'], ['', 'wszystkie'], ['queued', 'w kolejce'], ['skipped', 'odrzucone'], ['error', 'z błędem']], filt.status, set('status'), 'Status'),
    select([['', 'każde źródło'], ['channel', 'z kanałów'], ['phrase', 'z fraz'], ['profile', 'z profilu'], ['playlist', 'z playlisty'], ['user', 'moje linki']], filt.origin, set('origin'), 'Źródło'),
    select([['0', 'każda ocena'], ['5', 'od 5'], ['7', 'od 7'], ['9', 'od 9']], filt.score, set('score'), 'Ocena'),
    select([['0', 'każda data'], ['7', '7 dni'], ['30', '30 dni'], ['90', '90 dni']], filt.age, set('age'), 'Data publikacji'),
    btn('Szukaj teraz', async () => {
      const r = await post('yt_run', {});
      toast('Znalezione: ' + r.found + ', ocenione: ' + r.triaged + (r.note ? '. ' + r.note : ''), !!r.note);
      await reload();
    }, 'btn sm', 'szukam…'));
  draw();
  page('filmy', addBox(), filters, data.last.msg ? el('p', { class: 'sub', text: 'Ostatni przebieg: ' + data.last.msg }) : null, list);
}

/* ---------- jeden film ---------- */
const VERDICT = { 'poleca': 'poleca', 'odradza': 'odradza', 'porównuje': 'porównuje', 'wspomina': 'wspomina' };
const KIND = { opis: 'link z opisu filmu', sklep: 'sklep', producent: 'strona producenta', none: 'nie znaleziono' };

function productRow(id, p, i) {
  const holder = el('div', { class: 'ui-row yt-product' });
  const draw = () => {
    const l = p.link;
    const title = [p.name, p.brand && !p.name.includes(p.brand) ? p.brand : null, p.model && !p.name.includes(p.model) ? p.model : null].filter(Boolean).join(' · ');
    const find = fresh => async () => { const r = await post('yt_link', { id, i, fresh }); p.link = r.link; draw(); };
    const search = 'https://www.google.com/search?q=' + encodeURIComponent([p.brand, p.model, p.name].filter(Boolean).join(' '));
    let linkBox;
    if (!l) linkBox = el('div', { class: 'yt-actions' }, btn('Znajdź link i cenę', find(false), 'btn sm', 'szukam, do minuty…'));
    else if (l.url) {
      linkBox = el('div', { class: 'yt-link' },
        el('a', { class: 'ui-link', href: safeHref(l.url), target: '_blank', rel: 'noopener noreferrer', text: (l.price ? l.price + ' · ' : '') + l.shop + ' ↗' }),
        el('small', { text: [KIND[l.kind], l.affiliate ? 'link afiliacyjny' : null, l.price && !l.sure ? 'cena niepotwierdzona (z wyszukiwarki)' : null,
          !l.price ? 'bez ceny' : null, 'sprawdzone ' + day(l.checked)].filter(Boolean).join(', ') }));
    } else linkBox = el('div', { class: 'yt-link' }, el('small', { class: 'ui-warn', text: 'Nie znalazłem strony tego produktu.' }),
      el('a', { class: 'ui-link', href: search, target: '_blank', rel: 'noopener noreferrer', text: 'Szukaj w Google ↗' }));
    const full = [p.brand && !p.name.includes(p.brand) ? p.brand : null, p.name, p.model && !p.name.includes(p.model) ? p.model : null].filter(Boolean).join(' ');
    holder.replaceChildren(el('div', { class: 'ui-main' },
      el('b', { text: title }),
      p.sec ? el('a', { class: 'ui-link', href: 'https://www.youtube.com/watch?v=' + encodeURIComponent(id) + '&t=' + p.sec + 's', target: '_blank', rel: 'noopener noreferrer', text: 'w filmie ' + mins(p.sec) + ' ↗' }) : null,
      p.opinion ? el('small', { text: (VERDICT[p.verdict] ? VERDICT[p.verdict] + ': ' : '') + p.opinion }) : null,
      el('small', { text: [p.said ? 'w filmie: ' + p.said : null, p.shop, p.code ? 'kod ' + p.code : null, p.valid_to ? 'ważne do ' + day(p.valid_to) : null].filter(Boolean).join(' · ') }),
      linkBox,
      el('div', { class: 'yt-actions' },
        btn('Śledź', async () => {
          const r = await post('prod_from_promo', { name: full, brand: p.brand || '' });
          toast(r.existed ? 'Już śledzisz ten produkt' : 'Dodano do śledzonych: ' + full);
        }),
        btn('Na listę', () => listAdd({ name: full, shop: (l && l.price && l.shop) || p.shop, price: (l && l.price) || p.said, ends: p.valid_to, note: p.code ? 'kod ' + p.code : '' })),
        l ? btn('Szukaj ponownie', find(true), 'btn sm ghost', 'szukam…') : null,
        l && l.url ? btn('Zły link', async () => { await post('yt_badlink', { id, i }); p.link = null; draw(); await find(true)(); }, 'btn sm ghost', 'szukam…') : null)));
  };
  draw();
  return holder;
}

async function viewVideo(id) {
  const { video: v } = await api('yt_video', { params: { id } });
  if (!here() || param('v') !== id) return;
  const mark = (m, msg) => async () => {
    const note = m === 'good' ? (window.prompt('Co Ci się podoba w tym filmie? (możesz zostawić puste)', v.note || '') ?? null) : '';
    if (note === null) return;
    await post('yt_mark', { id, mark: m, note });
    toast(msg);
    await reload();
  };
  const a = v.a;
  page('filmy',
    el('p', {}, el('a', { class: 'ui-link', href: '#/youtube', text: '← wszystkie filmy' })),
    box(el('div', { class: 'yt-pad' },
      el('h2', { text: v.title || 'film ' + id }),
      el('p', { class: 'sub', text: [v.channel, day(v.published), mins(v.dur), a ? a.type : null, a ? 'przydatność ' + a.usefulness + '/10' : null, a && a.sponsored ? 'materiał sponsorowany' : null].filter(Boolean).join(' · ') }),
      el('p', {}, el('a', { class: 'ui-link', href: safeHref(v.url), target: '_blank', rel: 'noopener noreferrer', text: 'Otwórz na YouTube ↗' })),
      a ? el('p', { text: a.summary }) : el('p', { class: 'ui-warn', text: STATUS[v.status] + (v.reason ? ': ' + v.reason : '') }),
      el('div', { class: 'yt-actions' },
        !a ? btn('Analizuj ten film', async () => { await post('yt_analyze', { id }); await reload(); }, 'btn sm', 'analizuję, do 2 min…') : null,
        btn(v.example ? 'Dobre ✓ (zmień opis)' : 'Dobre', mark('good', 'Zapisane jako wzorzec')),
        btn(v.bad ? 'Nie to ✓' : 'Nie to', mark('bad', 'Takich filmów będzie mniej')),
        btn('Nie interesuje mnie', async () => { await post('yt_mark', { id, mark: 'hide' }); location.hash = '#/youtube'; })),
      v.note ? el('p', { class: 'sub', text: 'Twoja uwaga: ' + v.note }) : null)),
    a ? el('h2', { class: 'yt-h', text: 'Produkty z filmu (' + a.products.length + ')' }) : null,
    a ? box(...(a.products.length ? a.products.map((p, i) => productRow(id, p, i)) : [none('W filmie nie ma konkretnych produktów.')])) : null,
    a ? el('p', { class: 'sub', text: 'Opinie i ceny „w filmie” to odczyt modelu, mogą zawierać błędy. Cenę przed zakupem sprawdź na stronie sklepu.' }) : null);
}

/* ---------- źródła i profil ---------- */
function sourceList(kind, items, label) {
  return box(...(items.length ? items.map(x => {
    const cb = el('input', { type: 'checkbox', 'aria-label': 'Włączone: ' + label(x) });
    cb.checked = x.on;
    cb.addEventListener('change', async () => { try { await post('yt_source', { kind, sid: x.id, on: cb.checked }); x.on = cb.checked; } catch (e) { toast(e.message, true); cb.checked = x.on; } });
    return el('div', { class: 'ui-row' }, cb, el('div', { class: 'ui-main' }, el('b', { text: label(x) })),
      btn('Usuń', async () => { await post('yt_source', { kind, sid: x.id }); await reload(); }));
  }) : [none({ channel: 'Brak kanałów.', playlist: 'Brak playlist.' }[kind] || 'Brak fraz.')]));
}

function addLine(placeholder, action) {
  const input = el('input', { type: 'text', maxlength: '300', placeholder, 'aria-label': placeholder });
  return el('div', { class: 'yt-line' }, input, btn('Dodaj', async () => {
    if (!input.value.trim()) return;
    await post(action, { text: input.value.trim() });
    await reload();
  }, 'btn sm'));
}

function viewSources() {
  const p = data.profile;
  const text = el('textarea', { rows: '5', maxlength: '1500', 'aria-label': 'Czego szukać' }); text.value = p.text;
  const avoid = el('textarea', { rows: '2', maxlength: '600', 'aria-label': 'Czego unikać' }); avoid.value = p.avoid;
  const phrases = el('textarea', { rows: '8', maxlength: '3000', 'aria-label': 'Frazy z profilu' }); phrases.value = p.phrases.map(x => x.text).join('\n');
  const examples = data.videos.filter(v => v.example);
  page('zrodla',
    el('h2', { class: 'yt-h', text: 'Moje playlisty' }),
    el('p', { class: 'sub', text: 'Filmy, które dodasz do playlisty w YouTube, strona analizuje poza kolejnością i traktuje jako wzorce. Ustaw playlistę jako „Niepubliczną”.' + (data.settings.on ? '' : ' Analiza ruszy po włączeniu „Automatu” w Ustawieniach.') }),
    sourceList('playlist', data.playlists, x => x.title + ' (' + x.count + ')'),
    addLine('Link do playlisty', 'yt_playlist_add'),
    el('h2', { class: 'yt-h', text: 'Kanały' }), sourceList('channel', data.channels, x => x.title),
    addLine('Link do kanału albo do filmu z kanału', 'yt_channel_add'),
    data.suggest.length ? box(...data.suggest.map(c => el('div', { class: 'ui-row' }, el('div', { class: 'ui-main' }, el('b', { text: c.title }), el('small', { text: 'Masz z tego kanału co najmniej 2 dobre filmy' })),
      btn('Śledź kanał', async () => { await post('yt_channel_add', { text: c.id }); await reload(); })))) : null,
    el('h2', { class: 'yt-h', text: 'Frazy do wyszukiwania' }), sourceList('phrase', data.phrases, x => x.text),
    addLine('np. promocje na elektronarzędzia', 'yt_phrase_add'),
    el('h2', { class: 'yt-h', text: 'Profil „czego szukać”' }),
    box(el('div', { class: 'yt-pad' },
      el('p', { class: 'sub', text: 'Powstaje z filmów oznaczonych jako „Dobre” (' + examples.length + ') i „Nie to”. Możesz go poprawić, poprawki zostają.' + (p.at ? ' Stan z ' + day(p.at) + '.' : '') }),
      field('Czego szukać', text), field('Czego unikać', avoid), field('Frazy z profilu (po jednej w wierszu)', phrases),
      el('div', { class: 'yt-actions' },
        btn('Zapisz poprawki', async () => { await post('yt_profile', { text: text.value, avoid: avoid.value, phrases: phrases.value }); toast('Zapisane'); await reload(); }, 'btn sm'),
        btn('Przebuduj z wzorców', async () => { await post('yt_profile_build', {}); toast('Profil przebudowany'); await reload(); }, 'btn sm ghost', 'buduję…')),
      p.explore.length ? el('p', { class: 'sub', text: 'Poza profilem sprawdzam też: ' + p.explore.map(x => x.text).join(', ') }) : null)),
    examples.length ? el('h2', { class: 'yt-h', text: 'Filmy wzorcowe' }) : null,
    examples.length ? box(...examples.map(videoRow)) : null);
}

/* ---------- ustawienia ---------- */
function viewSettings() {
  const s = data.settings;
  const num = (v, min, max, step = '1') => el('input', { type: 'number', value: String(v), min: String(min), max: String(max), step, inputmode: 'decimal' });
  const on = el('input', { type: 'checkbox' }); on.checked = s.on;
  const f = {
    budget: num(s.budget, 0, 50, '0.5'), age_days: num(s.age_days, 1, 365), min_min: num(s.min_min, 0, 60), max_min: num(s.max_min, 1, 90),
    threshold: num(s.threshold, 0, 10), per_run: num(s.per_run, 1, 5), per_day: num(s.per_day, 1, 100),
    exclude: el('input', { type: 'text', maxlength: '500', value: s.exclude, placeholder: 'słowa po przecinku' }),
  };
  const models = data.models.map(m => [m.id, m.id.replace('google/', '') + ' · ' + m.in_m + ' / ' + m.out_m + ' USD za 1 mln']);
  if (!data.models.some(m => m.id === s.model)) models.unshift([s.model, s.model]);
  const model = select(models, s.model, null, 'Model');
  const nOn = el('input', { type: 'checkbox' }); nOn.checked = data.news.on;
  const nTo = el('input', { type: 'email', maxlength: '120', value: data.news.to });
  const nHour = num(data.news.hour, 0, 23);
  const news = () => ({ on: nOn.checked, to: nTo.value.trim(), hour: nHour.value });
  const newsBox = box(el('div', { class: 'yt-pad' },
    el('label', { class: 'yt-check' }, nOn, el('span', { text: 'Newsletter z filmów raz dziennie' })),
    field('Adres e-mail', nTo), field('Godzina wysyłki', nHour),
    data.news.last ? el('p', { class: 'sub', text: 'Ostatnio ' + data.news.last }) : null,
    el('div', { class: 'yt-actions' },
      btn('Zapisz', async () => { await post('yt_news_save', news()); toast('Zapisane'); await reload(); }, 'btn sm'),
      btn('Wyślij teraz', async () => { await post('yt_news_save', news()); const r = await post('yt_news_send', {}); toast(r.msg); await reload(); }, 'btn sm ghost', 'przygotowuję…'))));
  const key = el('input', { type: 'password', maxlength: '80', autocomplete: 'off', placeholder: data.has_key ? 'klucz zapisany (wpisz, żeby zmienić)' : 'AIza…' });
  page('ustawienia', el('h2', { class: 'yt-h', text: 'Newsletter' }), newsBox, el('h2', { class: 'yt-h', text: 'Szukanie i analiza' }), box(el('div', { class: 'yt-pad' },
    el('label', { class: 'yt-check' }, on, el('span', { text: 'Automat: szukaj i analizuj w tle co 15 minut' })),
    el('p', { class: 'sub', text: 'Analiza filmu jest płatna (OpenRouter). Ten budżet działa niezależnie od przycisku „AI”; po jego wyczerpaniu nic więcej nie jest wysyłane do płatnego modelu.' }),
    field('Budżet miesięczny w USD', f.budget),
    field('Model do analizy filmów', model),
    field('Filmy nie starsze niż (dni)', f.age_days),
    field('Długość od (minuty)', f.min_min), field('Długość do (minuty)', f.max_min),
    field('Próg oceny po tytule (0-10)', f.threshold),
    field('Filmów na jeden przebieg', f.per_run), field('Najwyżej filmów dziennie', f.per_day),
    field('Pomijaj tytuły ze słowami', f.exclude),
    field('Klucz YouTube Data API v3', key),
    el('p', { class: 'sub', text: 'Klucz utworzysz w Google Cloud Console: nowy projekt → włącz „YouTube Data API v3” → Dane logowania → Utwórz klucz API. Bez klucza działa tylko ręczne dodawanie linków.' }),
    btn('Zapisz', async () => {
      const body = { on: on.checked, model: model.value, key: key.value.trim() };
      for (const [k, i] of Object.entries(f)) body[k] = i.value;
      await post('yt_settings', body); toast('Zapisane'); await reload();
    }, 'btn', 'zapisuję…'))));
}

/* ---------- test modeli ---------- */
function viewTest() {
  const done = data.videos.filter(v => v.status === 'done' || v.status === 'queued');
  const video = select(done.length ? done.map(v => [v.id, (v.title || v.id).slice(0, 70)]) : [['', 'brak filmów']], done[0] ? done[0].id : '', null, 'Film');
  const checks = data.models.map(m => {
    const c = el('input', { type: 'checkbox', value: m.id });
    c.checked = /gemini-3\.[15]-flash-lite$|gemini-3\.8-flash$/.test(m.id);
    return [c, el('label', { class: 'yt-check' }, c, el('span', { text: m.id.replace('google/', '') + ' · ' + m.in_m + ' / ' + m.out_m + ' USD za 1 mln' }))];
  });
  const byVideo = {};
  data.tests.forEach(t => (byVideo[t.vid] = byVideo[t.vid] || []).push(t));
  page('test',
    box(el('div', { class: 'yt-pad' },
      el('p', { class: 'sub', text: 'Ten sam film przez kilka modeli. Każda próba jest płatna i liczy się do budżetu.' }),
      field('Film', video), ...checks.map(x => x[1]),
      btn('Porównaj', async b => {
        const models = checks.filter(x => x[0].checked).map(x => x[0].value);
        if (!video.value || !models.length) { toast('Wybierz film i co najmniej jeden model', true); return; }
        for (const [i, model] of models.entries()) {
          b.textContent = 'model ' + (i + 1) + ' z ' + models.length + '…';
          await post('yt_test', { id: video.value, model });
        }
        await reload();
      }, 'btn'))),
    ...Object.values(byVideo).reverse().map(rows => el('section', {},
      el('h2', { class: 'yt-h', text: rows[0].title || rows[0].vid }),
      el('div', { class: 'yt-compare' }, ...rows.map(t => box(el('div', { class: 'yt-pad' },
        el('b', { text: t.model.replace('google/', '') }),
        el('p', { class: 'sub', text: usd(t.cost) + ' · ' + t.sec + ' s · produkty: ' + t.products.length }),
        t.err ? el('p', { class: 'ui-warn', text: t.err }) : el('p', { text: t.summary }),
        el('ul', {}, ...t.products.map(x => el('li', { text: x }))))))))));
}

/* ---------- trasa ---------- */
async function show() {
  const id = param('v');
  if (id) return viewVideo(id);
  return ({ zrodla: viewSources, ustawienia: viewSettings, test: viewTest }[param('w')] || viewVideos)();
}
async function reload() {
  data = await api('yt');
  if (here()) await show();
}
O.routes.youtube = async () => {
  view.replaceChildren(el('div', { class: 'skel' }));
  await reload();
};
if (here()) O.route();
})();
