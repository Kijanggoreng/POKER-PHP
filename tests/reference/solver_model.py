"""Independent Python model of src/AI/Solver.php (level-10 engine): Bayesian range tracking + EV maximisation.

It mirrors the equations of the PHP class and checks the *design* on concrete spots (nuts bet for value, air folds to a
pot-size bet from a narrowed range, medium hands call small bets, the posterior concentrates on strong hands).
Run: python3 tests/reference/solver_model.py   (exits non-zero on failure)
"""
import bisect, math, os, random, sys
sys.path.insert(0, os.path.dirname(__file__))
import io, contextlib
with contextlib.redirect_stdout(io.StringIO()):
    from hand_model import score, pctile, cc

def sig(x): return 1.0 / (1.0 + math.exp(-max(-30.0, min(30.0, x))))

def draw_bonus(a, b, bs):
    cnt = [0] * 4; mask = 0
    for c in (a, b): cnt[c // 13] += 1; mask |= 1 << (c % 13 + 2)
    hs = [a // 13, b // 13]
    for c in bs: cnt[c // 13] += 1; mask |= 1 << (c % 13 + 2)
    bonus = 0.14 if any(cnt[s] >= 4 for s in hs) else 0.0
    if mask & (1 << 14): mask |= 2
    for h in range(5, 15):
        if bin(mask & (0x1F << (h - 4))).count('1') >= 4: bonus = max(bonus, 0.10); break
    return bonus

class Spot:
    def __init__(s, hole, board, acts, opps, pot, to_call, stack, cur_bet=0, bet=0, ip=True, min_raise=20, bb=20, street=None):
        s.hole, s.board, s.acts, s.opps, s.pot, s.c, s.S, s.cur, s.bet, s.ip, s.minr, s.bb = hole, board, acts, opps, pot, to_call, stack, cur_bet, bet, ip, min_raise, bb
        s.street = street if street is not None else {3: 1, 4: 2, 5: 3}[len(board)]
        s.raise_max = bet + stack; s.can_raise = s.raise_max > cur_bet

def analyse(sp, sims=700):
    dead = set(sp.hole + sp.board); cards = [c for c in range(52) if c not in dead]
    combos = [(cards[i], cards[j]) for i in range(len(cards)) for j in range(i + 1, len(cards))]; C = len(combos)
    lens = {1: 3, 2: 4, 3: 5}; hsb = {}; scores = {}
    for st in range(1, sp.street + 1):
        bs = sp.board[:lens[st]]; sc = [score([a, b] + bs) for a, b in combos]; srt = sorted(sc)
        h = []
        for i in range(C):
            lo = bisect.bisect_left(srt, sc[i]); hi = bisect.bisect_right(srt, sc[i])
            h.append(min(1.0, (lo + 0.5 * (hi - lo)) / C + (draw_bonus(combos[i][0], combos[i][1], bs) if st < 3 else 0.0)))
        scores[st] = sc; hsb[st] = h
    pre = [1.0 - pctile(a, b) for a, b in combos]
    W = {seat: [1.0] * C for seat, o in sp.opps.items() if not o.get('folded')}
    raises = 0
    for act in sp.acts:
        three = False
        if act['street'] == 0 and act['type'] == 'raise': three = raises >= 1; raises += 1
        if act['seat'] not in W: continue
        w = W[act['seat']]; pos = sp.opps[act['seat']]['pos']; typ = act['type']
        if act['street'] == 0:
            for i in range(C):
                s0 = pre[i]
                if typ == 'raise': l = 0.02 + 0.98 * sig((s0 - 0.90) * 30) if three else 0.03 + 0.97 * sig((s0 - max(0.35, min(0.75, 0.62 - 0.22 * pos))) * 14)
                elif typ == 'call': l = (sig((s0 - 0.45) * 14) * (1 - 0.85 * sig((s0 - 0.93) * 40)) + 0.02) if raises > 0 else (sig((s0 - 0.30) * 10) * (1 - 0.8 * sig((s0 - 0.80) * 14)) + 0.05)
                else: l = 1 - 0.9 * sig((s0 - 0.80) * 14)
                w[i] *= max(1e-6, l)
        else:
            h = hsb[act['street']]; r = min(2.0, max(0.2, act['amt'] / max(1, act['pot']))); thr = 0.50 + 0.22 * min(1.0, r) + (0.12 if act['to'] > 0 else 0.0)
            for i in range(C):
                x = h[i]
                if typ == 'raise': l = sig((x - thr) * 14) + 0.12 * sig((0.30 - x) * 12)
                elif typ == 'call': l = sig((x - 0.28) * 9) * (1 - 0.75 * sig((x - 0.92) * 30)) + 0.03
                else: l = 1 - 0.5 * sig((x - 0.78) * 12)
                w[i] *= max(1e-6, l)
    return combos, hsb, scores, W

def equity(sp, combos, scores, ws, sims):
    hero = score(sp.hole + sp.board)
    if sp.street == 3 and len(ws) == 1:
        w = next(iter(ws.values())); sc = scores[3]; tot = sum(w); win = sum(wi * (1.0 if hero > sc[i] else 0.5 if hero == sc[i] else 0.0) for i, wi in enumerate(w))
        return win / tot if tot else 0.5
    deck = [c for c in range(52) if c not in set(sp.hole + sp.board)]; share = done = 0; need = 5 - len(sp.board)
    pool = {o: (w, sum(w)) for o, w in ws.items()}
    for _ in range(sims):
        full = sp.board + random.sample(deck, need); used = set(full); ok = True; lost = False; ties = 0; hs = score(sp.hole + full)
        for o, (w, tot) in pool.items():
            for _t in range(8):
                i = random.choices(range(len(w)), weights=w)[0]; a, b = combos[i]
                if a not in used and b not in used: break
            else: ok = False; break
            used.add(a); used.add(b); os_ = score([a, b] + full)
            if os_ > hs: lost = True
            elif os_ == hs: ties += 1
        if not ok: continue
        share += 0 if lost else 1.0 / (ties + 1); done += 1
    return share / done if done else 0.5

def decide(sp, sims=600, rng_seed=1):
    random.seed(rng_seed)
    combos, hsb, scores, W = analyse(sp); eq = equity(sp, combos, scores, W, sims); hcur = hsb[sp.street]
    order = sorted(range(len(combos)), key=lambda i: -hcur[i]); P, c, S = sp.pot, sp.c, sp.S; R = 0.95 if sp.ip else 0.90
    cands = []
    if c > 0:
        cands.append((0.0, 'fold', None)); call = min(c, S); cands.append(((1.0 if call >= S else R) * eq * (P + call) - call, 'call', None))
    else: cands.append((R * eq * P, 'check', None))
    if sp.can_raise:
        base = P + c if c > 0 else max(1, P); fracs = [0.33, 0.66, 1.0, 1.5]
        if sp.S <= 2.5 * max(1, P): fracs.append(99.0)
        seen = set()
        for f in fracs:
            T = sp.raise_max if f >= 99 else int(round(sp.cur + max(sp.minr, f * base))); T = max(min(sp.cur + sp.minr, sp.raise_max), min(sp.raise_max, T))
            if T in seen: continue
            seen.add(T); a = T - sp.bet
            if a >= S: a = S; T = sp.raise_max
            b = max(1, a - c); mdf = 1.0 / (1.0 + b / max(1.0, P + c)); fold_all = 1.0; calls = {}
            for seat, w in W.items():
                fold_all *= (1.0 - mdf)
                tot = sum(w); out = [0.0] * len(w); acc = 0.0
                for i in order:
                    out[i] = w[i]; acc += w[i]
                    if acc >= mdf * tot: break
                calls[seat] = out
            eqc = equity(sp, combos, scores, calls, 250); rr = 1.0 if a >= S else R
            cands.append((fold_all * P + (1 - fold_all) * (rr * eqc * (P + a + b) - a), 'raise', T))
    best = max(cands, key=lambda x: x[0])
    return best[1], best[2], eq, cands

fails = 0
def chk(ok, msg):
    global fails
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails += 1

if __name__ == '__main__':
    opp = {1: {'pos': 0.5, 'folded': False}}
    # 1. nut flush on the river vs a checking range: bet for value
    sp = Spot(cc('Ah Kh'), cc('2h 7h 9h Jc 3d'), [dict(seat=1, type='call', street=0, amt=20, pot=30, to=20), dict(seat=1, type='call', street=1, amt=20, pot=60, to=20), dict(seat=1, type='check', street=2, amt=0, pot=100, to=0), dict(seat=1, type='check', street=3, amt=0, pot=100, to=0)], opp, pot=100, to_call=0, stack=900, cur_bet=0, bet=0)
    act, amt, eq, c = decide(sp); chk(act == 'raise' and eq > 0.8, 'nut flush facing a check: bet for value (equity %.2f, action %s %s)' % (eq, act, amt))
    # 2. ace-high facing a pot-size river bet from a narrowed range: fold
    acts = [dict(seat=1, type='raise', street=0, amt=60, pot=30, to=20), dict(seat=1, type='raise', street=1, amt=40, pot=130, to=0), dict(seat=1, type='raise', street=2, amt=100, pot=210, to=0), dict(seat=1, type='raise', street=3, amt=300, pot=410, to=0)]
    sp = Spot(cc('Ac 4d'), cc('Ks Qs 8h 7d 2c'), acts, {1: {'pos': 0.8, 'folded': False}}, pot=710, to_call=300, stack=600, cur_bet=300, bet=60, ip=False)
    act, amt, eq, c = decide(sp); chk(act == 'fold', 'ace-high vs a triple-barrel pot bet: fold (equity %.2f)' % eq)
    # 3. medium pair facing a small bet: continue
    acts = [dict(seat=1, type='call', street=0, amt=20, pot=30, to=20), dict(seat=1, type='check', street=1, amt=0, pot=60, to=0), dict(seat=1, type='raise', street=1, amt=15, pot=60, to=0)]
    sp = Spot(cc('9c 9d'), cc('Ks 5h 4d'), acts[:1] + [dict(seat=1, type='raise', street=1, amt=15, pot=60, to=0)], opp, pot=75, to_call=15, stack=900, cur_bet=15, bet=0)
    act, amt, eq, c = decide(sp); chk(act in ('call', 'raise'), 'pocket nines facing a quarter-pot flop bet: continue (equity %.2f, %s)' % (eq, act))
    # 4. the posterior concentrates on strong hands after bets
    acts = [dict(seat=1, type='raise', street=0, amt=60, pot=30, to=20), dict(seat=1, type='raise', street=1, amt=70, pot=130, to=0), dict(seat=1, type='raise', street=2, amt=150, pot=270, to=0)]
    sp = Spot(cc('Ac 4d'), cc('Ks Qs 8h 7d'), acts, opp, pot=570, to_call=0, stack=800)
    combos, hsb, scores, W = analyse(sp); w = W[1]; h = hsb[2]
    prior = sum(h) / len(h); post = sum(wi * hi for wi, hi in zip(w, h)) / sum(w)
    chk(post > prior + 0.2, 'range posterior after raise-bet-bet is much stronger than the prior (%.2f vs %.2f)' % (post, prior))
    print('FAILS', fails); sys.exit(1 if fails else 0)
