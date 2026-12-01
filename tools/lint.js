#!/usr/bin/env node
'use strict';
// Syntax-checks every JavaScript file (node --check) and every PHP file (php -l, skipped when PHP is not installed).
const { execFileSync, spawnSync } = require('child_process');
const fs = require('fs'), path = require('path');
const root = path.join(__dirname, '..');
const walk = (d, out = []) => { for (const e of fs.readdirSync(d, { withFileTypes: true })) { if (['.git', 'node_modules', 'vendor'].includes(e.name)) continue; const p = path.join(d, e.name); e.isDirectory() ? walk(p, out) : out.push(p); } return out; };
const files = walk(root); let bad = 0, js = 0, php = 0;
for (const f of files.filter(f => /\.(js|mjs)$/.test(f))) { js++; try { execFileSync(process.execPath, ['--check', f], { stdio: 'pipe' }); } catch (e) { bad++; console.log('JS syntax error in', path.relative(root, f), '\n', String(e.stderr).split('\n').slice(0, 4).join('\n')); } }
const hasPhp = spawnSync('php', ['-v']).status === 0;
if (hasPhp) for (const f of files.filter(f => f.endsWith('.php'))) { php++; const r = spawnSync('php', ['-l', f]); if (r.status !== 0) { bad++; console.log(String(r.stdout) + String(r.stderr)); } }
else console.log('php not found: PHP lint skipped');
console.log(bad ? `${bad} lint errors` : `LINT OK (${js} JS files${hasPhp ? `, ${php} PHP files` : ''})`);
process.exit(bad ? 1 : 0);
