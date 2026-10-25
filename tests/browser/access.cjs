const { chromium } = require('playwright');
const path = require('node:path');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,390]) {
            const page = await browser.newPage({viewport:{width,height:900}});
            for (const name of ['access-create','access-executive']) {
                await page.goto('file://'+path.resolve('storage/framework/testing/payroll-preview/'+name+'.html'));
                const teams = page.locator('[data-access-teams]');
                if (await teams.isVisible()) throw new Error('Teams should initially be hidden');
                for (const role of ['Team Lead','Employee','Executive']) {
                    await page.getByRole('button', {name:'Account role',exact:true}).click();
                    await page.getByRole('listbox', {name:'Account role',exact:true}).getByRole('option', {name:role,exact:true}).click();
                    if (await teams.isVisible() !== (role === 'Team Lead')) throw new Error('Incorrect team visibility for '+role);
                    if (await teams.evaluate(el=>el.disabled) !== (role !== 'Team Lead')) throw new Error('Inactive team inputs submitted');
                }
                if (await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Access form overflow');
                await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`,fullPage:true});
            }
            for (const name of ['executive-dashboard','executive-review']) {
                await page.goto('file://'+path.resolve('storage/framework/testing/payroll-preview/'+name+'.html'));
                if (width < 600) await page.locator('.mobile-menu > summary').click();
                const nav = page.locator(width < 600 ? '.mobile-menu nav' : '.sidebar-nav');
                for (const label of ['My Profile','My Attendance','My Schedule','Timesheets','Leave','User Access']) {
                    if (await nav.getByRole('link', {name:label,exact:true}).count()) throw new Error('Unexpected Executive link: '+label);
                }
                if (!await nav.getByRole('link', {name:'Task Review',exact:true}).isVisible()) throw new Error('Missing approval entry');
                if (await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Executive page overflow');
                await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`,fullPage:true});
            }
            await page.close();
        }
        console.log('Account role and managed team controls passed on desktop and mobile.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
