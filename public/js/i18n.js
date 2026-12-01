'use strict';
/* Tiny i18n engine. I18N[lang] objects live in lang-*.js; missing keys fall back to English. */
const I18N = {};
const LANGS = [['en', 'English'], ['id', 'Bahasa Indonesia'], ['es', 'Español'], ['pt', 'Português'], ['fr', 'Français'], ['de', 'Deutsch'], ['ru', 'Русский'], ['ja', '日本語'], ['zh', '简体中文'], ['ar', 'العربية']];
let LANG = 'en';
const fmtStr = (v, p) => p ? v.replace(/\{(\w+)\}/g, (m, x) => p[x] !== undefined ? p[x] : m) : v;
function tv(k) { const l = I18N[LANG]; return l && l[k] !== undefined ? l[k] : I18N.en[k]; }
function t(k, p) { const v = tv(k); if (v === undefined) return k; return typeof v === 'string' ? fmtStr(v, p) : v; }
const catName = c => tv('H')[c] || '';
function descStr(d) {
  if (!d) return '';
  if (d.c === 9) return tv('H')[9];
  const S = r => tv('rS')[r - 2], P = r => tv('rP')[r - 2];
  return fmtStr(tv('hd')[d.c], { p: P(d.k[0]), q: P(d.k[1]), s: S(d.k[0]) });
}
function handStr(h) {
  if (!h) return '';
  if (h.d) return descStr(h.d);
  const S = r => tv('rS')[r - 2], P = r => tv('rP')[r - 2], x = h.pre;
  return x.pair ? t('pPair', { p: P(x.pair) }) : t('pHand', { a: S(x.hi), b: S(x.lo), s: t(x.suited ? 'suited' : 'offsuit') });
}
function achText(id) { const a = (I18N[LANG] && I18N[LANG].ach && I18N[LANG].ach[id]) || I18N.en.ach[id]; return a; }
function setLang(l) {
  LANG = I18N[l] ? l : 'en';
  document.documentElement.lang = LANG;
  const rtl = (I18N[LANG]._dir === 'rtl');
  document.documentElement.dir = rtl ? 'rtl' : 'ltr'; document.body.classList.toggle('rtl', rtl);
  document.querySelectorAll('[data-i18n]').forEach(e => { e.textContent = t(e.dataset.i18n); });
}
