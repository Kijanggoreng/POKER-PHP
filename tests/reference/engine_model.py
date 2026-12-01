"""Independent model of the betting engine in src/Game/Game.php (turn order, min-raise, short all-ins, side pots, run-outs).

Plays thousands of random hands with 2-9 players and checks chip conservation, duplicate cards, stuck hands.
Run: python3 tests/reference/engine_model.py. Exits non-zero on failure."""
import os, random, sys
sys.path.insert(0, os.path.dirname(__file__))
from hand_model import score, pots as build_pots
class G:
    def __init__(s,sb,bb,n=6,chips=1000):
        s.sb,s.bb=sb,bb; s.n=n
        s.P=[dict(seat=i,chips=chips,hole=[],bet=0,total=0,folded=False,allIn=False,out=False,acted=False) for i in range(n)]
        s.dealer=-1; s.board=[]; s.street=0; s.cur=0; s.minr=0; s.to=-1; s.over=True
    def live(s): return [p['seat'] for p in s.P if not p['out'] and not p['folded']]
    def ingame(s): return [p['seat'] for p in s.P if not p['out']]
    def nxt_in(s,f):
        for i in range(1,s.n+1):
            x=(f+i+s.n)%s.n
            if not s.P[x]['out']: return x
    def nxt_act(s,f):
        for i in range(1,s.n+1):
            x=(f+i)%s.n; p=s.P[x]
            if not p['out'] and not p['folded'] and not p['allIn'] and (not p['acted'] or p['bet']<s.cur): return x
        return -1
    def can_act(s): return sum(1 for p in s.P if not p['out'] and not p['folded'] and not p['allIn'])
    def put(s,x,a):
        a=min(a,s.P[x]['chips']); p=s.P[x]; p['chips']-=a; p['bet']+=a; p['total']+=a
        if p['chips']==0: p['allIn']=True
    def start(s):
        for p in s.P:
            if p['chips']<=0: p['out']=True
        if len(s.ingame())<2: return False
        s.over=False; s.street=0; s.board=[]; s.cur=0
        for p in s.P: p.update(hole=[],bet=0,total=0,folded=p['out'],allIn=False,acted=False)
        s.dealer=s.nxt_in(-1 if s.dealer<0 else s.dealer)
        if len(s.ingame())==2: s.sbs=s.dealer; s.bbs=s.nxt_in(s.dealer)
        else: s.sbs=s.nxt_in(s.dealer); s.bbs=s.nxt_in(s.sbs)
        s.deck=list(range(52)); random.shuffle(s.deck)
        for r in range(2):
            for x in range(s.n):
                if not s.P[(s.sbs+x)%s.n]['out']: s.P[(s.sbs+x)%s.n]['hole'].append(s.deck.pop())
        s.put(s.sbs,s.sb); s.put(s.bbs,s.bb); s.cur=s.bb; s.minr=s.bb
        s.to=s.nxt_act(s.bbs)
        if s.to<0: s.end_street()
        return True
    def legal(s,x):
        p=s.P[x]; tc=max(0,s.cur-p['bet']); mx=p['bet']+p['chips']
        return dict(canFold=tc>0,canCheck=tc==0,toCall=tc,call=min(tc,p['chips']),canRaise=(not p['acted']) and mx>s.cur,
                    rmin=min(s.cur+s.minr,mx),rmax=mx)
    def act(s,x,t,amt=0):
        assert not s.over and x==s.to, 'not your turn'
        L=s.legal(x)
        if t=='allin':
            if L['canRaise']: t='raise'; amt=L['rmax']
            elif L['call']>0: t='call'
            else: raise ValueError
        if t=='fold': assert L['canFold']; s.P[x]['folded']=True
        elif t=='check': assert L['canCheck']
        elif t=='call': assert L['call']>0; s.put(x,L['call'])
        elif t=='raise':
            assert L['canRaise'] and s.cur<amt<=L['rmax'] and (amt>=L['rmin'] or amt==L['rmax'])
            s.put(x,amt-s.P[x]['bet']); size=amt-s.cur
            if size>=s.minr:
                s.minr=size
                for i,q in enumerate(s.P):
                    if i!=x and not q['out'] and not q['folded'] and not q['allIn']: q['acted']=False
            s.cur=amt
        s.P[x]['acted']=True
        if len(s.live())==1:
            w=s.live()[0]; g=[0]*s.n; g[w]=sum(p['total'] for p in s.P); s.finish(g); return
        n=s.nxt_act(s.to)
        if n>=0: s.to=n
        else: s.end_street()
    def end_street(s):
        s.to=-1
        while True:
            if s.street>=3: s.showdown(); return
            s.street+=1
            for p in s.P: p['bet']=0; p['acted']=False
            s.cur=0; s.minr=s.bb; s.deck.pop()
            for _ in range(3 if s.street==1 else 1): s.board.append(s.deck.pop())
            if s.can_act()>=2: s.to=s.nxt_act(s.dealer); return
    def showdown(s):
        live=s.live(); sc={x:score(s.P[x]['hole']+s.board) for x in live}
        tot={p['seat']:p['total'] for p in s.P}; fold={p['seat']:p['folded'] for p in s.P}
        g=[0]*s.n
        for amt,el in build_pots(tot,fold):
            el=[e for e in el if e in sc]; top=max(sc[e] for e in el); w=[e for e in el if sc[e]==top]
            w.sort(key=lambda a:(a-s.dealer+s.n-1)%s.n); sh,rem=divmod(amt,len(w))
            for i,x in enumerate(w): g[x]+=sh+(1 if i<rem else 0)
        s.finish(g)
    def finish(s,g):
        for i,p in enumerate(s.P): p['chips']+=g[i]; p['bet']=0; p['total']=0
        s.to=-1; s.over=True
random.seed(7); bad=0; hands=0; allin_hands=0; splits=0
for game in range(600):
    nn=random.randint(2,9); g=G(*random.choice([(5,10),(10,20),(25,50),(50,100)]),n=nn)
    for h in range(300):
        if not g.start(): break
        steps=0; sawall=False
        while not g.over:
            steps+=1; assert steps<400,'stuck'
            x=g.to; L=g.legal(x); r=random.random()
            if L['canFold'] and r<0.2: g.act(x,'fold')
            elif L['canCheck'] and r<0.5: g.act(x,'check')
            elif L['call']>0 and r<0.7: g.act(x,'call')
            elif L['canRaise'] and r<0.93: g.act(x,'raise',random.randint(L['rmin'],L['rmax']))
            elif L['canRaise']: g.act(x,'allin'); sawall=True
            elif L['call']>0: g.act(x,'call')
            else: g.act(x,'check')
        tot=sum(p['chips'] for p in g.P); hands+=1; allin_hands+=sawall
        if tot!=1000*nn: bad+=1; print('CHIPS',tot)
        cards=g.board+[c for p in g.P if not p['out'] for c in p['hole']]
        if len(cards)!=len(set(cards)): bad+=1; print('DUP')
        if any(p['chips']<0 for p in g.P): bad+=1; print('NEG')
print('hands',hands,'with-allin',allin_hands,'problems',bad)
sys.exit(1 if bad else 0)
