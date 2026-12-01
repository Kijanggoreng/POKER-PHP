'use strict';
// i18n integrity: key parity, placeholders, structure, and that every literal t('key') used by the UI exists.
const vm = require('vm'), fs = require('fs'), path = require('path');
const JS = path.join(__dirname, '..', '..', 'public', 'js');
const ctx = vm.createContext({ document: { documentElement: {}, body: { classList: { toggle() {} } }, querySelectorAll: () => [] } });
for (const f of ['i18n', 'lang-en', 'lang-id', 'lang-more']) vm.runInContext(fs.readFileSync(path.join(JS, f + '.js'), 'utf8'), ctx, { filename: f });
const I = vm.runInContext('I18N', ctx), LANGS = vm.runInContext('LANGS', ctx);
let fails = 0; const bad = m => { fails++; console.log('FAIL', m); };
const ph = v => typeof v === 'string' ? (v.match(/\{\w+\}/g) || []).sort().join() : '';
const en = I.en, core = Object.keys(I.es);

for (const [code] of LANGS) if (!I[code]) bad('missing language pack ' + code);
for (const k of Object.keys(en)) if (I.id[k] === undefined) bad('id is missing key ' + k);
for (const k of Object.keys(I.id)) if (en[k] === undefined) bad('id has unknown key ' + k);
for (const [code] of LANGS) {
  const p = I[code];
  if (!p._name || !['ltr', 'rtl'].includes(p._dir)) bad(code + ': _name/_dir');
  if (code !== 'en') for (const k of core) {
    if (p[k] === undefined) { bad(`${code} is missing core key ${k}`); continue; }
    if (ph(en[k]) !== ph(p[k])) bad(`${code}.${k}: placeholders differ (${ph(en[k])} vs ${ph(p[k])})`);
  }
  if (p.H && p.H.length !== 10) bad(code + ': H must have 10 hand names');
  for (const a of ['rS', 'rP']) if (p[a] && p[a].length !== 13) bad(`${code}: ${a} must have 13 ranks`);
  if (p.hd) for (let i = 0; i <= 8; i++) if (!p.hd[i]) bad(`${code}: hd[${i}] missing`);
  for (const [k, v] of Object.entries(p)) if (typeof v === 'string' && v.trim() === '' && k[0] !== '_') bad(`${code}.${k} is empty`);
}
if (I.ar._dir !== 'rtl') bad('Arabic must be rtl');
const ACH = ['first', 'w10', 'w50', 'w100', 'vet50', 'vet250', 'streak3', 'streak5', 'bluff1', 'bluff10', 'fold5', 'flush', 'house', 'quads', 'sf', 'royal', 'aces', 'worst', 'allin1', 'allin3', 'ko1', 'ko10', 'double', 'triple', 'comeback', 'champ', 'champE', 'champH', 'shark', 'solo', 'ring', 'turbo', 'emotes', 'premove', 'bigpot', 'polyglot', 'tour', 'robot'];
for (const id of ACH) for (const l of ['en', 'id']) if (!I[l].ach[id] || I[l].ach[id].length !== 2) bad(`${l}.ach.${id}`);

// every literal t('key') in the UI code must exist in English
const used = new Set();
for (const f of ['game.js', 'ui.js']) for (const m of fs.readFileSync(path.join(JS, f), 'utf8').matchAll(/\bt\('([A-Za-z0-9_]+)'\s*[,)]/g)) used.add(m[1]);
for (const k of used) if (en[k] === undefined) bad(`code uses t('${k}') but English has no such key`);
// dynamic prefixes
for (const [pre, list] of [['st_', ['micro', 'low', 'mid', 'high']], ['stD_', ['micro', 'low', 'mid', 'high']], ['tip', ['Good', 'Close', 'Baddraw', 'Bad', 'Strong', 'Decent', 'Weak']], ['t', ['Premium', 'Strong', 'Playable', 'Marginal', 'Weak']],
  ['d', ['Flush', 'Oesd', 'Gut', 'Combo']], ['r', ['Good', 'Regret', 'Split', 'Bluff', 'Free', 'Monster', 'Beat', 'Expensive']]]) for (const x of list) if (en[pre + x] === undefined) bad(`missing dynamic key ${pre}${x}`);
console.log(fails ? `${fails} i18n problems` : `I18N OK (${Object.keys(I).length} languages, ${Object.keys(en).length} English keys, ${used.size} keys used in code)`);
process.exit(fails ? 1 : 0);
