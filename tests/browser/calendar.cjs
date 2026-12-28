const {chromium} = require('playwright');
const path = require('node:path');
(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        const dir = 'storage/framework/testing/payroll-preview';
        for (const width of [1440,390,320]) {
            const page = await browser.newPage({viewport:{width,height:900},reducedMotion:'no-preference'});
            await page.goto('file://'+path.resolve(dir+'/birthday.html'));
            const hero = page.locator('.birthday-hero');
            const motion = await hero.evaluate(el => {
                const animations=el.getAnimations({subtree:true}).filter(a=>a.animationName?.startsWith('birthday-'));
                for (const animation of animations) {
                    animation.pause();
                    animation.currentTime=1200;
                }
                return animations.map(a=>a.effect.getComputedTiming().endTime);
            });
            if (!motion.length || Math.max(...motion)>3000) throw new Error('Birthday motion missing or too long');
            if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw new Error('Birthday overflow at '+width);
            await page.screenshot({path:dir+'/birthday-'+width+'.png'});
            await page.emulateMedia({reducedMotion:'reduce'});
            if (await hero.evaluate(el=>el.getAnimations({subtree:true}).some(a=>a.animationName?.startsWith('birthday-'))))
                throw new Error('Birthday motion must respect reduced motion');
            await page.close();
        }
        for (const [width,height] of [[1862,1120],[1440,900],[1366,768],[390,900],[320,900]]) {
            const page = await browser.newPage({viewport:{width,height}});
            const errors=[]; page.on('pageerror',e=>errors.push(e.message));
            for (const kind of ['page','bars','passwords']) {
                await page.goto('file://'+path.resolve(`storage/framework/testing/payroll-preview/calendar-${kind}.html`));
                if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) {
                    await page.screenshot({path:`storage/framework/testing/payroll-preview/calendar-${kind}-${width}-overflow.png`,fullPage:true});
                    const elements=await page.evaluate(()=>[...document.querySelectorAll('main *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,12).map(e=>({tag:e.tagName,classes:e.getAttribute('class'),width:e.getBoundingClientRect().width})));
                    throw new Error(`${kind} overflows at ${width}: ${JSON.stringify(elements)}`);
                }
                if(kind!=='passwords') {
                    if(await page.getByText('Office note',{exact:true}).count()) throw new Error('Office note remains visible');
                    const note=page.locator('.calendar-note').first();
                    const edit=note.getByRole('button',{name:/^Edit note:/});
                    const remove=note.getByRole('button',{name:/^Delete note:/});
                    const [title,a,b]=await Promise.all([note.locator('.calendar-note-heading > strong').boundingBox(),edit.boundingBox(),remove.boundingBox()]);
                    if(Math.abs(a.y-b.y)>1 || a.x<title.x+title.width-1 || b.x<a.x+a.width) throw new Error('Note actions must share a row at the right');
                    if((await edit.innerText()).trim() || (await remove.innerText()).trim()) throw new Error('Note actions must be icons');
                    await edit.click();
                    await page.locator('dialog[open]').waitFor();
                    await page.keyboard.press('Escape');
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
                    const labels = await page.locator('.attendance-trend-svg .trend-date-axis:not([hidden])').evaluateAll(els => els.map(el => {
                        const rect = el.getBoundingClientRect();
                        return {left:rect.left,right:rect.right, text:el.textContent};
                    }));
                    if (labels.length < 2 || labels[0].text !== '01 Oct' || labels.at(-1).text !== '02 Dec')
                        throw new Error('Date range lost: '+JSON.stringify(labels));
                    for (let i=1;i<labels.length;i++) {
                        if (labels[i].left < labels[i-1].right - 1) throw new Error('Chart dates overlap: '+JSON.stringify([labels[i-1],labels[i]]));
                    }
                    const axesAligned = await plot.evaluate(el => {
                        const bottom=el.querySelector('.trend-grid').getBoundingClientRect().bottom;
                        const zero=el.querySelector('.trend-axis').getBoundingClientRect();
                        const dates=[...el.querySelectorAll('.trend-date-axis:not([hidden])')];
                        return zero.top <= bottom && zero.bottom >= bottom &&
                            dates.every(label=>label.getBoundingClientRect().top > bottom);
                    });
                    if (!axesAligned) throw new Error('Date labels or zero axis overlap the plot');
                    const report = page.locator('.trend-report-details');
                    if (await report.count()) {
                        const panel = page.locator('.attendance-team-panel');
                        const original = await panel.boundingBox();
                        await report.locator('summary').click();
                        if (!await page.locator('.trend-report-popover').isVisible()) throw new Error('Report popover is missing');
                        const expanded = await panel.boundingBox();
                        if (Math.abs(original.height-expanded.height)>1) throw new Error('Opening report details resizes dashboard chart panel');
                        await report.locator('summary').click();
                    }
                    const days = page.locator('.attendance-reference .ops-calendar-day');
                    if (await days.count()) {
                        const overlaps = await days.evaluateAll(elements => {
                            const grid = elements[0].closest('.ops-calendar-grid').getBoundingClientRect();
                            return elements.filter(element => {
                                const box=element.getBoundingClientRect(), text=element.querySelector('span');
                                return box.left < grid.left-1 || box.right > grid.right+1
                                    || getComputedStyle(text).whiteSpace !== 'nowrap'
                                    || text.scrollHeight > text.clientHeight+2;
                            }).map(element=>element.dataset.calendarDay);
                        });
                        if (overlaps.length) throw new Error('Calendar date wraps/overflows: '+overlaps.join(','));
                        const stable = await days.first().evaluate(() => {
                            const panel=document.querySelector('.attendance-reference .dashboard-calendar-panel');
                            const detail=panel?.querySelector('.ops-calendar-detail');
                            if (!panel || !detail) return true;
                            const before=panel.getBoundingClientRect().height;
                            const extra=document.createElement('p');
                            extra.textContent='Long calendar note '.repeat(150);
                            detail.append(extra);
                            const after=panel.getBoundingClientRect().height;
                            extra.remove();
                            return Math.abs(before-after)<1;
                        });
                        if (!stable) throw new Error('Calendar detail content resized its dashboard panel');
                    }
                    if (width >= 1366 && await page.locator('.attendance-reference').count()) {
                        const proportions = await page.locator('.attendance-team-panel').evaluate(panel => {
                            const svg=panel.querySelector('.attendance-trend-svg');
                            const outer=panel.getBoundingClientRect();
                            const graph=svg.getBoundingClientRect();
                            const calendar=document.querySelector('.attendance-reference .ops-calendar-day');
                            return {
                                panelWidth:outer.width, graphWidth:graph.width,
                                dayFont:calendar ? parseFloat(getComputedStyle(calendar).fontSize) : 0,
                                actualSvgHeight:graph.height
                            };
                        });
                        if (proportions.graphWidth < proportions.panelWidth * .82)
                            throw new Error('Attendance chart is too narrow: '+JSON.stringify(proportions));
                        if (proportions.dayFont < 11)
                            throw new Error('Calendar dates are too small: '+JSON.stringify(proportions));
                        // Compact full-range SVG introduced in the preceding UI update.
                        if (proportions.actualSvgHeight < 160)
                            throw new Error('Attendance chart is too flat: '+JSON.stringify(proportions));
                    }
                    if (width>=1366 && await page.locator('.attendance-reference').count()) {
                        const panels=page.locator('.attendance-reference > .panel');
                        const plotPanel=await panels.nth(0).boundingBox();
                        const calendarPanel=await panels.nth(1).boundingBox();
                        const chartTitle=await page.locator('#attendance-chart-title').boundingBox();
                        const calendarTitle=await page.locator('#ops-calendar-title').boundingBox();
                        if (Math.abs(plotPanel.height-calendarPanel.height)>2)
                            throw new Error('Dashboard chart/calendar card heights differ');
                        if (Math.abs(chartTitle.y-calendarTitle.y)>4)
                            throw new Error('Dashboard panel titles do not share a baseline');
                        const calendarDetail=page.locator('.attendance-reference .ops-calendar-detail');
                        const detail=await calendarDetail.boundingBox();
                        const dateGrid=await page.locator('.attendance-reference .ops-calendar-grid').boundingBox();
                        if (detail.y < dateGrid.y+dateGrid.height+5)
                            throw new Error('Calendar notes are too close to date grid');
                        if (detail.height < 90)
                            throw new Error('Calendar notes area is too cramped');
                    }
                    if (width===1366 && await page.locator('.dashboard-panels').count()) {
                        const panels=await page.locator('.dashboard-panels').boundingBox();
                        if (panels.y+panels.height>height+8) throw new Error('Dashboard panels extend below laptop fold: '+(panels.y+panels.height));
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
                await page.keyboard.press('Escape');
                await page.mouse.move(0,0);
                await page.evaluate(() => {
                    document.activeElement?.blur();
                    window.scrollTo({top:0, behavior:'instant'});
                });
                await page.screenshot({path:`storage/framework/testing/payroll-preview/calendar-${kind}-${width}.png`,fullPage:true});
            }
            if (errors.length) throw new Error(errors.join('\n'));
            await page.close();
        }
        await require('./calendar-interactions.cjs')(browser);
        console.log('Calendar notes, password dialogs, keyboard bars and responsive layouts passed.');
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
