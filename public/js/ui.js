'use strict';
/* Menus, configuration, modals, guide, tutorial, achievements, boot. All form controls come from kit.js. */
let cfg = Object.assign({ stakeIdx: 1, level: 5, slots: null, blindEvery: 0, pname: '', avatar: '' }, store.get('cfg', {}));
cfg.stake = BOOT.stakes[cfg.stakeIdx] || BOOT.stakes[1];
if (!BOOT.avatars.includes(cfg.avatar)) cfg.avatar = BOOT.avatars[0];
if (!Array.isArray(cfg.slots) || !cfg.slots.length) cfg.slots = Array.from({ length: 5 }, () => ({ char: 'random', level: null }));
cfg.slots = cfg.slots.filter(s => s.char === 'random' || PROF[s.char]).slice(0, 8);
if (!cfg.slots.length) cfg.slots = [{ char: 'random', level: null }];
function saveCfg() { store.set('cfg', { stakeIdx: BOOT.stakes.indexOf(cfg.stake), level: cfg.level, slots: cfg.slots, blindEvery: cfg.blindEvery, pname: cfg.pname, avatar: cfg.avatar }); }

/* ---------- screens / modal / settings ---------- */
function show(id) { $$('.screen').forEach(s => s.classList.toggle('on', s.id === id)); }
async function curtainTo(id) { const c = $('#curtain'); c.classList.add('on'); await new Promise(r => setTimeout(r, 460)); show(id); await new Promise(r => setTimeout(r, 80)); c.classList.remove('on'); }
function openModal(html, mount) { kitClose(); $('#sheet').innerHTML = html; $('#modal').hidden = false; $('#sheet').scrollTop = 0; if (mount) mount($('#sheet')); }
function closeModal() { kitClose(); $('#modal').hidden = true; }
$('#modal').addEventListener('pointerdown', e => { if (e.target.id === 'modal' && !$('#sheet').dataset.lock) closeModal(); });
function applySettings() {
  const b = document.body;
  b.dataset.theme = settings.theme; b.dataset.back = settings.back;
  b.classList.toggle('big-cards', !!settings.big); b.classList.toggle('fc4', !!settings.four); b.classList.toggle('reduce', !!settings.reduce);
  document.documentElement.dataset.font = settings.font;
  $('#app').classList.toggle('q-low', settings.quality === 'low');
  Sound.set('master', settings.master); Sound.set('music', settings.music); Sound.set('sfx', settings.sfx); Sound.set('amb', settings.amb); Sound.setVoice(settings.voice);
  store.set('settings', settings);
}
const opt = (v, label, icon) => ({ v, label, icon });
function changeLang(l, silent) {
  settings.lang = l; setLang(l); applySettings();
  const ks = $('#m-lang'); if (ks && ks.set) ks.set(l); $('#m-langname') && ($('#m-langname').textContent = l.toUpperCase());
  buildConfig();
  if (G && seatEls.length) { $('#g-hand').textContent = t('hand', { n: G.handNo }); if (!busy) renderControls(); }
  if (!silent) { store.set('polyglot', true); checkAchievements(null); }
}

