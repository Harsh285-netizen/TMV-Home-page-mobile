exec(open('e2e8.py').read().split('# pincode conflict')[0])
oid=sys.argv[1]
txt=a.get(B+'/wp-admin/admin.php?page=btali-dd-allocation').text
sec=txt.split('without a dealer')[1]
check('U1 admin-created order listed as unallocated', '#'+oid in sec, oid)
check('U2 suggested dealer preselected', re.search(r'name="order_id" value="%s".*?<option value="1"[^>]*selected'%oid, sec, re.S) is not None)
check('U3 allocated orders not listed', all(('#%s<'%x) not in sec for x in open('real_orders.txt').read().split()))
r=admin_form('btali-dd-allocation','order_assign',{'dealer_id':'1'},match={'order_id':oid})
check('U4 admin allocation creates allocation', q("SELECT CONCAT(dealer_id,'/',fulfilment_status) FROM wp_btali_order_allocations WHERE order_id=%s"%oid).startswith('1/'), notice(r))
print({'passed':sum(1 for _,ok in results if ok),'total':len(results)})
