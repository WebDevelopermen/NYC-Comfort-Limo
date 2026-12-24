// Route planner, booking form and contact form. No libraries.
// The server repeats every check, so this file only makes the form pleasant to use.
const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];
const STORE = 'nc-trip';
const STAYS = ['hourly']; // The car stays, so a destination is optional.

/* ---------- New York time ---------- */
export function newYorkNow(now = new Date()) {
  const p = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'America/New_York', hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).formatToParts(now).map((x) => [x.type, x.value]));
  return { date: `${p.year}-${p.month}-${p.day}`, time: `${p.hour}:${p.minute}` };
}
export function addDays(date, days) {
  const d = new Date(`${date}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}
const isDate = (v) => /^\d{4}-\d{2}-\d{2}$/.test(v ?? '');
const isTime = (v) => /^\d{2}:\d{2}$/.test(v ?? '');
const clock = (t) => new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' }).format(new Date(`2000-01-01T${t}:00Z`));
const day = (d) => new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${d}T12:00:00Z`));

/* ---------- Checks. Same rules and words as includes/booking.php ---------- */
export function check(v, { car = null, names = null, now = newYorkNow(), minHours = 1 } = {}) {
  const e = {};
  const want = (name) => !names || names.includes(name);
  const text = (name) => String(v[name] ?? '').trim();
  if (want('pickup')) {
    if (text('pickup').length < 3) e.pickup = 'Enter where to collect you.';
    else if (!STAYS.includes(v.trip) && text('dropoff').length < 3) e.dropoff = 'Enter where you are going.';
    else if (v.trip === 'one-way' && text('pickup').toLowerCase() === text('dropoff').toLowerCase()) e.dropoff = 'Choose a destination that differs from the pick-up.';
  }
  if (want('hours') && v.trip === 'hourly') {
    const least = car?.min ?? minHours;
    if (!(Number(v.hours) >= 1 && Number(v.hours) <= 500)) e.hours = 'Enter the number of hours.';
    else if (Number(v.hours) < least) e.hours = car ? `The ${car.name} is booked for at least ${least} hours.` : `Hourly bookings start at ${least} hours.`;
  }
  if (want('pickup_date')) {
    if (!isDate(v.pickup_date)) e.pickup_date = 'Choose a pick-up date.';
    else if (v.pickup_date < now.date) e.pickup_date = 'That date has passed in New York.';
    else if (!isTime(v.pickup_time)) e.pickup_time = 'Choose a pick-up time.';
    else if (v.pickup_date === now.date && v.pickup_time <= now.time) e.pickup_time = `It is already ${clock(now.time)} in New York. Choose a later time.`;
  }
  if (want('return_date') && v.trip === 'round-trip') {
    if (!isDate(v.return_date)) e.return_date = 'Choose a return date.';
    else if (v.return_date < v.pickup_date) e.return_date = 'The return is before the pick-up.';
    else if (isTime(v.return_time) && v.return_date === v.pickup_date && v.return_time <= v.pickup_time) e.return_time = 'The return is before the pick-up.';
  }
  if (want('passengers')) {
    if (!(Number(v.passengers) >= 1)) e.passengers = 'Enter the number of passengers.';
  }
  if (want('vehicle')) {
    const people = Number(v.passengers), bags = Number(v.bags);
    if (!v.vehicle) e.vehicle = 'Choose a vehicle from the list.';
    else if (car?.people && people > car.people) e.vehicle = `The ${car.name} takes up to ${car.people} passengers. Choose a larger vehicle for ${people}.`;
    else if (car?.bags && bags > car.bags) e.vehicle = `The ${car.name} takes up to ${car.bags} bags. Choose a larger vehicle for ${bags}.`;
  }
  if (want('name') && text('name').length < 2) e.name = 'Enter your name.';
  if (want('phone') && text('phone').replace(/\D/g, '').length < 7) e.phone = 'Enter a phone number we can reach you on.';
  if (want('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(text('email'))) e.email = 'Enter an email address, for example name@example.com.';
  if (want('message') && 'message' in v && text('message').length < 5) e.message = 'Write a short message.';
  return e;
}

/* ---------- Estimate. Same sums as includes/pricing.php. The server calculates its own before it saves ---------- */
const AIRPORT = [[/(?:\bjfk\b|kennedy)(?!\W+(?:blvd|boulevard|dr|drive|st|street|ave|avenue|pl|place|plaza|center|library|high|school|community)\b)/i, 'jfk_lga', 'JFK'], [/(?:la\s?guardia|\blga\b)(?!\W+(?:blvd|boulevard|dr|drive|st|street|ave|avenue|pl|place|plaza|center|library|high|school|community)\b)/i, 'jfk_lga', 'LaGuardia'], [/\bewr\b|newark (liberty|airport|international)/i, 'ewr', 'Newark'], [/teterboro|\bteb\b/i, 'teb', 'Teterboro']];
export function tripAirport(pickup, dropoff) {
  const find = (text) => AIRPORT.find(([r]) => r.test(text ?? ''));
  const from = find(pickup), to = find(dropoff);
  return from && to ? null : from ?? to ?? null;
}
const cents = (n) => Math.round(Number((n * 100).toFixed(6)) + 1e-9) / 100;
export const money = (n, digits = 2) => `${n < 0 ? '-' : ''}$${Math.abs(Number(n)).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: 2 })}`;
const short = (n) => money(n, Number(n) % 1 ? 2 : 0);
/** Returns { lines: [label, amount][], total } or null when our team must set the price. */
export function estimate(v, car, fees) {
  if (!car || v.away) return null; // outside our area the team sets the price
  const hourly = v.trip === 'hourly';
  const miles = Number(v.miles) || 0;
  const airport = hourly || miles > fees.airport_miles ? null : tripAirport(v.pickup, v.dropoff);
  const base = Number(hourly ? car.prices.hourly : airport && car.prices[airport[1]]);
  if (!base) {
    const perMile = Number(car.prices.per_mile);
    if (hourly || !perMile || !miles) return null;
    const legs = v.trip === 'round-trip' ? 2 : 1, fare = Math.max(cents(perMile * miles), Number(car.prices.min_fare) || 0);
    return extras(v, [[`${legs === 2 ? '2 trips of ' : ''}${cents(Math.round(miles * 10) / 10)} miles`, cents(fare * legs)]], fees);
  }
  const times = hourly ? Math.max(Math.trunc(Number(v.hours)) || 0, car.min) : v.trip === 'round-trip' ? 2 : 1;
  const gratuity = cents(base * fees.gratuity / 100);
  const tolls = airport ? fees[`toll_${airport[1]}`] : 0;
  const taxed = airport ? base + gratuity + tolls : base;
  const label = hourly ? `${times} hours at ${short(base)}` : times === 2 ? `2 trips at ${short(base)}, ${airport[2]}` : `One way, ${airport[2]}`;
  const lines = [[label, base], [`Gratuity, ${fees.gratuity}%`, gratuity], ['Airport tolls', tolls], [`Sales tax, ${fees.tax}%`, cents(taxed * fees.tax / 100)], [`Card fee, ${fees.card}%`, cents(taxed * fees.card / 100)], ['Admin fee', fees.admin]]
    .filter(([, n]) => n > 0).map(([l, n]) => [l, cents(n * times)]);
  return extras(v, lines, fees);
}
/** Adds child seats and the promo code, which the server has checked. */
function extras(v, lines, fees) {
  const sum = (list) => cents(list.reduce((s, [, n]) => s + n, 0));
  const seats = v.seats?.length ?? 0;
  if (seats && fees.seat_price > 0) lines.push(['Child seats', cents(seats * fees.seat_price)]);
  if (v.off) { const all = sum(lines); lines.push([`Promo code ${v.off.code}`, -Math.min(all, v.off.type === 'percent' ? cents(all * v.off.value / 100) : v.off.value)]); }
  return { lines, total: sum(lines) };
}

/* ---------- Showing errors ---------- */
function showErrors(form, errors, focus = true) {
  $$('.field-error', form).forEach((n) => n.remove());
  $$('[aria-invalid]', form).forEach((n) => { n.removeAttribute('aria-invalid'); n.removeAttribute('aria-describedby'); });
  let first = null;
  for (const [name, message] of Object.entries(errors)) {
    const control = form.elements[name];
    const input = control instanceof RadioNodeList ? control[0] : control ?? $(`[data-field=${name}] input`, form);
    if (!input) continue;
    const id = `${form.id}-${name}-error`;
    const group = control instanceof RadioNodeList ? [...control] : [input];
    group.forEach((n) => { n.setAttribute('aria-invalid', 'true'); n.setAttribute('aria-describedby', id); });
    const note = Object.assign(document.createElement('span'), { className: 'field-error', id, textContent: message });
    const box = input.closest('[data-field]') ?? input.parentElement;
    const legend = box.tagName === 'FIELDSET' ? $('legend', box) : null;
    if (legend) legend.after(note); else box.append(note);
    first ??= control instanceof RadioNodeList ? group.find((n) => n.checked) ?? input : input;
  }
  if (first && focus) {
    first.focus({ preventScroll: true });
    (first.closest('[data-field]') ?? first).scrollIntoView({ block: first.type === 'radio' ? 'start' : 'center' });
  }
}
const values = (form) => {
  const data = new FormData(form);
  const v = Object.fromEntries([...data].map(([k, x]) => [k, String(x)]));
  delete v.stops;
  const stops = data.getAll('stops').map((x) => String(x).trim()).filter(Boolean), seats = data.getAll('seats').map(String);
  delete v.seats;
  return { ...v, ...(stops.length && { stops }), ...(seats.length && { seats }) };
};

/** Shows the fields for one way, round trip or hourly. */
function setTrip(form) {
  const trip = form.elements.trip.value;
  $$('[data-for]', form).forEach((n) => { const box = n.matches('input') ? n.closest('[data-field]') : n; box.hidden = !n.dataset.for.split(' ').includes(trip); });
}
export const store = {
  get() { try { return JSON.parse(sessionStorage.getItem(STORE)) ?? {}; } catch { return {}; } },
  set(v) { try { sessionStorage.setItem(STORE, JSON.stringify({ ...store.get(), ...v })); } catch { /* private mode */ } },
  clear() { try { sessionStorage.removeItem(STORE); } catch { /* private mode */ } },
};
function startDates(form) {
  const now = newYorkNow();
  const date = form.elements.pickup_date;
  date.min = now.date;
  if (!date.value) date.value = addDays(now.date, 1);
  if (!form.elements.pickup_time.value) form.elements.pickup_time.value = '10:00';
  if (form.elements.return_date) form.elements.return_date.min = now.date;
}
const clearOnInput = (form) => form.addEventListener('input', (e) => {
  const box = e.target.closest('[data-field]');
  if (!box) return;
  $('.field-error', box)?.remove();
  $$('[aria-invalid]', box).forEach((n) => { n.removeAttribute('aria-invalid'); n.removeAttribute('aria-describedby'); });
});

/* ---------- Homepage planner: check, remember, go on to the booking page ---------- */
function planner(form) {
  form.noValidate = true;
  startDates(form);
  setTrip(form);
  clearOnInput(form);
  form.addEventListener('change', (e) => { if (e.target.name === 'trip') setTrip(form); });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const v = values(form);
    const errors = check(v, { names: ['pickup', 'hours', 'pickup_date'], minHours: +form.elements.hours.min || 1 });
    showErrors(form, errors);
    if (Object.keys(errors).length) return;
    store.set(v); // Addresses stay in this browser tab and never appear in the page address.
    location.href = `${form.action.split('#')[0]}#car`;
  });
}

