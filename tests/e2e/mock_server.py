#!/usr/bin/env python3
"""PHP-free backend simulator for frontend development and browser tests.

Serves the static game files, renders main.php's HTML template and implements the same JSON API
(?api=new|state|action|next|coach|profile|quit|health) with a small Python poker engine that emits the same
event stream as src/Game/Game.php. Bots here are simple heuristics: this tests the UI, not the PHP AI.

    python3 tests/e2e/mock_server.py [port]
"""
import json, os, random, re, sys, threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))

# ---------------------------------------------------------------- hand evaluation (mirror of HandEvaluator.php)
def straight_high(mask):
    if mask & (1 << 14): mask |= 2
    for h in range(14, 4, -1):
        need = 0x1F << (h - 4)
        if mask & need == need: return h
    return 0
def pack(cat, ks):
    s = cat << 20
    for i in range(5): s |= ((ks[i] if i < len(ks) else 0) & 15) << (16 - 4 * i)
    return s
def kick(al, ex, n): return [r for r in al if r not in ex][:n]
def score(cards):
    rc = [0] * 15; sc = [0] * 4; sm = [0] * 4; mask = 0
    for c in cards:
        r = c % 13 + 2; s = c // 13; rc[r] += 1; sc[s] += 1; sm[s] |= 1 << r; mask |= 1 << r
    fs = next((s for s in range(4) if sc[s] >= 5), -1)
    if fs >= 0:
        h = straight_high(sm[fs])
        if h: return pack(8, [h])
    al = []; q = []; t = []; p = []
    for r in range(14, 1, -1):
        if rc[r] > 0: al.append(r)
        if rc[r] == 4: q.append(r)
        elif rc[r] == 3: t.append(r)
        elif rc[r] == 2: p.append(r)
    if q: return pack(7, [q[0]] + (kick(al, [q[0]], 1) or [0]))
    if t and (len(t) > 1 or p): return pack(6, [t[0], max(t[1] if len(t) > 1 else 0, p[0] if p else 0)])
    if fs >= 0: return pack(5, [r for r in range(14, 1, -1) if sm[fs] & (1 << r)][:5])
    h = straight_high(mask)
    if h: return pack(4, [h])
    if t: return pack(3, [t[0]] + kick(al, [t[0]], 2))
    if len(p) >= 2: return pack(2, [p[0], p[1]] + kick(al, [p[0], p[1]], 1))
    if len(p) == 1: return pack(1, [p[0]] + kick(al, [p[0]], 3))
    return pack(0, al[:5])
def desc_data(sc):
    c = sc >> 20; k = [(sc >> 16) & 15, (sc >> 12) & 15]
    if c == 8 and k[0] == 14: c = 9
    return {'c': c, 'k': k}
def best_five(cards):
    import itertools
    return list(max(itertools.combinations(cards, 5), key=lambda x: score(list(x)))) if len(cards) > 5 else list(cards)

def side_pots(totals, folded):
    lv = sorted({t for s, t in totals.items() if not folded.get(s) and t > 0}); prev = 0; out = []
    for L in lv:
        amt = sum(max(0, min(t, L) - prev) for t in totals.values())
        el = [s for s, t in totals.items() if not folded.get(s) and t >= L]
        if amt > 0: out.append({'amount': amt, 'eligible': el})
        prev = L
    return out

# ---------------------------------------------------------------- characters (parsed from Profiles.php so there is one source of truth)
def load_profiles():
    src = open(os.path.join(ROOT, 'src/AI/Profiles.php'), encoding='utf-8').read()
    out = []
    for m in re.finditer(r"'(\w+)' => \['name' => '([^']*)', 'title' => '([^']*)', 'avatar' => '([^']*)', 'color' => '([^']*)', 'pitch' => ([\d.]+), 'rate' => ([\d.]+),", src):
        k, name, title, av, col, pitch, rate = m.groups()
        tail = src[m.end():m.end() + 900]
        st = re.search(r"'style' => '((?:[^'\\]|\\.)*)', 'desc' => '((?:[^'\\]|\\.)*)'", tail)
        out.append({'key': k, 'name': name, 'title': title, 'avatar': av, 'color': col, 'style': st.group(1).replace("\\'", "'") if st else '',
                    'desc': st.group(2).replace("\\'", "'") if st else '', 'pitch': float(pitch), 'rate': float(rate)})
    return out