/* ---------- settings: four short tabs instead of one long list ---------- */
function settingsModal(back, tab = 0) {
  const pct = x => Math.round(x * 100) + '%', again = () => settingsModal(back, tab);
  const tabs = [['🔊', t('tabSound')], ['🎮', t('tabGame')], ['🎨', t('tabDisplay')], ['🌐', t('sLang')]];
  openModal(`<h2>${t('sTitle')}</h2><div class="tabs stabs">${tabs.map(([i, n], k) => `<button class="tab ${k === tab ? 'on' : ''}" data-t="${k}"><i>${i}</i><span>${n}</span></button>`).join('')}</div><div id="set-body"></div><div class="row"><button class="btn gold" id="s-ok">${t('done')}</button></div>`, s => {
    const body = $('#set-body', s), set = (k, v) => { settings[k] = v; applySettings(); };
    const sl = (k, label) => kRow(label, kSlider({ min: 0, max: 1, step: 0.05, value: settings[k], label, fmt: pct, onInput: v => { set(k, v); if (k === 'sfx') Sound.play('chip'); } }));
    const sw = (k, label) => kRow(label, kSwitch(settings[k], v => { set(k, v); if (k === 'coach' && G) api('coach', { on: v }).then(r => { G = r.state; if (!busy) renderControls(); }).catch(() => {}); }, label));
    const sel = (k, label, options, cb) => kRow(label, kSelect({ options, value: settings[k], label, onChange: v => { set(k, typeof settings[k] === 'number' ? +v : v); if (cb) cb(v); } }));
    if (tab === 0) body.append(sl('master', t('sMaster')), sl('music', t('sMusic')), sl('sfx', t('sSfx')), sl('amb', t('sAmb')));
    else if (tab === 1) body.append(sw('coach', t('sCoach')), sw('chat', t('sChat')), sw('voice', t('sVoice')), sw('autodeal', t('sAuto')),
      sel('speed', t('sSpeed'), [opt(0.6, t('sp1')), opt(1, t('sp2')), opt(1.6, t('sp3')), opt(2.6, t('sp4'))]));
    else if (tab === 2) {
      body.append(
        sel('theme', t('sTheme'), [opt('emerald', t('thEmerald'), '🟢'), opt('burgundy', t('thBurgundy'), '🔴'), opt('navy', t('thNavy'), '🔵'), opt('royal', t('thRoyal'), '🟣'), opt('noir', t('thNoir'), '⚫')], () => { const a = $('#art'); if (a) a.innerHTML = buildArtSVG(); }),
        sel('back', t('sBack'), [opt('crimson', t('bkCrimson'), '🟥'), opt('navy', t('bkNavy'), '🟦'), opt('emerald', t('bkEmerald'), '🟩'), opt('gold', t('bkGold'), '🟨')]),
        kRow(t('sFont'), kSeg({ options: [{ v: 's', label: t('fS') }, { v: 'm', label: t('fM') }, { v: 'l', label: t('fL') }], value: settings.font, onChange: v => set('font', v) })),
        sw('four', t('sFour')), sw('big', t('sBig')), sw('reduce', t('sReduce')), sw('shake', t('sShake')),
        kRow(t('sQual'), kSeg({ options: [{ v: 'high', label: t('qHigh') }, { v: 'low', label: t('qLow') }], value: settings.quality, onChange: v => set('quality', v) })));
      const extra = el('div', 'row', `<button class="btn" id="s-full">${t('sFull')}</button><button class="btn" id="s-reset">${t('sReset')}</button>`); body.append(extra);
      $('#s-full', extra).onclick = () => { try { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); } catch (e) { /* unsupported */ } };
      $('#s-reset', extra).onclick = () => confirmModal(t('sResetQ'), () => { stats = Object.assign({}, DEFAULT_STATS); handHistory = []; store.set('stats', stats); store.set('handHistory', []); store.set('ach', []); store.set('hall', []); store.set('tourDone', false); store.set('polyglot', false); achDone.clear(); toast('✓'); }, again);
    } else {
      const grid = el('div', 'langgrid');
      LANGS.forEach(([c, n]) => { const b = el('button', 'langtile' + (c === LANG ? ' on' : ''), `${n}<small>${c.toUpperCase()}</small>`); b.type = 'button'; b.onclick = () => { changeLang(c); settingsModal(back, 3); }; grid.append(b); });
      body.append(grid);
    }
    $$('.tab', s).forEach(b => b.onclick = () => settingsModal(back, +b.dataset.t));
    $('#s-ok', s).onclick = back || closeModal;
  });
}
function confirmModal(text, yes, cancel) {
  $('#sheet').dataset.lock = 1;
  openModal(`<h2>?</h2><p>${text}</p><div class="row"><button class="btn gold" id="cf-no">${t('no')}</button><button class="btn" id="cf-yes">${t('yes')}</button></div>`, s => {
    $('#cf-no', s).onclick = () => { delete $('#sheet').dataset.lock; cancel ? cancel() : closeModal(); };
    $('#cf-yes', s).onclick = () => { delete $('#sheet').dataset.lock; yes(); cancel ? cancel() : closeModal(); };
  });
}

/* ---------- info modals ---------- */
function howtoModal() {
  openModal(`<h2>${t('howto')}</h2><ul>${t('hw').map(x => `<li>${x}</li>`).join('')}</ul><div class="row"><button class="btn" id="h-g">${t('guide')}</button><button class="btn" id="h-k">${t('scT')}</button><button class="btn" id="h-t">${t('tour')}</button><button class="btn gold" id="h-ok">${t('ok')}</button></div>`, s => {
    $('#h-ok', s).onclick = closeModal; $('#h-g', s).onclick = () => guideModal(); $('#h-k', s).onclick = shortcutsModal;
    $('#h-t', s).onclick = () => { closeModal(); if ($('#game').classList.contains('on')) startTour(); else toast(t('tourSteps')[0]); };
  });
}
function aboutModal() {
  openModal(`<h2>${t('aboutT')}</h2><div class="aboutart">♠ ♥ ♦ ♣</div><p>${t('aboutD', { v: BOOT.version })}</p><p class="muted">${t('aboutL')}</p><div class="row"><button class="btn gold" id="a-ok">${t('ok')}</button></div>`, s => { $('#a-ok', s).onclick = closeModal; });
}
function oppsModal() {
  openModal(`<h2>${t('ckT')}</h2>` + BOOT.profiles.map(p => `<div class="opp"><div class="avatar" style="background:${p.color}">${p.avatar}</div><div><b>${p.name} · ${p.title}</b><small>${p.style}</small><div>${p.desc}</div></div></div>`).join('') + `<p class="muted">${t('ckD')}</p><div class="row"><button class="btn gold" id="o-ok">${t('close')}</button></div>`, s => { $('#o-ok', s).onclick = closeModal; });
}
function logModal() {
  openModal(`<h2>${t('logT')}</h2><div class="log">${fullLog.slice(-70).map(l => `<div>${l}</div>`).join('') || `<p class="muted">${t('logNone')}</p>`}</div><div class="row"><button class="btn" id="l-cp">${t('sCopyLog')}</button><button class="btn gold" id="l-ok">${t('close')}</button></div>`, s => { $('#l-ok', s).onclick = closeModal; $('#l-cp', s).onclick = () => copyText(fullLog.join('\n')); const l = $('.log', s); l.scrollTop = l.scrollHeight; });
}

