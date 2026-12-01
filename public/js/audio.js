'use strict';
/* Fully synthesised audio: jazz-lounge music, casino ambience, layered SFX, optional spoken lines. No files needed. */
const Sound = (() => {
  let ctx = null, master, sfx, mus, amb, revIn, muted = false, voice = false, timer = null, ambTimer = null, step = 0, nextT = 0;
  const vol = { master: 0.9, music: 0.35, sfx: 0.7, amb: 0.25 };
  const mtof = m => 440 * Math.pow(2, (m - 69) / 12);

  function init() {
    if (ctx) { if (ctx.state === 'suspended') ctx.resume(); return; }
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return;
    ctx = new AC();
    master = ctx.createGain();
    const comp = ctx.createDynamicsCompressor(); comp.threshold.value = -14; comp.ratio.value = 4;
    master.connect(comp); comp.connect(ctx.destination);
    sfx = ctx.createGain(); mus = ctx.createGain(); amb = ctx.createGain();
    [sfx, mus, amb].forEach(g => g.connect(master));
    // simple generated reverb
    const len = Math.floor(ctx.sampleRate * 1.8), ir = ctx.createBuffer(2, len, ctx.sampleRate);
    for (let c = 0; c < 2; c++) { const d = ir.getChannelData(c); for (let i = 0; i < len; i++) d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 2.6); }
    const conv = ctx.createConvolver(); conv.buffer = ir; revIn = ctx.createGain(); revIn.gain.value = 0.28;
    revIn.connect(conv); conv.connect(master);
    mus.connect(revIn);
    const sr = ctx.createGain(); sr.gain.value = 0.15; sfx.connect(sr); sr.connect(revIn);
    apply(); startMusic(); startAmbience();
  }
  function apply() {
    if (!ctx) return;
    master.gain.value = muted ? 0 : vol.master;
    sfx.gain.value = vol.sfx; mus.gain.value = vol.music * 0.16; amb.gain.value = vol.amb * 0.6;
  }
  function tone(f, d, type = 'sine', g = 0.2, when = 0, to = null, bus = null) {
    if (!ctx) return;
    const t = ctx.currentTime + when, o = ctx.createOscillator(), e = ctx.createGain();
    o.type = type; o.frequency.setValueAtTime(f, t);
    if (to) o.frequency.exponentialRampToValueAtTime(to, t + d);
    e.gain.setValueAtTime(0.0001, t); e.gain.exponentialRampToValueAtTime(g, t + Math.min(0.01, d / 3));
    e.gain.exponentialRampToValueAtTime(0.0001, t + d);
    o.connect(e); e.connect(bus || sfx); o.start(t); o.stop(t + d + 0.05);
  }
  function noise(d, f, q, g, when = 0, type = 'bandpass', sweep = null, bus = null) {
    if (!ctx) return;
    const t = ctx.currentTime + when, n = Math.floor(ctx.sampleRate * d), b = ctx.createBuffer(1, n, ctx.sampleRate), a = b.getChannelData(0);
    for (let i = 0; i < n; i++) a[i] = (Math.random() * 2 - 1) * (1 - i / n);
    const s = ctx.createBufferSource(), fl = ctx.createBiquadFilter(), e = ctx.createGain();
    s.buffer = b; fl.type = type; fl.frequency.setValueAtTime(f, t); fl.Q.value = q;
    if (sweep) fl.frequency.exponentialRampToValueAtTime(sweep, t + d);
    e.gain.value = g; s.connect(fl); fl.connect(e); e.connect(bus || sfx); s.start(t);
  }
  const rnd = (a, b) => a + Math.random() * (b - a);

  /* ---- effects ---- */
  const fx = {
    click() { tone(720, 0.05, 'triangle', 0.22); tone(1080, 0.04, 'sine', 0.08, 0.01); },
    hover() { tone(1400, 0.02, 'sine', 0.03); },
    pop() { tone(520, 0.07, 'sine', 0.16, 0, 900); },
    card() { noise(0.06, 2600, 0.8, 0.7); tone(140, 0.07, 'sine', 0.25); },
    flip() { noise(0.09, 5200, 0.7, 0.4); noise(0.05, 1800, 1, 0.25, 0.04); },
    shuffle() { for (let i = 0; i < 16; i++) noise(0.05, rnd(2200, 4200), 0.9, 0.3, i * 0.055); },
    chip(n = 2) { for (let i = 0; i < n; i++) { const w = i * rnd(0.04, 0.08); tone(rnd(2600, 4200), 0.03, 'square', 0.05, w); tone(rnd(1500, 2200), 0.06, 'triangle', 0.08, w + 0.01); noise(0.04, 5000, 2, 0.18, w); } },
    chips() { fx.chip(7); },
    check() { tone(190, 0.09, 'sine', 0.55); tone(170, 0.09, 'sine', 0.45, 0.12); noise(0.05, 900, 1, 0.3); },
    fold() { noise(0.28, 500, 0.7, 0.5, 0, 'bandpass', 3200); },
    raise() { fx.chip(4); tone(440, 0.12, 'triangle', 0.1, 0.05, 660); },
    allin() { noise(0.9, 300, 1.2, 0.5, 0, 'bandpass', 4200); tone(60, 0.5, 'sine', 0.8, 0.85, 35); noise(0.3, 120, 0.8, 0.7, 0.85, 'lowpass'); fx.chip(9); },
    turn() { tone(1568, 0.45, 'sine', 0.13); tone(2349, 0.4, 'sine', 0.07, 0.01); },
    deal() { tone(300, 0.04, 'square', 0.04); },
    dbtn() { tone(900, 0.03, 'square', 0.08); tone(700, 0.04, 'square', 0.06, 0.07); },
    chime() { [784, 988, 1319, 1568].forEach((f, i) => { tone(f, 0.7, 'sine', 0.13, i * 0.1); tone(f * 2, 0.5, 'sine', 0.04, i * 0.1); }); },
    blinds() { [392, 523, 659].forEach((f, i) => tone(f, 0.3, 'triangle', 0.14, i * 0.12)); tone(130, 0.4, 'sine', 0.4); },
    win() {
      [[523, 659, 784], [587, 740, 880], [659, 831, 988], [784, 988, 1175]].forEach((ch, i) => ch.forEach(f => { tone(f, 0.5, 'sawtooth', 0.045, i * 0.11); tone(f * 2, 0.45, 'sine', 0.05, i * 0.11); }));
      for (let i = 0; i < 12; i++) tone(rnd(2000, 4600), 0.08, 'sine', 0.05, 0.3 + i * 0.07);
    },
    bigwin() { fx.win(); setTimeout(fx.chips, 350); setTimeout(() => { for (let i = 0; i < 20; i++) tone(rnd(2200, 5200), 0.09, 'sine', 0.05, i * 0.06); noise(1.4, 1800, 0.4, 0.15, 0, 'bandpass', 900); }, 500); },
    lose() { [330, 311, 294, 277].forEach((f, i) => tone(f, 0.45, 'sawtooth', 0.07, i * 0.22, f * 0.94)); },
    thump() { tone(70, 0.3, 'sine', 0.7, 0, 40); },
  };

  /* ---- music: swung jazz-lounge loop (ii-V-I-VI) ---- */
  const CH = [[50, 53, 57, 60, 64], [43, 47, 53, 57, 59], [48, 52, 55, 59, 62], [45, 49, 52, 55, 58]];
  const BASS = [[38, 45, 41, 40], [31, 38, 35, 36], [36, 43, 40, 38], [33, 40, 37, 38]];
  function pluck(m, t, d, g) {
    const f = mtof(m), o = ctx.createOscillator(), o2 = ctx.createOscillator(), e = ctx.createGain();
    o.type = 'sine'; o2.type = 'triangle'; o.frequency.value = f; o2.frequency.value = f * 2;
    e.gain.setValueAtTime(0.0001, t); e.gain.exponentialRampToValueAtTime(g, t + 0.01); e.gain.exponentialRampToValueAtTime(0.0001, t + d);
    o.connect(e); o2.connect(e); e.connect(mus); o.start(t); o2.start(t); o.stop(t + d + 0.05); o2.stop(t + d + 0.05);
  }
  function stepAt(s, t) {
    const bar = Math.floor(s / 8) % 4, k = s % 8, beat = 60 / 88;
    if (k === 0 || k === 3 || k === 6) CH[bar].forEach((m, i) => pluck(m + 12, t + i * 0.012, beat * 1.4, k === 0 ? 0.16 : 0.1));
    if (k % 2 === 0) pluck(BASS[bar][k / 2], t, beat * 0.9, 0.42);
    if (k % 2 === 1) noise(0.03, 7500, 1, 0.045, t - ctx.currentTime, 'highpass', null, mus);
    if (k === 2 || k === 6) noise(0.12, 1900, 0.5, 0.12, t - ctx.currentTime, 'bandpass', null, mus);
    if (k === 0 || k === 4) tone(55, 0.12, 'sine', 0.25, t - ctx.currentTime, null, mus);
  }
  function startMusic() {
    nextT = ctx.currentTime + 0.2;
    timer = setInterval(() => {
      if (!ctx || muted || vol.music <= 0.001) { nextT = Math.max(nextT, ctx ? ctx.currentTime + 0.1 : 0); return; }
      const beat = 60 / 88;
      while (nextT < ctx.currentTime + 0.4) { stepAt(step, nextT); nextT += (step % 2 === 0 ? 2 / 3 : 1 / 3) * beat; step++; }
    }, 120);
  }
  /* ---- table sounds: sparse, soft chip clinks, card flicks and a distant glass; no continuous noise ---- */
  function startAmbience() {
    const tick = () => {
      if (ctx && !muted && vol.amb > 0.01) {
        const r = Math.random();
        if (r < 0.5) { const f = rnd(2600, 3600); tone(f, 0.05, 'sine', 0.5, 0, null, amb); tone(f * 1.5, 0.04, 'sine', 0.25, 0.03, null, amb); }
        else if (r < 0.8) noise(0.05, 3000, 1.2, 0.35, 0, 'bandpass', null, amb);
        else { tone(rnd(1800, 2400), 0.45, 'sine', 0.22, 0, null, amb); tone(rnd(2600, 3200), 0.3, 'sine', 0.1, 0.02, null, amb); }
      }
      ambTimer = setTimeout(tick, rnd(2500, 6500));
    };
    ambTimer = setTimeout(tick, 3000);
  }
  function speak(text, pitch = 1, rate = 1) {
    if (!voice || muted || !('speechSynthesis' in window)) return;
    try { const u = new SpeechSynthesisUtterance(text); u.pitch = Math.max(0.1, Math.min(2, pitch)); u.rate = Math.max(0.5, Math.min(2, rate)); u.volume = Math.min(1, vol.sfx + 0.2); speechSynthesis.cancel(); speechSynthesis.speak(u); } catch (e) { /* unsupported */ }
  }
  return {
    init, apply, speak,
    set(k, v) { vol[k] = v; apply(); },
    setVoice(v) { voice = !!v; },
    toggle() { muted = !muted; apply(); return muted; },
    isMuted: () => muted,
    play(n, a) { if (ctx && !muted && fx[n]) fx[n](a); },
  };
})();
