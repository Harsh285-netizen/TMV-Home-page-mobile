exec(open('e2e7.py').read().split("a=login(")[0])
import html as H
def q(sql): return subprocess.run([*W,'db','query',sql,'--skip-column-names'],capture_output=True,text=True).stdout.strip()
a=login('admin',os.environ['BTALI_E2E_ADMIN_PASS']); d=login('darbar',os.environ['BTALI_E2E_DEALER_PASS'])
def hidden(f):
    out={}
    for tag in re.findall(r'<input[^>]*type="hidden"[^>]*>',f):
        n=re.search(r'name="([^"]+)"',tag); v=re.search(r'value="([^"]*)"',tag)
        if n: out[n.group(1)]=H.unescape(v.group(1) if v else '')
    return out
def admin_form(page, do, extra, match=None, files=None):
    txt=a.get(B+'/wp-admin/admin.php?page='+page).text
    for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S):
        h=hidden(f)
        if h.get('do')==do and (match is None or all(h.get(k)==str(v) for k,v in match.items())):
            h.update(extra); r=a.post(B+'/wp-admin/admin-post.php',data=h,files=files)
            return r
    raise Exception('form not found '+do)
def full_form(page, do, overrides):
    txt=a.get(B+'/wp-admin/admin.php?page='+page).text
    f=[f for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S) if 'value="%s"'%do in f][0]
    data=[]
    for tag in re.findall(r'<input[^>]*>',f):
        n=re.search(r'name="([^"]+)"',tag); v=re.search(r'value="([^"]*)"',tag); ty=(re.search(r'type="([^"]+)"',tag) or [None,'text'])[1]
        if not n or ty in ('submit','button'): continue
        if ty in ('checkbox','radio') and 'checked' not in tag: continue
        data.append((n.group(1),H.unescape(v.group(1) if v else '')))
    for n,body in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',f,re.S):
        sel=re.search(r'<option[^>]*value="([^"]*)"[^>]*selected',body) or re.search(r'<option[^>]*value="([^"]*)"',body)
        if sel: data.append((n,H.unescape(sel.group(1))))
    for n,body in re.findall(r'<textarea[^>]*name="([^"]+)"[^>]*>(.*?)</textarea>',f,re.S): data.append((n,H.unescape(body)))
    keys=set(overrides); data=[(k,v) for k,v in data if k not in keys]+list(overrides.items())
    return a.post(B+'/wp-admin/admin-post.php',data=data)
def notice(r):
    m=re.search(r'class="notice notice-(\w+)[^"]*"[^>]*><p>(.*?)</p>',r.text,re.S); return (m.group(1),re.sub('<[^>]+>','',m.group(2))) if m else ('','')
def dealer_form(path, action, extra, files=None):
    txt=d.get(B+path).text
    for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S):
        h=hidden(f)
        if h.get('btali_action')==action:
            h.update(extra); return d.post(B+path,data=h,files=files)
    raise Exception('dealer form not found '+action)
