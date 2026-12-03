exec(open('e2e.py').read().split('P_FS, P_VC')[0])
reset_stock()
import hmac, hashlib, uuid
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
SECRET='whsec_staging_only'
wp('Btali_DD_Settings::update(array("razorpay_enabled"=>1,"razorpay_key_id"=>"rzp_test_dummy","razorpay_key_secret"=>"dummy","razorpay_webhook_secret"=>"%s","route_enabled"=>0));'%SECRET)
URL=B+'/wp-json/btali/v1/webhooks/razorpay'
def send(body, secret=SECRET, eid=None):
    raw=json.dumps(body); sig=hmac.new(secret.encode(),raw.encode(),hashlib.sha256).hexdigest()
    return requests.post(URL,data=raw,headers={'Content-Type':'application/json','X-Razorpay-Signature':sig,'X-Razorpay-Event-Id':eid or 'evt_'+uuid.uuid4().hex[:14]})
def captured(oid, amount):
    return {'event':'payment.captured','payload':{'payment':{'entity':{'id':'pay_'+uuid.uuid4().hex[:14],'amount':amount,'currency':'INR','order_id':'order_x','notes':{'woocommerce_order_id':str(oid)}}}}}
def new_order(pid=11):
    s=Shopper(); s.setpin('452001'); s.add(pid,1); s.r.get(B+'/checkout/'); return s.checkout('452001').json()['order_id']
al=lambda o: q("SELECT CONCAT(payment_status,'/',fulfilment_status,'/',is_test) FROM wp_btali_order_allocations WHERE order_id=%s"%o)
try:
    # signature
    r=requests.post(URL,data='{"event":"payment.captured"}',headers={'Content-Type':'application/json','X-Razorpay-Signature':'deadbeef'}); check('W1 bad signature rejected 401', r.status_code==401, r.status_code)
    r=send({'event':'payment.captured'},secret='wrong'); check('W2 wrong secret rejected', r.status_code==401)
    # test order
    t=new_order(); tot=int(round(float(wp('echo wc_get_order(%s)->get_total();'%t))*100))
    r=send(captured(t,tot)); check('W3 webhook accepted for test order', r.status_code==200, r.text)
    check('W4 test order NOT marked paid, flagged', al(t).startswith('test/admin_intervention'), al(t))
    check('W4b WC order not paid via webhook', wp('echo wc_get_order(%s)->get_date_paid()?"paid":"no";'%t)=='no')
    # manual payment on test order refused
    out=wp('wp_set_current_user(1); $r=Btali_DD_Payment_Manager::record_manual_payment(%s,"UTR1234567",%s); echo is_wp_error($r)?$r->get_error_code():"ok";'%(t,tot/100))
    check('W5 manual payment refused for test order', out=='test', out)
    # real order
    wp('Btali_DD_Settings::update(array("test_mode"=>0));')
    o=new_order(); tot=int(round(float(wp('echo wc_get_order(%s)->get_total();'%o))*100))
    check('W6 real COD order unpaid in ledger', al(o).startswith('pending/') or al(o).startswith('unpaid/'), al(o))
    r=send(captured(o,tot-100)); check('W7 amount mismatch -> not paid, flagged', 'admin_intervention' in al(o) and not al(o).startswith('paid'), al(o))
    o2=new_order(); tot2=int(round(float(wp('echo wc_get_order(%s)->get_total();'%o2))*100))
    eid='evt_dup_'+uuid.uuid4().hex[:8]
    r=send(captured(o2,tot2),eid=eid); check('W8 verified webhook marks real order paid', r.status_code==200 and al(o2).startswith('paid/'), (r.text,al(o2)))
    r=send(captured(o2,tot2),eid=eid); check('W9 duplicate event ignored', r.json().get('status')=='duplicate', r.text)
    check('W9b single captured transaction', q("SELECT COUNT(*) FROM wp_btali_payment_transactions WHERE order_id=%s AND type='payment'"%o2)=='1')
    # manual payment real order
    o3=new_order(); tot3=float(wp('echo wc_get_order(%s)->get_total();'%o3))
    out=wp('wp_set_current_user(0); $r=Btali_DD_Payment_Manager::record_manual_payment(%s,"UTR1234567",%s); echo is_wp_error($r)?$r->get_error_code():"ok";'%(o3,tot3)); check('W10 manual payment requires admin', out=='forbidden', out)
    out=wp('wp_set_current_user(1); $r=Btali_DD_Payment_Manager::record_manual_payment(%s,"UTR1",%s); echo is_wp_error($r)?$r->get_error_code():"ok";'%(o3,tot3)); check('W11 manual payment requires UTR', out=='reference', out)
    out=wp('wp_set_current_user(1); $r=Btali_DD_Payment_Manager::record_manual_payment(%s,"UTR99887766",%s); echo is_wp_error($r)?$r->get_error_code():"ok";'%(o3,tot3)); check('W12 verified manual payment marks paid', out=='ok' and al(o3).startswith('paid/'), (out,al(o3)))

finally:
    wp('Btali_DD_Settings::update(array("test_mode"=>1,"razorpay_enabled"=>0,"razorpay_key_id"=>"","razorpay_key_secret"=>"","razorpay_webhook_secret"=>""));')
r=send(captured(o3,1)); check('W13 webhook endpoint 404 when provider disabled', r.status_code==404, r.status_code)
check('W12b manual payment creates exactly one ledger entry', q("SELECT COUNT(*) FROM wp_btali_payment_transactions WHERE order_id=%s AND type='payment'"%o3)=='1')
check('W8b webhook payment creates exactly one ledger entry', q("SELECT COUNT(*) FROM wp_btali_payment_transactions WHERE order_id=%s AND type='payment'"%o2)=='1')
open('real_orders.txt','w').write(' '.join(map(str,[o,o2,o3])))
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
