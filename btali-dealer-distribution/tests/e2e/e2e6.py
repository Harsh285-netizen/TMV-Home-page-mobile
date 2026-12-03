exec(open('e2e.py').read().split('P_FS, P_VC')[0]+"P_FS=10\n".replace('P_FS=10',''))
exec(open('e2e.py').read().split('P_FS, P_VC')[0].split('def reset_stock')[0]+'def reset_stock'+open('e2e.py').read().split('def reset_stock')[1].split('P_FS, P_VC')[0])
reset_stock()
import threading
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
# product 13: make exactly 1 unit available
phys,res=map(int,q("SELECT physical_stock,reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=13").split('\t'))
subprocess.run([*W,'btali-dd','set_stock','BTD-0001','13',str(res+1)],capture_output=True)
N=6
shop=[Shopper() for _ in range(N)]
for s in shop: s.setpin('452001')
adds=[s.add(13,1).status_code for s in shop]
check('R1 all shoppers can add the last unit to cart (not yet reserved)', all(a==201 for a in adds), adds)
out=[None]*N; bar=threading.Barrier(N)
def go(i):
    bar.wait(); out[i]=shop[i].checkout('452001')
ts=[threading.Thread(target=go,args=(i,)) for i in range(N)]
[t.start() for t in ts]; [t.join() for t in ts]
codes=[(r.status_code, (r.json().get('order_id') if r.status_code==200 else r.json().get('code'))) for r in out]
wins=[c for c in codes if c[0]==200]
check('R2 exactly one concurrent checkout wins the last unit', len(wins)==1, codes)
p2,r2=map(int,q("SELECT physical_stock,reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=13").split('\t'))
check('R3 no oversell (reserved <= physical)', r2<=p2 and p2-r2==0, (p2,r2))
v=subprocess.run([*W,'btali-dd','verify_reservations'],capture_output=True,text=True).stdout
check('R4 counters consistent after race', 'match' in v, v)
loser=[r for r in out if r.status_code!=200][0]
check('R5 loser gets a clear stock message', 'not available in the requested quantity' in loser.text, loser.text[:200])
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