# pincode conflict via admin
r=admin_form('btali-dd-pincodes','pincode_assign',{'dealer_id':'2','pincodes':'400002, 452001, 12AB'})
n=notice(r); check('M1 admin PIN assign reports invalid PINs', '12AB' in n[1], n)
check('M1b non-conflicting PIN added to dealer 2', q("SELECT COUNT(*) FROM wp_btali_dealer_pincodes WHERE dealer_id=2 AND pincode='400002'")=='1')
# CSV import
csv=b"pincode,dealer_code,priority\n452003,BTD-0001,0\n452004,BTD-0001,0\nabc,BTD-0001,0\n452005,BTD-9999,0\n"
r=admin_form('btali-dd-pincodes','pincode_import',{},files={'csv':('p.csv',csv,'text/csv')})
n=notice(r); check('M2 CSV import', q("SELECT COUNT(*) FROM wp_btali_dealer_pincodes WHERE dealer_id=1 AND pincode IN ('452003','452004')")=='2', n)
# admin stock set
r=admin_form('btali-dd-inventory','stock_set',{'mode':'add','quantity':'5','note':'Admin restock test'},match={'dealer_id':1,'product_id':10})
check('M3 admin stock adjust logged', q("SELECT COUNT(*) FROM wp_btali_inventory_log WHERE dealer_id=1 AND product_id=10 AND note LIKE '%Admin restock%'")>='1', notice(r))
# order status override requires note
oid=open('last_order.txt').read().strip()
r=admin_form('btali-dd-orders&order='+oid,'order_status',{'status':'admin_intervention','note':''})
check('M4 status override without note refused', notice(r)[0]=='error', notice(r))
# settings: secret write-only
before_bools=wp('echo json_encode(array(Btali_DD_Settings::bool("dealer_can_mark_delivered"),Btali_DD_Settings::bool("test_mode"),Btali_DD_Settings::bool("require_invoice_before_dispatch")));')
r=full_form('btali-dd-settings','settings_save',{'s[reservation_minutes]':'12','s[razorpay_key_secret]':'sk_test_SHOULD_NOT_ECHO'})
cfg=a.get(B+'/wp-admin/admin.php?page=btali-dd-settings').text
check('M5 settings saved', wp('echo Btali_DD_Settings::int("reservation_minutes");')=='12', notice(r))
check('M6 secret never echoed back to page', 'sk_test_SHOULD_NOT_ECHO' not in cfg)
r=full_form('btali-dd-settings','settings_save',{'s[reservation_minutes]':'10'})
check('M7 blank secret keeps stored value', wp('echo Btali_DD_Settings::get("razorpay_key_secret");')=='sk_test_SHOULD_NOT_ECHO')
r=full_form('btali-dd-settings','settings_save',{'s[razorpay_key_secret_clear]':'1'})
check('M8c full-form save keeps checkbox settings', wp('echo json_encode(array(Btali_DD_Settings::bool("dealer_can_mark_delivered"),Btali_DD_Settings::bool("test_mode"),Btali_DD_Settings::bool("require_invoice_before_dispatch")));')==before_bools, before_bools)
check('M8 clear secret', wp('echo Btali_DD_Settings::get("razorpay_key_secret");')=='')
check('M8b audit masks secrets', 'SHOULD_NOT_ECHO' not in q("SELECT GROUP_CONCAT(details) FROM wp_btali_dealer_activity"))
# partial request must not wipe unrelated settings
snap=wp('echo json_encode(array(Btali_DD_Settings::bool("test_mode"),Btali_DD_Settings::get("disabled_events"),Btali_DD_Settings::get("admin_notification_email"),Btali_DD_Settings::bool("dealer_can_mark_delivered")));')
txt=a.get(B+'/wp-admin/admin.php?page=btali-dd-settings').text
f=[f for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S) if 'value="settings_save"' in f][0]
h={k:v for k,v in hidden(f).items() if not k.startswith('s[')}; h['s[reservation_minutes]']='11'
r=a.post(B+'/wp-admin/admin-post.php',data=h)
check('M8d partial settings POST leaves other settings unchanged', wp('echo json_encode(array(Btali_DD_Settings::bool("test_mode"),Btali_DD_Settings::get("disabled_events"),Btali_DD_Settings::get("admin_notification_email"),Btali_DD_Settings::bool("dealer_can_mark_delivered")));')==snap and wp('echo Btali_DD_Settings::int("reservation_minutes");')=='11', snap)
r=full_form('btali-dd-settings','settings_save',{'s[test_mode]':'0'})
check('M8e unticking a checkbox turns it off', wp('echo Btali_DD_Settings::bool("test_mode")?1:0;')=='0')
r=full_form('btali-dd-settings','settings_save',{'s[test_mode]':'1','s[reservation_minutes]':'10'})
check('M8f re-enable test mode', wp('echo Btali_DD_Settings::bool("test_mode")?1:0;')=='1')
# CSRF on admin-post
r=a.post(B+'/wp-admin/admin-post.php',data={'action':'btali_dd_admin','do':'run_cleanup'}); check('M9 admin action without nonce refused', r.status_code in (403,400) or 'link you followed has expired' in r.text, r.status_code)
# dealer: bulk stock, product add, profile, support ticket; admin reply
r=dealer_form('/dealer-dashboard/inventory/','stock_bulk',{'stock[11]':'9'})
check('M10 dealer bulk stock update', q("SELECT physical_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=11")=='9' or 'bd-flash' in r.text, r.url)
r=dealer_form('/dealer-dashboard/inventory/','stock_bulk',{'stock[11]':'0'})
res=q("SELECT reserved_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=11")
check('M11 dealer cannot set stock below reserved', int(q("SELECT physical_stock FROM wp_btali_dealer_inventory WHERE dealer_id=1 AND product_id=11"))>=int(res), res)
r=dealer_form('/dealer-dashboard/profile/','profile',{'contact_person':'R. Darbar','mobile':'9811111111','city':'Indore','address':'Siyaganj'})
check('M12 dealer profile contact update', q("SELECT contact_person FROM wp_btali_dealers WHERE id=1")=='R. Darbar')
r=dealer_form('/dealer-dashboard/support/','support',{'subject':'Need more PINs','message':'Please add 452010.'})
tid=q("SELECT id FROM wp_btali_support_tickets WHERE dealer_id=1 ORDER BY id DESC LIMIT 1")
check('M13 dealer support ticket', bool(tid))
r=admin_form('btali-dd-support','ticket_reply',{'admin_reply':'Added, thanks.','status':'answered'},match={'ticket_id':tid})
check('M14 admin replies to ticket', q("SELECT status FROM wp_btali_support_tickets WHERE id=%s"%tid)=='answered', notice(r))
check('M15 dealer sees reply', 'Added, thanks.' in d.get(B+'/dealer-dashboard/support/').text)
# dealer CSV export
txt=d.get(B+'/dealer-dashboard/reports/').text
m=re.search(r'href="([^"]*btali_dd_dealer_export[^"]*)"',txt); r=d.get(H.unescape(m.group(1)))
check('M16 dealer CSV export', 'text/csv' in r.headers.get('content-type',''), r.headers.get('content-type'))
# suspended dealer locked out
wp('Btali_DD_Dealer_Manager::set_status(1,"suspended");')
r=d.get(B+'/dealer-dashboard/orders/'); check('M17 suspended dealer locked out of portal', 'btali_err=inactive' in r.url or 'suspended' in r.text.lower(), r.url)
s=Shopper(); j=s.setpin('452001').json(); check('M18 suspended dealer PIN not serviceable', not j.get('serviceable'), j)
wp('Btali_DD_Dealer_Manager::set_status(1,"active");')
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
