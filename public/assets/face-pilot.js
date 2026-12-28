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

export async function faceSequence(video, form, url, purpose, shift, token, say) {
    say('Preparing face check…');
    const model = await landmarks().catch(()=>{throw new Error('Face check unavailable. Contact HR for photo attendance.');});
    const canvas = document.createElement('canvas');
    try {
        const body = new FormData();
        body.set('purpose',purpose);
        if (shift) body.set('shift_assignment_id',shift);
        const {poses,id} = await post(url,body,token);
        form.set('challenge',id);
        const ctx = canvas.getContext('2d',{willReadFrequently:true});
        const scale = Math.min(1,640/Math.max(video.videoWidth,video.videoHeight));
        canvas.width = Math.round(video.videoWidth*scale);
        canvas.height = Math.round(video.videoHeight*scale);
        const until = performance.now()+52000;
        let index=0, stable=0, blink=false, eyesOpen=false;
        while (index < poses.length) {
            await sleep(100);
            if (performance.now()>until || document.hidden || !video.srcObject || video.readyState<2)
                throw new Error('Face check interrupted. Look at the camera and retry.');
            ctx.drawImage(video,0,0,canvas.width,canvas.height);
            const faces = model.detectForVideo(canvas,performance.now()).faceLandmarks;
            if (faces.length!==1) {
                stable=0;
                say(faces.length?'Only one face please':'Center your face');
                continue;
            }
            const p=faces[0];
            const distance=(a,b)=>Math.hypot((p[a].x-p[b].x)*canvas.width,(p[a].y-p[b].y)*canvas.height);
            const angle=Math.atan2((p[263].y-p[33].y)*canvas.height,(p[263].x-p[33].x)*canvas.width)*180/Math.PI;
            if (distance(33,263)<54) {stable=0; say('Move a little closer'); continue;}
            const eye=(distance(159,145)/distance(33,133)+distance(386,374)/distance(362,263))/2;
            if (!blink) {
                say('Blink once slowly');
                if (eye>0.2) eyesOpen=true;
                if (eyesOpen && eye<0.14) blink=true;
                continue;
            }
            const pose=poses[index];
            const ok=pose==='C' ? Math.abs(angle)<7 : Math.abs(angle)<35 && (pose==='L'?angle>16:angle< -16);
            say((index+1)+'/7 · '+({C:'Face forward',L:'Tilt head left',R:'Tilt head right'})[pose]);
            stable=ok && eye>0.15 ? stable+1 : 0;
            if (stable<2) continue;
            const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.84));
            if (!blob || blob.size>290*1024) throw new Error('Camera frame too large. Retry.');
            form.append('frames[]',blob,'frame.jpg');
            ++index;
            stable=0;
        }
        say('Verifying…');
    } finally {
        canvas.width=canvas.height=0;
        model.close();
    }
}

const register=document.getElementById('face-register');
if (register) register.addEventListener('click',async()=>{
    const video=document.getElementById('face-preview');
    const say=text=>{document.getElementById('face-help').textContent=text;};
    if (!document.getElementById('face-accept').checked) return say('Choose whether to participate first.');
    register.disabled=true;
    try {
        const form=new FormData();
        form.set('acknowledge','1');
        video.hidden=false;
        video.srcObject=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:640}},audio:false});
        await video.play();
        await faceSequence(video,form,register.dataset.challenge,'enroll',null,register.dataset.token,say);
        await post(register.dataset.enroll,form,register.dataset.token);
        location.reload();
    } catch (err) {
        say(err.message || 'Camera unavailable. Use photo attendance or contact HR.');
    } finally {
        video.srcObject?.getTracks().forEach(track=>track.stop());
        video.srcObject=null;
        video.hidden=true;
        register.disabled=false;
    }
});
