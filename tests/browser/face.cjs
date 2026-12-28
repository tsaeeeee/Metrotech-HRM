// Only synthetic eye coordinates and a two-colour canvas. No device or server access.
const {chromium} = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch(process.env.CHROME_BIN
        ? {executablePath:process.env.CHROME_BIN} : {channel:'chrome'});
    try {
        const page = await browser.newPage({viewport:{width:375,height:720}});
        page.setDefaultTimeout(5000);
        await page.route('**/*', route => {
            const path = new URL(route.request().url()).pathname;
            if (path === '/') return route.fulfill({contentType:'text/html',body:
                '<link rel="stylesheet" href="/face-guide.css"><canvas id="camera" width="480" height="640"></canvas>'});
            if (path === '/challenge') return route.fulfill({json:{id:'test',poses:'CRCLCRC'}});
            if (path === '/face-vendor/vision.js') return route.fulfill({contentType:'text/javascript',body:`
                export const FilesetResolver = {forVisionTasks(){}};
                export const FaceLandmarker = {createFromOptions:()=>({
                    close(){window.closedModel=true;},
                    detectForVideo(){
                        const offset = -Math.tan(window.roll*Math.PI/180)*.3*480/640;
                        const eye = window.sample++===1 ? .001 : .025;
                        const y = .4 + offset;
                        return {faceLandmarks:[{
                            33:{x:.35,y:.4},263:{x:.65,y},133:{x:.45,y:.4},362:{x:.55,y},
                            159:{x:.4,y:.4},145:{x:.4,y:.4+eye},386:{x:.6,y},374:{x:.6,y:y+eye}
                        }]};
                    }
                })};
            `});
            if (!['/face-guide.css','/face-pilot.js'].includes(path)) return route.abort();
            return route.fulfill({body:fs.readFileSync('public/assets'+path),
                contentType:path.endsWith('.css')?'text/css':'text/javascript'});
        });
        await page.goto('http://face.test/');
        await page.evaluate(async () => {
            const {faceSequence,poseGuide} = await import('/face-pilot.js');
            for (const [pose,angle,eye] of [['R',16,1],['R',35,1],['L',-16,1],['L',-35,1],['C',7,1],['C',0,.15]]) {
                if (poseGuide(pose,angle,eye).ok) throw Error('Pose limits changed');
            }
            const camera = document.querySelector('#camera');
            const ctx = camera.getContext('2d');
            ctx.fillStyle='navy'; ctx.fillRect(0,0,480,640);
            ctx.fillStyle='orange'; ctx.fillRect(0,0,240,640);
            Object.assign(camera,{srcObject:{active:true},videoWidth:480,videoHeight:640,readyState:4});
            Object.defineProperty(camera,'currentTime',{get:()=>performance.now()/1000});
            window.start = (purpose='enroll')=>{
                window.sample=0; window.roll=0; window.closedModel=false;
                window.form=new FormData();
                window.done=faceSequence(camera,window.form,'/challenge',purpose,null,'',()=>{})
                    .then(()=>'success',err=>err.message);
            };
            window.start();
        });
        const waitFor = text => page.locator('.face-guide').getByText(text).first().waitFor();
        const tilt = degrees => page.evaluate(value=>{window.roll=value;},degrees);
        await waitFor('Right ear toward right shoulder');
        await tilt(-22);
        await waitFor('Other side');
        assert.ok(await page.locator('.fg-meter b').evaluate(dot=>parseFloat(dot.style.left)<50));
        for (const [width,height] of [[390,740],[320,568],[375,720]]) {
            await page.setViewportSize({width,height});
            assert.ok(await page.locator('.face-guide').evaluate(el=>
                el.scrollWidth<=el.clientWidth && el.scrollHeight<=el.clientHeight));
        }
        await tilt(38);
        await waitFor('A little less');
        assert.equal(await page.evaluate(()=>window.form.getAll('frames[]').length),1);
        for (const [step,angle] of [[2,22],[3,0],[4,-23],[5,0],[6,21],[7,0]]) {
            await waitFor('Step '+step+' / 7');
            await tilt(angle);
        }
        assert.equal(await page.evaluate(()=>window.done),'success');
        assert.equal(await page.evaluate(()=>window.form.getAll('frames[]').length),7);
        assert.ok(await page.evaluate(async()=>{
            const jpeg=await createImageBitmap(window.form.get('frames[]'));
            const ctx=document.createElement('canvas').getContext('2d');
            ctx.drawImage(jpeg,0,0);
            return ctx.getImageData(10,10,1,1).data[0]>230; // Orange stays on the left.
        }));
        for (const outcome of ['cancelled','disconnected','Time ran out']) {
            await page.evaluate(()=>window.start('in'));
            await waitFor('Right ear toward right shoulder');
            if (outcome==='cancelled') await page.getByText('Cancel',{exact:true}).click();
            if (outcome==='disconnected') await page.evaluate(()=>{document.querySelector('#camera').srcObject.active=false;});
            if (outcome==='Time ran out') await page.evaluate(()=>{performance.now=()=>99999999;});
            assert.match(await page.evaluate(()=>window.done),new RegExp(outcome));
            assert.ok(await page.evaluate(()=>window.closedModel && !document.querySelector('.face-guide')));
            await page.evaluate(()=>{document.querySelector('#camera').srcObject.active=true;});
        }
        console.log('Face guidance, mirrored direction, original JPEG, cleanup and retry checks passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
