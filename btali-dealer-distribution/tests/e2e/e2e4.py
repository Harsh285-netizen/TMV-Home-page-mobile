exec(open('e2e.py').read().split('P_FS, P_VC')[0])
import html as H
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
oid=open('last_order.txt').read().strip()
st=lambda: q("SELECT fulfilment_status FROM wp_btali_order_allocations WHERE order_id=%s"%oid)
d=requests.Session()
# portal requires login
r=d.get(B+'/dealer-dashboard/',allow_redirects=False); check('D1 portal redirects anonymous to login', r.status_code in (301,302) and 'dealer-login' in r.headers.get('location',''), (r.status_code,r.headers.get('location')))
lp=d.get(B+'/dealer-login/').text
n=re.search(r'name="_btali_login_nonce" value="([^"]+)"',lp)
r=d.post(B+'/dealer-login/',data={'log':'darbar','pwd':'wrong','_btali_login_nonce':n.group(1)})
check('D2 wrong password rejected', 'dealer-dashboard' not in r.url or 'login' in r.url, r.url)
lp=d.get(B+'/dealer-login/').text; n=re.search(r'name="_btali_login_nonce" value="([^"]+)"',lp)
r=d.post(B+'/dealer-login/',data={'log':'darbar','pwd':os.environ['BTALI_E2E_DEALER_PASS'],'_btali_login_nonce':n.group(1)})
check('D3 dealer login lands on dashboard', '/dealer-dashboard' in r.url and r.status_code==200, r.url)
def page(o=oid): return d.get(B+'/dealer-dashboard/orders/?order=%s'%o)
r=page(); check('D4 dealer sees own order', r.status_code==200 and '#'+oid in r.text or 'Order' in r.text, r.status_code)
def forms(txt):
    out=[]
    for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S):
        fields=dict(re.findall(r'name="([^"]+)" value="([^"]*)"',f)); out.append(fields)
    return out
def act(a, extra=None, files=None):
    txt=page().text
    for f in forms(txt):
        if f.get('order_action')==a or (a in ('invoice','tracking') and f.get('btali_action')==a):
            data={k:H.unescape(v) for k,v in f.items()}; data.update(extra or {})
            return d.post(B+'/dealer-dashboard/orders/?order=%s'%oid,data=data,files=files)
    return None
check('D5 invoice upload hidden before acceptance', act('invoice') is None)
r=act('accept'); check('D6 accept', st()=='accepted', st())
r=act('invoice',{'invoice_number':'DT/26-27/001','invoice_date':'2026-12-03','invoice_amount':'31200'},{'invoice_file':('inv.php.pdf',open('fake.pdf','rb'),'application/pdf')})
check('D7 non-PDF upload rejected', q("SELECT COUNT(*) FROM wp_btali_dealer_invoices WHERE order_id=%s"%oid)=='0')
r=act('dispatch',{'courier_name':'BlueDart','tracking_number':'BD123'}); check('D8 dispatch blocked before invoice', st()!='dispatched', st())
r=act('invoice',{'invoice_number':'DT/26-27/001','invoice_date':'2026-12-03','invoice_amount':'31200'},{'invoice_file':('inv.pdf',open('inv.pdf','rb'),'application/pdf')})
check('D9 PDF invoice uploaded', q("SELECT COUNT(*) FROM wp_btali_dealer_invoices WHERE order_id=%s AND is_current=1"%oid)=='1' and st()=='invoice_uploaded', st())
fp=q("SELECT file_path FROM wp_btali_dealer_invoices WHERE order_id=%s"%oid)
check('D10 invoice not publicly reachable', requests.get(B+'/wp-content/uploads/btali-private/'+fp.lstrip('/')).status_code in (403,404) , fp)
before=q("SELECT physical_stock,reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=10")
r=act('ready_for_dispatch'); check('D11 ready for dispatch', st()=='ready_for_dispatch', st())
r=act('dispatch',{'courier_name':'BlueDart','tracking_number':'BD123456','tracking_url':'https://example.test/t/BD123456','dispatch_date':'2026-12-03'}); check('D12 dispatch with tracking', st()=='dispatched', st())
after=q("SELECT physical_stock,reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=10")
pb,rb=map(int,before.split('\t')); pa,ra=map(int,after.split('\t'))
check('D13 dispatch commits stock (physical-2, reserved-2)', pa==pb-2 and ra==rb-2, (before,after))
r=act('deliver'); check('D14 deliver', st()=='delivered', st())
# other dealer's order not visible
other=q("SELECT order_id FROM wp_btali_order_allocations WHERE dealer_id<>1 LIMIT 1") or '999999'
r=d.get(B+'/dealer-dashboard/orders/?order=%s'%other); check('D15 cannot open order not allocated to dealer', 'BD123456' not in r.text and ('not found' in r.text.lower() or r.status_code in (403,404)), r.status_code)
# invoice access control
iid=q("SELECT id FROM wp_btali_dealer_invoices WHERE order_id=%s AND is_current=1"%oid)
anon=requests.get(B+'/wp-admin/admin-post.php',params={'action':'btali_dd_invoice','invoice':iid}); check('D16 anonymous invoice download denied', anon.status_code==403, anon.status_code)
key=wp('echo wc_get_order(%s)->get_order_key();'%oid)
bad=requests.get(B+'/wp-admin/admin-post.php',params={'action':'btali_dd_invoice','invoice':iid,'key':'wc_order_wrong'}); check('D17 wrong order key denied', bad.status_code==403)
ok=requests.get(B+'/wp-admin/admin-post.php',params={'action':'btali_dd_invoice','invoice':iid,'key':key}); check('D18 customer with order key downloads PDF', ok.status_code==200 and ok.content.startswith(b'%PDF'), ok.status_code)
txt=page().text
m=re.search(r'href="([^"]*action=btali_dd_invoice[^"]*)"',txt)
r=d.get(H.unescape(m.group(1))) if m else None
check('D18b dealer downloads own invoice from portal', r is not None and r.content.startswith(b'%PDF'), r.status_code if r else 'no link')
# CSRF: action without nonce
r=d.post(B+'/dealer-dashboard/orders/?order=%s'%oid,data={'btali_action':'order','order_id':oid,'order_action':'accept'}); check('D19 action without nonce refused', st()=='delivered')
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
