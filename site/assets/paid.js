/* Tryb AI dla całej strony: darmowe modele (domyślnie) albo płatny model na wpisany czas lub do wpisanej kwoty.
   Jedno miejsce: przycisk w nagłówku. Limitu pilnuje serwer przed każdym płatnym zapytaniem. */
(function () {
'use strict';
const O = window.OKZ;
if (!O || O.LIMITED || O.GUEST) return;
const { el, api, toast } = O;
const btn = document.getElementById('aiMode');
if (!btn) return;

let st = null, fetched = 0, info = null, loading = false, want = false, pick = '', kind = 'budget', hours = '2', budget = '1', busy = false;

const num = v => Number(String(v).trim().replace(',', '.')) || 0;
const pl = (v, d) => v.toFixed(d).replace('.', ',');
const usd = v => (v > 0 && v < 0.0001 ? '<0,0001' : pl(v, v < 1 ? 4 : 2)) + ' USD';
const money = (v, rate) => usd(v) + (rate ? ' (ok. ' + pl(v * rate, 2) + ' zł)' : '');
const when = t => new Date(t * 1000).toLocaleString('pl-PL', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' });
const left = () => Math.max(0, st.consent.until - st.now - Math.round((Date.now() - fetched) / 1000));
const leftText = s => (s >= 3600 ? Math.floor(s / 3600) + ' h ' + Math.floor((s % 3600) / 60) + ' min' : Math.max(1, Math.ceil(s / 60)) + ' min');
const short = m => String(m || '').replace(/^.*\//, '');

const body = el('div', { class: 'gz-paidpanel' });
const close = el('button', { class: 'btn ghost', type: 'button', text: 'Zamknij' });
const dlg = el('dialog', { class: 'ai-dlg', 'aria-label': 'Tryb AI' }, el('div', { class: 'ai-head' }, el('h2', { text: 'Modele AI' }), close), body);
document.body.append(dlg);
close.addEventListener('click', () => dlg.close());

function label() {
  const c = st && st.consent;
  btn.classList.toggle('on', !!c);
  const long = text => el('span', { class: 'ai-long', text });
  btn.replaceChildren(el('span', {}, ...(!c ? ['AI', long(': darmowe')]
    : ['AI', long(': płatne ·'), ' ', long(c.budget ? 'zostało ' : 'jeszcze '), c.budget ? pl(Math.max(0, c.budget - c.spent), 2) + ' USD' : leftText(left())])));
}

async function refresh() {
  try { st = await api('paid_state'); fetched = Date.now(); } catch (e) { /* zostaje ostatni stan */ }
  label();
  if (dlg.open) draw();
}

async function loadModels() {
  loading = true; draw();
  try { info = await api('paid_models'); st = info; fetched = Date.now(); if (!info.models.some(m => m.id === pick)) pick = ''; }
  catch (e) { toast(e.message, true); want = false; }
  loading = false; label(); draw();
}

async function call(a, data) {
  busy = true; draw();
  try { st = await api(a, { method: 'POST', body: data }); fetched = Date.now(); return true; }
  catch (e) { toast(e.message, true); return false; }
  finally { busy = false; label(); draw(); }
}

function radio(name, value, checked, onPick) {
  const r = el('input', { type: 'radio', name, value });
  r.checked = checked;
  r.addEventListener('change', onPick);
  return r;
}
const chip = (name, value, checked, text, onPick) => el('label', { class: 'gz-hour' + (checked ? ' sel' : '') }, radio(name, value, checked, onPick), el('span', { text }));

function form() {
  const rate = info.usd_pln;
  const models = info.models.map(m => el('label', { class: 'gz-opt' + (pick === m.id ? ' sel' : '') },
    radio('ai-model', m.id, pick === m.id, () => { pick = m.id; draw(); }),
    el('span', { class: 'gz-opt-name' }, el('b', { text: m.name }), el('small', { text: m.id })),
    el('span', { class: 'gz-opt-cost' }, el('b', { text: m.est100 ? 'ok. ' + money(m.est100, rate) : 'brak ceny' }),
      el('small', { text: 'gazetka 100 stron · ' + usd(m.in_m) + ' / ' + usd(m.out_m) + ' za 1 mln tok.' }))));
  const isBudget = kind === 'budget';
  const input = el('input', { type: 'text', inputmode: 'decimal', value: isBudget ? budget : hours, 'aria-label': isBudget ? 'Budżet w USD' : 'Liczba godzin' });
  const ok = el('button', { class: 'btn primary', type: 'button', text: 'Włącz płatny model' });
  const check = () => { ok.disabled = busy || !pick || num(input.value) <= 0; ok.title = pick ? '' : 'Wybierz model z listy'; };
  input.addEventListener('input', () => { if (isBudget) budget = input.value; else hours = input.value; check(); });
  ok.addEventListener('click', async () => {
    const v = num(input.value);
    if (await call('paid_set', isBudget ? { model: pick, budget: v } : { model: pick, hours: v })) { want = false; toast('Płatny model włączony'); draw(); }
  });
  check();
  const quick = isBudget ? ['1', '2'].map(v => {
    const b = el('button', { class: 'btn sm', type: 'button', text: v + ' USD' });
    b.addEventListener('click', () => { budget = v; input.value = v; check(); });
    return b;
  }) : [];
  return [
    el('div', { class: 'gz-opts' }, ...models),
    el('div', { class: 'gz-hours', role: 'radiogroup', 'aria-label': 'Rodzaj limitu' },
      chip('ai-kind', 'budget', isBudget, 'Do kwoty', () => { kind = 'budget'; draw(); }),
      chip('ai-kind', 'hours', !isBudget, 'Na czas', () => { kind = 'hours'; draw(); })),
    el('div', { class: 'ai-limit' }, input, el('span', { text: isBudget ? 'USD' : 'godz.' }), ...quick),
    el('p', { class: 'hint', text: (info.balance != null ? 'Saldo OpenRouter: ' + money(info.balance, rate) + '. ' : '')
      + 'Koszt gazetki to szacunek (' + info.est_in + ' tokenów wejścia i ' + info.est_out + ' wyjścia na stronę). '
      + (isBudget ? 'Budżet może być przekroczony o koszt zapytań, które już trwają.' : 'Przy limicie czasu kwota nie jest ograniczona (poza saldem i limitem klucza).') }),
    ok,
  ];
}

function draw() {
  if (!st) { body.replaceChildren(el('p', { class: 'sub', text: 'Sprawdzam…' })); return; }
  const c = st.consent, e = st.ended;
  const rows = [el('div', { class: 'gz-hours', role: 'radiogroup', 'aria-label': 'Tryb AI' },
    chip('ai-mode', 'free', !c && !want, 'Darmowe (domyślnie)', async () => { want = false; if (c) await call('paid_off', {}); draw(); }),
    chip('ai-mode', 'paid', !!c || want, 'Płatny model', () => { want = true; if (!info) loadModels(); else draw(); }))];
  if (c) {
    rows.push(el('p', { text: 'Działa: ' + c.model + (c.budget
      ? '. Wydano ' + usd(c.spent) + ' z ' + usd(c.budget) + '.'
      : '. Do ' + when(c.until) + ' (jeszcze ' + leftText(left()) + '). Wydano ' + usd(c.spent) + '.') }));
    const off = el('button', { class: 'btn sm', type: 'button', text: 'Wróć do darmowych' });
    off.disabled = busy;
    off.addEventListener('click', () => call('paid_off', {}));
    rows.push(off);
  } else if (want) {
    if (loading) rows.push(el('p', { class: 'sub', text: 'Pobieram listę modeli i cennik z OpenRoutera…' }));
    else if (!st.has_key) rows.push(el('p', { class: 'form-err', text: 'Najpierw zapisz klucz OpenRouter (Gazetki, „Ustawienia OpenRouter”).' }));
    else if (!info || !info.models || !info.models.length) rows.push(el('p', { class: 'sub', text: 'OpenRouter nie podał teraz cennika modeli. Spróbuj za chwilę.' }));
    else rows.push(...form());
  } else if (e) {
    rows.push(el('p', { class: 'sub', text: (e.budget ? 'Budżet ' + usd(e.budget) + ' wyczerpany (wydano ' + usd(e.spent) + ')' : 'Czas minął ' + when(e.until) + ' (wydano ' + usd(e.spent) + ')') + '. Działają darmowe modele.' }));
  }
  rows.push(el('p', { class: 'hint', text: 'Tryb obejmuje całą stronę: wgrywanie PDF, łączenie produktów, nazwy i duplikaty, zdjęcia AI i raporty. Płatny model jest pytany pierwszy, darmowe zostają zapasem.' }));
  body.replaceChildren(...rows);
}

btn.addEventListener('click', () => { draw(); dlg.showModal(); refresh(); });
// w trybie płatnym licznik w nagłówku odświeża się sam (koszt rośnie też od zadań w tle)
setInterval(() => {
  if (st && st.consent && document.activeElement?.closest('.ai-limit') == null) refresh();
}, 30000);
refresh();
})();
