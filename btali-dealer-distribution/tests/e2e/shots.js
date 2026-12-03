const { chromium, devices } = require('playwright');
const B=(process.env.BTALI_E2E_URL||'http://localhost:8099').replace(/\/$/,''), out=__dirname+'/shots/';
(async () => {
  const browser = await chromium.launch();
  const errors=[];
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const p = await ctx.newPage();
  p.on('pageerror', e=>errors.push('pageerror '+e.message)); p.on('console', m=>{ if(m.type()==='error') errors.push('console '+m.text()); });
  await p.goto(B+'/?p=10'); await p.waitForTimeout(800);
  await p.screenshot({path: out+'01-popup.png'});
  const inp = p.locator('#btali-pin-modal input').first();
  await inp.fill('400001'); await p.keyboard.press('Enter'); await p.waitForTimeout(1000);
  await p.screenshot({path: out+'02-unserviceable.png'});
  await inp.fill('452001'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
  await p.screenshot({path: out+'03-verified-product.png', fullPage: false});
  const dctx = await browser.newContext({ ...devices['iPhone 13'] });
  const d = await dctx.newPage();
  d.on('pageerror', e=>errors.push('dealer pageerror '+e.message));
  await d.goto(B+'/dealer-login/'); await d.screenshot({path: out+'04-dealer-login.png'});
  await d.fill('input[name=log]','darbar'); await d.fill('input[name=pwd]',os.environ['BTALI_E2E_DEALER_PASS']);
  await Promise.all([d.waitForNavigation(), d.click('button[type=submit], input[type=submit]')]);
  await d.screenshot({path: out+'05-dealer-overview.png', fullPage: true});
  await d.goto(B+'/dealer-dashboard/orders/'); await d.screenshot({path: out+'06-dealer-orders.png', fullPage: true});
  const oid=require('fs').readFileSync(__dirname+'/last_order.txt','utf8').trim();
  await d.goto(B+'/dealer-dashboard/orders/?order='+oid); await d.screenshot({path: out+'07-dealer-order.png', fullPage: true});
  await d.goto(B+'/dealer-dashboard/inventory/'); await d.screenshot({path: out+'08-dealer-inventory.png', fullPage: true});
  // nav toggle
  const t = d.locator('.bd-nav-toggle, [aria-controls="bd-sidebar"]').first();
  if (await t.count()) { await t.click(); await d.waitForTimeout(400); await d.screenshot({path: out+'09-dealer-nav-open.png'}); } else errors.push('no nav toggle');
  // horizontal overflow check
  for (const u of ['/dealer-dashboard/','/dealer-dashboard/orders/','/dealer-dashboard/inventory/','/dealer-dashboard/reports/','/dealer-dashboard/orders/?order='+oid]) {
    await d.goto(B+u); const w = await d.evaluate(()=>[document.documentElement.scrollWidth, window.innerWidth]);
    if (w[0] > w[1]+1) errors.push('overflow '+u+' '+w);
  }
  console.log(JSON.stringify(errors));
  await browser.close();
})();
