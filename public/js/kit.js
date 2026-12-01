'use strict';
/* Custom-built form controls (no native select / range / checkbox): dropdown, slider, switch, segmented control. */
let kitOpen = null;
function kitClose() { if (kitOpen) { kitOpen.pop.remove(); kitOpen.btn.setAttribute('aria-expanded', 'false'); kitOpen.btn.focus(); kitOpen = null; } }
document.addEventListener('pointerdown', e => { if (kitOpen && !e.target.closest('.kpop') && !e.target.closest('.ksel')) kitClose(); }, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape' && kitOpen) { e.stopPropagation(); kitClose(); } }, true);

/** Dropdown. options: [{v,label,icon?}] */
function kSelect({ options, value, onChange, label = '', compact = false, up = false }) {
  const btn = el('button', 'ksel' + (compact ? ' compact' : ''));
  btn.type = 'button'; btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false'); if (label) btn.setAttribute('aria-label', label);
  let cur = value;
  const paint = () => { const o = options.find(x => String(x.v) === String(cur)) || options[0]; btn.innerHTML = `<span class="kv">${o.icon ? `<i>${o.icon}</i>` : ''}<span>${o.label}</span></span><b class="kch">▾</b>`; };
  paint();
  const choose = v => { cur = v; paint(); kitClose(); if (onChange) onChange(v); };
  btn.onclick = () => {
    if (kitOpen && kitOpen.btn === btn) { kitClose(); return; }
    kitClose();
    const pop = el('div', 'kpop'); pop.setAttribute('role', 'listbox'); pop.dir = document.documentElement.dir;
    options.forEach(o => {
      const b = el('button', 'kopt' + (String(o.v) === String(cur) ? ' on' : ''), `${o.icon ? `<i>${o.icon}</i>` : ''}<span>${o.label}</span>`);
      b.type = 'button'; b.setAttribute('role', 'option'); b.setAttribute('aria-selected', String(o.v) === String(cur)); b.onclick = () => choose(o.v); pop.append(b);
    });
    $('#kit-layer').append(pop);
    const r = btn.getBoundingClientRect(), vw = innerWidth, vh = innerHeight, w = Math.max(r.width, 190);
    pop.style.minWidth = w + 'px'; pop.style.left = Math.max(6, Math.min(vw - w - 6, r.left)) + 'px';
    const below = vh - r.bottom - 8, above = r.top - 8, flip = up || (below < 200 && above > below);
    pop.style.maxHeight = Math.min(300, flip ? above : below) + 'px';
    if (flip) pop.style.bottom = (vh - r.top + 4) + 'px'; else pop.style.top = (r.bottom + 4) + 'px';
    kitOpen = { pop, btn }; btn.setAttribute('aria-expanded', 'true');
    const items = [...pop.children], on = items.findIndex(x => x.classList.contains('on'));
    (items[on >= 0 ? on : 0]).focus(); (items[on >= 0 ? on : 0]).scrollIntoView({ block: 'nearest' });
    pop.onkeydown = e => {
      const i = items.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); items[Math.min(items.length - 1, i + 1)].focus(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); items[Math.max(0, i - 1)].focus(); }
      else if (e.key === 'Home') { e.preventDefault(); items[0].focus(); } else if (e.key === 'End') { e.preventDefault(); items[items.length - 1].focus(); }
    };
  };
  btn.set = v => { cur = v; paint(); };
  return btn;
}

/** Slider with pointer drag + keyboard. Always laid out left-to-right. */
function kSlider({ min = 0, max = 1, step = 0.05, value = 0, onInput, fmt, ticks = false, label = '' }) {
  const root = el('div', 'kslider', '<div class="kt"><div class="kf"></div><div class="kh"></div></div>');
  root.dir = 'ltr'; root.tabIndex = 0; root.setAttribute('role', 'slider'); if (label) root.setAttribute('aria-label', label);
  const kt = $('.kt', root), kf = $('.kf', root), kh = $('.kh', root);
  let v = value, drag = false;
  const clamp = x => Math.max(min, Math.min(max, +(Math.round((x - min) / step) * step + min).toFixed(4)));
  const render = () => {
    const q = max > min ? (v - min) / (max - min) : 0;
    kf.style.width = q * 100 + '%'; kh.style.left = q * 100 + '%';
    root.setAttribute('aria-valuemin', min); root.setAttribute('aria-valuemax', max); root.setAttribute('aria-valuenow', v); root.setAttribute('aria-valuetext', fmt ? fmt(v) : String(v));
    root.classList.toggle('off', max <= min);
  };
  const set = (x, fire) => { const n = clamp(x); if (n !== v) { v = n; render(); if (fire && onInput) onInput(v); } };
  const fromEvent = e => { const r = kt.getBoundingClientRect(); set(min + Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)) * (max - min), true); };
  root.addEventListener('pointerdown', e => { if (max <= min) return; drag = true; try { root.setPointerCapture(e.pointerId); } catch (x) { /* ignore */ } fromEvent(e); root.focus(); });
  root.addEventListener('pointermove', e => { if (drag) fromEvent(e); });
  root.addEventListener('pointerup', () => { drag = false; }); root.addEventListener('pointercancel', () => { drag = false; });
  root.addEventListener('keydown', e => {
    const big = Math.max(step, (max - min) / 10);
    const m = { ArrowRight: step, ArrowUp: step, ArrowLeft: -step, ArrowDown: -step, PageUp: big, PageDown: -big }[e.key];
    if (m !== undefined) { e.preventDefault(); set(v + m, true); } else if (e.key === 'Home') { e.preventDefault(); set(min, true); } else if (e.key === 'End') { e.preventDefault(); set(max, true); }
  });
  if (ticks) { const tk = el('div', 'kticks'); for (let i = min; i <= max; i += step) tk.append(el('i', '', String(i))); root.append(tk); }
  root.set = (x, fire) => set(x, fire); root.get = () => v;
  root.setRange = (a, b, x) => { min = a; max = b; v = clamp(x === undefined ? v : x); render(); };
  render();
  return root;
}

/** Toggle switch. */
function kSwitch(checked, onChange, label = '') {
  const b = el('button', 'kswitch' + (checked ? ' on' : ''), '<span class="knob"></span>');
  b.type = 'button'; b.setAttribute('role', 'switch'); b.setAttribute('aria-checked', !!checked); if (label) b.setAttribute('aria-label', label);
  let v = !!checked;
  b.onclick = () => { v = !v; b.classList.toggle('on', v); b.setAttribute('aria-checked', v); if (onChange) onChange(v); };
  b.set = x => { v = !!x; b.classList.toggle('on', v); b.setAttribute('aria-checked', v); };
  return b;
}

/** Segmented control. options: [{v,label}] */
function kSeg({ options, value, onChange }) {
  const root = el('div', 'kseg'); root.setAttribute('role', 'radiogroup');
  const paint = v => $$('button', root).forEach(b => { const on = b.dataset.v === String(v); b.classList.toggle('on', on); b.setAttribute('aria-checked', on); });
  options.forEach(o => { const b = el('button', '', o.label); b.type = 'button'; b.dataset.v = String(o.v); b.setAttribute('role', 'radio'); b.onclick = () => { paint(o.v); if (onChange) onChange(o.v); }; root.append(b); });
  paint(value); root.set = paint;
  return root;
}

/** Labelled settings row. */
function kRow(label, control, help) {
  const r = el('div', 'krow', `<div class="kl"><span>${label}</span>${help ? `<small>${help}</small>` : ''}</div>`);
  r.append(control); return r;
}
