exec(open('e2e.py').read().split('P_FS, P_VC')[0])
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
s=Shopper(); s.setpin('452001'); s.classic_add(14,1)
check('C1 classic add-to-cart after PIN', s.cart()['items_count']==1)
html=s.r.get(B+'/classic-checkout/').text
m=re.search(r'name="woocommerce-process-checkout-nonce" value="([^"]+)"',html)
check('C2 classic checkout form renders', bool(m))
def post(pin):
    d={'billing_first_name':'Classic','billing_last_name':'Buyer','billing_country':'IN','billing_address_1':'2 MG Road','billing_city':'Indore','billing_state':'MP','billing_postcode':pin,'billing_phone':'9876543210','billing_email':'classic@example.test','payment_method':'cod','woocommerce-process-checkout-nonce':m.group(1),'_wp_http_referer':'/classic-checkout/'}
    return s.r.post(B+'/?wc-ajax=checkout',data=d).json()
j=post('452002'); check('C3 classic checkout PIN mismatch rejected', j.get('result')=='failure' and 'does not match' in j.get('messages',''), j)
j=post('452001'); check('C4 classic checkout succeeds', j.get('result')=='success', j)
oid=re.search(r'order-received/(\d+)',j.get('redirect','')) 
oid=oid.group(1) if oid else '0'
check('C5 classic order allocated (TEST)', q("SELECT CONCAT(dealer_id,'/',fulfilment_status,'/',is_test) FROM wp_btali_order_allocations WHERE order_id=%s"%oid)=='1/awaiting_acceptance/1', oid)
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
