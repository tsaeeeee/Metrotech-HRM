const {chromium} = require('playwright');
const path = require('node:path');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,390,320]) {
            const page = await browser.newPage({viewport:{width,height:900}});
            const errors=[]; page.on('pageerror',e=>errors.push(e.message));
            for (const kind of ['page','bars','passwords']) {
                await page.goto('file://'+path.resolve(`storage/framework/testing/payroll-preview/calendar-${kind}.html`));
                if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) {
                    await page.screenshot({path:`storage/framework/testing/payroll-preview/calendar-${kind}-${width}-overflow.png`,fullPage:true});
                    const elements=await page.evaluate(()=>[...document.querySelectorAll('main *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,12).map(e=>({tag:e.tagName,classes:e.getAttribute('class'),width:e.getBoundingClientRect().width})));
                    throw new Error(`${kind} overflows at ${width}: ${JSON.stringify(elements)}`);
                }
                if (kind==='bars') {
                    const bars=page.locator('[data-trend-point]');
                    if (!await bars.count()) throw new Error('No bars');
                    const plot=page.locator('.attendance-trend-plot');
                    const before=await plot.boundingBox();
                    await bars.first().focus();
                    const after=await plot.boundingBox();
                    if (Math.abs(before.width-after.width)>1 || Math.abs(before.height-after.height)>1) throw new Error('Inspecting a bar changes the chart size');
                    try { await page.locator('.trend-tooltip').waitFor({state:'visible',timeout:2000}); } catch {
                        const state=await page.evaluate(()=>({width:innerWidth,scroll:scrollY,focus:document.activeElement?.outerHTML,tooltip:document.querySelector('.trend-tooltip')?.outerHTML,point:document.querySelector('[data-trend-point]')?.getBoundingClientRect().toJSON()}));
                        throw new Error('Keyboard tooltip missing: '+JSON.stringify(state));
                    }
                    await page.keyboard.press('Escape');
                    if (await page.locator('.trend-tooltip').isVisible()) throw new Error('Tooltip did not dismiss');
                    // Pending focus animation/scroll events must not reopen an explicitly dismissed tooltip.
                    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                    if (await page.locator('.trend-tooltip').isVisible()) throw new Error('Tooltip reopened after Escape');
                    if (await bars.count() > 1) {
                        await page.keyboard.press('ArrowRight');
                        await page.locator('.trend-tooltip').waitFor({state:'visible',timeout:2000});
                    }
                } else {
                    await page.locator('[data-open-dialog]').first().click();
                    const dialog=page.locator('dialog[open]');
                    if (!await dialog.isVisible()) throw new Error('Dialog missing');
                    const box=await dialog.boundingBox();
                    if (box.x<0 || box.x+box.width>width+1) throw new Error('Dialog overflows');
                    await page.keyboard.press('Escape');
                    if (await page.locator('dialog[open]').count()) throw new Error('Dialog did not close');
                }
                await page.screenshot({path:`storage/framework/testing/payroll-preview/calendar-${kind}-${width}.png`,fullPage:true});
            }
            if (errors.length) throw new Error(errors.join('\n'));
            await page.close();
        }
        console.log('Calendar notes, password dialogs, keyboard bars and responsive layouts passed.');
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
