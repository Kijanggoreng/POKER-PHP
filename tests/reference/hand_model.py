"""Independent Python model of src/Poker/HandEvaluator.php, SidePots.php, StartingHand::percentile and Board::outs.

Used to cross-check the PHP algorithms (run: python3 tests/reference/hand_model.py). Exits non-zero on failure."""
import sys
import itertools, random
def straight_high(mask):
    if mask & (1<<14): mask |= 2
    for h in range(14,4,-1):
        need=0x1F<<(h-4)
        if mask&need==need: return h
    return 0
def pack(cat,ks):
    s=cat<<20
    for i in range(5): s|=((ks[i] if i<len(ks) else 0)&15)<<(16-4*i)
    return s
def kick(al,ex,n): return [r for r in al if r not in ex][:n]
def score(cards):
    rc=[0]*15; sc=[0]*4; sm=[0]*4; mask=0
    for c in cards:
        r=c%13+2; s=c//13; rc[r]+=1; sc[s]+=1; sm[s]|=1<<r; mask|=1<<r
    fs=next((s for s in range(4) if sc[s]>=5),-1)
    if fs>=0:
        h=straight_high(sm[fs])
        if h: return pack(8,[h])
    al=[];q=[];t=[];p=[]
    for r in range(14,1,-1):
        if rc[r]>0: al.append(r)
        if rc[r]==4:q.append(r)
        elif rc[r]==3:t.append(r)
        elif rc[r]==2:p.append(r)
    if q: return pack(7,[q[0]]+(kick(al,[q[0]],1) or [0]))
    if t and (len(t)>1 or p):
        sec=max(t[1] if len(t)>1 else 0, p[0] if p else 0); return pack(6,[t[0],sec])
    if fs>=0:
        top=[r for r in range(14,1,-1) if sm[fs]&(1<<r)][:5]; return pack(5,top)
    h=straight_high(mask)
    if h: return pack(4,[h])
    if t: return pack(3,[t[0]]+kick(al,[t[0]],2))
    if len(p)>=2: return pack(2,[p[0],p[1]]+kick(al,[p[0],p[1]],1))
    if len(p)==1: return pack(1,[p[0]]+kick(al,[p[0]],3))
    return pack(0,al[:5])
N=['High Card','One Pair','Two Pair','Three of a Kind','Straight','Flush','Full House','Four of a Kind','Straight Flush']
def name(s):
    c=s>>20
    return 'Royal Flush' if c==8 and (s>>16)&15==14 else N[c]
R={'2':2,'3':3,'4':4,'5':5,'6':6,'7':7,'8':8,'9':9,'T':10,'J':11,'Q':12,'K':13,'A':14}; S={'s':0,'h':1,'d':2,'c':3}
def sc(s): return score([S[t[1]]*13+R[t[0]]-2 for t in s.split()])
fail=0
def chk(ok,m):
    global fail
    if not ok: fail+=1; print('FAIL',m)
for h,n in [('As Ks Qs Js Ts 2d 3c','Royal Flush'),('9s 8s 7s 6s 5s Ad Ac','Straight Flush'),('As 2s 3s 4s 5s Kd Kc','Straight Flush'),
 ('9s 9h 9d 9c 2s 3d 4c','Four of a Kind'),('9s 9h 9d 4c 4s 3d 2c','Full House'),('9s 9h 9d 4c 4s 4d 2c','Full House'),
 ('As 9s 7s 4s 2s Kd Kc','Flush'),('As 2d 3c 4h 5s Kd 9c','Straight'),('9s 9h 9d 4c 5s Kd 2c','Three of a Kind'),
 ('9s 9h 4d 4c 5s Kd 2c','Two Pair'),('9s 9h 4d 3c 5s Kd 2c','One Pair'),('As Th 4d 3c 8s Kd 2c','High Card')]:
    chk(name(sc(h))==n,h+' '+n)
