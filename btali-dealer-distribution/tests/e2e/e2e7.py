exec(open('e2e.py').read().split('P_FS, P_VC')[0])
def login(u,p):
    s=requests.Session(); s.get(B+'/wp-login.php'); s.cookies.set('wordpress_test_cookie','WP Cookie check')
    s.post(B+'/wp-login.php',data={'log':u,'pwd':p,'wp-submit':'Log In','testcookie':'1','redirect_to':B+'/wp-admin/'}); return s
a=login('admin',os.environ['BTALI_E2E_ADMIN_PASS'])
HPOS=wp('echo get_option("woocommerce_custom_orders_table_enabled");')=='yes'
print('HPOS',HPOS)
oid=open('last_order.txt').read().strip()
pages=['btali-dd','btali-dd-dealers','btali-dd-dealers&edit=1','btali-dd-dealers&edit=new','btali-dd-pincodes','btali-dd-pincodes&check=452001','btali-dd-pincodes&check=110001','btali-dd-products','btali-dd-inventory','btali-dd-inventory&view=history','btali-dd-orders','btali-dd-orders&order=%s'%oid,'btali-dd-allocation','btali-dd-invoices','btali-dd-dispatch','btali-dd-payments','btali-dd-settlements','btali-dd-reports','btali-dd-reports&report=dealer_sales','btali-dd-reports&report=product_sales','btali-dd-reports&report=pincode_orders','btali-dd-reports&report=inventory','btali-dd-reports&report=low_stock','btali-dd-reports&report=out_of_stock','btali-dd-reports&report=fulfilment','btali-dd-reports&report=dispatch_delays','btali-dd-reports&report=cancellations','btali-dd-reports&report=invoices','btali-dd-reports&report=dealer_payments&include_test=1','btali-dd-notifications','btali-dd-support','btali-dd-settings','btali-dd-audit']
bad=re.compile(r'(Warning|Notice|Fatal error|Deprecated|Parse error)</b>|There has been a critical error')
for p in pages:
    r=a.get(B+'/wp-admin/admin.php?page='+p)
    check('A '+p, r.status_code==200 and not bad.search(r.text) and 'wpbody-content' in r.text, (r.status_code, (bad.search(r.text).group(0) if bad.search(r.text) else '')))
r=a.get(B+'/wp-admin/admin.php?page=wc-orders' if HPOS else B+'/wp-admin/edit.php?post_type=shop_order'); check('A wc-orders list w/ dealer column', r.status_code==200 and 'Dealer / fulfilment' in r.text and not bad.search(r.text))
r=a.get(B+('/wp-admin/admin.php?page=wc-orders&action=edit&id=%s'%oid if HPOS else '/wp-admin/post.php?action=edit&post=%s'%oid)); check('A order edit has Btali meta box', 'Dealer fulfilment' in r.text or 'btali' in r.text.lower())
check('A wc order edit no notices', r.status_code==200 and not bad.search(r.text))
# exports
for t in ['orders','dealers','inventory','audit']:
    m=re.search(r'href="([^"]*action=btali_dd_export[^"]*type=%s[^"]*)"'%t, a.get(B+'/wp-admin/admin.php?page=btali-dd-'+('audit' if t=='audit' else t)).text)
    if m:
        import html as H; r=a.get(H.unescape(m.group(1)) if m.group(1).startswith('http') else B+H.unescape(m.group(1)))
        check('A export '+t, r.status_code==200 and 'text/csv' in r.headers.get('content-type',''), (r.status_code,r.headers.get('content-type')))
    else: check('A export link '+t, False, 'no link')
# dealer cannot access admin pages
d=login('darbar',os.environ['BTALI_E2E_DEALER_PASS'])
r=d.get(B+'/wp-admin/admin.php?page=btali-dd-orders'); check('A dealer blocked from admin', r.status_code in (403,302) or 'not allowed' in r.text.lower() or 'dealer-dashboard' in r.url, (r.status_code,r.url))
# dealer portal tabs
import requests as R
for tab in ['','orders','inventory','inventory/?view=history','products','pincodes','invoices','dispatch','payments','reports','profile','support']:
    r=d.get(B+'/dealer-dashboard/'+tab)
    check('P tab '+(tab or 'overview'), r.status_code==200 and not bad.search(r.text) and 'bd-app' in r.text, (r.status_code, r.url, (bad.search(r.text).group(0) if bad.search(r.text) else '')))
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