/* ---------- Published base price for this trip, shown beside each car ---------- */
/** One hour, or this trip. With one final price the fees are already inside. */
function rateFor(v, prices, onRequest, fees) {
  const shown = (key, trip) => (fees.one ? money(estimate(trip, { prices, min: 1 }, fees).total) : short(prices[key]));
  if (v.away) return [onRequest, ''];
  if (v.trip === 'hourly') return prices.hourly ? [shown('hourly', { trip: 'hourly', hours: 1 }), 'per hour'] : [onRequest, ''];
  if (fees.one) {
    const sum = estimate(v, { prices, min: 1 }, fees);
    return sum ? [money(sum.total), v.trip === 'round-trip' ? 'both ways' : 'one way'] : v.pickup && v.dropoff ? [onRequest, ''] : null;
  }
  const hit = tripAirport(v.pickup, v.dropoff);
  if (!hit) return null;
  return prices[hit[1]] ? [shown(hit[1], { ...v, trip: 'one-way' }), 'one way'] : [onRequest, ''];
}

/* ---------- Booking and contact forms ---------- */
function requestForm(form) {
  const booking = form.dataset.type === 'booking';
  const message = $('.nc-form-message[role=alert]', form);
  const button = $('[type=submit]', form);
  const sendText = button.textContent;
  let due = null, wizard = null, reveal = () => {};
  const label = () => (due ? `Pay ${money(due)}` : sendText);
  clearOnInput(form);
  // The same form sent twice, for example after a lost connection, must not become two requests.
  let key = null;
  const newKey = () => { key = null; };
  form.addEventListener('input', newKey); form.addEventListener('change', newKey);
  const car = () => { const r = $('[name=vehicle]:checked', form); return r ? { id: r.value, name: r.dataset.name, people: +r.dataset.people || null, bags: +r.dataset.bags || null, min: +r.dataset.min || 1, limo: 'limo' in r.dataset, prices: JSON.parse(r.dataset.prices) } : null; };

  if (booking) {
    const saved = store.get();
    // A link such as "Request" on the daily rates page wins over the trip planned earlier.
    const link = new URLSearchParams(location.search);
    if (link.has('trip') || link.get('service') === 'Hourly Chauffeur') delete saved.trip;
    for (const name of ['pickup', 'dropoff', 'pickup_date', 'pickup_time', 'hours', 'passengers', 'bags', 'vehicle', 'trip']) {
      if (saved[name] && form.elements[name] && !(name === 'vehicle' && link.has('car'))) form.elements[name].value = saved[name];
    }
    /* Extra stops */
    const stopBox = $('.nc-stops', form), more = $('[data-add-stop]', form), most = +form.dataset.stops;
    const number = () => {
      $$('.nc-stop-row', stopBox).forEach((row, i) => { const id = `f-stop-${i}`; $('label', row).textContent = `Stop ${i + 1}`; $('label', row).htmlFor = id; $('input', row).id = id; $('button', row).setAttribute('aria-label', `Remove stop ${i + 1}`); });
      more.hidden = stopBox.children.length >= most;
    };
    const addStop = (text = '') => {
      const row = Object.assign(document.createElement('div'), { className: 'nc-input nc-stop-row' });
      const input = Object.assign(document.createElement('input'), { name: 'stops', type: 'text', maxLength: 200, autocomplete: 'off', value: text, placeholder: 'Address or place' });
      input.dataset.place = '';
      const gone = Object.assign(document.createElement('button'), { type: 'button', className: 'nc-link', textContent: 'Remove' });
      gone.addEventListener('click', () => { const next = row.nextElementSibling ?? row.previousElementSibling; row.remove(); number(); ($('input', next ?? document.createElement('i')) ?? more).focus(); form.dispatchEvent(new Event('change')); });
      row.append(document.createElement('label'), input, gone);
      stopBox.append(row);
      number();
      return input;
    };
    more.addEventListener('click', () => addStop().focus());
    (Array.isArray(saved.stops) ? saved.stops : []).slice(0, most).forEach((s) => addStop(String(s)));
    number();
    startDates(form);
    if (form.elements.pickup_date.value < newYorkNow().date) form.elements.pickup_date.value = addDays(newYorkNow().date, 1);
    const people = $('[name=passengers]', form), bags = $('[name=bags]', form);
    const fits = () => {
      const p = +people.value || 1, b = +bags.value || 0;
      const picks = $$('.nc-pick', form);
      // A car without a published size is never called suitable. Our team checks it.
      const ok = picks.filter((l) => {
        const i = $('input', l).dataset, known = i.people && i.bags;
        const fit = known && p <= +i.people && b <= +i.bags;
        l.classList.toggle('is-small', !fit);
        const tip = $('.nc-pick-fit', l);
        tip.hidden = fit; tip.textContent = known ? 'Too small for your group' : 'Our team checks if it fits your group';
        return fit;
      });
      const group = `${p} ${p === 1 ? 'person' : 'people'} and ${b} ${b === 1 ? 'bag' : 'bags'}`;
      const said = ok.length ? `${ok.length} of ${picks.length} vehicles take ${group}.` : `No single vehicle takes ${group}. Call us and we will plan several.`;
      if ($('.nc-fit', form).textContent !== said) $('.nc-fit', form).textContent = said;
    };
    const fees = JSON.parse(form.dataset.fees);
    const row = (k, t) => { const d = document.createElement('div'); d.append(Object.assign(document.createElement('dt'), { textContent: k }), Object.assign(document.createElement('dd'), { textContent: t })); return d; };
    const ticket = $('.nc-ticket');
    /* The steps: fields checked in the browser, and further fields the server may refuse */
    const steps = [['trip', ['pickup', 'hours', 'pickup_date', 'return_date', 'passengers'], ['dropoff', 'pickup_time', 'return_time', 'stops']], ['car', ['vehicle']], ['you', ['name', 'phone', 'email'], ['notes']], ['pay', [], ['promo']]];
    const progress = (v, c) => steps.slice(0, 3).forEach(([id, names]) => {
      const a = $(`.nc-progress a[href="#${id}"]`, form), ok = !Object.keys(check(v, { car: c, names })).length;
      a.parentElement.classList.toggle('is-done', ok);
      a.dataset.label ??= a.textContent;
      if (ok) a.setAttribute('aria-label', `${a.dataset.label}, complete`); else a.removeAttribute('aria-label');
    });
    /* Road miles and promo code belong to the price */
    let road = null, off = null;
    const measure = async () => {
      const { trip, pickup, dropoff } = values(form);
      road = null;
      const found = STAYS.includes(trip) ? null : await nccoreRoute(pickup, dropoff);
      if (pickup !== form.elements.pickup.value || dropoff !== form.elements.dropoff.value) return;
      road = found; summary();
    };
    const lastStep = (v, c, sum) => {
      // Same rule as nccore_payable(): a known road without extra stops, or a booking by the hour.
      due = form.dataset.pay && sum && sum.total >= 1 && (v.trip === 'hourly' || (v.miles && !v.stops)) ? sum.total : null;
      if (!button.disabled) button.textContent = label();
      $('.nc-pay-total', form).hidden = !sum;
      $('.nc-pay-total strong', form).textContent = sum ? money(sum.total) : '';
      $('.nc-pay-note', form).textContent = due ? 'You pay now by card on the secure page of Stripe. We never see your card number. We do not take cash.'
        : sum ? 'Send us your trip. We check it and write to you about the payment.' : 'This trip has no online price. Send it to us and we write back with the price.';
      $('.nc-send-note', form).textContent = due ? '' : 'Nothing is charged now.';
      const rule = $('.nc-cancel', form), hours = c?.limo ? rule.dataset.limo : rule.dataset.other;
      rule.textContent = `Free cancellation until ${hours} hours before the pick-up. After that we keep ${rule.dataset.fee}% and refund the rest. There is no refund if you do not come.`;
    };
    const summary = () => {
      const typed = values(form), v = { ...typed, miles: road?.miles, off, away: [typed.pickup, typed.trip === 'hourly' ? '' : typed.dropoff].some(places.away) }, c = car(), rows = [];
      if (v.pickup) rows.push(['From', v.pickup]);
      if (v.stops) rows.push([v.stops.length > 1 ? 'Stops' : 'Stop', v.stops.join(', ')]);
      if (v.dropoff) rows.push(['To', v.dropoff]);
      if (isDate(v.pickup_date)) rows.push(['When', `${day(v.pickup_date)}${isTime(v.pickup_time) ? `, ${clock(v.pickup_time)}` : ''}, New York time`]);
      if (v.trip === 'hourly' && v.hours) rows.push(['For', `${v.hours} ${v.hours === '1' ? 'hour' : 'hours'}`]);
      if (v.trip === 'round-trip' && isDate(v.return_date)) rows.push(['Return', `${day(v.return_date)}${isTime(v.return_time) ? `, ${clock(v.return_time)}` : ''}`]);
      if (c) rows.push(['Car', c.name]);
      if (v.seats) rows.push(['Seats', v.seats.map((s) => `${s[0].toUpperCase()}${s.slice(1)}`).join(', ')]);
      rows.push(['Group', `${v.passengers || 1} ${v.passengers === '1' ? 'person' : 'people'}, ${v.bags || 0} ${v.bags === '1' ? 'bag' : 'bags'}`]);
      $('.nc-ticket-trip', ticket).replaceChildren(...rows.map(([k, t]) => row(k, t)));
      const person = [v.name, v.phone, v.email].map((s) => s?.trim()).filter(Boolean).join(', ');
      $('.nc-review', form).replaceChildren(...[...rows, ...(person ? [['You', person]] : [])].map(([k, t]) => {
        const line = row(k, t), to = { Car: 'car', Seats: 'you', You: 'you' }[k] ?? 'trip';
        const b = Object.assign(document.createElement('button'), { type: 'button', className: 'nc-link', textContent: 'Change' });
        b.dataset.next = to; b.setAttribute('aria-label', `Change ${k.toLowerCase()}`);
        const dd = document.createElement('dd'); dd.append(b); line.append(dd);
        return line;
      }));
      const sum = fees.show ? estimate(v, c, fees) : null;
      const box = $('.nc-estimate', ticket);
      box.hidden = !sum;
      if (sum) {
        $('dl', box).replaceChildren(...sum.lines.map(([k, n]) => row(k, money(n))));
        $('.nc-estimate-total strong', box).textContent = money(sum.total);
      }
      $('.nc-now', form).textContent = sum ? `${fees.one ? 'Price' : 'Estimate'} ${money(sum.total)}` : '';
      progress(v, c);
      lastStep(v, c, sum);
      const rate = c && rateFor(v, c.prices, form.dataset.request, fees);
      $('.nc-ticket-rate').textContent = (sum && fees.one ? 'Gratuity, sales tax, fees and tolls are included. The price changes only if you change the trip, add stops or need extra waiting time.'
        : sum ? 'This is an estimate, not a final price. Parking, extra stops and waiting can change it. Your written quote counts.'
        : !c ? 'Choose a car to see the price.'
          : rate && rate[0] !== form.dataset.request ? fees.one ? `This car is ${rate.join(' ')}, with everything included.` : `Published base price for this car: ${rate.join(' ')}. Your written quote shows the full price.`
            : 'We have no online price for this trip. We will send you a written quote.');
      $$('.nc-pick', form).forEach((l) => { const r = rateFor(v, JSON.parse($('input', l).dataset.prices), form.dataset.request, fees); const box = $('[data-price]', l); box.dataset.base ??= box.textContent; box.textContent = r ? `${r[0]}${r[1] ? `\n${r[1].replace(/,.*/, '')}` : ''}` : box.dataset.base; });
    };
    const update = (e) => {
      if (e?.target?.name === 'trip') setTrip(form);
      if (e?.target?.name === 'pickup_date' && isDate(e.target.value)) form.elements.return_date.min = e.target.value;
      fits(); summary();
      if (['pickup', 'dropoff', 'trip'].includes(e?.target?.name)) measure();
      const { name, phone, email, notes, seats, promo, website, stamp, nc_test, 'cf-turnstile-response': t, ...trip } = values(form); // personal details are never stored
      store.set({ stops: [], ...trip });
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    setTrip(form); fits(); summary(); measure();

    /* One step at a time. The browser's Back button goes one step back. */
    let now = 'trip';
    const ids = steps.map(([id]) => id), send = $('.nc-send', form);
    const gaps = (id) => check(values(form), { car: car(), names: steps[ids.indexOf(id)][1] });
    const show = (id, move = true) => {
      now = id;
      steps.forEach(([n], i) => { $(`#${n}`, form).hidden = n !== id; $(`.nc-progress a[href="#${n}"]`, form).parentElement.classList.toggle('is-reached', i <= ids.indexOf(id)); const a = $(`.nc-progress a[href="#${n}"]`, form); if (n === id) a.setAttribute('aria-current', 'step'); else a.removeAttribute('aria-current'); });
      send.hidden = id !== 'pay';
      message.textContent = ''; message.className = 'nc-form-message';
      if (!move) return;
      const title = $(`#${id} h2`, form);
      title.tabIndex = -1; title.focus({ preventScroll: true });
      if (form.getBoundingClientRect().top < 0) form.scrollIntoView({ block: 'start' });
    };
    /** Goes to a step, or stops at the first one that is not complete. Returns true when it stopped. */
    const go = (id, { push = true, tell = true } = {}) => {
      const stop = ids.slice(0, ids.indexOf(id)).find((n) => Object.keys(gaps(n)).length);
      const to = stop ?? id;
      if (to !== now) { if (push) history.pushState(null, '', `#${to}`); show(to); }
      if (stop && tell) showErrors(form, gaps(stop));
      return !!stop;
    };
    form.addEventListener('click', (e) => {
      const next = e.target.closest('[data-next], .nc-progress a');
      if (!next) return;
      e.preventDefault();
      go(next.dataset.next ?? next.hash.slice(1));
    });
    addEventListener('popstate', () => { const id = location.hash.slice(1); go(ids.includes(id) ? id : 'trip', { push: false, tell: false }); });
    // Enter in a field means "continue" until the last step.
    wizard = () => { if (now === 'pay') return false; go(ids[ids.indexOf(now) + 1]); return true; };
    reveal = (errors) => { const step = steps.find(([, names, more]) => Object.keys(errors).some((n) => names.includes(n) || more?.includes(n))); if (step && step[0] !== now) { history.pushState(null, '', `#${step[0]}`); show(step[0]); } };
    show('trip', false);
    if (ids.includes(location.hash.slice(1))) go(location.hash.slice(1), { push: false, tell: false });

    $('[data-promo]', form)?.addEventListener('click', async () => {
      const box = form.elements.promo, note = $('.nc-promo-note', form);
      off = null;
      if (box.value.trim()) {
        try {
          const r = await fetch(box.dataset.endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ code: box.value.trim() }) });
          const promo = await r.json();
          if (r.ok) off = { ...promo, value: Number(promo.value) };
          note.textContent = r.ok ? `${promo.code} is applied: ${promo.type === 'percent' ? `${promo.value}%` : money(promo.value)} off.` : promo.message;
        } catch { note.textContent = 'We could not check the code. Please try again.'; }
      } else note.textContent = 'Enter a code first.';
      summary();
    });
    form.elements.promo?.addEventListener('input', () => { if (off) { off = null; $('.nc-promo-note', form).textContent = 'Press Apply to use this code.'; } });

    $('.nc-whatsapp', form)?.addEventListener('click', () => {
      const v = values(form);
      const errors = check(v, { car: car(), names: ['pickup', 'hours', 'pickup_date', 'return_date', 'passengers', 'vehicle', 'name'] });
      reveal(errors); showErrors(form, errors);
      if (Object.keys(errors).length) { message.textContent = 'Please check the marked fields.'; message.className = 'nc-form-message is-error'; return; }
      const rows = $$('.nc-ticket-trip > div', ticket).map((d) => `${$('dt', d).textContent}: ${$('dd', d).textContent}`);
      const text = ['Hello, I would like to book a ride.', `Name: ${v.name}`, ...rows, v.service && `Service: ${v.service}`, v.flight && `Flight: ${v.flight}`, v.notes && `Notes: ${v.notes}`].filter(Boolean).join('\n');
      window.open(`https://wa.me/${form.dataset.whatsapp}?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (button.disabled || wizard?.()) return;
    const v = values(form);
    message.textContent = ''; message.className = 'nc-form-message';
    const errors = check(v, booking ? { car: car() } : { names: ['name', 'phone', 'email', 'message'] });
    reveal(errors); showErrors(form, errors);
    if (Object.keys(errors).length) { message.textContent = 'Please check the marked fields.'; message.classList.add('is-error'); return; }
    const { website = '', stamp = '', nc_test: test = '', 'cf-turnstile-response': turnstile = '', ...fields } = v;
    key ??= globalThis.crypto?.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (n) => n.toString(16).padStart(2, '0')).join('');
    button.disabled = true; button.textContent = 'Sending'; form.setAttribute('aria-busy', 'true');
    let answer = null;
    try {
      const response = await fetch(form.dataset.endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(test && { 'X-WP-Nonce': test }) }, body: JSON.stringify({ type: form.dataset.type, fields: { ...fields, ...(booking && { pickup_at: places.proof(v.pickup), dropoff_at: places.proof(v.dropoff) }) }, ...(booking && { price: due }), website, stamp, turnstile, key, ...(test && { test: 1 }) }), signal: AbortSignal.timeout(30000) });
      answer = await response.json();
    } catch { /* handled below: nothing is claimed unless the server confirms that it saved the request */ }
    // Only Stripe's own page takes the card.
    if (answer?.ok && answer.pay) { button.textContent = 'Opening the card page'; location.assign(answer.pay); return; }
    button.disabled = false; button.textContent = label(); form.removeAttribute('aria-busy');
    if (answer?.ok && answer.reference) {
      if (booking) store.clear();
      const done = document.createElement('div');
      done.className = 'nc-done'; done.tabIndex = -1; done.setAttribute('role', 'status');
      const add = (tag, text, cls) => { const n = Object.assign(document.createElement(tag), { textContent: text }); if (cls) n.className = cls; done.append(n); };
      add('h2', booking ? 'Request received' : 'Message received');
      add('p', answer.message);
      add('p', 'Your reference', 'nc-quiet');
      add('p', answer.reference, 'nc-reference');
      if (booking) add('p', 'Status: New. Your ride is booked only when you get an email from us with the status Confirmed.', 'nc-quiet');
      form.replaceWith(done);
      done.focus({ preventScroll: true });
      done.scrollIntoView({ block: 'center' });
      return;
    }
    if (answer?.errors?.price) { due = Number(answer.errors.price); button.textContent = label(); }
    else if (answer?.errors && Object.keys(answer.errors).length) { reveal(answer.errors); showErrors(form, answer.errors); }
    message.textContent = answer?.message ?? 'We got no answer from our server. Check your connection and press the button again. You will not create a second request.';
    message.classList.add('is-error');
  });
}

/* ---------- Addresses and roads. The search works only when the client has set a map key ---------- */
const config = JSON.parse(document.getElementById('nccore-map')?.textContent ?? '{}');
const nyc = new Map((config.nyc ?? []).map(([name, lon, lat]) => [name.toLowerCase(), [lon, lat]])); // New York areas and well-known places
const places = {
  // Addresses chosen from the search, kept in this browser tab so they survive the step to the booking page.
  found: new Map(Object.entries((() => { try { return JSON.parse(sessionStorage.getItem('nc-places')) ?? {}; } catch { return {}; } })())),
  kind: new Map(), // air, food, shop or stay
  air: [], // airports in the USA, loaded when somebody starts to type
  add(list) { list.forEach((p) => { places.found.set(p.name, [...p.at, p.code]); if (p.kind) places.kind.set(p.name, p.kind); }); },
  /** Outside the area we drive in. */
  away(name) { const at = places.at(name), [w, s, e, n] = config.area ?? [-180, -90, 180, 90]; return !!at && (at[0] < w || at[0] > e || at[1] < s || at[1] > n); },
  keep(names) { try { sessionStorage.setItem('nc-places', JSON.stringify(Object.fromEntries(names.filter((n) => places.found.has(n)).map((n) => [n, places.found.get(n)])))); } catch { /* private mode */ } },
  id: (name = '') => Object.keys(config.places ?? {}).find((id) => config.places[id][0].toLowerCase() === name.trim().toLowerCase()),
  at(name = '') { const id = places.id(name); return id ? config.places[id][2] : nyc.get(name.trim().toLowerCase()) ?? places.found.get(name.trim())?.slice(0, 2); },
  proof(name = '') { return places.found.get(name.trim())?.join(',') ?? ''; },
};
const roads = new Map();
const askRoad = (a, b) => fetch(`${config.search}route`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ from: a, to: b }) })
  .then((r) => (r.ok ? r.json() : r.status === 404 ? false : null)).then((r) => (r?.path?.length ? { ...r, ends: [a, b] } : r === false ? r : null)).catch(() => null); // false: there is no road
/** The road between two places: { miles, minutes, path, ends } or null. The map and the price use the same answer. */
function nccoreRoute(from, to) {
  const a = places.at(from), b = places.at(to), key = [a, b].join('|');
  if (!a || !b || String(a) === String(b)) return Promise.resolve(null);
  if (!roads.has(key)) {
    const [i, j] = [places.id(from), places.id(to)], saved = config.miles?.[`${i}-${j}`] ?? config.miles?.[`${j}-${i}`];
    roads.set(key, saved ? Promise.resolve({ miles: saved, ends: [a, b] }) : !config.search ? Promise.resolve(null)
      : askRoad(a, b).then((r) => r ?? askRoad(a, b)) // one more try when the map service was silent
        .then((r) => { if (r === null) roads.delete(key); return r || null; }));
  }
  return roads.get(key);
}
globalThis.nccoreRoute = nccoreRoute;
globalThis.nccoreAt = places.at;
let flights;
const loadAirports = () => { flights ??= config.data ? fetch(`${config.data}airports.json?v=${config.version}`).then((r) => r.json()).then((list) => { places.air = list; }).catch(() => { flights = undefined; }) : Promise.resolve(); return flights; };

const ICON = {
  air: '<path d="M10.2 13.4 3 11.6v-1.8l7.4-1V4.2c0-1 .7-1.9 1.6-1.9s1.6.9 1.6 1.9v4.6l7.4 1v1.8l-7.2 1.8-.5 5 2.2 1.5v1.5L12 20.6l-3.5 1v-1.5l2.2-1.5z"/>',
  food: '<path d="M4 8h13v2h1.500a3 3 0 0 1 0 7H16.600A5.500 5.500 0 0 1 12 19.500H9A5 5 0 0 1 4 14.500zm13 4v3h1.500a1.500 1.500 0 0 0 0-3zM7 2.500h1.600v3.700H7zm4 0h1.600v3.700H11z"/>',
  shop: '<path d="M7.500 7.500V6.700a4.500 4.500 0 0 1 9 0v.8H20l1 13.700H3L4 7.500zm1.800 0h5.400V6.700a2.700 2.700 0 0 0-5.400 0z"/>',
  stay: '<path d="M2.500 5h2v8h7V7.500h6.300a3.700 3.700 0 0 1 3.700 3.700V19h-2v-3h-15v3h-2zM8 8a2.200 2.200 0 1 1 0 4.400A2.200 2.200 0 0 1 8 8z"/>',
  pin: '<path d="M12 2.2a7 7 0 0 0-7 7c0 5 7 12.6 7 12.6s7-7.6 7-12.6a7 7 0 0 0-7-7zm0 9.6a2.6 2.6 0 1 1 0-5.2 2.6 2.6 0 0 1 0 5.2z"/>',
};
const answers = new Map(); // one question per text and page
/** Places that match while you type. Nothing opens before the first letters, and any address may still be typed. */
function suggestions(form, search) {
  const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const ours = (q) => { const words = plain(q).split(/[\s,]+/).filter(Boolean); return Object.entries(config.places ?? {}).filter(([id, [name]]) => words.every((w) => plain(`${id} ${name}`).split(/[\s,]+/).some((part) => part.startsWith(w)))).map(([, [name]]) => name).concat(near(words)); };
  /** New York places that match. Names that begin with the typed words come first. */
  const near = (words) => {
    const hits = [];
    if (words.join('').length < 2) return hits;
    for (const [name] of config.nyc ?? []) {
      const parts = plain(name).split(/[\s,/-]+/);
      if (words.every((w) => parts.some((part) => part.startsWith(w)))) hits.push([words.every((w, i) => parts[i]?.startsWith(w)) ? 0 : 1, name]);
    }
    return hits.sort((a, b) => a[0] - b[0]).slice(0, 5).map(([, name]) => name);
  };
  /** Airports in the USA: by code, name, town or state. An exact code comes first. */
  const airports = (q) => {
    const words = plain(q).split(/[\s,()]+/).filter((w) => w && !/^airports?$/.test(w)), hits = [];
    if (words.join('').length < 3) return hits;
    for (const [name, lon, lat] of places.air) {
      const parts = plain(name).split(/[\s,()/-]+/);
      if (!words.every((w) => parts.some((part) => part.startsWith(w)))) continue;
      const code = name.match(/\(([A-Z]{3})\)/)?.[1].toLowerCase();
      hits.push([words.includes(code) ? 0 : words.every((w) => parts.includes(w)) ? 1 : 2, name, lon, lat]);
      if (hits.length > 60) break;
    }
    const best = hits.sort((a, b) => a[0] - b[0]).slice(0, 4);
    places.add(best.map(([, name, lon, lat]) => ({ name, at: [lon, lat], code: '', kind: 'air' })));
    return best.map(([, name]) => name);
  };
  const ask = async (q) => {
    if (!answers.has(q)) {
      const r = await fetch(`${search}places`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ q }) });
      const list = r.ok ? await r.json() : null;
      if (!Array.isArray(list)) throw new Error('search');
      places.add(list);
      answers.set(q, list.map((p) => p.name));
    }
    return answers.get(q);
  };
  const enhance = (input) => {
    if (input.getAttribute('role')) return;
    const id = `${input.id || input.name}-list`, home = input.parentElement;
    const box = Object.assign(document.createElement('div'), { className: 'nc-suggest', hidden: true });
    const list = Object.assign(document.createElement('div'), { id }), hint = Object.assign(document.createElement('p'), { className: 'nc-suggest-hint' });
    list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Matching places'); hint.setAttribute('role', 'status');
    box.append(list, hint); home.append(box); home.classList.add('has-suggest');
    for (const [k, v] of Object.entries({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': id, autocomplete: 'off', spellcheck: 'false' })) input.setAttribute(k, v);
    let names = [], at = -1, timer, turn = 0, picking = false, waiting = false, eager = false;
    const mark = (i) => {
      at = i;
      [...list.children].forEach((o, n) => o.setAttribute('aria-selected', String(n === i)));
      if (i < 0) input.removeAttribute('aria-activedescendant'); else { input.setAttribute('aria-activedescendant', `${id}-${i}`); list.children[i].scrollIntoView({ block: 'nearest' }); }
    };
    const close = () => { turn++; waiting = eager = false; clearTimeout(timer); box.hidden = true; names = []; mark(-1); list.replaceChildren(); hint.textContent = ''; input.setAttribute('aria-expanded', 'false'); };
    const draw = (found, note = '') => {
      if (document.activeElement !== input) return;
      names = found;
      list.replaceChildren(...names.map((name, i) => {
        const [first, ...rest] = name.split(', '), o = document.createElement('div'), text = document.createElement('span');
        o.id = `${id}-${i}`; o.setAttribute('role', 'option');
        o.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${/airport|airfield/i.test(name) ? ICON.air : ICON[places.kind.get(name)] ?? ICON.pin}</svg>`;
        text.append(Object.assign(document.createElement('strong'), { textContent: first }));
        if (rest.length) text.append(Object.assign(document.createElement('small'), { textContent: rest.join(', ') }));
        o.append(text);
        o.addEventListener('click', () => choose(i));
        return o;
      }));
      mark(-1);
      hint.textContent = note;
      box.style.top = `${input.offsetTop + input.offsetHeight + 6}px`; box.style.left = `${input.offsetLeft}px`;
      box.hidden = !names.length && !note;
      input.setAttribute('aria-expanded', String(names.length > 0));
    };
    const choose = (i) => take(names[i]);
    const take = (name) => {
      picking = true;
      input.value = name;
      close();
      places.keep([form.elements.pickup.value, form.elements.dropoff.value]);
      for (const type of ['input', 'change']) input.dispatchEvent(new Event(type, { bubbles: true }));
      picking = false;
    };
    input.addEventListener('input', () => {
      if (picking) return;
      const q = input.value.trim(), mine = ours(q).concat(airports(q));
      clearTimeout(timer);
      const my = ++turn;
      waiting = eager = false;
      if (q.length < 2 || places.id(q)) { close(); return; }
      if (!search || q.length < 3) { draw(mine); return; }
      draw(mine, mine.length ? '' : 'Searching');
      waiting = !mine.length;
      // The very first search may be quicker than the list of airports.
      if (!places.air.length) loadAirports().then(() => {
        const air = my === turn ? airports(q) : [];
        if (!air.length) return;
        waiting = false;
        if (eager || at < 0) draw([...new Set([...mine, ...air, ...names])].slice(0, 12));
        if (eager) choose(0);
      });
      timer = setTimeout(async () => {
        try {
          const found = await ask(q);
          if (my !== turn) return;
          const all = [...new Set([...mine, ...airports(q), ...found])].slice(0, 12);
          waiting = false;
          if (eager && all.length) { draw(all); choose(0); return; }
          draw(all, all.length ? '' : 'No match yet. Add the street number or the town, or keep the address as you typed it.');
        } catch { waiting = false; if (my === turn) draw(mine, mine.length ? '' : 'The address search is not available. You can still type the full address.'); }
      }, answers.has(q) ? 0 : 260);
    });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !box.hidden) { e.preventDefault(); close(); return; }
      if (e.key === 'Enter' && waiting) { e.preventDefault(); eager = true; return; } // takes the first match when it arrives
      if (!names.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); const n = names.length; mark(e.key === 'ArrowDown' ? (at + 1) % n : (at <= 0 ? n : at) - 1); }
      // Enter takes the marked place, or the first one, and does not send the form.
      if (e.key === 'Enter') { e.preventDefault(); choose(Math.max(at, 0)); }
    });
    box.addEventListener('pointerdown', (e) => e.preventDefault()); // the field keeps the focus
    // Somebody who types an address and moves on gets the match too, but only when there is no doubt which one it is.
    input.addEventListener('blur', async () => {
      const q = input.value.trim(), known = !q || q.length < 4 || places.id(q) || places.at(q);
      close();
      const three = /^[a-z]{3}$/i.test(q) && !places.id(q);
      if (three) await loadAirports();
      const code = three && input.value.trim() === q && airports(q).find((name) => name.includes(`(${q.toUpperCase()})`));
      if (code) { if (document.activeElement !== input) take(code); return; } // "MIA" and on to the next field
      if (known) return;
      const parts = (s) => plain(s).split(/[\s,]+/).filter(Boolean);
      const fits = (name) => { const have = parts(name); return parts(q).every((w) => have.some((h) => (/^\d+$/.test(w) ? h === w : h.startsWith(w)))); };
      let all = ours(q);
      if (!all.length && search) all = (await ask(q).catch(() => [])).filter((name) => !places.away(name)); // a far place is only taken when it is chosen
      const right = all.filter(fits), same = right.filter((name) => plain(name.split(',')[0]) === plain(q));
      const sure = right.length === 1 ? right[0] : same.length === 1 ? same[0] : '';
      if (sure && input.value.trim() === q && document.activeElement !== input) take(sure);
    });
    input.addEventListener('focus', () => { loadAirports(); if (input.value) input.select(); });
    if (document.activeElement === input) loadAirports();
  };
  $$('[data-place]', form).forEach(enhance);
  form.addEventListener('focusin', (e) => { if (e.target.matches('[data-place]')) enhance(e.target); });
  form.addEventListener('change', (e) => { if (['pickup', 'dropoff'].includes(e.target.name)) places.keep([form.elements.pickup.value, form.elements.dropoff.value]); });
}

const plan = $('form.planner');
if (plan) planner(plan);
$$('form.nc-form').forEach(requestForm);
const { search } = config;
if ($('[data-paid]')) store.clear();
[plan, $('form.nc-form[data-type=booking]')].filter(Boolean).forEach((f) => suggestions(f, search));
