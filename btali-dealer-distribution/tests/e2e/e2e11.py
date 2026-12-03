exec(open('e2e8.py').read().split('# pincode conflict')[0])
q("DELETE FROM wp_options WHERE option_name LIKE '\\_transient%btali\\_dd\\_apply%'")
for em in ('malwa@example.test','x2@example.test','x3@example.test','x4@example.test'):
    wp('global $wpdb; $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}btali_dealers WHERE email=%%s","%s")); if($id){ $wpdb->delete($wpdb->prefix."btali_dealer_pincodes",array("dealer_id"=>$id)); $wpdb->delete($wpdb->prefix."btali_dealers",array("id"=>$id)); }'%em)
s=requests.Session()
def apply(extra):
    txt=s.get(B+'/become-a-dealer/').text
    f=[f for f in re.findall(r'<form[^>]*>(.*?)</form>',txt,re.S) if 'btali_dd_apply' in f][0]
    h=hidden(f); h.update({'business_name':'Malwa Cleaning Co','contact_person':'S. Jain','email':'malwa@example.test','mobile':'9822222222','city':'Indore','state':'MP','gstin':'23ABCDE1234F1Z5','address':'Rajwada','pincodes':'452010, 452011'}); h.update(extra)
    return s.post(B+'/wp-admin/admin-post.php',data=h)
n0=int(q("SELECT COUNT(*) FROM wp_btali_dealers"))
r=apply({'website':'http://spam.example'}); check('AP1 honeypot submission ignored', int(q("SELECT COUNT(*) FROM wp_btali_dealers"))==n0)
r=apply({'gstin':'BADGSTIN'}); check('AP2 invalid GSTIN rejected', int(q("SELECT COUNT(*) FROM wp_btali_dealers"))==n0, r.url)
r=apply({}); row=q("SELECT status FROM wp_btali_dealers WHERE email='malwa@example.test'")
check('AP3 valid application creates PENDING dealer', row=='pending', row)
check('AP4 applicant cannot self-activate or get PINs live', q("SELECT COUNT(*) FROM wp_btali_dealer_pincodes p JOIN wp_btali_dealers d ON d.id=p.dealer_id WHERE d.email='malwa@example.test' AND d.status='active'")=='0')
check('AP5 admin notified of new dealer', q("SELECT COUNT(*) FROM wp_btali_notifications WHERE event='admin_new_dealer'")>='1')
apply({'email':'x2@example.test'}); apply({'email':'x3@example.test'}); apply({'email':'x4@example.test'})
check('AP6 applications rate-limited per IP (max 3/hour)', q("SELECT COUNT(*) FROM wp_btali_dealers WHERE email IN ('x2@example.test','x3@example.test','x4@example.test')")=='2')
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
