const { chromium } = require('playwright');
const path = require('node:path');
const fs = require('node:fs');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,390]) {
            const page = await browser.newPage({viewport:{width,height:900}});
            for (const name of ['index','form','review','slip','email-batch','email-message']) {
                await page.goto('file://'+path.resolve('storage/framework/testing/payroll-preview/'+name+'.html'));
                await page.evaluate(() => document.fonts.ready);
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
                if (overflow) throw new Error(`${name} overflows at ${width}px`);
                if (name === 'email-batch') {
                    if (await page.getByRole('button',{name:'Send 2 payslips'}).count() !== 1) throw new Error('Missing bulk send confirmation');
                    if (await page.locator('input[name=confirmed]').isChecked()) throw new Error('Confirmation must be explicit');
                }
                if (name === 'form') {
                    const rows = page.locator('[data-payroll-line]');
                    if (await rows.count() !== 40) throw new Error('Expected 40 component rows');
                    await rows.first().locator('[data-remove-line]').click();
                    await page.locator('[data-add-line]').click();
                    if (await rows.count() !== 40) throw new Error('Component add/remove failed');
                    await rows.last().locator('[data-field="label"]').fill('Browser test adjustment');
                    await rows.last().locator('[data-field="amount"]').fill('12345');
                    const net = await page.locator('[data-payroll-net]').innerText();
                    if (!net.includes('1.912.345')) throw new Error('Preview total incorrect: '+net);
                }
                await page.screenshot({path:`storage/framework/testing/payroll-preview/${name}-${width}.png`,fullPage:true});
            }
            await page.close();
        }
        console.log('Payroll desktop/mobile overflow, component controls and totals passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
