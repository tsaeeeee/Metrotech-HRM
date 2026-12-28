// Static, first-party assets. Only captured JPEGs travel to the signed-in Laravel endpoint.
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

async function post(url, body, token) {
    const response = await fetch(url, {
        method: 'POST', body, credentials:'same-origin', cache:'no-store',
        headers: {'X-CSRF-TOKEN':token, Accept:'application/json'}
    });
    const data = await response.json().catch(()=>null);
    if (!response.ok || !data) throw new Error(data?.message || 'Face check failed. Refresh and try again.');
    return data;
}

async function landmarks() {
    const {FilesetResolver,FaceLandmarker} = await import('./face-vendor/vision.js');
    const assets = new URL('./face-vendor/', import.meta.url).href;
    return FaceLandmarker.createFromOptions(await FilesetResolver.forVisionTasks(assets+'wasm'), {
        baseOptions:{modelAssetPath:assets+'face_landmarker.task',delegate:'CPU'},
        runningMode:'VIDEO', numFaces:2
    });
}

// Roll is positive to the user's right in the mirrored preview. The detector
// and verifier both see the original camera pixels, never the mirrored view.
export function faceRoll(points, width, height) {
    return -Math.atan2((points[263].y-points[33].y)*height,
        (points[263].x-points[33].x)*width)*180/Math.PI;
}

const targets = {
    L: {min:-35, max:-16, title:'Left ear toward left shoulder'},
    C: {min:-7, max:7, title:'Face forward, head upright'},
    R: {min:16, max:35, title:'Right ear toward right shoulder'},
};

export function poseGuide(pose, roll, eye) {
    const target = targets[pose];
    const aligned = roll > target.min && roll < target.max;
    if (!aligned) {
        if (pose === 'C') return {hint:'Bring your head back to the center.'};
        const directed = pose === 'R' ? roll : -roll;
        if (directed <= -7) return {hint:'Other side. Keep looking forward.'};
        if (directed >= 35) return {hint:'A little less tilt. Keep looking forward.'};
        return {hint:'Keep your nose facing the camera. Tilt a little more.'};
    }
    if (!(eye > 0.15)) return {hint:'Open your eyes and look at the lens.'};
    return {ok:true, hint:'Hold still…'};
}

function openGuide(canvas) {
    const dialog = document.createElement('dialog');
    dialog.className = 'face-guide';
    dialog.setAttribute('aria-labelledby','face-guide-title');
    dialog.innerHTML = `
        <div class="fg-bar"><strong>Face check</strong><span class="fg-step"></span><time></time></div>
        <div class="fg-camera">
            <svg class="fg-example" aria-hidden="true" viewBox="0 0 76 76" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round">
                <path d="M9 69 Q12 59 25 58 M51 58 Q64 59 67 69"/>
                <g>
                    <rect x="19" y="9" width="38" height="46" rx="19"/>
                    <path d="M30 28 v3 M46 28 v3 M32 40 Q38 45 44 40"/>
                    <path stroke="#32e5aa" d="M13 30 H22 M54 30 H63"/>
                </g>
            </svg>
        </div>
        <div class="fg-meter" aria-hidden="true"><i></i><b hidden></b></div>
        <div class="fg-labels" aria-hidden="true"><span>Left</span><span>Upright</span><span>Right</span></div>
        <div role="status"><h2 id="face-guide-title"></h2><p></p></div>
        <div class="fg-bar"><span>Phone upright · Copy the face</span><button type="button">Cancel</button></div>`;
    const find = selector => dialog.querySelector(selector);
    find('.fg-camera').append(canvas);
    const title=find('h2'), hint=find('p'), step=find('.fg-step'), timer=find('time');
    const band=find('i'), dot=find('b'), example=find('.fg-example g');
    const write = (el, value) => { if (el.textContent !== value) el.textContent=value; };
    let cancelled = false;
    dialog.addEventListener('cancel', event=>{event.preventDefault(); cancelled=true;});
    find('button').onclick=()=>{cancelled=true;};
    document.body.append(dialog);
    if (dialog.showModal) dialog.showModal();
    else dialog.setAttribute('open','');
    return {
        get cancelled() { return cancelled; },
        render(index, total, seconds, pose, message, roll, ok=false) {
            const target=targets[pose] || targets.C;
            write(step, 'Step '+(index+1)+' / '+total);
            write(timer, seconds+'s');
            write(title, pose ? target.title : 'Blink once slowly');
            write(hint, message);
            example.style.transform='rotate('+((target.min+target.max)/2)+'deg)';
            // Map -45…45 degrees to the gauge. Never draw on the JPEG.
            band.style.left=(45+target.min)/90*100+'%';
            band.style.width=(target.max-target.min)/90*100+'%';
            dot.hidden=!Number.isFinite(roll);
            if (!dot.hidden) dot.style.left=(45+Math.max(-45,Math.min(45,roll)))/90*100+'%';
            dialog.classList.toggle('fg-ok',ok);
        },
        close() { dialog.remove(); }
    };
}