/* ---------- achievements ---------- */
const ACH_IDS = ['first', 'w10', 'w50', 'w100', 'vet50', 'vet250', 'streak3', 'streak5', 'bluff1', 'bluff10', 'fold5', 'flush', 'house', 'quads', 'sf', 'royal', 'aces', 'worst', 'allin1', 'allin3', 'ko1', 'ko10', 'double', 'triple', 'comeback', 'champ', 'champE', 'champH', 'shark', 'solo', 'ring', 'turbo', 'emotes', 'premove', 'bigpot', 'polyglot', 'tour', 'robot'];
const achDone = new Set(store.get('ach', []));
function unlock(id) {
  if (achDone.has(id)) return; achDone.add(id); store.set('ach', [...achDone]);
  const a = achText(id); Sound.play('chime'); toast('🏆 ' + t('achTitle', { n: a[0] }));
}
function checkAchievements(ctx, gameEnd, wonGame) {
  const s = stats;
  if (ctx && ctx.iWon) {
    unlock('first'); const c = ctx.cat;
    if (c >= 5) unlock('flush'); if (c >= 6) unlock('house'); if (c >= 7) unlock('quads'); if (c >= 8) unlock('sf'); if (c >= 9) unlock('royal');
    if (ctx.hole && ctx.hole.length === 2) {
      const r = ctx.hole.map(x => x % 13 + 2), su = ctx.hole.map(x => Math.floor(x / 13));
      if (r[0] === 14 && r[1] === 14) unlock('aces');
      if (r.slice().sort((a, b) => a - b).join() === '2,7' && su[0] !== su[1]) unlock('worst');
    }
    if (session.allin) unlock('allin1'); if (ctx.total >= 1500) unlock('bigpot');
  }
  if (ctx) { if (ctx.stack >= 2000) unlock('double'); if (ctx.stack >= 3000) unlock('triple'); if (session.comeback) unlock('comeback'); }
  if (s.won >= 10) unlock('w10'); if (s.won >= 50) unlock('w50'); if (s.won >= 100) unlock('w100'); if (s.hands >= 50) unlock('vet50'); if (s.hands >= 250) unlock('vet250');
  if (s.bestStreak >= 3) unlock('streak3'); if (s.bestStreak >= 5) unlock('streak5'); if (s.bluffs >= 1) unlock('bluff1'); if (s.bluffs >= 10) unlock('bluff10'); if (s.goodFolds >= 5) unlock('fold5');
  if (s.allinWins >= 3) unlock('allin3'); if (s.knockouts >= 1) unlock('ko1'); if (s.knockouts >= 10) unlock('ko10'); if (s.emotes >= 10) unlock('emotes'); if (s.premoves >= 10) unlock('premove');
  if (store.get('polyglot', false)) unlock('polyglot');
  if (gameEnd && wonGame && G) {
    unlock('champ'); if (G.level <= 3) unlock('champE'); if (G.level >= 7) unlock('champH'); if (G.level === 9) unlock('shark'); if (G.players.some(p => !p.human && p.level >= 10)) unlock('robot');
    if (G.total === 2) unlock('solo'); if (G.total === 9) unlock('ring'); if (G.blindEvery === 5) unlock('turbo');
  }
}

