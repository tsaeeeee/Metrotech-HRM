const {chromium}=require('playwright');
const fs=require('node:fs');
const http=require('node:http');
const assert=require('node:assert/strict');
(async()=>{
 const server=http.createServer((req,res)=>{
  const name=req.url==='/edit-profile'?'edit-profile':req.url.includes('/employees/create')?'profile':req.url==='/employees'?'employees':req.url.includes('/teams/')?'teams':req.url.includes('/worksites/')?'worksites':req.url.includes('/departments/create')?'departments':'host';
  res.setHeader('Content-Type','text/html');res.end(fs.readFileSync(`storage/framework/testing/payroll-preview/modal-${name}.html`));
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const base=`http://127.0.0.1:${server.address().port}`;
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try {
  for(const [width,height] of [[1440,900],[1366,768],[390,740],[320,568]]){
   const page=await browser.newPage({viewport:{width,height}});
   await page.route('**/*',route=>route.request().url().startsWith(base)?route.continue():route.abort());
   await page.goto(base);
   for(const name of ['departments','teams','worksites','employees']){
    await page.evaluate(({base,name})=>{const a=document.createElement('a');a.id='test-open';a.href=`${base}/management/${name}/create`;a.textContent=`Add ${name}`;document.querySelector('main').prepend(a);},{base,name});
    await page.locator('#test-open').click();
    const frame=page.frameLocator('#metrotech-edit-frame');
    await frame.locator('.form-actions button[type=submit]').waitFor();
    await page.waitForTimeout(150);
    if(name==='employees'){
     await frame.locator('#ktp_number').fill('0000000000000123');
     await frame.locator('#phone_number').fill('080000000000');
     assert(await frame.locator('body').evaluate(el=>el.scrollWidth<=innerWidth+1),'Employee form does not overflow horizontally');
     await frame.locator('#employee_number').scrollIntoViewIfNeeded();
     await page.screenshot({path:'storage/framework/testing/payroll-preview/employee-profile-'+width+'.png'});
    }
    const dialog=await page.locator('#metrotech-edit-dialog').boundingBox();
    assert(dialog.y>=0 && dialog.y+dialog.height<=height+1,'Dialog fits viewport');
    const slack=await frame.locator('main').evaluate(el=>innerHeight-el.getBoundingClientRect().height);
    assert(slack<25,`${name} has ${slack}px unnecessary blank space`);
    const submit=frame.locator('.form-actions button[type=submit]');
    await submit.scrollIntoViewIfNeeded();
    const hit=await submit.evaluate(el=>{const r=el.getBoundingClientRect();const top=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);return r.top>=0&&r.bottom<=innerHeight+1&&(top===el||el.contains(top));});
    assert(hit,`${name} submit is visible and clickable`);
    await page.screenshot({path:`storage/framework/testing/payroll-preview/modal-${name}-${width}.png`});
    await page.getByRole('button',{name:'Close form',exact:true}).click();
    await page.locator('#test-open').evaluate(el=>el.remove());
   }
   await page.goto(base+'/edit-profile');
   const remove=page.getByRole('checkbox',{name:'Remove saved KTP'});
   const size=await remove.boundingBox();
   assert(size.width<=18 && size.height<=18,'Saved KTP checkbox fits the label');
   if(width>=760) assert(Math.abs((await page.locator('#phone_number').boundingBox()).y-(await page.locator('#ktp_number').boundingBox()).y)<1,'Phone and KTP inputs align');
   await page.locator('fieldset').filter({has:remove}).screenshot({path:'storage/framework/testing/payroll-preview/ktp-'+width+'.png'});
   await page.goto(base+'/employees');
   const controls=page.locator('.employee-filters');
   const boxes=await Promise.all([controls.locator('input[type=search]'),controls.locator('.mt-select-button'),controls.getByRole('button',{name:'Filter',exact:true}),controls.getByRole('link',{name:'Reset',exact:true})].map(el=>el.boundingBox()));
   assert(boxes.every(b=>Math.abs(b.height-40)<1),'Employee filter controls have equal heights');
   assert(Math.abs(boxes[2].y-boxes[3].y)<1,'Filter and Reset share a row');
   if(width>=760) assert(boxes.every(b=>Math.abs(b.y-boxes[0].y)<1),'Employee input/select/actions share a baseline');
   await page.screenshot({path:`storage/framework/testing/payroll-preview/employee-filters-${width}.png`,fullPage:true});
   await page.close();
  }
  console.log('Actual Team, Department and Worksite forms fit desktop/mobile; submit buttons reachable.');
 } finally {await browser.close();server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
