const {chromium} = require('playwright');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,390,320]) for (const role of ['employee','hr_admin']) {
            const page = await browser.newPage({viewport:{width,height:900}});
            const errors=[]; page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/leave-preview?**',route=>route.fulfill({headers:{'Access-Control-Allow-Origin':'*'},status:200,contentType:'application/json',body:JSON.stringify({days:1,unit:'calendar',requires_confirmation:true})}));
            await page.goto('file://'+path.resolve(`storage/framework/testing/payroll-preview/flow-leave-${role}.html`));
            await page.locator('[data-wf-open="leave-request"]').click();
            const dialog=page.locator('#leave-request');
            assert(await dialog.isVisible(),'Request leave opens');
            const type=dialog.locator('#leave-type + .mt-select-anchor button');
            await type.click();
            const menu=dialog.locator('.mt-select-menu');
            const box=await menu.boundingBox(), modal=await dialog.boundingBox();
            assert(box && box.x>=modal.x && box.x+box.width<=modal.x+modal.width+1 && box.y>=modal.y && box.y+box.height<=modal.y+modal.height+1,'Dropdown stays inside dialog');
            await menu.evaluate(el=>{el.scrollTop=el.scrollHeight;});
            await page.waitForTimeout(100);
            assert(await menu.isVisible(),'Scrolling options must not close the menu');
            await page.screenshot({path:`storage/framework/testing/payroll-preview/flow-dropdown-${role}-${width}.png`});
            await page.keyboard.press('Escape');
            assert(await dialog.isVisible(),'First Escape only closes select');
            await type.click();
            await menu.getByRole('option',{name:'Sick leave',exact:true}).click();
            assert(await dialog.locator('input[type=file]').isVisible(),'Sick leave offers upload');
            assert(!await dialog.locator('[data-reference-field]').isVisible(),'Sick leave does not ask for a text reference');
            await page.route('**/leave-preview?**',route=>route.fulfill({headers:{'Access-Control-Allow-Origin':'*'},status:422,contentType:'application/json',body:JSON.stringify({errors:{workflow:['Please check these dates.']}})}));
            await dialog.locator('[name=date_from]').fill('2026-11-16');
            await dialog.locator('[name=date_to]').fill('2026-11-16');
            await dialog.locator('[name=reason]').fill('Medical leave for recovery');
            await dialog.locator('[name=reason]').blur();
            await page.waitForFunction(()=>document.querySelector('#leave-preview').textContent.includes('Please check these dates.'));
            assert(await dialog.locator('#leave-submit').isEnabled(),'Preview validation failure does not silently disable Submit');
            await page.locator('#leave-request-form').evaluate(form=>form.addEventListener('submit',e=>{e.preventDefault();form.dataset.submitted='true';}, {once:true}));
            await dialog.locator('#leave-submit').click();
            assert.equal(await page.locator('#leave-request-form').getAttribute('data-submitted'),'true','Leave form reaches native submit');
            assert(!await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),'Leave page has no horizontal overflow');
            await page.screenshot({path:`storage/framework/testing/payroll-preview/flow-leave-${role}-${width}.png`,fullPage:true});
            await page.goto('file://'+path.resolve(`storage/framework/testing/payroll-preview/flow-attendance-${role}.html`));
            await page.locator('[data-open-dialog="attendance-request"]').click();
            const request=page.locator('#attendance-request-form');
            assert(await request.isVisible(),'Attendance request opens');
            if (role==='employee') {
                await request.locator('[name=claimed_in]').fill('2026-11-02T08:00');
                await request.locator('[name=claimed_out]').fill('2026-11-02T17:00');
                await request.locator('[name=unpaid_break_minutes]').fill('60');
            } else assert.equal(await request.locator('[name=kind]').inputValue(),'rest_work','HR sees delegated work request, not personal-only correction');
            await request.locator('[name=reason]').fill('Actual work confirmed by supervisor');
            await request.evaluate(form=>form.addEventListener('submit',e=>{e.preventDefault();form.dataset.submitted='true';},{once:true}));
            await request.getByRole('button',{name:'Submit request'}).click();
            assert.equal(await request.getAttribute('data-submitted'),'true','Attendance form reaches native submit');
            assert(!await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),'Attendance page has no horizontal overflow');
            await page.screenshot({path:`storage/framework/testing/payroll-preview/flow-attendance-${role}-${width}.png`,fullPage:true});
            assert.deepEqual(errors,[],'No uncaught JavaScript errors');
            await page.close();
        }
        console.log('Leave uploads, contained dropdown scrolling, attendance submissions and 320/390/1440px layouts passed.');
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exit(1);});
