/* Zgoda na płatny model OpenRouter (1, 2 albo 6 godzin) dla funkcji AI działających w tle.
   Jedna zgoda dla całej strony; panel można wstawić w kilku miejscach (O.paidPanel()), wszystkie pokazują ten sam stan. */
(function () {
'use strict';
const O = window.OKZ;
if (!O || O.LIMITED || O.GUEST) return;
const { el, api, toast } = O;

const views = new Set();
let st = null, fetched = 0, info = null, loading = false, want = false, pick = '', hours = 1, busy = false, timer = null;

const usd = v => (v < 0.0001 ? '<0,0001' : v < 1 ? v.toFixed(4).replace('.', ',') : v.toFixed(2).replace('.', ',')) + ' USD';
const money = (v, rate) => usd(v) + (rate ? ' (ok. ' + (v * rate).toFixed(2).replace('.', ',') + ' zł)' : '');
const hhmm = t => new Date(t * 1000).toLocaleTimeString('pl-PL', { hour: '2-digit', minute: '2-digit' });
const left = () => (st && st.consent ? Math.max(0, st.consent.until - st.now - Math.round((Date.now() - fetched) / 1000)) : 0);
const leftText = s => (s >= 3600 ? Math.floor(s / 3600) + ' h ' + Math.floor((s % 3600) / 60) + ' min' : Math.max(1, Math.ceil(s / 60)) + ' min');
const short = m => String(m || '').replace(/^.*\//, '');

function redraw() { views.forEach(v => v()); }

async function refresh() {
  try { st = await api('paid_state'); fetched = Date.now(); } catch (e) { /* panel zostaje, jak był */ }
  redraw();
}

async function loadModels() {
  loading = true; redraw();
  try { info = await api('paid_models'); st = info; fetched = Date.now(); if (!pick || !info.models.some(m => m.id === pick)) pick = ''; }
  catch (e) { toast(e.message, true); want = false; }
  loading = false; redraw();
}

async function call(a, body) {
  busy = true; redraw();
  try { st = await api(a, { method: 'POST', body }); fetched = Date.now(); return true; }
  catch (e) { toast(e.message, true); return false; }
  finally { busy = false; redraw(); }
}

function tick() {
  if (!st || !st.consent) { clearInterval(timer); timer = null; return; }
  if (left() <= 0) { clearInterval(timer); timer = null; refresh(); return; }
  redraw();
}

O.paidPanel = function () {
  const box = el('details', { class: 'panel note-connect gz-paidpanel' });
  let opened = false;
  box.addEventListener('toggle', () => { opened = box.open; });

  const draw = () => {
    if (!box.isConnected && views.has(draw) && box._seen) { views.delete(draw); return; }
    if (box.isConnected) box._seen = true;
    const c = st && st.consent;
    if (c && !timer) timer = setInterval(tick, 30000);
    const chk = el('input', { type: 'checkbox', 'aria-label': 'Włącz płatny model' });
    chk.checked = !!c || want;
    chk.disabled = busy || !st;
    chk.addEventListener('change', async () => {
      if (c && !chk.checked) { await call('paid_off', {}); want = false; return; }
      want = chk.checked;
      if (want && !info) loadModels(); else redraw();
    });
    const rows = [
      el('summary', { text: 'Płatny model AI: ' + (c ? 'aktywny do ' + hhmm(c.until) + ' (' + short(c.model) + ')' : 'wyłączony') }),
      el('div', { class: 'note-row' }, el('label', { class: 'note gz-chk' }, chk, el('span', { text: ' Włącz płatny model (koszt z salda OpenRouter)' }))),
    ];
    if (c) {
      rows.push(el('div', { class: 'note-row' }, el('div', { class: 'note', text: 'Model: ' + c.model + '. Zgoda do ' + hhmm(c.until) + ' (zostało ' + leftText(left()) + '). Wydano od początku zgody: ' + usd(c.spent || 0)
        + '. OpenRouter podaje koszt po każdym zapytaniu, więc suma jest dokładna, ale nie obejmuje zapytań w trakcie.' })));
      const off = el('button', { class: 'btn sm', type: 'button', text: 'Cofnij zgodę teraz' });
      off.disabled = busy;
      off.addEventListener('click', async () => { await call('paid_off', {}); want = false; });
      rows.push(el('div', { class: 'note-row' }, off));
    } else if (want) {
      if (loading) rows.push(el('p', { class: 'sub', text: 'Pobieram listę modeli i cennik z OpenRoutera…' }));
      else if (!st || !st.has_key) rows.push(el('p', { class: 'form-err', text: 'Najpierw zapisz klucz OpenRouter (Gazetki, „Ustawienia OpenRouter”).' }));
      else if (!info || !info.models || !info.models.length) rows.push(el('p', { class: 'sub', text: 'OpenRouter nie podał teraz cennika modeli. Spróbuj za chwilę.' }));
      else {
        const rate = info.usd_pln;
        const opts = info.models.map(m => {
          const r = el('input', { type: 'radio', name: 'gz-paid-pick', value: m.id });
          r.checked = pick === m.id;
          r.addEventListener('change', () => { pick = m.id; redraw(); });
          return el('label', { class: 'gz-opt' + (pick === m.id ? ' sel' : '') }, r,
            el('span', { class: 'gz-opt-name' }, el('b', { text: m.name }), el('small', { text: m.id })),
            el('span', { class: 'gz-opt-cost' }, el('b', { text: usd(m.in_m) + ' / ' + usd(m.out_m) }), el('small', { text: 'wejście / wyjście za 1 mln tokenów' })));
        });
        const dur = el('div', { class: 'gz-hours', role: 'radiogroup', 'aria-label': 'Czas zgody' }, ...info.hours.map(h => {
          const r = el('input', { type: 'radio', name: 'gz-paid-hours', value: String(h) });
          r.checked = hours === h;
          r.addEventListener('change', () => { hours = h; redraw(); });
          return el('label', { class: 'gz-hour' + (hours === h ? ' sel' : '') }, r, el('span', { text: 'Zgoda na ' + h + ' h' }));
        }));
        const ok = el('button', { class: 'btn primary', type: 'button', text: 'Zatwierdź' });
        ok.disabled = busy || !pick;
        ok.title = pick ? '' : 'Wybierz model z listy';
        ok.addEventListener('click', async () => {
          if (await call('paid_set', { model: pick, hours })) { want = false; toast('Płatny model włączony na ' + hours + ' h'); }
        });
        rows.push(el('div', { class: 'gz-opts' }, ...opts), dur,
          el('p', { class: 'hint', text: (info.balance != null ? 'Saldo OpenRouter: ' + money(info.balance, rate) + '. ' : '')
            + 'Ceny z cennika OpenRouter. Zdjęcia AI i raporty kosztują zwykle ułamki centa za zapytanie; łączenie produktów i nazwy zależą od liczby pozycji.' }), ok);
      }
    }
    rows.push(el('p', { class: 'hint', text: 'Zgoda obejmuje funkcje AI w tle: łączenie produktów w Gazetkach, czytelne nazwy i duplikaty notatek, zdjęcia AI oraz raporty. Wybrany model jest pytany jako pierwszy, darmowe zostają zapasem. Po upływie czasu wszystko wraca do darmowych modeli. Wgrywanie PDF ma osobny przycisk płatnego modelu.' }));
    box.replaceChildren(...rows);
    box.open = opened || !!want;
  };
  views.add(draw);
  draw();
  if (!st) refresh();
  return box;
};
if (/^#\/?kategorie/.test(location.hash)) O.route();
})();
