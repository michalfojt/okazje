/* Łączenie produktów w Gazetkach (tylko właściciel): wybór pozycji, okno łączenia i raport „Połączone produkty”. */
(() => {
'use strict';
const O = window.OKZ;
if (!O || O.GUEST || O.LIMITED) return;
const { api, el, icon, toast, plural, fmtShort } = O;

const sel = new Map(); // klucz wyboru => { row } albo { group }
const perUnit = o => o.value == null ? '' : o.value.toFixed(2).replace('.', ',') + ' zł/' + (o.unit === 'item' ? 'szt' : o.unit);
const familyName = n => n.replace(/(?:\s*[,-]?\s*\(?\s*(?:\d+\s*[x×]\s*)?\d+(?:[.,]\d+)?\s*(?:kg|g|ml|l|szt\.?)\s*\)?|\s*,\s*szt\.?)\s*$/i, '').trim() || n;
let filter = 'all';

function armButton(label, onConfirm) {
  const b = el('button', { class: 'btn sm ghost', type: 'button', text: label });
  let armed = false, t = null;
  b.addEventListener('click', async () => {
    if (!armed) {
      armed = true; b.textContent = 'Na pewno?'; b.classList.add('danger-confirm');
      t = setTimeout(() => { armed = false; b.textContent = label; b.classList.remove('danger-confirm'); }, 3500);
      return;
    }
    clearTimeout(t); b.disabled = true;
    await onConfirm(); b.disabled = false;
  });
  return b;
}

/** @param {{refresh: () => Promise<void>, onSelect: () => void, main: Node}} ctx */
function create(ctx) {
  sel.clear();
  let tab = 'promos';
  let data = null;
  let st = null, stAt = 0;          // stan przebiegu AI z serwera i chwila odczytu
  let starting = false;             // kliknięto, a serwer jeszcze nie zgłosił przebiegu
  let timer = null, seq = 0;
  let note = '';                    // wynik ostatniego kliknięcia, także gdy przebieg nie wystartował
  const isRunning = () => starting || !!(st && st.running);

  /* --- pasek wyboru --- */
  const count = el('span');
  const mergeBtn = el('button', { class: 'btn primary', type: 'button', text: 'Połącz w 1 produkt' });
  const clearBtn = el('button', { class: 'btn', type: 'button', text: 'Wyczyść' });
  const bar = el('div', { class: 'gr-bar', hidden: true }, count, mergeBtn, clearBtn);
  const drawBar = () => {
    bar.hidden = !sel.size || tab !== 'promos';
    count.textContent = 'Zaznaczone: ' + sel.size;
    const one = sel.size === 1 && [...sel.values()][0].group;
    mergeBtn.disabled = sel.size < 2 || !!one;
  };
  clearBtn.addEventListener('click', () => { sel.clear(); drawBar(); ctx.onSelect(); });

  function checkbox(key, value, label) {
    const cb = el('input', { type: 'checkbox', class: 'gr-cb', 'aria-label': 'Zaznacz: ' + label });
    cb.checked = sel.has(key);
    cb.addEventListener('change', () => { if (cb.checked) sel.set(key, value); else sel.delete(key); drawBar(); });
    return cb;
  }

  /* --- okno łączenia --- */
  function openMerge() {
    const items = [...sel.values()];
    const groups = items.filter(x => x.group).map(x => x.group);
    const rows = items.filter(x => x.row).map(x => x.row);
    rows.forEach(r => { if (r.group && !groups.some(g => g.id === r.group.id)) groups.push(r.group); });
    const names = [...new Set([...groups.map(g => g.name), ...rows.map(r => familyName(r.name))])];
    const radios = names.map((n, i) => {
      const rb = el('input', { type: 'radio', name: 'gr-name', value: n });
      rb.checked = i === 0;
      const isGroup = groups.some(g => g.name === n);
      return el('label', { class: 'gr-opt' }, rb, el('span', { text: n }), isGroup ? el('span', { class: 'pr-tag', text: 'istniejący' }) : null);
    });
    const own = el('input', { type: 'text', placeholder: 'albo wpisz własną nazwę', maxlength: '160', 'aria-label': 'Własna nazwa' });
    const auto = el('input', { type: 'checkbox' });
    const ok = el('button', { class: 'btn primary', type: 'submit', text: 'Połącz' });
    const cancel = el('button', { class: 'btn', type: 'button', text: 'Anuluj' });
    const form = el('form', { method: 'dialog' },
      el('h2', { text: 'Połącz w 1 produkt' }),
      el('p', { class: 'hint', text: 'Wybierz nazwę bez gramatury. Różne gramatury system sam rozdzieli na warianty, a nazwy źródłowe zapamięta.' }),
      el('div', { class: 'gr-opts' }, ...radios), own,
      el('label', { class: 'gr-opt gr-auto' }, auto, el('span', { text: 'Agreguj przyszłe podobne produkty (dopasowanie przez AI)' })),
      el('div', { class: 'gr-actions' }, cancel, ok));
    const dlg = el('dialog', { class: 'gr-dlg' }, form);
    const close = () => { dlg.close(); dlg.remove(); };
    cancel.addEventListener('click', close);
    dlg.addEventListener('cancel', () => setTimeout(() => dlg.remove(), 0));
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const picked = form.querySelector('input[name="gr-name"]:checked');
      const name = own.value.trim() || (picked && picked.value) || '';
      ok.disabled = true;
      try {
        await api('group_merge', { method: 'POST', body: {
          name, auto: auto.checked,
          rows: rows.map(r => ({ leaflet_id: r.leaflet_id, name: r.name })),
          groups: items.filter(x => x.group).map(x => x.group.id),
        } });
      } catch (err) { ok.disabled = false; toast(err.message, true); return; }
      close(); sel.clear(); drawBar(); toast('Połączono');
      await ctx.refresh();
      await loadReport();
      if (auto.checked || groups.length) runAuto(false);
    });
    document.body.append(dlg);
    dlg.showModal();
  }
  mergeBtn.addEventListener('click', openMerge);

  /* --- pasek postępu --- */
  const progTitle = el('b');
  const progText = el('small');
  const progFill = el('i');
  const progBar = el('div', { class: 'gr-prog-bar', role: 'progressbar', 'aria-label': 'Postęp łączenia przez AI', 'aria-valuemin': '0', 'aria-valuemax': '100' }, progFill);
  const prog = el('div', { class: 'gr-prog', hidden: true, role: 'status' }, el('span', { class: 'gr-spin', 'aria-hidden': 'true' }), progTitle, progBar, progText);

  const when = t => new Date(t * 1000).toLocaleString('pl-PL', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  const counts = p => ['sprawdzono ' + p.done + ' z ' + p.total + ' pozycji', 'dodano ' + p.added, 'do sprawdzenia ' + p.pending];

  function drawProg() {
    const busy = isRunning();
    const p = st && st.progress;
    prog.hidden = !busy && !p && !note;
    prog.classList.toggle('run', busy);
    tabReport.classList.toggle('busy', busy);
    if (prog.hidden) return;
    progBar.hidden = !busy;
    if (busy) {
      const live = st && st.running && p && !p.ended ? p : null;
      progTitle.textContent = live ? 'AI łączy produkty…' : 'Uruchamiam dopasowanie…';
      const pct = live && live.total ? Math.round(100 * live.done / live.total) : 0;
      progFill.style.width = Math.max(pct, 6) + '%';
      progBar.setAttribute('aria-valuenow', String(pct));
      const sec = live ? Math.max(0, st.now - live.started + Math.round((Date.now() - stAt) / 1000)) : 0;
      progText.textContent = !live ? 'Zbieram pozycje z aktualnych gazetek.'
        : [live.group ? '„' + live.group + '”' : '', live.batch ? 'paczka ' + live.batch + ' z ' + live.batches : '', ...counts(live), sec + ' s', live.model ? 'model: ' + live.model : ''].filter(Boolean).join(' · ');
      return;
    }
    if (note) {
      progTitle.textContent = note;
      progText.textContent = p ? 'Ostatni przebieg ' + when(p.ended || p.updated) + ': ' + counts(p).join(' · ') : '';
      return;
    }
    const left = p.total - p.done;
    progTitle.textContent = 'Ostatni przebieg AI: ' + when(p.ended || p.updated) + (p.src === 'cron' ? ' (automat)' : ' (ze strony)');
    progText.textContent = [...counts(p), left > 0 ? 'zostało ' + left + ', dokończy automat (co 15 minut)' : '',
      p.error ? 'błąd: ' + p.error : '', p.ended ? '' : 'przebieg przerwany'].filter(Boolean).join(' · ');
  }

  /* Odpytuje stan: co 1,5 s w czasie pracy, co 20 s w spoczynku (żeby złapać start automatu). */
  async function poll() {
    clearTimeout(timer);
    if (!tabs.isConnected) return;
    const my = ++seq;
    if (!document.hidden) {
      let next = null;
      try { next = await api('group_status'); } catch (e) { /* chwilowy błąd: spróbujemy przy następnym takcie */ }
      if (my !== seq) return;
      if (next) {
        const before = st;
        st = next; stAt = Date.now();
        const p = st.progress, q = before && before.progress;
        const finished = before && before.running && !st.running;
        if (st.running) note = '';
        const grew = st.running && p && q && p.added + p.pending > q.added + q.pending;
        drawProg();
        if (!before || before.running !== st.running) draw();
        // pokaż nowe dopiski w trakcie; po przebiegu w tle odśwież też listę (własny robi to runAuto)
        const tail = finished && !starting;
        if (tail && p && p.added) await ctx.refresh();
        if ((grew || tail) && !report.contains(document.activeElement)) await loadReport();
      }
    }
    if (my === seq) timer = setTimeout(poll, isRunning() ? 1500 : 20000);
  }

  async function runAuto(manual) {
    if (isRunning()) return;
    if (data && !data.suggest && !data.groups.some(g => g.auto)) {
      note = 'AI nie ma czego szukać: zaznacz „agreguj przyszłe” przy produkcie, który ma uzupełniać.';
      drawProg(); toast(note, true); return;
    }
    note = '';
    starting = true; drawProg(); draw();
    timer = setTimeout(poll, 700);
    try {
      const { run } = await api('group_run', { method: 'POST', body: {} });
      if (run.added || run.pending) toast('AI: dodano ' + run.added + ', do sprawdzenia ' + run.pending);
      else if (run.error) toast(run.error, true);
      else if (manual) {
        note = run.checked ? 'AI sprawdziło ' + run.checked + ' ' + plural(run.checked, 'pozycję', 'pozycje', 'pozycji') + '.' : 'Brak nowych pozycji do sprawdzenia.';
        toast(note);
      }
      if (run.added) await ctx.refresh();
    } catch (e) { toast(e.message, true); }
    starting = false;
    await poll();
    drawProg();
    await loadReport();
  }

  /* --- zakładki i raport --- */
  const tabPromos = el('button', { class: 'btn sm on', type: 'button', text: 'Wszystkie promocje' });
  const tabReport = el('button', { class: 'btn sm', type: 'button', text: 'Połączone' });
  const tabs = el('div', {}, el('div', { class: 'gr-tabs' }, el('a', { class: 'btn sm', href: '#/dzis', text: 'Dla mnie' }), tabPromos, tabReport), prog);
  const report = el('div', { class: 'gr-report', hidden: true });
  const setTab = t => {
    tab = t;
    tabPromos.classList.toggle('on', t === 'promos');
    tabReport.classList.toggle('on', t === 'report');
    ctx.main.hidden = t !== 'promos';
    report.hidden = t !== 'report';
    drawBar();
    if (t === 'report') loadReport();
    history.replaceState(null, '', '#/gazetki' + (t === 'report' ? '?polaczone' : ''));
  };
  tabPromos.addEventListener('click', () => setTab('promos'));
  tabReport.addEventListener('click', () => setTab('report'));

  async function loadReport() {
    try { data = await api('groups'); } catch (e) { toast(e.message, true); return; }
    draw();
  }

  async function act(action, body, msg) {
    note = '';
    try { await api(action, { method: 'POST', body }); } catch (e) { toast(e.message, true); return; }
    if (msg) toast(msg);
    drawProg();
    await ctx.refresh();
    await loadReport();
  }

  const unchecked = m => m.method === 'ai' && !m.checked;

  function memberRow(g, m, pending) {
    const extra = m.names.filter(n => n !== m.name);
    const info = [m.shops.join(', ') || 'sklep nieznany', m.added ? 'dodano ' + fmtShort(m.added.slice(0, 10)) : '', m.current ? 'w aktualnych gazetkach' : ''];
    const buttons = el('div', { class: 'gr-btns' });
    if (pending || unchecked(m)) {
      const b = el('button', { class: 'btn sm', type: 'button', text: pending ? 'Dodaj' : 'Zatwierdź' });
      b.addEventListener('click', () => { b.disabled = true; act('group_member', { id: g.id, key: m.key, action: 'approve' }); });
      buttons.append(b);
    }
    buttons.append(armButton(pending ? 'Odrzuć' : 'Usuń z grupy', () => act('group_member', { id: g.id, key: m.key, action: 'remove' })));
    return el('div', { class: 'gr-m' + (pending ? ' pending' : '') },
      el('span', { class: 'gr-how ' + (m.method === 'ai' ? 'ai' : 'man'), text: m.method === 'ai' ? 'AI' : 'ręcznie' }),
      el('div', { class: 'gr-mmain' },
        el('b', { text: familyName(m.name) }),
        pending ? el('span', { class: 'pr-tag', text: 'do sprawdzenia' }) : unchecked(m) ? el('span', { class: 'pr-tag', text: 'niezatwierdzone' }) : null,
        el('small', { text: info.filter(Boolean).join(' · ') }),
        extra.length ? el('small', { text: 'Inne pisownie: ' + extra.join('; ') }) : null,
        m.method === 'ai' ? el('small', { text: [m.reason, m.model].filter(Boolean).join(' · ') }) : null),
      buttons);
  }

  /* --- warianty (gramatury) w aktualnych gazetkach --- */
  const item = (g, o, action, extra) => act('group_item', { id: g.id, key: o.key, action, ...extra }, action === 'move' ? 'Przeniesiono' : '');

  function moveControl(g, o) {
    const known = [...new Map(g.offers.filter(x => !x.out && x.var && x.var !== 'zakres' && x.var !== o.var).map(x => [x.var, x.label])).entries()];
    const pick = el('select', { class: 'gr-move', 'aria-label': 'Zmień wariant: ' + o.name },
      el('option', { value: '', text: 'Zmień wariant…' }),
      ...known.map(([v, t]) => el('option', { value: v, text: t })),
      el('option', { value: '?', text: 'inna gramatura…' }));
    const own = el('input', { type: 'text', class: 'gr-own', hidden: true, placeholder: 'np. 500 g', maxlength: '20', 'aria-label': 'Gramatura' });
    pick.addEventListener('change', () => {
      if (pick.value === '?') { own.hidden = false; own.focus(); }
      else if (pick.value) item(g, o, 'move', { var: pick.value });
    });
    own.addEventListener('change', () => { if (own.value.trim()) item(g, o, 'move', { var: own.value.trim() }); });
    return [pick, own];
  }

  function offerRow(g, o, showPack) {
    const btn = (text, fn) => { const b = el('button', { class: 'btn sm', type: 'button', text }); b.addEventListener('click', () => { b.disabled = true; fn(); }); return b; };
    const buttons = el('div', { class: 'gr-btns' });
    if (o.out) buttons.append(btn('Przywróć', () => item(g, o, 'reset')));
    else {
      if (o.warn) {
        if (o.warn.var) buttons.append(btn('Przenieś do ' + o.warn.label, () => item(g, o, 'move', { var: o.warn.var })));
        buttons.append(btn('Zostaw', () => item(g, o, 'keep')));
      }
      if (o.fixed) buttons.append(btn('Cofnij poprawkę', () => item(g, o, 'reset')));
      buttons.append(...moveControl(g, o), armButton('Wypnij', () => item(g, o, 'out')));
    }
    return el('div', { class: 'gr-o' + (o.warn ? ' warn' : '') + (o.out ? ' off' : '') },
      el('div', { class: 'gr-mmain' },
        el('b', { text: o.name }),
        el('small', { text: [showPack ? o.label : '', o.shop, o.price, perUnit(o), o.fixed ? 'wariant ustawiony ręcznie' : '', o.out ? 'wypięte' : ''].filter(Boolean).join(' · ') }),
        o.warn ? el('small', { class: 'gr-why', text: 'Sprawdź gramaturę: ' + o.warn.why + '. Do czasu decyzji bez oceny i historii.' }) : null),
      buttons);
  }

  function variantBlock(g) {
    let offers = filter === 'check' ? g.offers.filter(o => o.warn) : g.offers;
    if (!offers.length) return [];
    const by = new Map();
    if (g.per) offers = [...offers].sort((a, b) => (a.value ?? 1e9) - (b.value ?? 1e9));
    offers.forEach(o => { const k = o.out ? 'out' : g.per ? 'per' : o.var; (by.get(k) || by.set(k, []).get(k)).push(o); });
    return [...by.entries()].sort((a, b) => (a[0] === 'out') - (b[0] === 'out')).map(([k, list]) => {
      const priced = list.filter(o => o.value != null && !o.warn);
      const best = priced.length ? priced.reduce((a, b) => (b.value < a.value ? b : a)) : null;
      return el('div', { class: 'gr-var' },
        el('h3', {}, el('span', { text: k === 'out' ? 'Wypięte' : k === 'per' ? 'Wszystkie opakowania' : list[0].label }), best && k !== 'out' ? el('small', { text: 'najtaniej ' + perUnit(best) }) : null),
        ...list.map(o => offerRow(g, o, k === 'per')));
    });
  }

  function groupPanel(g) {
    const members = g.members.filter(m => filter === 'all' || (filter === 'ai' && m.method === 'ai') || (filter === 'manual' && m.method === 'manual') || (filter === 'check' && unchecked(m)));
    const pending = filter === 'manual' ? [] : g.pending;
    const variants = filter === 'all' || filter === 'check' ? variantBlock(g) : [];
    if (filter !== 'all' && !members.length && !pending.length && !variants.length) return null;
    const name = el('input', { type: 'text', value: g.name, maxlength: '160', 'aria-label': 'Nazwa produktu' });
    name.addEventListener('change', () => { if (name.value.trim()) act('group_update', { id: g.id, name: name.value.trim() }, 'Zmieniono nazwę'); });
    const auto = el('input', { type: 'checkbox' });
    auto.checked = g.auto;
    auto.addEventListener('change', () => act('group_update', { id: g.id, auto: auto.checked }, auto.checked ? 'Automat włączony' : 'Automat wyłączony'));
    const per = el('input', { type: 'checkbox' });
    per.checked = g.per;
    per.addEventListener('change', () => act('group_update', { id: g.id, per: per.checked }, per.checked ? 'Porównuję za kg, opakowania razem' : 'Porównuję osobno każdą gramaturę'));
    return el('article', { class: 'panel gr-group' },
      el('div', { class: 'gr-head' }, name,
        el('label', { class: 'gr-opt' }, auto, el('span', { text: 'agreguj przyszłe' })),
        el('label', { class: 'gr-opt' }, per, el('span', { text: 'jedna cena za kg/l' })),
        armButton('Rozłącz grupę', () => act('group_delete', { id: g.id }, 'Rozłączono'))),
      ...variants,
      members.length || pending.length ? el('h4', { class: 'gr-sub', text: 'Nazwy sklepowe' }) : null,
      ...members.map(m => memberRow(g, m, false)),
      ...pending.map(m => memberRow(g, m, true)));
  }

  /* --- propozycje automatu (nic nie łączy się bez zatwierdzenia) --- */
  let shown = 15;
  function proposalPanel(p) {
    const name = el('input', { type: 'text', value: p.name, maxlength: '160', 'aria-label': 'Nazwa nowego produktu' });
    const boxes = p.items.map(i => {
      const cb = el('input', { type: 'checkbox', value: i.key });
      cb.checked = true;
      return el('label', { class: 'gr-pick' }, cb, el('span', {}, el('b', { text: i.name }),
        el('small', { text: i.offers.map(o => [o.label, o.shop, o.price].filter(Boolean).join(' ')).join(' · ') })));
    });
    const panel = el('article', { class: 'panel gr-group gr-prop' });
    const ok = el('button', { class: 'btn sm primary', type: 'button', text: 'Utwórz' });
    ok.addEventListener('click', () => {
      ok.disabled = true;
      act('group_proposal', { id: p.id, action: 'accept', name: name.value.trim(), keys: [...panel.querySelectorAll('.gr-pick input:checked')].map(c => c.value) }, 'Utworzono „' + name.value.trim() + '”');
    });
    panel.append(el('div', { class: 'gr-head' }, name, p.per ? el('span', { class: 'pr-tag', text: 'cena za kg' }) : null, ok,
      armButton('Nie łącz', () => act('group_proposal', { id: p.id, action: 'reject' }))), ...boxes);
    return panel;
  }

  function proposals() {
    if (filter !== 'all' && filter !== 'new') return [];
    const on = el('input', { type: 'checkbox' });
    on.checked = data.suggest;
    on.addEventListener('change', () => act('group_suggest', { on: on.checked }, on.checked ? 'Propozycje włączone' : 'Propozycje wyłączone'));
    const head = el('div', { class: 'gr-head' }, el('h3', { text: 'Propozycje automatu (' + data.proposals.length + ')' }),
      el('label', { class: 'gr-opt' }, on, el('span', { text: 'szukaj nowych rodzin' })));
    const info = data.suggest && data.unread ? el('p', { class: 'hint', text: 'AI ma jeszcze do opisania ' + data.unread + ' ' + plural(data.unread, 'pozycję', 'pozycje', 'pozycji') + '. Robi to partiami co 15 minut, lista propozycji będzie rosła.' }) : null;
    const more = data.proposals.length > shown ? el('button', { class: 'btn sm', type: 'button', text: 'Pokaż więcej' }) : null;
    if (more) more.addEventListener('click', () => { shown += 30; draw(); });
    return [head, info, ...data.proposals.slice(0, shown).map(proposalPanel), more].filter(Boolean);
  }

  function draw() {
    if (!data) return;
    const all = data.groups.flatMap(g => g.members);
    const nAi = all.filter(m => m.method === 'ai').length;
    const nCheck = data.groups.reduce((n, g) => n + g.pending.length + g.members.filter(unchecked).length + g.offers.filter(o => o.warn).length, 0);
    const nNew = data.proposals.length;
    tabReport.textContent = 'Połączone produkty' + (nCheck ? ' (' + nCheck + ' do sprawdzenia)' : nNew ? ' (' + nNew + ' ' + plural(nNew, 'propozycja', 'propozycje', 'propozycji') + ')' : '');
    const chips = [['all', 'Wszystkie'], ['ai', 'AI (' + nAi + ')'], ['manual', 'Ręcznie (' + (all.length - nAi) + ')'], ['check', 'Do sprawdzenia (' + nCheck + ')'], ['new', 'Propozycje (' + data.proposals.length + ')']]
      .map(([v, t]) => {
        const b = el('button', { class: 'btn sm' + (filter === v ? ' on' : ''), type: 'button', text: t });
        b.addEventListener('click', () => { filter = v; draw(); });
        return b;
      });
    const run = el('button', { class: 'btn sm', type: 'button', text: isRunning() ? 'AI pracuje…' : 'Dopasuj teraz' });
    run.disabled = isRunning() || (!data.groups.length && !data.suggest);
    run.addEventListener('click', () => runAuto(true));
    const panels = filter === 'new' ? [] : data.groups.map(groupPanel).filter(Boolean);
    const n = data.groups.length;
    report.replaceChildren(
      el('div', { class: 'gr-tools' }, ...chips, run),
      el('p', { class: 'hint', text: n ? n + ' ' + plural(n, 'połączony produkt', 'połączone produkty', 'połączonych produktów') + '. Automat działa po nowych gazetkach (co 15 minut) i po kliknięciu „Dopasuj teraz”.'
        : 'Nie ma jeszcze połączonych produktów. Zaznacz co najmniej dwie pozycje w Promocjach i kliknij „Połącz w 1 produkt”.' }),
      ...proposals(),
      ...(panels.length ? panels : n && filter !== 'new' ? [el('p', { class: 'hint', text: 'Nic nie pasuje do tego filtra.' })] : []),
      ...(data.log.length ? [el('details', { class: 'gr-log' }, el('summary', { text: 'Dziennik AI (' + data.log.length + ')' }),
        el('ul', {}, ...data.log.map(l => el('li', { text: l.at.slice(0, 16).replace('T', ' ') + ' · ' + l.text }))))] : []));
  }

  if (location.hash.endsWith('?polaczone')) setTab('report'); else loadReport();
  setTimeout(poll, 0); // po wstawieniu widoku na stronę
  return { tabs, report, bar, checkbox };
}

O.groupsUI = create;
})();
