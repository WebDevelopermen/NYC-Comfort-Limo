// Small script for every page: header tone, mobile booking bar and the fleet finder. No libraries.
import '../css/main.css';

const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

/* ---------- Homepage header takes the tone of the section under it ---------- */
const header = $('header.wp-block-template-part');
if (document.body.classList.contains('has-map') && header) {
  const under = new Set();
  const light = (el) => el.matches('.cars, .nc-items, .nc-cars, .nc-faq, .nc-posts, .nc-table');
  const set = () => {
    const last = [...under].pop();
    header.classList.toggle('on-light', !!last && light(last));
    header.classList.toggle('on-deep', !!last && !light(last));
  };
  // The road index steps aside for the footer links.
  const foot = $('.foot');
  if (foot) new IntersectionObserver(([e]) => document.body.classList.toggle('at-foot', e.isIntersecting), { rootMargin: '0px 0px -35% 0px' }).observe(foot);
  // A thin strip near the top of the window.
  const line = new IntersectionObserver((entries) => {
    entries.forEach((e) => (e.isIntersecting ? under.add(e.target) : under.delete(e.target)));
    set();
  }, { rootMargin: "-5% 0px -94% 0px" });
  $$('main .cars, main .nc-sec, main .sheet, main .planner, main .ride-copy, .foot').forEach((el) => line.observe(el));
}

/* ---------- Mobile booking bar hides while another booking button is on screen ---------- */
const bar = $('.mobile-book');
if (bar) {
  const shown = new Set();
  const watcher = new IntersectionObserver((entries) => {
    entries.forEach((e) => (e.isIntersecting ? shown.add(e.target) : shown.delete(e.target)));
    bar.classList.toggle('hide', shown.size > 0);
  });
  $$('.planner, .ride-links, .nc-hero-actions, .nc-cta, .scene--contact .go, .nc-form, .nc-board .nc-button').forEach((el) => watcher.observe(el));
}

/* ---------- Fleet finder: say who is coming, see what fits ---------- */
const finder = $('.finder');
if (finder) {
  const people = $('#people'), bags = $('#bags');
  const cars = $$('.lane').map((el) => ({ el, id: el.dataset.id, name: el.dataset.name, people: +el.dataset.people || 0, bags: +el.dataset.bags || 0, open: !+el.dataset.people || !+el.dataset.bags }));
  let chosen = null, picked = false;
  const save = () => { try { sessionStorage.setItem('nc-trip', JSON.stringify({ ...JSON.parse(sessionStorage.getItem('nc-trip') ?? '{}'), passengers: people.value, bags: bags.value })); } catch { /* private mode */ } };
  const find = () => {
    const p = +people.value, b = +bags.value;
    const plus = (input) => (input.value === input.max ? '+' : '');
    $('#people-out').textContent = p + plus(people);
    $('#bags-out').textContent = b + plus(bags);
    // A car without a published size is never offered as a fit.
    const fits = cars.filter((c) => !c.open && c.people >= p && c.bags >= b);
    const size = (c) => c.people + c.bags;
    if (!picked || !(chosen.open || fits.includes(chosen))) { chosen = [...fits].sort((x, y) => size(x) - size(y) || 0)[0] ?? cars.at(-1); picked = false; }
    cars.forEach((c) => { c.el.classList.toggle('best', c === chosen); c.el.classList.toggle('small-fit', !fits.includes(c)); });
    const group = `${p} ${p === 1 ? 'person' : 'people'} and ${b} ${b === 1 ? 'bag' : 'bags'}`;
    const also = fits.filter((c) => c !== chosen).map((c) => c.name);
    $('.fit').textContent = chosen.open
      ? `The size of the ${chosen.name} is confirmed by our team. Send us your group and we will check it.`
      : !fits.length ? `No single car takes ${group}. Call us and we will plan several.`
        : people.value === people.max || bags.value === bags.max ? `The ${chosen.name} takes up to ${chosen.people} people and ${chosen.bags} bags.`
          : `The ${chosen.name} fits ${group}.${also.length ? ` So ${also.length > 1 ? 'do' : 'does'} the ${also.join(', the ').replace(/, the ([^,]*)$/, ' and the $1')}.` : ''}`;
  };
  finder.addEventListener('input', () => { picked = false; find(); save(); });
  $('.lanes').addEventListener('click', (e) => {
    const pick = e.target.closest('.lane-pick');
    if (!pick) return;
    const c = cars.find((x) => x.el === pick.closest('.lane'));
    if (!c.open && c.people < +people.value) people.value = c.people;
    if (!c.open && c.bags < +bags.value) bags.value = c.bags;
    chosen = c; picked = true; find(); save();
  });
  find();
}