export async function faceSequence(video, form, url, purpose, shift, token, say) {
    say('Preparing face check…');
    const model = await landmarks().catch(()=>{throw new Error('Face check unavailable. Contact HR for photo attendance.');});
    const canvas = document.createElement('canvas');
    let guide;
    try {
        const body = new FormData();
        body.set('purpose',purpose);
        if (shift) body.set('shift_assignment_id',shift);
        const {poses,id} = await post(url,body,token);
        const valid = purpose==='enroll' ? /^CBC([LR]C){3}$/ : /^(CBC(LL|RR)CC|CC(LL|RR)CBC)$/;
        if (!valid.test(poses)) throw new Error('Face check updated. Reload and try again.');
        let step=0;
        const steps = Array.from(poses,(p,i)=>{
            if (i && p!==poses[i-1] && p!=='B' && poses[i-1]!=='B') step++;
            return step;
        });
        form.set('challenge',id);
        const ctx = canvas.getContext('2d',{willReadFrequently:true});
        const until = performance.now()+52000;
        let index=0, stable=0, stalledAt=null, lastTime;
        guide = openGuide(canvas);
        const check = () => {
            if (guide.cancelled) throw new Error('Face check cancelled.');
            if (document.hidden) throw new Error('Face check stopped. Keep this tab open and retry.');
            if (!video.srcObject || video.srcObject.active === false)
                throw new Error('Camera disconnected. Reopen the camera and retry.');
            if (performance.now() >= until) {
                const action = targets[poses[index]]?.title || 'Blink once slowly';
                throw new Error('Time ran out. Retry and follow the new directions. Last step: '+action+'.');
            }
        };
        while (index < poses.length) {
            await sleep(poses[index]==='B' ? 32 : 65);
            check();
            const now=performance.now();
            const pose=poses[index]==='B' ? null : poses[index];
            const render=(hint,roll,ok)=>guide.render(steps[index],step+1,Math.ceil((until-now)/1000),pose,hint,roll,ok);
            // A momentary camera stall on mobile must not count as a second stable frame.
            if (video.readyState<2 || !video.videoWidth || !video.videoHeight || video.currentTime===lastTime) {
                stable=0;
                stalledAt ??= now;
                if (now-stalledAt>2000) throw new Error('Camera stopped. Check your camera and retry.');
                if (now-stalledAt>300) render('Waiting for the camera…');
                continue;
            }
            stalledAt=null;
            lastTime=video.currentTime;
            const scale=Math.min(1,640/Math.max(video.videoWidth,video.videoHeight));
            const width=Math.round(video.videoWidth*scale), height=Math.round(video.videoHeight*scale);
            if (canvas.width!==width || canvas.height!==height) {
                canvas.width=width;
                canvas.height=height;
                stable=0;
            }
            ctx.drawImage(video,0,0,width,height);
            const faces = model.detectForVideo(canvas,now).faceLandmarks;
            if (faces.length!==1) {
                stable=0;
                render(faces.length?'Only one face please.':'Center your face in the camera.');
                continue;
            }
            const p=faces[0];
            const distance=(a,b)=>Math.hypot((p[a].x-p[b].x)*width,(p[a].y-p[b].y)*height);
            if (distance(33,263)<54) {stable=0; render('Move a little closer.'); continue;}
            const roll=faceRoll(p,width,height);
            const left=distance(159,145)/distance(33,133), right=distance(386,374)/distance(362,263);
            const nearBlink=poses[index-1]==='B' || poses[index+1]==='B';
            let {ok,hint}=poseGuide(pose || 'C',roll,(left+right)/2);
            if (!pose) {
                ok=Math.abs(roll)<7 && left<.14 && right<.14;
                hint='Stay upright. Close both eyes briefly, then reopen.';
            } else if (nearBlink && ok && !(left>.20 && right>.20)) {
                ok=false;
                hint='Open both eyes and look at the lens.';
            }
            render(hint,roll,ok);
            stable=ok ? stable+1 : 0;
            if (stable<(!pose || pose===poses[index-1] ? 1 : 2)) continue;
            const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.84));
            check();
            if (!blob || blob.size>290*1024) throw new Error('Camera frame too large. Retry.');
            form.append('frames[]',blob,'frame.jpg');
            ++index;
            stable=0;
        }
        say('Verifying…');
    } finally {
        guide?.close();
        canvas.width=canvas.height=0;
        model.close();
    }
}

const action=document.getElementById('face-register') || document.getElementById('face-trial');
if (action) action.addEventListener('click',async()=>{
    const trial=action.id==='face-trial';
    const video=document.getElementById('face-preview');
    const say=text=>{document.getElementById('face-help').textContent=text;};
    if (!trial && !document.getElementById('face-accept').checked) return say('Choose whether to participate first.');
    action.disabled=true;
    const started=performance.now();
    say('Opening camera…');
    try {
        const form=new FormData();
        if (!trial) form.set('acknowledge','1');
        video.hidden=false;
        video.srcObject=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:640}},audio:false});
        await video.play();
        const {challenge,token}=action.dataset;
        await faceSequence(video,form,challenge,trial ? 'trial' : 'enroll',null,token,say);
        if (trial) {
            const result=await post(action.dataset.trial,form,token);
            if (result.trial_passed!==true) throw new Error('Test verification failed.');
            const elapsed=((performance.now()-started)/1000).toFixed(1);
            say('Face matched in '+elapsed+' s. Test only. No attendance recorded.');
        } else {
            await post(action.dataset.enroll,form,token);
            location.reload();
        }
    } catch (err) {
        say(err.message || 'Camera unavailable. Use photo attendance or contact HR.');
    } finally {
        video.srcObject?.getTracks().forEach(track=>track.stop());
        video.srcObject=null;
        video.hidden=true;
        action.disabled=false;
    }
});
