exec(open('e2e.py').read().split('P_FS, P_VC')[0]+"P_FS=10\n".replace('P_FS=10',''))
exec(open('e2e.py').read().split('P_FS, P_VC')[0].split('def reset_stock')[0]+'def reset_stock'+open('e2e.py').read().split('def reset_stock')[1].split('P_FS, P_VC')[0])
reset_stock()
import time
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
print('test_mode', wp('echo Btali_DD_Settings::bool("test_mode")?1:0;'))
s=Shopper(); s.setpin('452001'); s.add(10,2); s.add(13,1)
# checkout page load reserves
r=s.r.get(B+'/checkout/'); check('T11 checkout page loads', r.status_code==200, r.status_code)
sk=q("SELECT session_key FROM wp_btali_stock_reservations WHERE status='active' ORDER BY id DESC LIMIT 1")
rows=q("SELECT product_id,quantity,status,TIMESTAMPDIFF(MINUTE,UTC_TIMESTAMP(),expires_at) FROM wp_btali_stock_reservations WHERE session_key='%s'"%sk)
check('T11b reservations created on checkout (10x2, 13x1, ~10 min)', '10\t2\tactive' in rows and '13\t1\tactive' in rows and ('\t9' in rows or '\t10' in rows), rows)
v=subprocess.run([*W,'btali-dd','verify_reservations'],capture_output=True,text=True).stdout
check('T11c reserved counters == active holds', 'match' in v, v)
# PIN mismatch at checkout
r=s.checkout('452002'); check('T12 checkout blocked when address PIN != verified PIN', r.status_code>=400 and 'does not match' in r.text, r.text)
r=s.checkout('452001'); j=r.json() if r.headers.get('content-type','').startswith('application/json') else {}
check('T13 Store API checkout succeeds (COD)', r.status_code==200 and j.get('order_id'), r.text[:400])
oid=j.get('order_id')
print('order', oid)
al=q("SELECT dealer_id,fulfilment_status,payment_status,is_test FROM wp_btali_order_allocations WHERE order_id=%s"%oid)
check('T14 allocation created to Darbar as TEST (awaiting acceptance, payment=test)', al=='1\tawaiting_acceptance\ttest\t1', al)
rs=q("SELECT product_id,quantity,status,IFNULL(expires_at,'NULL') FROM wp_btali_stock_reservations WHERE order_id=%s"%oid)
check('T14b reservations moved to order hold', 'order_hold' in rs and 'active' not in rs, rs)
v=subprocess.run([*W,'btali-dd','verify_reservations'],capture_output=True,text=True).stdout
check('T14c counters still consistent after order', 'match' in v, v)
check('T14d order meta dealer', wp('echo wc_get_order(%s)->get_meta("_btali_dealer_id");'%oid)=='1')
check('T15 plugin payment ledger not paid (no transactions)', q("SELECT COUNT(*) FROM wp_btali_payment_transactions WHERE order_id=%s AND status='captured'"%oid)=='0')
# cart emptied
check('T15b cart emptied after order', s.cart()['items_count']==0)
# expiry test: new shopper reserves, then expire manually
s2=Shopper(); s2.setpin('452001'); s2.add(11,3); s2.r.get(B+'/checkout/')
before=q("SELECT reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=11")
q("UPDATE wp_btali_stock_reservations SET expires_at=UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE status='active' AND product_id=11")
n=wp('echo Btali_DD_Stock_Reservation::cleanup_expired();')
after=q("SELECT reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=11")
check('T16 expired reservation released by cleanup', int(before)-int(after)==3 and n=='1', (before,after,n))
open('last_order.txt','w').write(str(oid))
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
