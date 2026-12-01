'use strict';
// Dialogue integrity: every language can produce a line for every category the game asks for.
const vm = require('vm'), fs = require('fs'), path = require('path');
const JS = path.join(__dirname, '..', '..', 'public', 'js');
const ctx = vm.createContext({ Math, console, document: { documentElement: {}, body: { classList: { toggle() {} } }, querySelectorAll: () => [] } });
for (const f of ['i18n', 'lang-en', 'lang-id', 'lang-more', 'lines']) vm.runInContext(fs.readFileSync(path.join(JS, f + '.js'), 'utf8'), ctx, { filename: f });
const LANGS = vm.runInContext('LANGS', ctx), LINES = vm.runInContext('LINES', ctx);
const CATS = ['think', 'check', 'call', 'raise', 'allin', 'fold', 'win', 'lose', 'bluffwin', 'bigwin', 'badbeat', 'streak', 'bust', 'humanAllIn', 'humanFold', 'humanWin', 'humanLose', 'emote', 'greet', 'banter', 'headsup', 'blindsUp'];
const KEYS = ['robot', 'rock', 'aggressor', 'bluffer', 'math', 'station', 'adaptive', 'maniac', 'shark', 'fox', 'hothead', 'rookie', 'professor', 'iceman', 'nana'];
let fails = 0, total = 0;
for (const [code] of LANGS) {
  vm.runInContext(`LANG='${code}'`, ctx);
  for (const k of KEYS) for (const c of CATS) for (const mood of ['nervous', 'confident', 'neutral']) {
    total++; const line = vm.runInContext(`pickLine('${k}','${c}','${mood}')`, ctx);
    if (typeof line !== 'string' || !line.trim()) { fails++; console.log(`FAIL no line: ${code}/${k}/${c}/${mood}`); }
  }
}
for (const l of ['en', 'id']) for (const k of KEYS.filter(x => x !== 'robot')) if (!LINES[l][k]) { fails++; console.log(`FAIL ${l} has no personal lines for ${k}`); }
const count = Object.values(LINES).reduce((n, L) => n + JSON.stringify(L).split('","').length, 0);
console.log(fails ? `${fails} dialogue problems` : `LINES OK (${total} lookups across ${LANGS.length} languages, ~${count} lines)`);
process.exit(fails ? 1 : 0);