/* ---------- progress export / import (JSON file, stays on the device) ---------- */
function exportProgress() {
  const data = { app: 'poker', version: BOOT.version, stats, handHistory, ach: [...achDone], hall: store.get('hall', []) };
  const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })); a.download = 'poker-progress.json'; document.body.append(a); a.click(); a.remove();
}
function importProgress(file, done) {
  if (!file) return; const r = new FileReader();
  r.onload = () => { try {
    const d = JSON.parse(r.result); if (d.app !== 'poker' || typeof d.stats !== 'object') throw new Error('bad');
    stats = Object.assign({}, DEFAULT_STATS, d.stats); handHistory = Array.isArray(d.handHistory) ? d.handHistory.slice(-40).map(String) : [];
    store.set('stats', stats); store.set('handHistory', handHistory); store.set('hall', Array.isArray(d.hall) ? d.hall.slice(0, 12) : []);
    achDone.clear(); (Array.isArray(d.ach) ? d.ach : []).filter(x => ACH_IDS.includes(x)).forEach(x => achDone.add(x)); store.set('ach', [...achDone]);
    toast(t('sImported')); if (done) done();
  } catch (e) { toast(t('errGeneric')); } };
  r.readAsText(file);
}
function copyText(text) { try { navigator.clipboard.writeText(text).then(() => toast(t('sCopied')), () => toast(t('errGeneric'))); } catch (e) { toast(t('errGeneric')); } }
function shortcutsModal() { openModal(`<h2>${t('scT')}</h2><ul class="keys">${t('sc').map(x => { const [k, ...rest] = x.split(' — '); return `<li><kbd>${k}</kbd> ${rest.join(' — ')}</li>`; }).join('')}</ul><div class="row"><button class="btn gold" id="k-ok">${t('close')}</button></div>`, s => { $('#k-ok', s).onclick = closeModal; }); }

/* ---------- stats / profile / guide ---------- */
function statsModal(back) {
  const hall = store.get('hall', []);
  openModal(`<h2>${t('stats')}</h2><div class="stat-grid"><div><b>${stats.hands}</b>${t('sHands')}</div><div><b>${stats.won}</b>${t('sWon')}</div>
   <div><b>${stats.net >= 0 ? '+' : '-'}${money(Math.abs(stats.net))}</b>${t('sNet')}</div><div><b>${money(stats.biggest)}</b>${t('sBiggest')}</div>
   <div><b>${stats.bestCat >= 0 ? catName(stats.bestCat) : '—'}</b>${t('sBest')}</div><div><b>${stats.games}</b>${t('sGames')}</div>
   <div><b>${stats.bluffs}</b>${t('sBluffs')}</div><div><b>${stats.goodFolds}</b>${t('sGoodFolds')}</div><div><b>${stats.bestStreak}</b>${t('sStreak')}</div><div><b>${stats.champion}</b>${t('rank1')}</div></div>
   ${G && session.stack && session.stack.length > 1 ? `<h3>${t('sChart')}</h3><div class="chart-wrap"><canvas id="stchart" width="480" height="150"></canvas></div>` : ''}
   <h3>${t('sAch')} ${achDone.size}/${ACH_IDS.length}</h3><div class="ach">${ACH_IDS.map(id => { const a = achText(id), on = achDone.has(id); return `<div class="${on ? 'on' : ''}"><b>${on ? '🏆' : '🔒'} ${a[0]}</b><small>${a[1]}</small></div>`; }).join('')}</div>
   ${hall.length ? `<h3>${t('sHall')}</h3><ul>${hall.map(h => `<li>${t('hallRow', { d: h.d, r: h.p === 1 ? t('rank1') : t('rankN', { n: h.p, t: h.t }), a: money(h.a) })}</li>`).join('')}</ul>` : ''}
   <h3>${t('sRecent')}</h3>${handHistory.length ? '<ul>' + handHistory.slice(-10).reverse().map(h => `<li>${h}</li>`).join('') + '</ul>' : `<p class="muted">${t('sNone')}</p>`}
   <div class="row"><button class="btn" id="st-ex">${t('sExport')}</button><button class="btn" id="st-im">${t('sImport')}</button><button class="btn gold" id="st-ok">${t('close')}</button></div><input type="file" id="st-file" accept="application/json" hidden>`, s => {
    drawChart($('#stchart', s), session.stack); $('#st-ok', s).onclick = back || closeModal;
    $('#st-ex', s).onclick = () => exportProgress();
    $('#st-im', s).onclick = () => $('#st-file', s).click();
    $('#st-file', s).onchange = e => importProgress(e.target.files[0], () => statsModal(back));
  });
}
const HAND_EX = [[9, [[14, 0], [13, 0], [12, 0], [11, 0], [10, 0]]], [8, [[9, 1], [8, 1], [7, 1], [6, 1], [5, 1]]], [7, [[13, 0], [13, 1], [13, 2], [13, 3], [2, 2]]], [6, [[12, 0], [12, 1], [12, 2], [9, 3], [9, 1]]], [5, [[14, 2], [11, 2], [8, 2], [5, 2], [2, 2]]],
  [4, [[9, 0], [8, 1], [7, 2], [6, 3], [5, 0]]], [3, [[7, 0], [7, 1], [7, 2], [13, 3], [2, 1]]], [2, [[11, 0], [11, 1], [4, 2], [4, 3], [14, 1]]], [1, [[10, 0], [10, 1], [14, 2], [6, 3], [3, 1]]], [0, [[14, 0], [11, 1], [8, 2], [5, 3], [3, 0]]]];
