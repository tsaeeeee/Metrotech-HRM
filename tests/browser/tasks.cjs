const { chromium } = require('playwright');
const path = require('node:path');

(async () => {
    const browser = await chromium.launch({channel:'chrome', headless:true});
    try {
        for (const width of [1440, 390, 320]) {
            const page = await browser.newPage({viewport:{width, height:900}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            for (const role of ['hr_admin', 'executive', 'team_lead', 'employee']) {
                for (const kind of ['dashboard', 'inbox', 'attendance']) {
                    const name = `tasks-${kind}-${role}`;
                    await page.goto('file://'+path.resolve(`storage/framework/testing/payroll-preview/${name}.html`));
                    await page.evaluate(() => document.fonts.ready);
                    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth+1)) {
                        throw new Error(`${name} overflows at ${width}px`);
                    }
                    if (width < 1024) await page.locator('.mobile-menu summary').click();
                    const nav = page.locator(width < 1024 ? '.mobile-menu nav' : '.sidebar-nav');
                    const taskLink = nav.getByRole('link', {name:role==='employee' ? /My Tasks/ : /Task(?! Review)/});
                    if (await taskLink.count() !== 1) throw new Error(`${name}: missing task link`);
                    if (await nav.getByRole('link',{name:'Attendance Requests',exact:true}).count()) throw new Error(`${name}: duplicate attendance request navigation`);
                    if (kind !== 'dashboard') {
                        const tabs = page.locator('nav[aria-label="Task sections"] a');
                        const labels = await tabs.allInnerTexts();
                        const expected = role==='employee' ? ['Pending Task','Attendance Request'] : ['Pending Task','Attendance Request','All requests','History'];
                        if (labels.length !== expected.length || expected.some((label,i)=>!labels[i].includes(label))) throw new Error(`${name}: wrong tab order ${JSON.stringify(labels)}`);
                        const attendance = tabs.nth(1);
                        const target = new URL(await attendance.getAttribute('href'));
                        if (target.searchParams.get('tab')!=='attendance') throw new Error(`${name}: attendance must stay on Task route`);
                        if (kind==='attendance') {
                            if (await attendance.getAttribute('aria-current')!=='page') throw new Error(`${name}: attendance tab is not active`);
                            if (!(await page.getByText('No attendance requests in this view.').count())) throw new Error(`${name}: attendance workspace is absent`);
                            if (role!=='executive' && !(await page.getByRole('button',{name:'New request'}).count())) throw new Error(`${name}: new request button missing`);
                        }
                    }
                    const badge = taskLink.locator('.nav-task-count');
                    const empty = !await badge.count();
                    if (empty && !['employee','executive'].includes(role)) throw new Error(`${name}: missing badge`);
                    if (!empty) {
                    const box = await badge.boundingBox();
                    const parent = await taskLink.boundingBox();
                    if (box.x+box.width > parent.x+parent.width+1) throw new Error(`${name}: badge clipped`);
                    }
                    if (kind === 'dashboard') {
                        const card = page.locator('[data-pending-tasks]');
                        if (await card.count() !== 1) throw new Error(`${name}: expected one task card`);
                        const total = await card.getAttribute('data-pending-tasks');
                        if ((empty ? '0' : (await badge.innerText()).trim()) !== total) throw new Error(`${name}: inconsistent count`);
                        if (await card.locator('a.pending-task-summary').getAttribute('href') !== await taskLink.getAttribute('href')) {
                            throw new Error(`${name}: card/sidebar destinations differ`);
                        }
                    } else if (kind==='inbox' && !empty && !(await page.getByRole('link', {name:'Open task', exact:true}).count())) {
                        throw new Error(`${name}: missing direct task links`);
                    }
                    if (width < 1024) await page.locator('.mobile-menu summary').click();
                    await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`, fullPage:true});
                }
            }
            if (errors.length) throw new Error(errors.join('\n'));
            await page.close();
        }
        console.log('Task cards, role badges, direct links and mobile overflow checks passed.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
