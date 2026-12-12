const { chromium } = require('playwright');
const path = require('node:path');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,390]) {
            const page = await browser.newPage({viewport:{width,height:900}});
            await page.goto('file://'+path.resolve('storage/framework/testing/payroll-preview/login.html'));
            const [logo, title, card] = await Promise.all(['.login-logo', '.sign-in-brand span', '.login-panel']
                .map(selector => page.locator(selector).boundingBox()));
            const middle = box => box.x + box.width / 2;
            if (title.y < logo.y + logo.height || [logo,title].some(box => Math.abs(middle(box)-middle(card)) > 1))
                throw new Error('Login logo and product name must stack in the center');
            await page.screenshot({path:`storage/framework/testing/payroll-preview/login-${width}.png`,fullPage:true});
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
                if (!await nav.getByRole('link', {name:/^Task(?:\s|$)/}).isVisible()) throw new Error('Missing approval entry');
                if (await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Executive page overflow');
                await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`,fullPage:true});
            }
            // Shared Add/Edit modal works on desktop and mobile, without leaving
            // the listing page. Native links remain usable if JS is unavailable.
            await page.goto('file://'+path.resolve('storage/framework/testing/payroll-preview/executive-dashboard.html'));
            await page.evaluate(() => {
                const link=document.createElement('a');
                link.href='file:///management/departments/create';
                link.textContent='Add Department';
                link.id='edit-modal-smoke-link';
                document.querySelector('main').prepend(link);
            });
            await page.locator('#edit-modal-smoke-link').click();
            const editDialog=page.locator('#metrotech-edit-dialog');
            if (!await editDialog.isVisible()) throw new Error('Add Department did not open the shared modal');
            if (!new URL(await page.locator('#metrotech-edit-frame').getAttribute('src')).searchParams.has('modal'))
                throw new Error('Add/Edit iframe is missing its modal query flag');
            const modalBox=await editDialog.boundingBox();
            if (modalBox.x<0 || modalBox.x+modalBox.width>width+1)
                throw new Error('Add/Edit modal overflows at '+width);
            // Regression: position:fixed + inset:0 + height:auto used to
            // stretch short forms to the full viewport on every screen.
            if (modalBox.height > 370)
                throw new Error('Short form modal stretched beyond content: '+modalBox.height+'px at '+width);
            await editDialog.evaluate(el => el.style.setProperty('--mt-edit-body-height','400px'));
            const expanded=await editDialog.boundingBox();
            if (Math.abs(expanded.height-460)>4)
                throw new Error('Modal failed to follow body content height: '+expanded.height+'px');
            await editDialog.evaluate(el => el.style.setProperty('--mt-edit-body-height','200px'));
            const compact=await editDialog.boundingBox();
            if (Math.abs(compact.height-260)>4)
                throw new Error('Modal kept extra blank space after shrinking: '+compact.height+'px');
            await editDialog.evaluate(el => el.style.setProperty('--mt-edit-body-height','1200px'));
            const capped=await editDialog.boundingBox();
            if (capped.height>830 || capped.height<700)
                throw new Error('Long form must scroll within viewport-capped modal: '+capped.height+'px');
            await editDialog.evaluate(el => el.style.setProperty('--mt-edit-body-height','200px'));
            const alignment=await editDialog.evaluate(el => {
                const button=el.querySelector('[data-edit-dialog-close]').getBoundingClientRect();
                const cross=el.querySelector('[data-edit-dialog-close] svg').getBoundingClientRect();
                return Math.max(
                    Math.abs((button.left+button.right-cross.left-cross.right)/2),
                    Math.abs((button.top+button.bottom-cross.top-cross.bottom)/2)
                );
            });
            if (alignment>1.5) throw new Error('Modal close X is not centered: '+alignment);
            await editDialog.getByRole('button',{name:'Close form'}).click();
            if (await editDialog.isVisible()) throw new Error('Add/Edit modal failed to close');
            await page.close();
        }
        console.log('Account role, managed teams and modal forms passed on desktop and mobile.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