function miniCards(list) { const d = el('div', 'mini'); list.forEach(([r, s]) => { const c = cardEl(cid(r, s)); c.classList.add('up'); c.style.opacity = 1; d.append(c); }); return d; }
function guideModal(tab = 0) {
  const cur = G && G.coachOn && G.coach ? G.coach : null, curCat = cur ? (cur.hand.d ? cur.hand.d.c : cur.cat) : -1, tabs = t('gTabs');
  openModal(`<h2>${t('guide')}</h2><div class="tabs">${tabs.map((x, i) => `<button class="tab ${i === tab ? 'on' : ''}" data-t="${i}">${x}</button>`).join('')}</div><div id="gbody"></div><div class="row"><button class="btn gold" id="g-ok">${t('close')}</button></div>`, s => {
    const body = $('#gbody', s), hd = t('hdesc');
    if (tab === 0) {
      body.innerHTML = `<p class="muted">${t('gNote0')}</p>`;
      HAND_EX.forEach(([cat, cards], i) => { const row = el('div', 'hr' + (cat === curCat ? ' me' : ''), `<span class="no">${i + 1}</span><div class="ht"><b>${catName(cat)}</b><small>${hd[cat]}</small></div>`); row.append(miniCards(cards)); if (cat === curCat) row.append(el('span', 'you', t('gYou'))); body.append(row); });
    } else if (tab === 1) {
      body.innerHTML = `<p>${t('gOrder')}</p><div class="ord">${['A', 'K', 'Q', 'J', '10', '9', '8', '7', '6', '5', '4', '3', '2'].map(r => `<span>${r}</span>`).join('<i>›</i>')}</div><p class="muted">${t('gOrder2')}</p><p>${t('gOrder3')}</p>`;
    } else if (tab === 2) {
      body.innerHTML = `<h3>${t('gPotT')}</h3><p class="muted">${t('gPotD')}</p><table class="tbl"><tr><th>${t('gBet')}</th><th>${t('gNeed')}</th></tr><tr><td>½ ${t('pot')}</td><td>25%</td></tr><tr><td>¾ ${t('pot')}</td><td>30%</td></tr><tr><td>1× ${t('pot')}</td><td>33%</td></tr><tr><td>2× ${t('pot')}</td><td>40%</td></tr></table>
       <h3>${t('gOutsT')}</h3><table class="tbl"><tr><th>${t('gDraw')}</th><th>${t('gOuts')}</th><th>${t('gFlop')}</th></tr><tr><td>${t('dFlush')}</td><td>9</td><td>~35%</td></tr><tr><td>${t('dOesd')}</td><td>8</td><td>~31%</td></tr><tr><td>${t('dGut')}</td><td>4</td><td>~17%</td></tr><tr><td>${t('dCombo')}</td><td>15</td><td>~54%</td></tr></table>
       <p class="muted">${t('gRule')}</p><h3>${t('gPosT')}</h3><p class="muted">${t('gPosD')}</p>`;
    } else body.innerHTML = '<ul>' + t('gCtl').map(x => `<li>${x}</li>`).join('') + '</ul>';
    $$('.tab', s).forEach(b => b.onclick = () => guideModal(+b.dataset.t));
    $('#g-ok', s).onclick = closeModal;
  });
}
function avatarGrid(current, onPick) {
  const g = el('div', 'av-grid');
  BOOT.avatars.forEach(a => { const b = el('button', 'avopt' + (a === current ? ' on' : ''), a); b.type = 'button'; b.setAttribute('aria-label', a); b.onclick = () => { $$('.avopt', g).forEach(x => x.classList.toggle('on', x === b)); onPick(a); }; g.append(b); });
  return g;
}
function profileModal(seat) {
  if (!G || !G.players[seat]) return;
  const p = G.players[seat], st = p.stat;
  const tend = p.human ? '' : `${st.vpip > 0.45 ? t('pLoose') : st.vpip < 0.22 ? t('pTight') : t('pBal')} · ${st.af > 2.5 ? t('pAggr') : st.af < 1 ? t('pPass') : t('pMix2')}`;
  openModal(`<div class="opp"><div class="avatar big" style="background:${p.color}">${p.avatar}</div><div><b>${p.name}${p.human ? '' : ' · ' + p.title}</b><small>${p.human ? t('pYou') : p.style}</small><div>${p.level >= 10 && !p.human ? t('robotD') : (p.desc || '')}</div></div></div>
   <div class="stat-grid"><div><b>${money(p.chips)}</b>${t('pStack')}</div>${p.human ? '' : `<div><b>${p.level}</b>${t('pLevel')}</div>`}<div><b>${st.hands}</b>${t('pSeen')}</div><div><b>${Math.round(st.vpip * 100)}%</b>VPIP</div><div><b>${Math.round(st.pfr * 100)}%</b>PFR</div><div><b>${st.af}</b>AF</div></div>
   ${tend ? `<p class="muted">${t('pTend')}: ${tend}. ${t('pSharpen')}</p>` : `<h3>${t('pChange')}</h3><div id="pf-av"></div>`}<div class="row"><button class="btn gold" id="pf-ok">${t('close')}</button></div>`, s => {
    if (p.human) $('#pf-av', s).append(avatarGrid(p.avatar, a => { changeAvatar(a); $('.avatar.big', s).textContent = a; }));
    $('#pf-ok', s).onclick = closeModal;
  });
}
function pauseModal() {
  paused = true; $('#sheet').dataset.lock = 1;
  const resume = () => { paused = false; delete $('#sheet').dataset.lock; closeModal(); };
  const again = () => pauseModal();
  openModal(`<h2>${t('paused')}</h2><div class="row"><button class="btn gold" id="p-res">${t('resume')}</button><button class="btn" id="p-g">${t('guide')}</button><button class="btn" id="p-set">${t('settings')}</button><button class="btn" id="p-st">${t('stats')}</button><button class="btn" id="p-log">${t('log')}</button><button class="btn" id="p-q">${t('saveExit')}</button></div>`, s => {
    $('#p-res', s).onclick = resume;
    $('#p-g', s).onclick = () => { guideModal(); $('#sheet').dataset.lock = 1; setTimeout(() => { $('#g-ok').onclick = again; }, 0); };
    $('#p-set', s).onclick = () => { settingsModal(again); $('#sheet').dataset.lock = 1; };
    $('#p-st', s).onclick = () => { statsModal(again); $('#sheet').dataset.lock = 1; };
    $('#p-log', s).onclick = () => { logModal(); $('#sheet').dataset.lock = 1; setTimeout(() => { $('#l-ok').onclick = again; }, 0); };
    $('#p-q', s).onclick = () => { resume(); curtainTo('menu'); refreshContinue(); };
  });
}

