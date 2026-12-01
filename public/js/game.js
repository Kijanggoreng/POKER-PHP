'use strict';
/* POKER front end core. PHP is authoritative; this file renders state and plays back the server's event stream. */
const BOOT = window.POKER_BOOT;
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const el = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };
const money = n => '$' + Math.round(n).toLocaleString('en-US');
const rand = (a, b) => a + Math.random() * (b - a);
const cap = s => { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); };
const store = {
  get(k, d) { try { const v = localStorage.getItem('poker.' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem('poker.' + k, JSON.stringify(v)); } catch (e) { /* storage unavailable */ } },
};
const settings = Object.assign({ lang: null, master: 0.9, music: 0.35, sfx: 0.7, amb: 0.25, speed: 1, quality: 'high', theme: 'emerald', back: 'crimson', voice: false, chat: true, coach: true, autodeal: false, shake: true, four: false, big: false, reduce: false, font: 'm' }, store.get('settings', {}));
const DEFAULT_STATS = { hands: 0, won: 0, net: 0, biggest: 0, bestCat: -1, games: 0, bluffs: 0, goodFolds: 0, knockouts: 0, champion: 0, streak: 0, bestStreak: 0, allinWins: 0, premoves: 0, emotes: 0 };
let stats = Object.assign({}, DEFAULT_STATS, store.get('stats', {}));
let handHistory = store.get('handHistory', []);
const PROF = Object.fromEntries(BOOT.profiles.map(p => [p.key, p]));

/* ---------- cards ---------- */
const SU = ['♠', '♥', '♦', '♣'], RKS = { 11: 'J', 12: 'Q', 13: 'K', 14: 'A' };
const rk = id => id % 13 + 2, su = id => Math.floor(id / 13);
const cid = (rank, suit) => suit * 13 + rank - 2;
function cardEl(id) {
  const c = el('div', 'card', '<div class="inner"><div class="face front"></div><div class="face back"></div></div>');
  if (id != null) setFace(c, id);
  return c;
}
function setFace(c, id) {
  const r = rk(id), s = SU[su(id)], tx = RKS[r] || String(r), f = $('.front', c);
  f.className = 'face front s' + su(id) + (su(id) === 1 || su(id) === 2 ? ' red' : '');
  f.innerHTML = `<span class="idx tl">${tx}<br>${s}</span><span class="pip">${s}</span><span class="idx br">${tx}<br>${s}</span>`;
  c.dataset.id = id;
}
const chipColor = a => a < 10 ? '#3b6fd6' : a < 50 ? '#b3202a' : a < 100 ? '#1f7a45' : a < 500 ? '#2a2a2e' : '#7b3fb0';

/* ---------- state ---------- */
let G = null, busy = false, paused = false, skip = false, premove = null, boardN = 0, lastBest = null, lastHands = {};
let seatEls = [], betEls = [], boardCards = [], overShown = false, replaying = false, curEvents = [], lastHandEvents = [];
let handLog = [], fullLog = [], curStreet = 0, autoTimer = null, dealerSeat = -1, prevOut = 0, session = {}, winRun = {};

async function api(name, body) {
  let r, j = {};
  try { r = await fetch('main.php?api=' + name, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Poker': '1' }, body: JSON.stringify(body || {}) }); } catch (e) { throw new Error('net'); }
  try { j = await r.json(); } catch (e) { throw new Error('server'); }
  if (!r.ok) throw new Error(j.error || 'server');
  return j;
}
const errText = c => { c = String(c); if (c === 'net') return t('errNet'); const k = 'e_' + c; return tv(k) !== undefined ? t(k) : t('errGeneric'); };
const D = ms => skip ? 1 : ms / settings.speed;
const sleep = async ms => { await new Promise(r => setTimeout(r, D(ms))); while (paused) await new Promise(r => setTimeout(r, 120)); };
function toast(msg) { const x = $('#toast'); x.textContent = msg; x.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => x.classList.remove('on'), 2800); }
const streetName = i => t(['sPre', 'sFlop', 'sTurn', 'sRiver'][Math.min(i, 3)]);

/* ---------- table construction & layout ---------- */
const areaRect = () => $('#area').getBoundingClientRect();
function ctr(e) { const a = areaRect(), r = e.getBoundingClientRect(); return { x: r.left + r.width / 2 - a.left, y: r.top + r.height / 2 - a.top }; }
function seatXY(i, n) {
  const portrait = innerHeight > innerWidth, rx = portrait ? 35 : 40, ry = portrait ? 40 : 36, a = (90 + i * 360 / n) * Math.PI / 180;
  return { x: 50 + rx * Math.cos(a), y: 50 + ry * Math.sin(a), portrait };
}
function layoutSeats() {
  const n = seatEls.length;
  seatEls.forEach((s, i) => {
    const p = seatXY(i, n);
    s.style.left = p.x + '%'; s.style.top = p.y + '%';
    s.style.setProperty('--k', (n >= 8 ? 0.72 : n >= 6 ? 0.86 : 1) * (p.portrait && n >= 6 ? 0.92 : 1));
    s.classList.toggle('below', p.y < 50); s.classList.toggle('rside', p.x > 52);
  });
  placeDealer(dealerSeat, true);
  betEls.forEach((b, i) => { if (b.classList.contains('on')) placeBet(i); });
}
function buildTable(st) {
  $$('.seat,.bet').forEach(e => e.remove());
  seatEls = []; betEls = [];
  const area = $('#area');
  st.players.forEach(p => {
    const s = el('div', 'seat' + (p.human ? ' me' : ''));
    s.style.setProperty('--col', p.color);
    s.innerHTML = `<div class="say"></div><div class="avatar" role="button" tabindex="0" aria-label="${p.name}"><span class="av">${p.avatar}</span><span class="emo"></span></div><div class="cards"></div><div class="plate"><div class="nm">${p.name}</div><div class="ch">$0</div><div class="hn"></div></div><div class="bubble"></div><div class="badge"></div>`;
    for (let i = 0; i < 2; i++) $('.cards', s).append(cardEl(null));
    $('.avatar', s).onclick = () => profileModal(p.seat);
    area.append(s); seatEls[p.seat] = s;
    const b = el('div', 'bet', '<div class="stk"></div><b></b>'); area.append(b); betEls[p.seat] = b;
  });
  const board = $('#board'); board.innerHTML = ''; boardCards = [];
  for (let i = 0; i < 5; i++) { const c = cardEl(null); board.append(c); boardCards.push(c); }
  $('#pot-amt').dataset.v = 0; $('#pot-amt').textContent = '$0';
  overShown = false; dealerSeat = -1; prevOut = 0; handLog = []; fullLog = []; lastHandEvents = []; winRun = {};
  session = { allin: false, minStack: 1000, maxStack: 1000, stack: [1000], comeback: false };
  layoutSeats();
}
function setAvatar(seat, av) { const s = seatEls[seat]; if (s) $('.av', s).textContent = av; if (G && G.players[seat]) G.players[seat].avatar = av; }
function clearTable() {
  [...boardCards, ...$$('.seat .card')].forEach(c => { c.style.opacity = 0; c.classList.remove('up', 'win', 'dim'); delete c.dataset.id; });
  seatEls.forEach((s, i) => { s.classList.remove('won', 'lost', 'fold', 'turn'); $('.hn', s).textContent = ''; $('.bubble', s).classList.remove('on'); $('.say', s).classList.remove('on'); setBet(i, 0); });
  $('#banner').classList.remove('on'); lastReview = [];
  boardN = 0; lastBest = null; lastHands = {}; handLog = []; curStreet = 0;
}
function setBadges(sb, bb) {
  seatEls.forEach((s, i) => { $('.badge', s).innerHTML = (i === sb ? '<i class="sb">SB</i>' : '') + (i === bb ? '<i class="bb">BB</i>' : ''); });
}
function placeDealer(seat, instant) {
  const d = $('#dbtn'); if (seat == null || seat < 0 || !seatEls[seat]) { d.style.opacity = 0; return; }
  const a = areaRect(), s = ctr($('.avatar', seatEls[seat])), c = { x: a.width / 2, y: a.height * 0.5 };
  if (instant) d.style.transition = 'none';
  d.style.left = (s.x + (c.x - s.x) * 0.3 + 30) + 'px'; d.style.top = (s.y + (c.y - s.y) * 0.3 - 6) + 'px'; d.style.opacity = 1;
  if (instant) { void d.offsetWidth; d.style.transition = ''; }
}
function placeBet(seat) {
  const a = areaRect(), s = ctr($('.avatar', seatEls[seat])), c = { x: a.width / 2, y: a.height * 0.5 }, b = betEls[seat];
  b.style.left = (s.x + (c.x - s.x) * 0.45) + 'px'; b.style.top = (s.y + (c.y - s.y) * 0.45) + 'px';
}
function setBet(seat, amt) {
  const b = betEls[seat]; if (!b) return;
  if (amt > 0) {
    placeBet(seat);
    const n = Math.min(4, 1 + Math.floor(amt / ((G ? G.bb : 10) * 3)));
    $('.stk', b).innerHTML = Array.from({ length: n }, () => `<div class="chip" style="--c:${chipColor(amt)}"></div>`).join('');
    $('b', b).textContent = money(amt); b.classList.add('on');
  } else b.classList.remove('on');
}
function countTo(e, to) {
  const from = +e.dataset.v || 0; e.dataset.v = to;
  if (from === to || skip || settings.reduce) { e.textContent = money(to); return; }
  const t0 = performance.now(), dur = D(700);
  const tick = tt => { const k = Math.min(1, (tt - t0) / dur); e.textContent = money(from + (to - from) * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(tick); };
  requestAnimationFrame(tick); setTimeout(() => { if (+e.dataset.v === to) e.textContent = money(to); }, dur + 120);
}
function bubble(i, label) {
  const b = $('.bubble', seatEls[i]);
  if (!label) { b.classList.remove('on'); return; }
  b.textContent = label; b.className = 'bubble on' + (label.startsWith('FOLD') ? ' f' : label.startsWith('ALL') ? ' a' : /^(BET|RAISE)/.test(label) ? ' r' : '');
}
function applySnap(s) {
  s.chips.forEach((c, i) => {
    const seat = seatEls[i];
    countTo($('.ch', seat), c);
    seat.classList.toggle('fold', s.folded[i] && !s.out[i]);
    seat.classList.toggle('out', s.out[i]);
    seat.classList.toggle('turn', s.turn === i);
    setBet(i, s.bets[i]); bubble(i, s.out[i] ? '' : s.acts[i]);
  });
  if (+$('#pot-amt').dataset.v !== s.pot && s.pot > 0) { const p = $('#pot'); p.classList.remove('glow'); void p.offsetWidth; p.classList.add('glow'); }
  countTo($('#pot-amt'), s.pot);
}

/* ---------- speech bubbles, emotions ---------- */
function say(i, text, ms = 2800, cls = '') {
  if (!settings.chat || !text || !seatEls[i]) return;
  const b = $('.say', seatEls[i]); b.textContent = text; b.className = 'say on ' + cls;
  const a = areaRect(); b.style.setProperty('--sx', '0px');
  const r = b.getBoundingClientRect();
  if (r.left < a.left + 4) b.style.setProperty('--sx', (a.left + 4 - r.left) + 'px');
  else if (r.right > a.right - 4) b.style.setProperty('--sx', (a.right - 4 - r.right) + 'px');
  clearTimeout(b._t); b._t = setTimeout(() => b.classList.remove('on'), Math.max(1700, ms / settings.speed));
  Sound.play('pop');
  const pf = G && G.players[i] ? (PROF[G.players[i].key] || (G.players[i].key === 'robot' ? { pitch: 0.4, rate: 0.9 } : null)) : null;
  if (pf && cls !== 'dots') Sound.speak(text, pf.pitch, pf.rate);
}
function thinkDots(i) { if (!seatEls[i]) return; const b = $('.say', seatEls[i]); b.innerHTML = '<i></i><i></i><i></i>'; b.className = 'say on dots'; }
function hideSay(i) { if (seatEls[i]) $('.say', seatEls[i]).classList.remove('on'); }
function emo(i, e, ms = 2600) { const x = $('.emo', seatEls[i]); x.textContent = e; x.classList.add('on'); clearTimeout(x._t); x._t = setTimeout(() => x.classList.remove('on'), ms); }
function botReact(cat, exceptSeat, prob = 0.65) {
  if (!G || !settings.chat) return;
  const cands = G.players.filter(p => !p.human && !p.out && !p.folded && p.seat !== exceptSeat);
  if (!cands.length || Math.random() > prob) return;
  const p = cands[Math.floor(Math.random() * cands.length)];
  say(p.seat, pickLine(p.key, cat, 'neutral'), 2400);
}

/* ---------- animation primitives & effects ---------- */
const still = () => settings.reduce;
function anim(e, kf, opt) { if (still()) return Promise.resolve(); return e.animate(kf, opt).finished.catch(() => {}); }
function dealTo(card) {
  const d = ctr($('#deck')), tg = ctr(card);
  card.style.opacity = 1; Sound.play('card');
  return anim(card, [{ translate: `${d.x - tg.x}px ${d.y - tg.y}px`, rotate: '-30deg', scale: '.6' }, { translate: '0 -6px', rotate: '0deg', scale: '1.06', offset: 0.8 }, { translate: '0 0', rotate: '0deg', scale: '1' }],
    { duration: D(400), easing: 'cubic-bezier(.2,.8,.25,1)' });
}
function flyChips(from, to, n, color) {
  const area = $('#area'), ps = [];
  for (let i = 0; i < n; i++) {
    const c = el('div', 'chip chipfly'); c.style.setProperty('--c', color); c.style.left = from.x + 'px'; c.style.top = from.y + 'px'; area.append(c);
    ps.push(anim(c, [{ translate: '0 0', rotate: '0deg' }, { translate: `${(to.x - from.x) / 2}px ${(to.y - from.y) / 2 - 30}px`, rotate: '180deg', offset: 0.5 }, { translate: `${to.x - from.x}px ${to.y - from.y}px`, rotate: '360deg' }],
      { duration: D(480 + i * 50), delay: D(i * 70), easing: 'cubic-bezier(.3,.7,.3,1)', fill: 'backwards' }).then(() => c.remove()));
  }
  Sound.play('chip', Math.min(n, 5)); return Promise.all(ps);
}
function floatText(seat, text, color) {
  if (settings.quality === 'low' || still()) return;
  const p = ctr($('.avatar', seatEls[seat])), f = el('div', 'float', text);
  f.style.left = p.x + 'px'; f.style.top = p.y - 20 + 'px'; f.style.color = color; f.style.translate = '-50% 0'; $('#area').append(f);
  anim(f, [{ transform: 'translateY(0) scale(.6)', opacity: 0 }, { transform: 'translateY(-20px) scale(1.2)', opacity: 1, offset: 0.2 }, { transform: 'translateY(-70px) scale(1)', opacity: 0 }], { duration: D(1800), easing: 'ease-out' }).then(() => f.remove());
}
function sparks(seat, n = 16) {
  if (settings.quality === 'low' || still()) return;
  const p = ctr($('.avatar', seatEls[seat]));
  for (let i = 0; i < n; i++) {
    const s = el('div', 'spark'); s.style.left = p.x + 'px'; s.style.top = p.y + 'px'; $('#area').append(s);
    const a = Math.random() * Math.PI * 2, r = 40 + Math.random() * 70;
    anim(s, [{ transform: 'translate(0,0) scale(1)', opacity: 1 }, { transform: `translate(${Math.cos(a) * r}px,${Math.sin(a) * r}px) scale(0)`, opacity: 0 }], { duration: D(900 + Math.random() * 500), easing: 'ease-out' }).then(() => s.remove());
  }
}
function confetti(n = 60, coins = false) {
  if (settings.quality === 'low' || still()) return;
  const area = $('#area'), w = area.clientWidth, cols = ['#f3d77a', '#d4af37', '#b3202a', '#2fae68', '#4aa3ff', '#fff'];
  for (let i = 0; i < n; i++) {
    const c = el('div', coins ? 'coin' : 'conf'); c.style.left = rand(0, w) + 'px'; c.style.top = '-20px'; if (!coins) c.style.background = cols[i % cols.length];
    area.append(c);
    anim(c, [{ transform: 'translateY(0) rotate(0)', opacity: 1 }, { transform: `translate(${rand(-60, 60)}px,${area.clientHeight + 40}px) rotate(${rand(180, 900)}deg)`, opacity: 1 }],
      { duration: rand(1600, 2800) / settings.speed, delay: rand(0, 600) / settings.speed, easing: 'cubic-bezier(.3,.2,.6,1)', fill: 'backwards' }).then(() => c.remove());
  }
}
function shake(ms = 450) {
  if (!settings.shake || settings.quality === 'low' || still()) return;
  const g = $('#game'); g.classList.remove('shake'); void g.offsetWidth; g.classList.add('shake'); setTimeout(() => g.classList.remove('shake'), ms);
}
function flash(text, cls = '') { const f = $('#flash'); f.textContent = text; f.className = 'on ' + cls; clearTimeout(flash.t); flash.t = setTimeout(() => { f.className = ''; }, Math.max(900, 1300 / settings.speed)); }
function tickerSet(x) { const e = $('#ticker'); e.textContent = x; e.classList.remove('pulse'); void e.offsetWidth; e.classList.add('pulse'); }

/* ---------- event playback ---------- */
async function playEvents(evs) {
  skip = false; renderWait();
  for (const e of evs) { if (!replaying) curEvents.push(e); await handle(e); }
}
async function handle(e) {
  switch (e.t) {
    case 'hand': return onHand(e);
    case 'blind': {
      applySnap({ ...e.snap, turn: -1 });
      const fly = flyChips(ctr($('.avatar', seatEls[e.seat])), (placeBet(e.seat), ctr(betEls[e.seat])), 2, chipColor(G ? G.bb : 10));
      logLine(t('vPosts', { n: nameOf(e.seat), l: e.label })); await fly; return sleep(120);
    }
    case 'action': return onAction(e);
    case 'street': return onStreet(e);
    case 'showdown': return onShowdown(e);
    case 'award': return onAward(e);
  }
}
const nameOf = i => G && G.players[i] ? G.players[i].name : '#' + i;
function logLine(x) { const s = `${streetName(curStreet)}: ${x}`; handLog.push(s); fullLog.push(`#${(G && G.handNo) || ''} ${s}`); if (fullLog.length > 300) fullLog.shift(); tickerSet(x); }
async function onHand(e) {
  curEvents = [e]; clearTable(); premove = null; session.allin = false; setBadges(e.sb, e.bb);
  $('#g-hand').textContent = t('hand', { n: e.handNo });
  $('#g-blinds').textContent = `${money(e.sbAmt)} / ${money(e.bbAmt)}`;
  G.sb = e.sbAmt; G.bb = e.bbAmt;
  applySnap({ ...e.snap, turn: -1 });
  if (e.blindUp) { Sound.play('blinds'); flash(t('fBlinds'), 'gold'); logLine(t('vBlinds', { a: `${money(e.sbAmt)}/${money(e.bbAmt)}` })); botReact('blindsUp'); await sleep(900); }
  if (dealerSeat !== e.dealer) { dealerSeat = e.dealer; Sound.play('dbtn'); placeDealer(e.dealer); await sleep(500); }
  Sound.play('shuffle'); $('#deck').classList.add('shuffling'); await sleep(750); $('#deck').classList.remove('shuffling');
  const alive = G.players.filter(p => !p.out).length;
  if (e.handNo === 1) botReact('greet', undefined, 1); else if (alive === 2 && Math.random() < 0.5) botReact('headsup', undefined, 1); else if (Math.random() < 0.18) botReact('banter');
  for (let r = 0; r < 2; r++) for (const s of e.order) {
    const c = $$('.cards .card', seatEls[s])[r];
    if (s === 0 && e.hole[r] != null) setFace(c, e.hole[r]);
    await dealTo(c); await sleep(70);
  }
  for (const c of $$('.cards .card', seatEls[0])) { c.classList.add('up'); Sound.play('flip'); await sleep(150); }
}
const amtOf = label => { const m = /\d+/.exec(label || ''); return m ? money(+m[0]) : ''; };
async function onAction(e) {
  const isBot = e.seat !== 0, key = G.players[e.seat].key, who = nameOf(e.seat), a = amtOf(e.label);
  if (isBot) {
    seatEls[e.seat].classList.add('turn');
    if (settings.chat && Math.random() < (key === 'robot' ? 0.15 : 0.33)) { say(e.seat, pickLine(key, 'think', e.mood), 2600); await sleep(1000 + Math.random() * 500); }
    else { thinkDots(e.seat); await sleep(450 + Math.random() * 650); hideSay(e.seat); }
  }
  const av = $('.avatar', seatEls[e.seat]);
  av.classList.remove('react'); void av.offsetWidth; av.classList.add('react');
  let fly = Promise.resolve();
  const log = { fold: t('vFolds', { n: who }), check: t('vChecks', { n: who }), call: e.allIn ? t('vCallsAll', { n: who, a }) : t('vCalls', { n: who, a }),
    raise: /^BET/.test(e.label) ? t('vBets', { n: who, a }) : e.allIn ? t('vAllin', { n: who, a }) : t('vRaises', { n: who, a }) }[e.type];
  logLine(log);
  if (e.allIn) {
    flash(t('fAllin'), 'red'); Sound.play('allin'); shake(); if (e.seat === 0) session.allin = true;
    placeBet(e.seat); fly = flyChips(ctr(av), ctr(betEls[e.seat]), 6, chipColor(e.snap.bets[e.seat]));
    if (e.seat === 0) botReact('humanAllIn');
  } else if (e.type === 'call' || e.type === 'raise') {
    placeBet(e.seat); fly = flyChips(ctr(av), ctr(betEls[e.seat]), e.type === 'raise' ? 3 : 2, chipColor(e.snap.bets[e.seat]));
    if (e.type === 'raise') Sound.play('raise');
  } else if (e.type === 'check') Sound.play('check');
  else if (e.type === 'fold') { Sound.play('fold'); foldCards(e.seat); if (e.seat === 0 && Math.random() < 0.4) botReact('humanFold'); }
  if (isBot && settings.chat && (e.allIn || Math.random() < (key === 'robot' ? 0.2 : 0.45))) say(e.seat, pickLine(key, e.allIn ? 'allin' : e.type, e.mood), 2600);
  applySnap(e.snap);
  await fly; await sleep(230);
}
function foldCards(seat) {
  const cards = $$('.cards .card', seatEls[seat]);
  if (seat === 0) { cards.forEach(c => c.classList.add('dim')); return; }
  const to = ctr($('#deck'));
  cards.forEach(c => { const tg = ctr(c); anim(c, [{ translate: '0 0', opacity: 1 }, { translate: `${to.x - tg.x}px ${to.y - tg.y}px`, opacity: 0, rotate: '40deg' }], { duration: D(420), easing: 'ease-in' }).then(() => { c.style.opacity = 0; }); });
}
async function onStreet(e) {
  premove = null; renderWait(); curStreet = e.street;
  const pot = ctr($('#pot')), sweeps = [];
  betEls.forEach(b => { if (b.classList.contains('on')) sweeps.push(flyChips(ctr(b), pot, 2, chipColor(e.snap.pot))); });
  applySnap(e.snap);
  await Promise.all(sweeps);
  for (const id of e.cards) {
    const c = boardCards[boardN++]; setFace(c, id);
    await dealTo(c); c.classList.add('up'); Sound.play('flip'); c.classList.add('slam'); setTimeout(() => c.classList.remove('slam'), 400); await sleep(170);
  }
  logLine(e.cards.map(c => (RKS[rk(c)] || rk(c)) + SU[su(c)]).join(' '));
  await sleep(250);
}
async function onShowdown(e) {
  lastBest = e.best; lastHands = e.descs;
  seatEls.forEach(s => s.classList.remove('turn'));
  if (Object.keys(e.reveal).length > 1) { flash(t('fShow'), 'gold'); shake(300); }
  for (const seat of Object.keys(e.reveal)) {
    const s = +seat, cards = $$('.cards .card', seatEls[s]);
    if (s !== 0) { e.reveal[seat].forEach((id, i) => { setFace(cards[i], id); cards[i].classList.add('up'); }); Sound.play('flip'); await sleep(380); }
    $('.hn', seatEls[s]).textContent = catName(e.hands[seat]);
    logLine(t('vShows', { n: nameOf(s), h: descStr(e.descs[seat]) }));
  }
  await sleep(700);
}
async function onAward(e) {
  const winners = new Set(); let total = 0;
  e.pots.forEach(p => { total += p.amount; p.winners.forEach(w => winners.add(w)); });
  if (!e.byFold && lastBest) {
    const keep = new Set(); winners.forEach(w => (lastBest[w] || []).forEach(id => keep.add(id)));
    [...boardCards, ...$$('.seat .card')].forEach(c => { if (c.dataset.id != null && c.style.opacity !== '0') c.classList.add(keep.has(+c.dataset.id) ? 'win' : 'dim'); });
  }
  const pot = ctr($('#pot'));
  const flights = [...winners].map(w => flyChips(pot, ctr($('.avatar', seatEls[w])), 5, '#d4af37'));
  applySnap({ ...e.snap, turn: -1 });
  await Promise.all(flights);
  const iWon = winners.has(0), big = total >= 8 * (G ? G.bb : 10), iFolded = G.players[0].folded;
  winners.forEach(w => { seatEls[w].classList.add('won'); floatText(w, '+' + money(e.gains[w]), '#9fe3b6'); sparks(w, big ? 28 : 14); emo(w, '🤑'); });
  if (!iWon && !iFolded) { seatEls[0].classList.add('lost'); emo(0, '😖'); }
  if (e.net[0] < 0 && !iWon) floatText(0, '-' + money(-e.net[0]), '#ff8a80');
  Sound.play(iWon ? (big ? 'bigwin' : 'win') : 'lose');
  if (iWon) { confetti(big ? 90 : 40); if (big) setTimeout(() => confetti(40, true), 400); }
  const first = [...winners][0], names = [...winners].map(nameOf), hs = !e.byFold && e.pots[0] ? descStr(e.pots[0].desc) : '';
  const b = $('#banner');
  b.innerHTML = (winners.size > 1 ? t('bSplit', { a: money(total) }) : iWon ? t('bYouWin', { a: money(total) }) : t('bWins', { n: names[0], a: money(total) })) + `<small>${e.byFold ? t('bFolded') : hs}</small>`;
  b.classList.add('on');
  logLine(winners.size > 1 ? t('vSplit', { n: names.join(' & '), a: money(total) }) : (e.byFold ? t('vWinsF', { n: names[0], a: money(total) }) : t('vWinsT', { n: names[0], a: money(total), h: hs })));
  if (settings.chat) {
    winners.forEach(w => { if (w !== 0 && Math.random() < 0.8) { winRun[w] = (winRun[w] || 0) + 1; say(w, pickLine(G.players[w].key, winRun[w] >= 2 ? 'streak' : e.byFold ? 'bluffwin' : (big ? 'bigwin' : 'win'), 'neutral'), 2800); } });
    G.players.forEach(p => { if (!winners.has(p.seat)) winRun[p.seat] = 0; });
    const losers = G.players.filter(p => !p.human && !winners.has(p.seat) && !p.out && !p.folded && e.net[p.seat] < 0);
    losers.forEach(p => { if (Math.random() < 0.55) say(p.seat, pickLine(p.key, (e.pots[0] && e.pots[0].hand >= 5) ? 'badbeat' : 'lose', 'neutral'), 2600); });
    const busted = e.snap.chips.map((c, i) => c === 0 && i !== 0 ? i : -1).filter(i => i > 0);
    busted.forEach(i => say(i, pickLine(G.players[i].key, 'bust', 'neutral'), 3000));
    if (Math.random() < 0.35) setTimeout(() => botReact(iWon ? 'humanWin' : 'humanLose', first), 1400 / settings.speed);
  }
  const stackNow = e.snap.chips[0];
  if (!replaying) {
    lastHandEvents = curEvents.slice();
    session.stack.push(stackNow); session.minStack = Math.min(session.minStack, stackNow); session.maxStack = Math.max(session.maxStack, stackNow);
    if (session.minStack <= 200 && stackNow >= 1000) session.comeback = true;
    const hole = G.players[0].hole || [];
    recordHand(e, iWon, first);
    showReview(e.review || []);
    if (typeof checkAchievements === 'function') checkAchievements({ e, iWon, big, hole, total, stack: stackNow, cat: iWon && e.pots[0] && !e.byFold ? e.pots[0].hand : -1, opps: G.players.length - 1 });
  }
  await sleep(900);
}
let lastReview = [];
function reviewHTML() {
  if (!lastReview.length) return '';
  return '<div class="rvbox">' + lastReview.map((r, i) => { const p = r.p || {};
    return `<div class="rv ${r.kind}" style="animation-delay:${i * 0.15}s">${r.kind === 'good' ? '👍 ' : r.kind === 'regret' ? '😬 ' : r.kind === 'bluff' ? '🎭 ' : '💬 '}${t('r' + cap(r.key), { n: p.n, m: descStr(p.m), t: descStr(p.t) })}</div>`; }).join('') + '</div>';
}
function showReview(list) { lastReview = list || []; if (lastReview.some(r => r.kind === 'good')) setTimeout(() => Sound.play('chime'), 600); }
function recordHand(e, iWon, first) {
  stats.hands++; stats.net += e.net[0];
  if (iWon) {
    stats.won++; stats.streak++; stats.bestStreak = Math.max(stats.bestStreak, stats.streak); stats.biggest = Math.max(stats.biggest, e.gains[0]);
    if (!e.byFold && e.pots[0]) stats.bestCat = Math.max(stats.bestCat, e.pots[0].hand);
    if (session.allin) stats.allinWins++;
  } else stats.streak = 0;
  (e.review || []).forEach(r => { if (r.key === 'bluff') stats.bluffs++; if (r.key === 'good') stats.goodFolds++; });
  const h = !e.byFold && e.pots[0] ? descStr(e.pots[0].desc) : '';
  handHistory.push(`${t('hand', { n: G.handNo })}: ${iWon ? t('bYouWin', { a: money(e.gains[0]) }) : nameOf(first)} ${h ? '(' + h + ')' : ''}${e.net[0] ? ' ' + (e.net[0] > 0 ? '+' : '-') + money(Math.abs(e.net[0])) : ''}`);
  if (handHistory.length > 40) handHistory.shift();
  store.set('stats', stats); store.set('handHistory', handHistory);
}

/* ---------- full sync from server state ---------- */
function syncFull(st) {
  G = st;
  $('#g-hand').textContent = t('hand', { n: st.handNo });
  $('#g-blinds').textContent = `${money(st.sb)} / ${money(st.bb)}` + (st.handsToBlindUp ? `  ·  ${t('nextIn', { n: st.handsToBlindUp })}` : '');
  setBadges(st.sbSeat, st.bbSeat);
  if (dealerSeat !== st.dealer) { dealerSeat = st.dealer; placeDealer(st.dealer); }
  applySnap({ chips: st.players.map(p => p.chips), folded: st.players.map(p => p.folded), out: st.players.map(p => p.out), bets: st.players.map(p => p.bet),
    acts: st.players.map(p => p.act), pot: st.pot - st.bets, turn: st.toAct });
  boardCards.forEach((c, i) => { if (i < st.board.length) { setFace(c, st.board[i]); c.style.opacity = 1; c.classList.add('up'); } });
  boardN = st.board.length;
  st.players.forEach(p => {
    const cards = $$('.cards .card', seatEls[p.seat]);
    if (p.out || st.handNo === 0) { cards.forEach(c => c.style.opacity = 0); return; }
    if (p.hole) p.hole.forEach((id, i) => { if (cards[i].dataset.id != id) setFace(cards[i], id); cards[i].style.opacity = 1; cards[i].classList.add('up'); });
    else if (!p.folded) cards.forEach(c => { c.style.opacity = 1; });
    else if (!p.human) cards.forEach(c => { c.style.opacity = 0; });
  });
  const outs = st.players.filter(p => p.out).length;
  if (outs > prevOut && st.handNo > 1) { stats.knockouts += outs - prevOut; store.set('stats', stats); if (typeof checkAchievements === 'function') checkAchievements(null); }
  prevOut = outs;
  renderControls();
}

/* ---------- controls ---------- */
const PM = { cf: ['pmCf', 'pmCfS', 'pmCfD'], cw: ['pmCw', 'pmCwS', 'pmCwD'], any: ['pmAny', 'pmAnyS', 'pmAnyD'] };
function coachHTML() {
  const c = G && G.coachOn && G.coach; if (!c || busy) return '';
  const col = c.need == null ? '' : (c.equity >= c.need + 10 ? 'good' : c.equity >= c.need ? 'mid' : 'bad');
  return `<div class="coach ${col}" id="coach"><div class="cl"><b>${handStr(c.hand)}</b>${c.tier ? `<em>${t('t' + cap(c.tier))}</em>` : ''}<span class="eq">${t('kWin', { n: c.equity })}${c.need != null ? ' · ' + t('kNeed', { n: c.need }) : ''}</span>${c.draw ? `<span class="dr">${t('d' + cap(c.draw))} · ${t('kOuts', { n: c.outs })}</span>` : ''}<button class="q" id="coach-g" aria-label="?">?</button></div><p>${t('tip' + cap(c.tip), c.tp)}</p></div>`;
}
function bindCoach() { const b = $('#coach-g'); if (b) b.onclick = () => guideModal(); const c = $('#coach'); if (c) c.onclick = e => { if (!e.target.closest('#coach-g')) c.classList.toggle('open'); }; }
function renderWait() {
  const ctl = $('#ctl'), me = G && G.players ? G.players[0] : null;
  if (me && (me.folded || me.allIn)) { ctl.innerHTML = '<p class="hint">' + (me.allIn ? t('allinYou') : t('folded')) + '</p>'; return; }
  renderPremove();
}
function renderPremove() {
  const ctl = $('#ctl');
  ctl.innerHTML = coachHTML() + `<div class="row">${Object.entries(PM).map(([k, v]) => `<button class="pm ${k === 'any' ? 'danger' : ''} ${premove === k ? 'sel' : ''}" data-pm="${k}">${t(v[0])}<small>${t(v[1])}</small></button>`).join('')}</div>
   <p class="hint">${premove ? t(PM[premove][2]) : t('pmHint')}</p>`;
  $$('.pm', ctl).forEach(b => b.onclick = () => { premove = premove === b.dataset.pm ? null : b.dataset.pm; Sound.play('click'); renderPremove(); });
  bindCoach();
}
function renderControls() {
  const ctl = $('#ctl'); clearInterval(autoTimer);
  if (!G) return;
  if (G.gameOver) { ctl.innerHTML = ''; if (!overShown) { overShown = true; setTimeout(showGameOver, 1800); } return; }
  if (G.handOver) {
    ctl.innerHTML = reviewHTML() + `<div class="row"><button class="act next" id="b-next">${t('nextHand')}</button><button class="act ghost" id="b-replay">${t('replay')}</button></div>`;
    $('#b-next').onclick = nextHand; $('#b-replay').onclick = replayLast;
    if (settings.autodeal) { let n = 5; const b = $('#b-next'); b.textContent = `${t('nextHand')} (${n})`; autoTimer = setInterval(() => { if (paused || !$('#modal').hidden) return; n--; if (n <= 0) { clearInterval(autoTimer); nextHand(); } else b.textContent = `${t('nextHand')} (${n})`; }, 1000); }
    return;
  }
  if (G.toAct === 0) { if (premove) return runPremove(); return renderActions(); }
  renderWait();
}
function runPremove() {
  const pm = premove, L = G.legal; premove = null;
  let a = null;
  if (pm === 'cf') a = L.canCheck ? 'check' : 'fold';
  else if (pm === 'any') a = L.call > 0 ? 'call' : 'check';
  else if (pm === 'cw') { if (L.canCheck) a = 'check'; else { toast(t('someoneBet')); return renderActions(); } }
  stats.premoves++; store.set('stats', stats); if (typeof checkAchievements === 'function') checkAchievements(null);
  $('#ctl').innerHTML = `<p class="hint">${t('pmExec', { n: t(PM[pm][0]) })}</p>`;
  setTimeout(() => act(a), D(500));
}
function renderActions() {
  const L = G.legal, ctl = $('#ctl'), onlyAllIn = L.canRaise && L.raiseMin >= L.raiseMax;
  const raiseBtn = !L.canRaise ? '' : onlyAllIn ? `<button class="act raise" id="b-raise">${t('allin')}<small>${money(L.raiseMax)}</small></button>`
    : `<button class="act raise" id="b-raise">${L.isBet ? t('bet') : t('raiseTo')}<small>${money(L.raiseMin)}+</small></button>`;
  ctl.innerHTML = coachHTML() + `<div class="row">${L.canFold ? `<button class="act fold" id="b-fold">${t('fold')}<small>F</small></button>` : ''}
    ${L.canCheck ? `<button class="act call" id="b-call">${t('check')}<small>C</small></button>` : `<button class="act call" id="b-call">${t('call')}<small>${money(L.call)}${L.call < L.toCall ? ' ' + t('allinTag') : ''}</small></button>`}${raiseBtn}</div>`;
  bindCoach(); Sound.play('turn');
  if (navigator.vibrate) try { navigator.vibrate(30); } catch (e) { /* ignore */ }
  $('#b-call').onclick = () => act(L.canCheck ? 'check' : 'call');
  if (L.canFold) $('#b-fold').onclick = () => act('fold');
  if (L.canRaise) $('#b-raise').onclick = () => onlyAllIn ? act('allin') : renderRaisePanel();
}
/** Sizing panel shown only after tapping RAISE/BET, so the main screen stays three big buttons. */
function renderRaisePanel() {
  const L = G.legal, ctl = $('#ctl'), pot = G.pot; let v = L.raiseMin;
  ctl.innerHTML = coachHTML() + `<div class="rpanel"><div class="rtop"><b id="rp-amt"></b><span>${t('pot')} ${money(pot)}</span></div>
    <div class="qs"><button class="q" data-f=".5">${t('half')}</button><button class="q" data-f=".75">${t('tq')}</button><button class="q" data-f="1">${t('pot')}</button><button class="q" data-f="max">${t('allin')}</button></div>
    <div class="adj"><button class="q" id="r-m" aria-label="-">−</button><div id="r-sl" class="grow"></div><button class="q" id="r-p" aria-label="+">+</button></div>
    <div class="row"><button class="act ghost" id="rp-cancel">${t('no')}</button><button class="act raise" id="b-confirm"></button></div></div>`;
  bindCoach();
  const label = () => { $('#rp-amt').textContent = money(v); $('#b-confirm').innerHTML = (v >= L.raiseMax ? t('allin') : t('confirm')) + `<small>${v >= L.raiseMax ? money(v) : (L.isBet ? t('bet') : t('raiseTo')) + ' ' + money(v)}</small>`; };
  const step = Math.max(1, Math.round(G.bb / 2));
  const sl = kSlider({ min: L.raiseMin, max: L.raiseMax, step: 1, value: L.raiseMin, label: t('raiseTo'), onInput: x => { v = x; label(); } });
  $('#r-sl').append(sl);
  const set = x => { v = Math.max(L.raiseMin, Math.min(L.raiseMax, Math.round(+x || L.raiseMin))); sl.set(v); label(); };
  $('#r-m').onclick = () => set(v - step); $('#r-p').onclick = () => set(v + step);
  $$('.q[data-f]', ctl).forEach(b => b.onclick = () => { const f = b.dataset.f; set(f === 'max' ? L.raiseMax : G.currentBet + (+f) * (pot + L.toCall)); });
  $('#rp-cancel').onclick = () => renderActions();
  $('#b-confirm').onclick = () => act(v >= L.raiseMax ? 'allin' : 'raise', v);
  set(L.raiseMin);
}
async function act(type, amount) {
  if (busy || !G || G.toAct !== 0 || G.handOver) return;
  busy = true;
  try {
    const r = await api('action', { type, amount: amount || 0 });
    await playEvents(r.events); busy = false; syncFull(r.state);
  } catch (err) {
    busy = false; toast(errText(err.message));
    try { const r = await api('state'); if (r.state) syncFull(r.state); } catch (e) { /* offline */ }
  }
}
async function nextHand() {
  if (busy) return; busy = true; clearInterval(autoTimer); $('#ctl').innerHTML = '';
  try { const r = await api('next'); G = r.state; await playEvents(r.events); busy = false; syncFull(r.state); }
  catch (err) { busy = false; toast(errText(err.message)); renderControls(); }
}
async function replayLast() {
  if (busy || !lastHandEvents.length) return;
  busy = true; replaying = true; clearInterval(autoTimer); const keep = G; $('#ctl').innerHTML = `<p class="hint">${t('replaying')}</p>`;
  try { skip = false; for (const e of lastHandEvents) await handle(e); } catch (e) { /* ignore replay errors */ }
  replaying = false; busy = false; syncFull(keep);
}
function sendEmote(e) {
  emo(0, e, 3000); Sound.play('pop'); $('#emotes').classList.remove('on');
  stats.emotes++; store.set('stats', stats); if (typeof checkAchievements === 'function') checkAchievements(null);
  if (settings.chat && Math.random() < 0.6) setTimeout(() => botReact('emote'), 700);
}
async function changeAvatar(av) {
  if (!G) return;
  try { await api('profile', { avatar: av }); setAvatar(0, av); store.set('cfgAvatar', av); Sound.play('pop'); } catch (e) { toast(errText(e.message)); }
}
function showGameOver() {
  if (!G || !G.gameOver) return;
  const won = G.players[0].chips > 0;
  if (won) { stats.champion++; store.set('stats', stats); confetti(120); Sound.play('bigwin'); } else Sound.play('lose');
  const hall = store.get('hall', []); hall.unshift({ d: new Date().toISOString().slice(0, 10), p: G.placement || (won ? 1 : G.total), t: G.total, a: G.players[0].chips, l: G.level }); store.set('hall', hall.slice(0, 12));
  if (typeof checkAchievements === 'function') checkAchievements(null, true, won);
  $('#sheet').dataset.lock = 1;
  openModal(`<h2>${won ? t('goWin') : t('goLose')}</h2><p>${won ? t('goFinal', { a: money(G.players[0].chips) }) : t('goPlace', { n: G.placement || G.total, t: G.total }) + ' ' + t('goLoseD')}</p>
   <div class="chart-wrap"><canvas id="gochart" width="480" height="150"></canvas></div>
   <div class="row"><button class="btn gold" id="go-new">${t('newGame')}</button><button class="btn" id="go-menu">${t('mainMenu')}</button></div>`, s => {
    drawChart($('#gochart', s), session.stack);
    $('#go-new', s).onclick = () => { delete $('#sheet').dataset.lock; closeModal(); api('quit').catch(() => {}); curtainTo('config'); };
    $('#go-menu', s).onclick = () => { delete $('#sheet').dataset.lock; closeModal(); api('quit').catch(() => {}); curtainTo('menu'); };
  });
}
/** Minimal custom line chart of the player's stack, hand by hand. */
function drawChart(cv, data) {
  if (!cv || !cv.getContext || !data || data.length < 2) return;
  const c = cv.getContext('2d'), w = cv.width, h = cv.height, max = Math.max(...data, 1000) * 1.1, pad = 8;
  c.clearRect(0, 0, w, h);
  c.strokeStyle = '#ffffff22'; c.lineWidth = 1; c.beginPath(); const y0 = h - pad - (1000 / max) * (h - 2 * pad); c.moveTo(0, y0); c.lineTo(w, y0); c.stroke();
  const x = i => pad + i * (w - 2 * pad) / (data.length - 1), y = v => h - pad - (v / max) * (h - 2 * pad);
  const g = c.createLinearGradient(0, 0, 0, h); g.addColorStop(0, 'rgba(243,215,122,.45)'); g.addColorStop(1, 'rgba(243,215,122,0)');
  c.beginPath(); c.moveTo(x(0), h); data.forEach((v, i) => c.lineTo(x(i), y(v))); c.lineTo(x(data.length - 1), h); c.closePath(); c.fillStyle = g; c.fill();
  c.beginPath(); data.forEach((v, i) => i ? c.lineTo(x(i), y(v)) : c.moveTo(x(i), y(v))); c.strokeStyle = '#f3d77a'; c.lineWidth = 2.5; c.lineJoin = 'round'; c.stroke();
}

/* ---------- starting / resuming ---------- */
async function startGame() {
  const err = $('#c-err'); err.textContent = '';
  if (!cfg.stake || !(cfg.level >= 1 && cfg.level <= 10) || cfg.slots.length < 1) { err.textContent = t('cErr'); return; }
  const btn = $('#c-play'); btn.disabled = true;
  try {
    saveCfg();
    const r = await api('new', { sb: cfg.stake.sb, bb: cfg.stake.bb, level: cfg.level, opponents: cfg.slots, blindEvery: cfg.blindEvery, coach: settings.coach, name: (cfg.pname || '').trim() || t('you'), avatar: cfg.avatar });
    stats.games++; store.set('stats', stats);
    G = r.state; buildTable(r.state); clearTable();
    await curtainTo('game');
    busy = true; await playEvents(r.events); busy = false; syncFull(r.state);
    if (!store.get('tourDone', false) && typeof startTour === 'function') startTour();
  } catch (e) { err.textContent = errText(e.message); busy = false; }
  btn.disabled = false;
}
async function continueGame() {
  const r = await api('state'); if (!r.state) return;
  G = r.state; buildTable(r.state); clearTable(); await curtainTo('game'); syncFull(r.state);
}
window.addEventListener('resize', () => { if (G && seatEls.length) layoutSeats(); });
window.addEventListener('orientationchange', () => setTimeout(() => { if (G && seatEls.length) layoutSeats(); }, 250));