o=['2s 3d 5c 7h 9s Jd Kc','9s 9h 4d 3c 5s Kd 2c','9s 9h 4d 4c 5s Kd 2c','9s 9h 9d 4c 5s Kd 2c','5s 6d 7c 8h 9s Kd Ac','As 9s 7s 4s 2s Kd Kc','9s 9h 9d 4c 4s 3d 2c','9s 9h 9d 9c 2s 3d 4c','9s 8s 7s 6s 5s Ad Ac']
for i in range(1,len(o)): chk(sc(o[i])>sc(o[i-1]),'order%d'%i)
chk(sc('As Ah Kd 7c 5s 3d 2c')>sc('As Ah Qd 7c 5s 3d 2c'),'kick')
chk(sc('As Ks Qd Jc 9s 3d 2c')>sc('As Ks Qd Jc 8s 3d 2c'),'5th kick')
chk(sc('As Ah Kd Kc Qs 3d 2c')==sc('As Ah Kd Kc Qd 3s 2h'),'tie')
chk(sc('Ad 2s 3c 4h 5s 9d Kc')<sc('2s 3c 4h 5s 6d 9d Kc'),'wheel<six')
# cross-check vs brute-force 5-card best-of-7 consistency on random hands
for _ in range(20000):
    cs=random.sample(range(52),7)
    best=max(score(list(x)) for x in itertools.combinations(cs,5))
    if best!=score(cs): fail+=1; print('7v5 mismatch',cs); break
def pots(tot,fold):
    lv=sorted({t for s,t in tot.items() if not fold.get(s) and t>0}); prev=0; out=[]
    for L in lv:
        amt=sum(max(0,min(t,L)-prev) for t in tot.values()); el=[s for s,t in tot.items() if not fold.get(s) and t>=L]
        if amt>0: out.append((amt,el))
        prev=L
    return out
chk(pots({0:100,1:300,2:300,3:50},{3:True})==[(350,[0,1,2]),(400,[1,2])],'pots1')
p=pots({0:50,1:200,2:500},{}); chk(sum(a for a,_ in p)==750 and len(p)==3 and p[2][1]==[2],'pots2')
print('python port: FAILS =',fail)

# ---- percentile / board / outs port checks
def chen(a,b):
    ra,rb=a%13+2,b%13+2; hi,lo=max(ra,rb),min(ra,rb); su=a//13==b//13
    pts=lambda r:{14:10.0,13:8.0,12:7.0,11:6.0}.get(r,r/2)
    c=pts(hi)
    if hi==lo: c=max(5.0,c*2)
    else:
        if su:c+=2
        g=hi-lo-1; c-= 1 if g==1 else 2 if g==2 else 4 if g==3 else 5 if g>=4 else 0
        if g<=1 and hi<12:c+=1
    return max(0,min(1,(c+1)/21))
T=[]
for h in range(14,1,-1):
    for l in range(h,1,-1):
        if h==l:T.append((chen(h-2,13+h-2),6))
        else:T.append((chen(h-2,l-2),4));T.append((chen(h-2,13+l-2),12))
def pctile(a,b):
    s=chen(a,b);bt=sum(w for x,w in T if x>s+1e-9);eq=sum(w for x,w in T if abs(x-s)<=1e-9);return (bt+eq/2)/1326
cc=lambda s:[S[t[1]]*13+R[t[0]]-2 for t in s.split()]
print('total weight',sum(w for _,w in T))
print('AA',round(pctile(*cc('As Ah')),4),'KK',round(pctile(*cc('Ks Kh')),4),'AKs',round(pctile(*cc('As Ks')),4),'72o',round(pctile(*cc('7s 2h')),3),'T9s',round(pctile(*cc('Ts 9s')),3),'A5s',round(pctile(*cc('As 5s')),3))
chk(pctile(*cc('As Ah'))<0.01 and pctile(*cc('7s 2h'))>0.9 and pctile(*cc('Ks Qs'))<pctile(*cc('Kh Qd')),'percentile sanity')
def outs(hole,board):
    cur=score(hole+board)>>20; known=set(hole+board); fo=so=0
    for c in range(52):
        if c in known: continue
        c2=score(hole+board+[c])>>20
        if cur<5 and c2 in(5,8): fo+=1
        if cur<4 and c2==4: so+=1
    return fo,so
print('flush draw outs',outs(cc('As Ks'),cc('2s 7s 9d')),'OESD',outs(cc('9s 8h'),cc('7d 6c Kd')),'gutshot',outs(cc('9s 8h'),cc('Td 6c Kd')))
chk(outs(cc('As Ks'),cc('2s 7s 9d'))[0]==9 and outs(cc('9s 8h'),cc('7d 6c Kd'))[1]==8,'outs counts')
print('FAILS',fail)
if __name__ == '__main__':
    sys.exit(1 if fail else 0)