/* ---------- tutorial (custom coach marks) ---------- */
function startTour() {
  const steps = [['#pot'], ['.seat.me .cards'], ['#board'], ['.seat:not(.me) .avatar'], ['#coach', '#ctl'], ['#ctl']], texts = t('tourSteps');
  let i = 0; const tour = $('#tour'), spot = $('#spot'), tip = $('#tip');
  const finish = () => { tour.hidden = true; store.set('tourDone', true); unlock('tour'); };
  const go = n => {
    i = n; if (i >= steps.length) return finish();
    const target = steps[i].map(sel => $(sel)).find(Boolean); tour.hidden = false;
    const r = target ? target.getBoundingClientRect() : { left: innerWidth / 2 - 40, top: innerHeight / 2 - 40, width: 80, height: 80 }, pad = 8;
    Object.assign(spot.style, { left: r.left - pad + 'px', top: r.top - pad + 'px', width: r.width + pad * 2 + 'px', height: r.height + pad * 2 + 'px' });
    tip.innerHTML = `<p>${texts[i]}</p><div class="trow"><span>${i + 1}/${steps.length}</span><button class="btn" id="t-skip">${t('tourSkip')}</button><button class="btn gold" id="t-next">${i === steps.length - 1 ? t('tourEnd') : t('tourNext')}</button></div>`;
    const below = r.top + r.height / 2 < innerHeight / 2;
    tip.style.top = below ? Math.min(innerHeight - 160, r.top + r.height + 18) + 'px' : 'auto'; tip.style.bottom = below ? 'auto' : Math.max(10, innerHeight - r.top + 18) + 'px';
    tip.style.left = Math.max(10, Math.min(innerWidth - Math.min(320, innerWidth - 20) - 10, r.left + r.width / 2 - 160)) + 'px';
    $('#t-next').onclick = () => go(i + 1); $('#t-skip').onclick = finish; Sound.play('pop');
  };
  go(0);
}

