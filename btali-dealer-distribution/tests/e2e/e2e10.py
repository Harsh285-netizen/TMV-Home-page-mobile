exec(open('e2e8.py').read().split('# pincode conflict')[0])
def held(pid): return int(q("SELECT reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=%d"%pid) or 0)
def setstock(pid,n): subprocess.run([*W,'btali-dd','set_stock','BTD-0001',str(pid),str(n)],capture_output=True)
# TC7 returning visitor
s=Shopper(); s.setpin('452001'); jar=s.r.cookies.copy()
r2=requests.Session(); r2.cookies.update(jar); st=r2.get(B+'/wp-json/btali/v1/pincode').json()
check('TC7 returning visitor (new browser session, same cookies) keeps PIN', st.get('verified') and st.get('pincode')=='452001', st)
html=r2.get(B+'/?p=10').text
# TC9 labels: in stock / limited / out
q("UPDATE wp_btali_dealer_inventory SET low_stock_threshold=3 WHERE dealer_id=1 AND product_id IN (10,11,14)")
setstock(10, held(10)+20); setstock(11, held(11)+2); setstock(14, held(14))
a_=s.avail([10,11,14])['items']
check('TC9 dealer-specific labels: in_stock / limited / out_of_stock', a_['10']['status']=='in_stock' and a_['11']['status']=='limited' and a_['14']['status']=='out_of_stock', a_)
check('TC9b response exposes no quantities', all(set(v)<= {'status','label','purchasable'} for v in a_.values()), a_)
s2=Shopper(); s2.setpin('400001'); b_=s2.avail([10])
check('TC9c unserviceable PIN shows no availability', not b_.get('serviceable') and b_['items']['10']['purchasable'] is False, b_)
# TC10 out-of-stock cannot be purchased (add + checkout)
r=s.add(14,1); check('TC10 out-of-stock product cannot be added', r.status_code>=400, r.text[:150])
s3=Shopper(); s3.setpin('452001'); s3.add(11,2); setstock(11, held(11)+1)
r=s3.checkout('452001'); check('TC10b stock that ran out after add-to-cart blocks checkout', r.status_code>=400, r.text[:200])
setstock(11, held(11)+20); setstock(14, held(14)+20)
# TC16 dealer cannot modify global settings / use admin actions
before=wp('echo Btali_DD_Settings::int("reservation_minutes");')
txt=a.get(B+'/wp-admin/admin.php?page=btali-dd-settings').text
f=[f for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S) if 'value="settings_save"' in f][0]
h={k:v for k,v in hidden(f).items() if not k.startswith('s[')}; h['s[reservation_minutes]']='55'
r=d.post(B+'/wp-admin/admin-post.php',data=h)   # dealer replays an admin nonce
check('TC16 dealer cannot change global settings (even with a leaked admin nonce)', wp('echo Btali_DD_Settings::int("reservation_minutes");')==before and r.status_code in (403,200), r.status_code)
r=d.get(B+'/wp-admin/admin.php?page=btali-dd-settings',allow_redirects=False); check('TC16b dealer cannot open settings page', r.status_code in (302,403), r.status_code)
r=d.post(B+'/wp-json/wc/v3/settings/general/woocommerce_currency',json={'value':'USD'}); check('TC16c dealer cannot use WC settings API', r.status_code in (401,403), r.status_code)
# TC22 duplicate processing
oid=open('last_order.txt').read().strip()
out=wp('$o=wc_get_order(%s); Btali_DD_Order_Allocation::on_order_created($o); Btali_DD_Order_Allocation::on_order_created($o); $r=Btali_DD_Order_Allocation::allocate($o,1); echo is_object($r)?"obj":"err";'%oid)
check('TC22 re-running allocation is idempotent', q("SELECT COUNT(*) FROM wp_btali_order_allocations WHERE order_id=%s"%oid)=='1' and q("SELECT COUNT(DISTINCT product_id)=COUNT(*) FROM wp_btali_order_allocation_items WHERE order_id=%s"%oid)=='1', out)
o3=open('real_orders.txt').read().split()[2]
out=wp('$o=wc_get_order(%s); do_action("woocommerce_payment_complete",%s); do_action("woocommerce_payment_complete",%s); echo "x";'%(o3,o3,o3))
check('TC22b repeated payment_complete does not duplicate transactions', q("SELECT COUNT(*) FROM wp_btali_payment_transactions WHERE order_id=%s AND type='payment'"%o3)=='1')
v=subprocess.run([*W,'btali-dd','verify_reservations'],capture_output=True,text=True).stdout
check('TC22c stock counters unchanged by repeated processing', 'match' in v, v)
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
