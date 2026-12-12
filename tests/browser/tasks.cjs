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
                    if (kind === 'dashboard' && role === 'hr_admin') {
                        const account = page.locator('.profile-menu summary');
                        await account.click();
                        if (!await page.getByRole('button', {name:'Sign out'}).isVisible()) throw new Error('Sign out inaccessible');
                        await page.locator('.staff-search summary').click();
                        await page.locator('#employee-search').waitFor();
                        if (await page.locator('.profile-menu[open]').count()) throw new Error('Header menus overlap');
                        await page.keyboard.press('Escape');
                        if (await page.locator('.product-bar details[open]').count()) throw new Error('Escape did not close menu');
                        if (width >= 1024) {
                            const bar = await page.locator('.product-bar').boundingBox();
                            const rail = await page.locator('.sidebar').boundingBox();
                            const groups = await page.locator('.metric-group').evaluateAll(items => items.map(item => item.getBoundingClientRect()));
                            if (bar.height !== 60 || rail.y !== bar.height || rail.width !== 244) throw new Error('Shell geometry changed');
                            if (groups.length !== 2 || groups[0].y !== groups[1].y || Math.abs(groups[0].width - groups[1].width) > 1)
                                throw new Error('Uneven dashboard summaries');
                        }
                    }
                    if (width < 1024) await page.locator('.mobile-menu summary').click();
                    const nav = page.locator(width < 1024 ? '.mobile-menu nav' : '.sidebar-nav');
                    if (kind === 'dashboard' && role === 'hr_admin') {
                        const group = nav.getByRole('button',{name:'Organization'});
                        await group.click();
                        if (await nav.getByRole('link',{name:'Employees'}).count()) throw new Error('Group remained open');
                        await group.click();
                        if (!await nav.getByRole('link',{name:'Employees'}).isVisible()) throw new Error('Group did not reopen');
                    }
                    const taskLink = nav.getByRole('link', {name:role==='employee' ? /My Tasks/ : /Task(?! Review)/});
                    if (await taskLink.count() !== 1) throw new Error(`${name}: missing task link`);
                    if (await nav.getByRole('link',{name:'Attendance Requests',exact:true}).count()) throw new Error(`${name}: duplicate attendance request navigation`);
                    if (kind !== 'dashboard') {
                        const view = page.locator('#task-view');
                        const labels = await view.locator('option').allTextContents();
                        const expected = role==='employee' ? ['Pending Task','Attendance Request'] : ['Pending Task','Attendance Request','All requests','History'];
                        if (labels.length !== expected.length || expected.some((label,i)=>!labels[i].includes(label))) throw new Error(name+': wrong task views '+JSON.stringify(labels));
                        const active = await view.inputValue();
                        if (kind==='attendance') {
                            if (active !== 'attendance' || await page.locator('#approval-kind').count()) throw new Error(name+': incorrect attendance controls');
                            if (!(await page.getByText('No attendance requests in this view.').count())) throw new Error(`${name}: attendance workspace is absent`);
                            if (role!=='executive' && !(await page.getByRole('button',{name:'New request'}).count())) throw new Error(`${name}: new request button missing`);
                        }
                    }
                    if (await page.locator('.panel > .table-scroll').evaluateAll(nodes => nodes.some(node => {
                        const bounds = node.getBoundingClientRect();
                        const parent = node.parentElement.getBoundingClientRect();
                        return bounds.left < parent.left - 1 || bounds.right > parent.right + 1;
                    }))) throw new Error(name + ': table crosses its card edge');
                    const taskPath = new URL(await taskLink.getAttribute('href')).pathname;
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
                    if (kind === 'inbox' && role === 'hr_admin') {
                        // Stop the static fixture navigating; inspect the actual GET submissions.
                        await page.evaluate(() => {
                            window.filters = [];
                            document.addEventListener('submit', event => {
                                event.preventDefault();
                                window.filters.push([new URL(event.target.action).pathname, new URLSearchParams(new FormData(event.target)).toString()]);
                            }, true);
                        });
                        for (const [label, option] of [['Task type', /^Leave/], ['Task view', /^Attendance Request/]]) {
                            await page.getByRole('button', {name:label,exact:true}).click();
                            await page.getByRole('listbox', {name:label,exact:true}).getByRole('option', {name:option}).click();
                        }
                        const submitted = await page.evaluate(() => window.filters);
                        if (JSON.stringify(submitted) !== JSON.stringify([[taskPath,'tab=pending&kind=leave'],[taskPath,'tab=attendance']]))
                            throw new Error('Unexpected Task navigation: '+JSON.stringify(submitted));
                        await page.reload();
                    }
                    await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`, fullPage:true});
                }
            }
            if (errors.length) throw new Error(errors.join('\n'));
            await page.close();
        }
        console.log('Task cards, role badges, direct links and mobile overflow checks passed.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