/* ---------- config screen ---------- */
function tier(n) { return n <= 3 ? ['dEasy', 'dEasyD'] : n <= 6 ? ['dMed', 'dMedD'] : n <= 8 ? ['dHard', 'dHardD'] : n === 9 ? ['dAth', 'dAthD'] : ['dImp', 'dImpD']; }
function setLevel(n) {
  cfg.level = n; const sl = $('#lvl').firstChild; if (sl && sl.set) sl.set(n);
  const tr = tier(n);
  $('#lvl-num').textContent = n; $('#lvl-name').textContent = t(tr[0]); $('#lvl-desc').textContent = t(tr[1]);
  $$('.presets .btn').forEach(b => { const l = +b.dataset.lvl; b.classList.toggle('sel', tier(l)[0] === tier(n)[0] || (n === 9 && l === 8)); });
  $('#lvl-name').classList.toggle('imp', n >= 10);
  $$('.slot .ksel.lv').forEach(k => { k.dataset.table = n; });
  buildSlots();
}
const charOptions = () => [opt('random', t('rnd'))].concat(BOOT.profiles.map(p => opt(p.key, `${p.name} — ${p.title}`, p.avatar)));
const lvlOptions = () => [opt('', t('lvlT', { n: cfg.level }))].concat([1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map(i => opt(String(i), t('lvl', { n: i }))));
function buildSlots() {
  const box = $('#slots'); box.innerHTML = '';
  cfg.slots.forEach((s, i) => {
    const row = el('div', 'slot', '<span class="sv"></span>');
    const sv = $('.sv', row), icon = () => { sv.textContent = s.char === 'random' ? '🎲' : PROF[s.char].avatar; }; icon();
    const ks = kSelect({ options: charOptions(), value: s.char, label: `#${i + 1}`, onChange: v => { s.char = v; icon(); } });
    const kl = kSelect({ options: lvlOptions(), value: s.level == null ? '' : String(s.level), compact: true, label: t('lvl', { n: '' }), onChange: v => { s.level = v === '' ? null : +v; } }); kl.classList.add('lv');
    row.append(ks, kl); box.append(row);
  });
  $('#cnt').textContent = cfg.slots.length; $('#cnt-note').textContent = t('cTable', { n: cfg.slots.length + 1, m: cfg.slots.length });
}
function setCount(n) { n = Math.max(1, Math.min(8, n)); while (cfg.slots.length < n) cfg.slots.push({ char: 'random', level: null }); cfg.slots.length = n; buildSlots(); }
function slotPreset(kind) {
  const keys = BOOT.profiles.map(p => p.key), cyc = list => cfg.slots.map((s, i) => ({ char: list[i % list.length], level: null }));
  if (kind === 'random') cfg.slots = cfg.slots.map(() => ({ char: 'random', level: null }));
  else if (kind === 'clones') { const c = cfg.slots[0].char === 'random' ? keys[Math.floor(Math.random() * keys.length)] : cfg.slots[0].char; cfg.slots = cfg.slots.map(() => ({ char: c, level: null })); }
  else if (kind === 'sharks') cfg.slots = cyc(['shark', 'professor', 'math', 'iceman', 'fox', 'adaptive', 'aggressor', 'bluffer']);
  else if (kind === 'fish') cfg.slots = cyc(['station', 'rookie', 'nana', 'maniac', 'bluffer', 'hothead', 'station', 'rookie']);
  else if (kind === 'chaos') cfg.slots = cfg.slots.map(() => ({ char: 'random', level: 1 + Math.floor(Math.random() * 9) }));
  buildSlots(); Sound.play('chip', 3);
}
function buildConfig() {
  // player
  const nm = $('#c-name'); nm.value = cfg.pname || ''; nm.placeholder = t('you'); nm.setAttribute('aria-label', t('yourName')); nm.oninput = () => { cfg.pname = nm.value; };
  $('#c-av').textContent = cfg.avatar; const grid = $('#av-grid'); grid.innerHTML = ''; grid.hidden = true;
  grid.append(...avatarGrid(cfg.avatar, a => { cfg.avatar = a; $('#c-av').textContent = a; grid.hidden = true; Sound.play('pop'); }).children);
  $('#c-av').onclick = () => { grid.hidden = !grid.hidden; };
  // stakes
  const box = $('#stakes'); box.innerHTML = '';
  BOOT.stakes.forEach(s => {
    const b = el('button', 'stake' + (s === cfg.stake ? ' sel' : ''), `<b>${t('st_' + s.id)}</b>${t('blinds')} ${money(s.sb)} / ${money(s.bb)}<small>${t('stD_' + s.id)}</small><i>${t('minbet')} ${money(s.bb)} · ${t('deep', { n: BOOT.start / s.bb })}</i>`);
    b.onclick = () => { cfg.stake = s; $$('.stake').forEach(x => x.classList.toggle('sel', x === b)); };
    box.append(b);
  });
  // difficulty slider (custom)
  const lv = $('#lvl'); lv.innerHTML = '';
  lv.append(kSlider({ min: 1, max: 10, step: 1, value: cfg.level, ticks: true, label: t('cS2'), onInput: v => setLevel(v) }));
  $$('.presets .btn').forEach(b => b.onclick = () => setLevel(+b.dataset.lvl));
  // rules
  const rules = $('#rules'); rules.innerHTML = '';
  rules.append(
    kRow(t('cBlind'), kSelect({ options: [opt(0, t('b0')), opt(15, t('b15')), opt(10, t('b10')), opt(5, t('b5'))], value: cfg.blindEvery, label: t('cBlind'), onChange: v => { cfg.blindEvery = +v; } })),
    kRow(t('cCoach'), kSwitch(settings.coach, v => { settings.coach = v; applySettings(); }, t('cCoach'))),
    kRow(t('cAuto'), kSwitch(settings.autodeal, v => { settings.autodeal = v; applySettings(); }, t('cAuto'))));
  $('#cnt-minus').onclick = () => setCount(cfg.slots.length - 1); $('#cnt-plus').onclick = () => setCount(cfg.slots.length + 1);
  $$('.sp').forEach(b => b.onclick = () => slotPreset(b.dataset.p));
  buildSlots(); const tr = tier(cfg.level); $('#lvl-num').textContent = cfg.level; $('#lvl-name').textContent = t(tr[0]); $('#lvl-desc').textContent = t(tr[1]);
  $$('.presets .btn').forEach(b => { const l = +b.dataset.lvl; b.classList.toggle('sel', tier(l)[0] === tier(cfg.level)[0] || (cfg.level === 9 && l === 8)); });
}
async function refreshContinue() {
  try { const r = await api('state'); $('#m-continue').hidden = !(r.state && !r.state.gameOver); } catch (e) { $('#m-continue').hidden = true; }
}

/* ---------- keyboard ---------- */
document.addEventListener('keydown', e => {
  if ((e.key === '?' || (e.key === '/' && e.shiftKey)) && $('#modal').hidden && !/INPUT|TEXTAREA/.test(e.target.tagName)) { shortcutsModal(); return; }
  if (!$('#tour').hidden && e.key === 'Escape') { $('#t-skip') && $('#t-skip').click(); return; }
  if (!$('#modal').hidden || kitOpen || e.ctrlKey || e.metaKey || e.altKey || !$('#game').classList.contains('on')) return;
  if (/INPUT|TEXTAREA/.test(e.target.tagName) || e.target.closest('.kslider,.ksel')) return;
  const k = e.key.toLowerCase(), click = s => { const b = $(s); if (b) { e.preventDefault(); b.click(); } };
  if (k === 'f') click('#b-fold'); else if (k === 'c') click('#b-call'); else if (k === 'r') click('#b-raise');
  else if (k === 'a') { if (G && G.legal && G.legal.canRaise && G.toAct === 0 && !busy) { e.preventDefault(); act('allin'); } }
  else if (k === ' ' || k === 'enter') click($('#b-confirm') ? '#b-confirm' : '#b-next'); else if (k === 'g') guideModal(); else if (k === 'l') logModal();
});

/* ---------- boot ---------- */
function boot() {
  $('#art').innerHTML = buildArtSVG();
  if (!settings.lang || !I18N[settings.lang]) settings.lang = 'en';   // English by default; change it in Settings
  setLang(settings.lang); applySettings();
  buildConfig(); refreshContinue();
  document.addEventListener('pointerdown', () => Sound.init(), { once: true });
  $('#m-play').onclick = () => show('config'); $('#m-continue').onclick = continueGame;
  $('#m-settings').onclick = () => settingsModal(); $('#m-howto').onclick = howtoModal; $('#m-opps').onclick = oppsModal; $('#m-stats').onclick = () => statsModal(); $('#m-about').onclick = aboutModal;
  $('#c-back').onclick = () => show('menu'); $('#c-play').onclick = startGame;
  $('#g-pause').onclick = pauseModal;
  $('#g-sound').onclick = () => { $('#g-sound').textContent = Sound.toggle() ? '🔇' : '🔊'; };
  $('#g-emote').onclick = () => $('#emotes').classList.toggle('on');
  $$('#emotes button').forEach(b => b.onclick = () => sendEmote(b.textContent));
  $('#area').addEventListener('pointerdown', () => { if (busy) skip = true; });
  document.addEventListener('click', e => { if (e.target.closest('.btn,.stake,.icon,.act,.tab,.q,.pm,.kopt,.ksel,.kseg button,.avopt')) Sound.play('click'); });
  window.addEventListener('offline', () => toast(t('errNet')));
  setTimeout(() => { const sp = $('#splash'); if (sp) { sp.classList.add('gone'); setTimeout(() => sp.remove(), 600); } }, 450);
  if ('serviceWorker' in navigator && location.protocol !== 'file:') navigator.serviceWorker.register('sw.js').catch(() => { /* optional */ });
}
boot();