PROFILES = load_profiles()
PCFG = open(os.path.join(ROOT, 'config/game.php'), encoding='utf-8').read()
AVATARS = re.findall(r"'([^']+)'", re.search(r"'avatars' => \[(.*?)\]", PCFG, re.S).group(1))
STAKES = [dict(id=m[0], name=m[1], sb=int(m[2]), bb=int(m[3]), blurb=m[4]) for m in re.findall(r"\['id' => '(\w+)',\s*'name' => '([^']*)',\s*'sb' => (\d+),\s*'bb' => (\d+),\s*'blurb' => '([^']*)'", PCFG)]
VERSION = re.search(r"'version' => '([^']+)'", PCFG).group(1)

# ---------------------------------------------------------------- engine
class Mock:
    STEPS = [1, 2, 3, 4, 6, 8, 12, 16]
    def __init__(self, sb, bb, level, opps, blind_every, coach, name, avatar):
        self.base = (sb, bb); self.sb, self.bb, self.level = sb, bb, level; self.blind_every = blind_every; self.coach_on = coach
        self.blind_idx = 0; self.hand_no = 0; self.dealer = -1; self.events = []; self.results = {}; self.placement = 0
        used = []; self.P = []
        self.P.append(self._pl(0, None, name or 'You', avatar or '😎', '#d4af37', level))
        for i, o in enumerate(opps):
            key = o.get('char', 'random')
            if key == 'random' or not any(p['key'] == key for p in PROFILES):
                free = [p['key'] for p in PROFILES if p['key'] not in used] or [p['key'] for p in PROFILES]; key = random.choice(free)
            used.append(key); pr = next(p for p in PROFILES if p['key'] == key)
            self.P.append(self._pl(i + 1, pr, pr['name'], pr['avatar'], pr['color'], o.get('level') or level))
        for p in self.P:
            if not p['human'] and p['level'] >= 10: p.update(name='Unit-%02d' % p['seat'], title='The Machine', avatar='🤖', color='#7f8c9b', key='robot', style='Calculating', desc='')
        cnt = {}
        for p in self.P:
            if p['key']: cnt[p['key']] = cnt.get(p['key'], 0) + 1
        seen = {}
        for p in self.P:
            if p['key'] and cnt[p['key']] > 1: seen[p['key']] = seen.get(p['key'], 0) + 1; p['name'] += ' %d' % seen[p['key']]
        self.over = True; self.game_over = False; self.street = 0; self.board = []; self.cur = 0; self.minr = 0; self.to = -1; self.revealed = []; self.hist = []
    def _pl(self, seat, pr, name, av, col, lvl):
        return dict(seat=seat, key=pr['key'] if pr else '', name=name, title=pr['title'] if pr else 'Player', avatar=av, color=col, style=pr['style'] if pr else '', desc=pr['desc'] if pr else '',
                    human=pr is None, level=lvl, chips=1000, hole=[], bet=0, total=0, folded=False, allIn=False, out=False, acted=False, act='', st=dict(hands=0, vpip=0, pfr=0, bets=0, calls=0))
    # -- helpers
    def live(self): return [p['seat'] for p in self.P if not p['out'] and not p['folded']]
    def n(self): return len(self.P)
    def pot(self): return sum(p['total'] for p in self.P)
    def snap(self):
        b = sum(p['bet'] for p in self.P)
        return dict(chips=[p['chips'] for p in self.P], bets=[p['bet'] for p in self.P], folded=[p['folded'] for p in self.P], allIn=[p['allIn'] for p in self.P],
                    out=[p['out'] for p in self.P], acts=[p['act'] for p in self.P], pot=self.pot() - b, dealer=self.dealer, turn=self.to)
    def ev(self, t, **d): d['t'] = t; d['snap'] = self.snap(); self.events.append(d)
    def nxt_in(self, f):
        for i in range(1, self.n() + 1):
            x = (f + i + self.n()) % self.n()
            if not self.P[x]['out']: return x
    def nxt_act(self, f):
        for i in range(1, self.n() + 1):
            x = (f + i) % self.n(); p = self.P[x]
            if not p['out'] and not p['folded'] and not p['allIn'] and (not p['acted'] or p['bet'] < self.cur): return x
        return -1
    def can_act(self): return sum(1 for p in self.P if not p['out'] and not p['folded'] and not p['allIn'])
    def put(self, x, a):
        a = min(a, self.P[x]['chips']); p = self.P[x]; p['chips'] -= a; p['bet'] += a; p['total'] += a
        if p['chips'] == 0: p['allIn'] = True
    def legal(self, x):
        p = self.P[x]; tc = max(0, self.cur - p['bet']); mx = p['bet'] + p['chips']
        return dict(canFold=tc > 0, canCheck=tc == 0, toCall=tc, call=min(tc, p['chips']), canRaise=(not p['acted']) and mx > self.cur,
                    raiseMin=min(self.cur + self.minr, mx), raiseMax=mx, isBet=self.cur == 0)
    # -- flow
    def start(self):
        self.events = []; self.results = {}; self.revealed = []; self.hist = []
        for p in self.P:
            if p['chips'] <= 0: p['out'] = True
        if sum(1 for p in self.P if not p['out']) < 2 or self.P[0]['out']:
            self.game_over = True; self.over = True; return []
        blind_up = False
        if self.blind_every > 0:
            idx = min(7, self.hand_no // self.blind_every); blind_up = idx > self.blind_idx; self.blind_idx = idx
            self.sb, self.bb = self.base[0] * self.STEPS[idx], self.base[1] * self.STEPS[idx]
        self.hand_no += 1; self.over = False; self.street = 0; self.board = []; self.cur = 0
        for p in self.P:
            p.update(hole=[], bet=0, total=0, folded=p['out'], allIn=False, acted=False, act='')
            if not p['out']: p['st']['hands'] += 1
        ing = [p['seat'] for p in self.P if not p['out']]
        self.dealer = self.nxt_in(-1 if self.dealer < 0 else self.dealer)
        if len(ing) == 2: self.sbs = self.dealer; self.bbs = self.nxt_in(self.dealer)
        else: self.sbs = self.nxt_in(self.dealer); self.bbs = self.nxt_in(self.sbs)
        self.deck = list(range(52)); random.shuffle(self.deck)
        order = [(self.sbs + i) % self.n() for i in range(self.n()) if not self.P[(self.sbs + i) % self.n()]['out']]
        for _ in range(2):
            for x in order: self.P[x]['hole'].append(self.deck.pop())
        self.ev('hand', handNo=self.hand_no, dealer=self.dealer, sb=self.sbs, bb=self.bbs, sbAmt=self.sb, bbAmt=self.bb, blindUp=blind_up, order=order, hole=self.P[0]['hole'])
        for seat, amt, tag in ((self.sbs, self.sb, 'SB'), (self.bbs, self.bb, 'BB')):
            self.put(seat, amt); self.P[seat]['act'] = '%s %d' % (tag, self.P[seat]['bet']); self.ev('blind', seat=seat, label=self.P[seat]['act'])
        self.cur = self.bb; self.minr = self.bb; self.to = self.nxt_act(self.bbs)
        if self.to < 0: self.end_street()
        self.run_bots(); return self.take()
    def take(self): e = self.events; self.events = []; return e
    def human_act(self, typ, amount=0):
        self.events = []; self.act(0, typ, amount); self.run_bots(); return self.take()
    def run_bots(self):
        g = 0
        while not self.over and self.to >= 0 and not self.P[self.to]['human']:
            g += 1; assert g < 800
            x = self.to; typ, amt, tag = self.decide(x); self.act(x, typ, amt, tag)
    def decide(self, x):
        L = self.legal(x); p = self.P[x]; sc = score(p['hole'] + self.board) if self.board else 0
        cat = sc >> 20; from_pair = p['hole'][0] % 13 == p['hole'][1] % 13; strong = cat >= 2 or (not self.board and (from_pair or max(h % 13 for h in p['hole']) >= 10))
        r = random.random()
        if L['canCheck']:
            if L['canRaise'] and strong and r < 0.5: return 'raise', min(L['raiseMax'], max(L['raiseMin'], self.cur + self.bb * 2 + int(self.pot() * random.choice([0.5, 0.75]))) // 5 * 5 or L['raiseMin']), 'value'
            return 'check', 0, 'check'
        if L['canRaise'] and strong and r < 0.25: return 'raise', max(L['raiseMin'], min(L['raiseMax'], self.cur * 3)), 'value'
        if L['toCall'] > 0.3 * p['chips'] and not strong and r < 0.6: return 'fold', 0, 'fold'
        if r < 0.15 and not strong: return 'fold', 0, 'fold'
        return 'call', 0, 'call'
    def mood(self, tag, x):
        if self.P[x]['human']: return 'neutral'
        if random.random() < 0.12 + 0.07 * (self.P[x]['level'] - 1): return 'neutral'
        return {'value': 'confident', 'bluff': 'nervous', 'fold': 'nervous'}.get(tag, 'neutral')
    def act(self, x, typ, amount=0, tag=''):
        if self.over or x != self.to: raise ValueError('not_turn')
        L = self.legal(x); p = self.P[x]
        if typ == 'allin':
            if L['canRaise']: typ, amount = 'raise', L['raiseMax']
            elif L['call'] > 0: typ = 'call'
            else: raise ValueError('nothing_allin')
        if typ == 'fold':
            if not L['canFold']: raise ValueError('cant_fold')
            p['folded'] = True; label = 'FOLD'
        elif typ == 'check':
            if not L['canCheck']: raise ValueError('cant_check')
            label = 'CHECK'
        elif typ == 'call':
            if L['call'] <= 0: raise ValueError('nothing_call')
            self.put(x, L['call']); p['st']['calls'] += 1; label = ('ALL-IN %d' if p['allIn'] else 'CALL %d') % p['bet']
        elif typ == 'raise':
            if not L['canRaise']: raise ValueError('cant_raise')
            if amount > L['raiseMax'] or amount <= self.cur: raise ValueError('bad_raise')
            if amount < L['raiseMin'] and amount != L['raiseMax']: raise ValueError('raise_min')
            self.put(x, amount - p['bet']); size = amount - self.cur
            if size >= self.minr:
                self.minr = size
                for i, q in enumerate(self.P):
                    if i != x and not q['out'] and not q['folded'] and not q['allIn']: q['acted'] = False
            self.cur = amount; label = ('ALL-IN %d' % amount) if p['allIn'] else (('BET ' if L['isBet'] else 'RAISE ') + str(amount)); p['st']['bets'] += 1
        else: raise ValueError('bad_action')
        p['acted'] = True; p['act'] = label; self.hist.append((x, typ, self.street))
        self.ev('action', seat=x, type=typ, label=label, mood=self.mood(tag, x), allIn=p['allIn'])
        if len(self.live()) == 1:
            w = self.live()[0]; g = [0] * self.n(); g[w] = self.pot(); self.finish(g, [dict(amount=self.pot(), winners=[w], hand=None, desc=None)], True); return
        nx = self.nxt_act(self.to)
        if nx >= 0: self.to = nx
        else: self.end_street()
    def end_street(self):
        self.to = -1
        while True:
            if self.street >= 3: self.showdown(); return
            self.street += 1
            for p in self.P:
                p['bet'] = 0; p['acted'] = False
                if not p['folded']: p['act'] = ''
            self.cur = 0; self.minr = self.bb; self.deck.pop()
            new = [self.deck.pop() for _ in range(3 if self.street == 1 else 1)]; self.board += new
            self.ev('street', street=self.street, cards=new)
            if self.can_act() >= 2: self.to = self.nxt_act(self.dealer); return
    def showdown(self):
        self.street = 4; live = self.live(); sc = {x: score(self.P[x]['hole'] + self.board) for x in live}
        descs = {x: desc_data(sc[x]) for x in live}
        self.revealed = live
        self.ev('showdown', reveal={x: self.P[x]['hole'] for x in live}, hands={x: descs[x]['c'] for x in live}, descs=descs, best={x: best_five(self.P[x]['hole'] + self.board) for x in live})
        tot = {p['seat']: p['total'] for p in self.P}; fold = {p['seat']: p['folded'] for p in self.P}; g = [0] * self.n(); pots = []
        for pot in side_pots(tot, fold):
            el = [e for e in pot['eligible'] if e in sc]
            if not el: continue
            top = max(sc[e] for e in el); w = [e for e in el if sc[e] == top]; w.sort(key=lambda a: (a - self.dealer + self.n() - 1) % self.n())
            sh, rem = divmod(pot['amount'], len(w))
            for i, x in enumerate(w): g[x] += sh + (1 if i < rem else 0)
            pots.append(dict(amount=pot['amount'], winners=w, hand=descs[w[0]]['c'], desc=descs[w[0]]))
        self.finish(g, pots, False)
    def review(self, gains, by_fold, pots):
        me = self.P[0]
        if not me['hole']: return []
        if me['folded'] and random.random() < 0.7:
            w = pots[0]['winners'][0]
            return [dict(kind='good', key='good', p=dict(n=self.P[w]['name'], m=desc_data(score(me['hole'] + self.board)) if len(self.board) >= 3 else dict(c=0, k=[14, 0]), t=pots[0]['desc'] or dict(c=1, k=[10, 0])))]
        if gains[0] > 0 and by_fold: return [dict(kind='bluff', key='bluff', p=dict(n=self.P[random.randint(1, self.n() - 1)]['name'], m=dict(c=0, k=[12, 0]), t=dict(c=1, k=[9, 0])))]
        return []
    def finish(self, gains, pots, by_fold):
        rev = self.review(gains, by_fold, pots); net = []
        for i, p in enumerate(self.P):
            net.append(gains[i] - p['total']); p['chips'] += gains[i]; p['bet'] = 0; p['total'] = 0; p['act'] = 'FOLD' if p['folded'] else ''
        self.to = -1; self.over = True; alive = sum(1 for p in self.P if p['chips'] > 0)
        if alive < 2 or self.P[0]['chips'] <= 0:
            self.game_over = True; self.placement = 1 if self.P[0]['chips'] > 0 else alive + 1
        self.results = dict(pots=pots, gains=gains, net=net, byFold=by_fold, review=rev)
        self.ev('award', pots=pots, gains=gains, net=net, byFold=by_fold, review=rev, gameOver=self.game_over)
    # -- views
    def coach(self):
        me = self.P[0]
        if not self.coach_on or self.over or me['folded'] or not me['hole']: return None
        L = self.legal(0); pot = self.pot(); need = round(100 * L['toCall'] / (pot + L['toCall'])) if L['toCall'] > 0 else None
        eq = random.randint(25, 80)
        hand = {'d': desc_data(score(me['hole'] + self.board))} if len(self.board) >= 3 else {'pre': {'hi': max(h % 13 for h in me['hole']) + 2, 'lo': min(h % 13 for h in me['hole']) + 2, 'suited': me['hole'][0] // 13 == me['hole'][1] // 13}}
        tip = ('good' if eq >= need + 10 else 'close' if eq >= need else 'bad') if need is not None else ('strong' if eq >= 65 else 'decent' if eq >= 40 else 'weak')
        return dict(hand=hand, cat=hand['d']['c'] if 'd' in hand else 0, equity=eq, need=need, tier='playable' if 'pre' in hand else None, draw=None, outs=0, tip=tip, tp=dict(eq=eq, need=need), nOpp=max(1, len(self.live()) - 1))
    def view(self):
        pl = []
        for p in self.P:
            show = p['human'] or p['seat'] in self.revealed; h = p['st']['hands']
            pl.append(dict(seat=p['seat'], key=p['key'], name=p['name'], title=p['title'], avatar=p['avatar'], color=p['color'], style=p['style'], desc=p['desc'], human=p['human'], level=p['level'],
                           chips=p['chips'], bet=p['bet'], folded=p['folded'], allIn=p['allIn'], out=p['out'], act=p['act'], hole=p['hole'] if show else None, inHand=not p['out'] and not p['folded'],
                           stat=dict(hands=h, vpip=round((p['st']['calls'] + 3.5) / (h + 10), 2), pfr=0.12, af=round((p['st']['bets'] + 1.5) / (p['st']['calls'] + 1), 1))))
        e = self.blind_every
        return dict(handNo=self.hand_no, street=self.street, board=self.board, pot=self.pot(), dealer=self.dealer, sbSeat=getattr(self, 'sbs', -1), bbSeat=getattr(self, 'bbs', -1), toAct=self.to,
                    handOver=self.over, gameOver=self.game_over, sb=self.sb, bb=self.bb, level=self.level, players=pl, legal=self.legal(0) if self.to == 0 and not self.over else None,
                    currentBet=self.cur, results=self.results, bets=sum(p['bet'] for p in self.P), blindEvery=e, blindIdx=self.blind_idx,
                    handsToBlindUp=(e - self.hand_no % e) if e > 0 and self.blind_idx < 7 else None, coachOn=self.coach_on, coach=self.coach(), placement=self.placement, total=self.n())

# ---------------------------------------------------------------- HTTP
STATE = {'game': None}
LOCK = threading.Lock()
def render_main():
    src = open(os.path.join(ROOT, 'main.php'), encoding='utf-8').read()
    html = src[src.index('<!doctype html>'):]
    boot = json.dumps(dict(start=1000, stakes=STAKES, avatars=AVATARS, version=VERSION, profiles=PROFILES), ensure_ascii=False)
    html = html.replace("<?= htmlspecialchars($cfg['version']) ?>", VERSION).replace('<?= $v ?>', VERSION).replace('<?= $nonce ?>', 'mock').replace('<?= $boot ?>', boot)
    jsl = ''.join('<script src="public/js/%s.js?v=%s"></script>\n' % (j, VERSION) for j in ['i18n', 'lang-en', 'lang-id', 'lang-more', 'audio', 'lines', 'kit', 'art', 'game', 'ui'])
    return re.sub(r'<\?php foreach.*?<\?php endforeach; \?>', lambda m: jsl, html, flags=re.S)
MIME = {'.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.webmanifest': 'application/manifest+json', '.html': 'text/html'}
class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def send(self, code, body, ctype='application/json; charset=utf-8'):
        b = body if isinstance(body, bytes) else body.encode('utf-8')
        self.send_response(code); self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(len(b))); self.send_header('Cache-Control', 'no-store'); self.end_headers(); self.wfile.write(b)
    def do_GET(self):
        u = urlparse(self.path)
        if u.path in ('/', '/main.php'):
            if 'api' in parse_qs(u.query): return self.send(200, json.dumps({'ok': True, 'php': 'mock'}))
            return self.send(200, render_main(), 'text/html; charset=utf-8')
        f = os.path.normpath(os.path.join(ROOT, u.path.lstrip('/')))
        if f.startswith(ROOT) and os.path.isfile(f) and not re.match(r'.*/(src|config|tests|deploy)/', f + '/') :
            return self.send(200, open(f, 'rb').read(), MIME.get(os.path.splitext(f)[1], 'application/octet-stream'))
        self.send(404, 'not found', 'text/plain')
    def do_POST(self):
        name = (parse_qs(urlparse(self.path).query).get('api') or [''])[0]
        if self.headers.get('X-Poker') != '1': return self.send(403, json.dumps({'error': 'forbidden'}))
        try: data = json.loads(self.rfile.read(int(self.headers.get('Content-Length') or 0)) or b'{}')
        except Exception: data = {}
        with LOCK:
            g = STATE['game']
            try:
                if name == 'new':
                    opps = data.get('opponents') or [{'char': 'random'}] * 5
                    if not 1 <= len(opps) <= 8: raise ValueError('bad_opps')
                    g = STATE['game'] = Mock(int(data.get('sb', 10)), int(data.get('bb', 20)), int(data.get('level', 5)), opps, int(data.get('blindEvery', 0)), bool(data.get('coach')),
                                              re.sub(r'[^\w .\-]', '', str(data.get('name', '')))[:14], data.get('avatar') if data.get('avatar') in AVATARS else '')
                    out = dict(events=g.start(), state=g.view())
                elif name == 'state': out = dict(state=g.view() if g else None, events=[])
                elif name == 'next':
                    if not g or not g.over or g.game_over: raise ValueError('no_next')
                    out = dict(events=g.start(), state=g.view())
                elif name == 'action':
                    if not g: raise ValueError('no_game')
                    out = dict(events=g.human_act(str(data.get('type', '')), int(data.get('amount', 0))), state=g.view())
                elif name == 'coach':
                    if not g: raise ValueError('no_game')
                    g.coach_on = bool(data.get('on')); out = dict(state=g.view(), events=[])
                elif name == 'profile':
                    if not g: raise ValueError('no_game')
                    if data.get('avatar') in AVATARS: g.P[0]['avatar'] = data['avatar']
                    out = dict(state=g.view(), events=[])
                elif name == 'quit': STATE['game'] = None; out = {'ok': True}
                else: raise ValueError('bad_endpoint')
                self.send(200, json.dumps(out, ensure_ascii=False))
            except ValueError as e: self.send(400, json.dumps({'error': str(e)}))
def serve(port=8000):
    srv = ThreadingHTTPServer(('127.0.0.1', port), H); threading.Thread(target=srv.serve_forever, daemon=True).start(); return srv
if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 8000
    print('Mock backend on http://127.0.0.1:%d/main.php (Ctrl+C to stop)' % port)
    ThreadingHTTPServer(('127.0.0.1', port), H).serve_forever()
