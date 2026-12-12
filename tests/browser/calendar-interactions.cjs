const fs = require('node:fs');
const http = require('node:http');
const assert = require('node:assert/strict');
module.exports = async browser => {
    const directory = 'storage/framework/testing/payroll-preview/';
    let base, mode = 'ok', writes = [], reads = [], slowJanuary = false;
    const read = name => {
        const raw=fs.readFileSync(directory+name,'utf8');
        if (!name.endsWith('.json')) return raw.replaceAll('http://127.0.0.1:18091',base);
        const data=JSON.parse(raw); data.html=data.html.replaceAll('http://127.0.0.1:18091',base);
        return JSON.stringify(data);
    };
    const server = http.createServer(async (req,res) => {
        const url = new URL(req.url,base);
        if (url.pathname === '/calendar/panel') {
            reads.push(url.searchParams);
            const key = url.searchParams.get('month') === '2027-01' ? 'january' : url.searchParams.get('day') === '2026-12-03' ? 'day' : 'december';
            if (key === 'january' && slowJanuary) await new Promise(r => setTimeout(r,300));
            res.setHeader('Content-Type','application/json');
            res.end(read(`calendar-fragment-${key}.json`)); return;
        }
        if (req.method === 'POST') {
            let body=''; for await (const chunk of req) body+=chunk;
            writes.push(body);
            await new Promise(r => setTimeout(r,100));
            res.setHeader('Content-Type','application/json');
            if (mode !== 'ok') {
                res.statusCode=Number(mode);
                res.end(JSON.stringify({errors:{note:['This note changed. Reload first.']}})); return;
            }
            const key = body.includes('\r\nDELETE\r\n') ? 'deleted' : body.includes('\r\nPATCH\r\n') ? 'edited' : 'created';
            res.end(read(`calendar-fragment-${key}.json`)); return;
        }
        res.setHeader('Content-Type','text/html'); res.end(read('calendar-bars.html'));
    });
    await new Promise(resolve => server.listen(0,'127.0.0.1',resolve));
    base=`http://127.0.0.1:${server.address().port}`;
    try {
        for (const width of [1440,390,320]) {
            const page=await browser.newPage({viewport:{width,height:900}});
            const errors=[]; page.on('pageerror',error=>errors.push(error.message));
            await page.route('**/*',route=>route.request().url().startsWith(base)?route.continue():route.abort());
            let documents=0; page.on('request',r=>{if(r.isNavigationRequest() && r.frame()===page.mainFrame()) documents++;});
            await page.goto(base+'/dashboard?range=custom&from=2026-10-01&to=2026-12-02');
            const originalUrl=page.url();
            await page.evaluate(()=>{window.originalChart=document.querySelector('.attendance-team-panel');window.originalSidebar=document.querySelector('.sidebar');});
            const panel=page.locator('[data-calendar-panel]');
            const waitMonth=month=>page.waitForFunction(value=>document.querySelector('[data-calendar-panel]').dataset.month===value,month);
            await page.getByRole('link',{name:'Next month',exact:true}).click();
            await waitMonth('2027-01');
            await page.getByRole('link',{name:'Previous month',exact:true}).click();
            await waitMonth('2026-12');
            await page.locator('[data-calendar-day="2026-12-03"]').click();
            await page.waitForFunction(()=>document.querySelector('[data-calendar-panel]').dataset.day==='2026-12-03');
            await page.locator('[data-calendar-day="2026-12-02"]').click();
            await panel.getByRole('button',{name:'Edit note: Private appointment',exact:true}).waitFor();
            const scroll=await page.evaluate(()=>scrollY);
            // Replaced markup still opens dialogs and supports create/edit/delete.
            await panel.getByRole('button',{name:'Add Note',exact:true}).click();
            await page.locator('dialog[open] input[name=title]').fill('Inline created');
            await page.locator('dialog[open] textarea').fill('Browser note');
            const count=writes.length;
            await page.locator('dialog[open] form').evaluate(form=>{form.requestSubmit();form.requestSubmit();});
            await panel.getByRole('button',{name:'Edit note: Inline created',exact:true}).waitFor();
            assert.equal(writes.length,count+1,'Double submit writes once');
            assert(writes.at(-1).includes('name="_token"'),'CSRF token is submitted');
            assert(writes.at(-1).includes('\r\ndashboard\r\n'),'Origin is submitted');
            assert(Math.abs(await page.evaluate(()=>scrollY)-scroll)<3,'Panel update preserves page scroll');
            await panel.getByRole('button',{name:'Edit note: Inline created',exact:true}).click();
            await page.locator('dialog[open] input[name=title]').fill('Inline edited');
            await page.getByRole('button',{name:'Save Note',exact:true}).filter({visible:true}).click();
            await panel.getByRole('button',{name:'Delete note: Inline edited',exact:true}).waitFor();
            const beforeDelete=writes.length;
            page.once('dialog',dialog=>dialog.dismiss());
            await panel.getByRole('button',{name:'Delete note: Inline edited',exact:true}).click();
            assert.equal(writes.length,beforeDelete,'Cancel delete does not submit');
            page.once('dialog',dialog=>dialog.accept());
            await panel.getByRole('button',{name:'Delete note: Inline edited',exact:true}).click();
            await panel.getByRole('button',{name:'Delete note: Inline edited',exact:true}).waitFor({state:'detached'});
            assert(writes.at(-1).includes('\r\nDELETE\r\n'),'Delete method preserved');
            assert(await page.evaluate(()=>window.originalChart===document.querySelector('.attendance-team-panel') && window.originalSidebar===document.querySelector('.sidebar')),'Chart and sidebar are not rerendered');
            assert.equal(documents,1,'Calendar interactions never navigate the document');
            assert.equal(page.url(),originalUrl,'Dashboard URL and chart filters stay unchanged');
            assert(reads.every(query=>query.get('range')==='custom'&&query.get('from')==='2026-10-01'&&query.get('to')==='2026-12-02'),'Calendar requests preserve filters');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,'No mobile overflow after note actions');
            await page.screenshot({path:directory+`calendar-inline-${width}.png`,fullPage:true});
            if (width===1440) {
                // A late response cannot overwrite a newer selected date.
                slowJanuary=true;
                await page.getByRole('link',{name:'Next month',exact:true}).click();
                await page.locator('[data-calendar-day="2026-12-03"]').click();
                await page.waitForFunction(()=>document.querySelector('[data-calendar-panel]').dataset.day==='2026-12-03');
                await page.waitForTimeout(400);
                assert.equal(await panel.getAttribute('data-day'),'2026-12-03'); slowJanuary=false;
                await panel.getByRole('button',{name:'Add Note',exact:true}).click();
                await page.locator('dialog[open] input[name=title]').fill('Keep my draft');
                for (const code of ['422','419','429','500']) {
                    mode=code;
                    await page.locator('dialog[open]').getByRole('button',{name:'Save Note',exact:true}).click();
                    await page.locator('dialog[open] [role=alert]').waitFor();
                    await page.waitForFunction(()=>!document.querySelector('dialog[open] form').hasAttribute('aria-busy'));
                    assert.equal(await page.locator('dialog[open] input[name=title]').inputValue(),'Keep my draft');
                }
                assert(await page.locator('dialog[open]').getByRole('button',{name:'Save Note',exact:true}).isDisabled(),'Uncertain write cannot be resubmitted blindly');
                const beforeReload=writes.length; mode='ok';
                await page.getByRole('button',{name:'Reload calendar',exact:true}).click();
                await page.locator('dialog[open]').waitFor({state:'detached'});
                assert.equal(writes.length,beforeReload,'Recovery reload is read-only');
                assert.equal(documents,1,'Errors never redirect away from dashboard');
            }
            assert.deepEqual(errors,[]);
            await page.close();
        }
        console.log('Calendar navigation/CRUD stay inline; privacy, input retention, duplicate submits and stale responses checked.');
    } finally {server.close();}
};
