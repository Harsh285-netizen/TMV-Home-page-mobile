import requests, re, json, sys, subprocess, os
B=os.environ.get('BTALI_E2E_URL','http://localhost:8099').rstrip('/')
import shlex
from urllib.parse import urlparse
W=shlex.split(os.environ.get('BTALI_E2E_WP','wp'))  # wp-cli command for the STAGING site, e.g. "wp --path=/var/www/staging"
# These tests change settings, stock and orders. Never run them against the live store.
if urlparse(B).hostname in ('btaliinternational.com','www.btaliinternational.com') and os.environ.get('BTALI_E2E_I_UNDERSTAND')!='staging-copy':
    sys.exit('Refusing to run destructive E2E tests against the production domain. Use a staging copy.')
results=[]
def check(name, cond, info=''):
    results.append((name, bool(cond)))
    print(('PASS ' if cond else 'FAIL ')+name+(' | '+str(info)[:300] if not cond or '-v' in sys.argv else ''))
def wp(code):
    return subprocess.run([*W,'eval',code],capture_output=True,text=True).stdout.strip()

subprocess.run([*W,'db','query',"DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%btali\\_dd\\_pin\\_rl%'"],capture_output=True)
class Shopper:
    def __init__(s):
        s.r=requests.Session(); s.r.headers['Origin']=B; s.nonce=None
    def state(s):
        j=s.r.get(B+'/wp-json/btali/v1/pincode').json(); s.nonce=j.get('nonce'); return j
    def setpin(s,pin,confirm=False):
        if not s.nonce: s.state()
        return s.r.post(B+'/wp-json/btali/v1/pincode',json={'pincode':pin,'confirm':confirm},headers={'X-Btali-Nonce':s.nonce})
    def avail(s,ids):
        return s.r.get(B+'/wp-json/btali/v1/availability',params={'ids':','.join(map(str,ids))}).json()
    def store_nonce(s):
        r=s.r.get(B+'/wp-json/wc/store/v1/cart'); s.snonce=r.headers.get('Nonce'); return r.json()
    def add(s,pid,qty=1):
        s.store_nonce()
        return s.r.post(B+'/wp-json/wc/store/v1/cart/add-item',json={'id':pid,'quantity':qty},headers={'Nonce':s.snonce})
    def classic_add(s,pid,qty=1):
        r=s.r.get(B+'/?add-to-cart=%d&quantity=%d'%(pid,qty)); return r
    def cart(s): return s.store_nonce()
    def checkout(s,pin,method='cod'):
        s.store_nonce()
        addr={'first_name':'Test','last_name':'Buyer','address_1':'1 MG Road','city':'Indore','state':'MP','postcode':pin,'country':'IN','email':'buyer@example.test','phone':'9876543210'}
        return s.r.post(B+'/wp-json/wc/store/v1/checkout',json={'billing_address':addr,'shipping_address':{k:v for k,v in addr.items() if k!='email'},'payment_method':method},headers={'Nonce':s.snonce})

def reset_stock(qty=20):
    # Physical stock = currently held units + qty, for every Darbar product.
    for pid in (10,11,13,14):
        held=subprocess.run([*W,'db','query','SELECT reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=%d'%pid,'--skip-column-names'],capture_output=True,text=True).stdout.strip() or '0'
        subprocess.run([*W,'btali-dd','set_stock','BTD-0001',str(pid),str(int(held)+qty)],capture_output=True)
P_FS, P_VC, P_VAR = 10, 11, 12
V1L, V5L = 13, 14

# 1-2 popup + browse without PIN
s=Shopper()
home=s.r.get(B+'/').text
check('T01 popup markup on first visit', 'btali-pin-modal' in home)
check('T02 browse product page without PIN', s.r.get(B+'/?p=%d'%P_FS).status_code==200)
st=s.state(); check('T02b state unverified', not st['verified'], st)
# 3 add-to-cart blocked before PIN
r=s.add(P_FS); check('T03 Store API add-to-cart blocked without PIN', r.status_code>=400, r.text)
s.classic_add(P_FS); c=s.cart(); check('T03b classic add-to-cart blocked without PIN', c['items_count']==0, c['items_count'])
# 4 invalid pin
r=s.setpin('12345'); check('T04 invalid PIN rejected', r.status_code==400, r.text)
# 5 unserviceable
r=s.setpin('400001'); j=r.json(); check('T05 unserviceable PIN message', (not j.get('serviceable')) and 'Delivery is currently unavailable at this PIN code.' in json.dumps(j), j)
r=s.add(P_FS); check('T05b add blocked on unserviceable PIN', r.status_code>=400, r.text)
# 6 serviceable
r=s.setpin('452001'); j=r.json(); check('T06 serviceable PIN verified', j.get('serviceable') and j.get('verified'), j)
check('T06b HttpOnly session cookie set', 'btali_dd_pin' in s.r.cookies.get_dict(), s.r.cookies.get_dict())
a=s.avail([P_FS,P_VC,P_VAR,V1L]); check('T07 availability labels (no quantities)', all('qty' not in json.dumps(v).lower() for v in a.get('items',a).values()) if isinstance(a,dict) else False, a)
# 8 add to cart OK
r=s.add(P_FS,2); check('T08 add to cart after PIN', r.status_code==201, r.text)
c=s.cart(); check('T08b cart has 2 items', c['items_count']==2, c['items_count'])
# 9 over-quantity blocked (stock 10)
r=s.add(P_VC,999); check('T09 quantity above dealer stock blocked', r.status_code>=400, r.text)
# 10 PIN change mixing dealers -> 409
wp('Btali_DD_Pincode_Manager::unassign(1,["452001"]); Btali_DD_Dealer_Manager::set_status(2,"active");')
r=s.setpin('400001'); check('T10 PIN change to other dealer asks confirmation (409)', r.status_code==409 and 'Your current cart contains products supplied by another dealer' in r.text, r.text)
c=s.cart(); check('T10b cart untouched without confirm', c['items_count']==2, c['items_count'])
r=s.setpin('400001',True); check('T10c confirm clears cart', r.status_code==200 and s.cart()['items_count']==0, r.text)
wp('Btali_DD_Dealer_Manager::set_status(2,"pending"); Btali_DD_Pincode_Manager::assign(1,["452001"]);')
r=s.setpin('452001'); check('T10d back to Darbar PIN', r.json().get('serviceable'), r.text)
# rate limit (run last): a burst of 70 verifications from one IP gets 429
rl=Shopper(); codes=[rl.setpin('452001').status_code for _ in range(70)]
check('T17 PIN verification rate-limited per IP (429 after 60/min)', 429 in codes and codes.count(200)<=60, codes.count(200))
subprocess.run([*W,'db','query',"DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%btali\\_dd\\_pin\\_rl%'"],capture_output=True)
print(json.dumps(results and {'passed':sum(1 for _,ok in results if ok),'total':len(results)}))
