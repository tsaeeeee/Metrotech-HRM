const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/attendance-capture.js', 'utf8');

function harness({supported = true, secure = true, siteRadius = 150, policy = "ms"} = {}) {
    let now = 1800000000000, nextTimer = 0, nextWatch = 0, posts = 0;
    const timers = new Map(), nodes = new Map(), requests = [], watches = new Map();
    function node(id) {
        if (!nodes.has(id)) nodes.set(id, {
            textContent:'', hidden:false, disabled:false, style:{setProperty(){}}, dataset:{},
            classList:{contains(){return false;},toggle(){}}, listeners:{},
            addEventListener(event,fn){this.listeners[event]=fn;},
            setAttribute(){},append(){},focus(){},querySelector(){return node(id+'-span');},
            getBoundingClientRect(){return {top:300};},offsetHeight:300,
            play:async()=>{},readyState:2,videoWidth:640,videoHeight:480,
        });
        return nodes.get(id);
    }
    node('capture-screen').dataset = {policy,siteLat:'-6.2',siteLon:'106.8',siteRadius:String(siteRadius),maxAccuracy:'100',type:'in'};
    const document = {hidden:false,listeners:{},getElementById:node,
        querySelector:node,createElement:node,createTextNode:x=>x,
        addEventListener(event,fn){this.listeners[event]=fn;}};
    const window = {isSecureContext:secure,listeners:{},addEventListener(event,fn){this.listeners[event]=fn;}};
    const geo = {
        getCurrentPosition(ok,fail,options){requests.push({ok,fail,options});},
        watchPosition(ok,fail,options){const id=++nextWatch;watches.set(id,{ok,fail,options});return id;},
        clearWatch(id){watches.delete(id);},
    };
    const schedule = (fn,delay,interval=false) => {const id=++nextTimer;timers.set(id,{fn,at:now+delay,interval:interval?delay:0});return id;};
    const context = vm.createContext({document,window,navigator:{
        geolocation:supported?geo:undefined,
        mediaDevices:{getUserMedia:async()=>({getTracks:()=>[{stop(){}}]})},
    },Intl,URL,Date:class extends Date {static now(){return now;}},
        setTimeout:(fn,ms)=>schedule(fn,ms),clearTimeout:id=>timers.delete(id),
        setInterval:(fn,ms)=>schedule(fn,ms,true),clearInterval:id=>timers.delete(id),
        ResizeObserver:class {observe(){}disconnect(){}},
        fetch:async()=>{posts++;throw new Error('Unexpected attendance POST');},
    });
    new vm.Script(source, {importModuleDynamically:async()=>{throw new Error('Map unavailable in GPS tests');}}).runInContext(context);
    const flush = () => new Promise(resolve=>setImmediate(resolve));
    return {node,document,window,requests,watches,flush,
        posts:()=>posts,
        position:(overrides={})=>({timestamp:now,coords:{latitude:-6.2,longitude:106.8,accuracy:15,...overrides}}),
        click:id=>node(id).listeners.click(),
        advance(ms){const target=now+ms;while(true){const due=[...timers].filter(([,t])=>t.at<=target).sort((a,b)=>a[1].at-b[1].at)[0];if(!due)break;const [id,t]=due;now=t.at;if(t.interval)t.at+=t.interval;else timers.delete(id);t.fn();}now=target;},
    };
}

test('permission, provider and timeout errors stay visible across UI ticks', async()=>{
    for (const [code,label] of [[1,'Location permission blocked'],[2,'Location unavailable'],[3,'Location timed out']]) {
        const h=harness();await h.flush();h.requests[0].fail({code});h.advance(3000);
        assert.equal(h.node('capture-radius-chip').textContent,label);
        assert.match(h.node('capture-error').textContent,new RegExp('GPS '+code));
        assert.equal(h.node('capture-accuracy').textContent,'Unavailable');
        assert.equal(h.node('capture-submit').disabled,true);
    }
});

test('silent browser times out; retry ignores late callbacks and recovers',async()=>{
    const h=harness();await h.flush();h.advance(25000);
    assert.equal(h.node('capture-radius-chip').textContent,'Location timed out');
    h.click('capture-retry-gps');
    assert.equal(h.requests.length,2);
    h.requests[0].ok(h.position());h.requests[0].fail({code:1});
    assert.equal(h.node('capture-submit').disabled,true);
    h.requests[1].ok(h.position());
    assert.equal(h.node('capture-radius-chip').textContent,'Inside geofence');
    assert.equal(h.node('capture-submit').disabled,false);
    assert.equal(h.node('capture-error').hidden,true);
    assert.equal(h.watches.size,1);
});

test('freshness, accuracy and geofence remain enforced while watch improves location',async()=>{
    const h=harness();await h.flush();h.requests[0].ok(h.position({accuracy:300}));
    assert.equal(h.node('capture-submit').disabled,true);
    const watcher=[...h.watches.values()][0];
    watcher.ok(h.position({latitude:-6.3}));
    assert.match(h.node('capture-radius-chip').textContent,/Outside/);
    assert.equal(h.node('capture-submit').disabled,true);
    watcher.ok(h.position());assert.equal(h.node('capture-submit').disabled,false);
    h.advance(76000);assert.equal(h.node('capture-submit').disabled,true);
    assert.match(h.node('capture-radius-chip').textContent,/outdated/);
});

test('watch failure invalidates readiness and survives the clock refresh',async()=>{
    const h=harness();await h.flush();h.requests[0].ok(h.position());
    const watcher=[...h.watches.values()][0];watcher.fail({code:2});h.advance(2000);
    assert.equal(h.node('capture-submit').disabled,true);
    assert.equal(h.node('capture-radius-chip').textContent,'Location unavailable');
    assert.equal(h.watches.size,0);
    watcher.ok(h.position());assert.equal(h.node('capture-submit').disabled,true);
});

test('unsupported or insecure location never stays in locating state',async()=>{
    for(const options of [{supported:false},{secure:false}]) {
        const h=harness(options);await h.flush();h.advance(2000);
        assert.equal(h.node('capture-radius-chip').textContent,'Location unavailable');
        assert.equal(h.node('capture-submit').disabled,true);
        assert.equal(h.requests.length,0);
    }
});

test('visibility and back-forward restore restart location and freshness checks',async()=>{
    const h=harness();await h.flush();h.requests[0].ok(h.position());
    h.document.hidden=true;h.document.listeners.visibilitychange();
    assert.equal(h.watches.size,0);
    h.document.hidden=false;h.document.listeners.visibilitychange();await h.flush();
    assert.equal(h.requests.length,2);
    h.window.listeners.pagehide();
    h.window.listeners.pageshow({persisted:true});await h.flush();
    assert.equal(h.requests.length,3);
    h.requests[1].ok(h.position());assert.equal(h.node('capture-submit').disabled,true);
    h.requests[2].ok(h.position());assert.equal(h.node('capture-submit').disabled,false);
    h.advance(76000);assert.equal(h.node('capture-submit').disabled,true);
});

test('fresh fix for punch has a deadline and never posts on timeout or poor accuracy',async()=>{
    for(const mode of ['timeout','accuracy']) {
        const h=harness();await h.flush();h.requests[0].ok(h.position());
        const pending=h.click('capture-submit');
        assert.equal(h.requests.length,2);
        assert.equal(h.requests[1].options.maximumAge,0);
        if(mode==='timeout') h.advance(25000);
        else h.requests[1].ok(h.position({accuracy:300}));
        await pending;
        assert.equal(h.posts(),0);
        assert.match(h.node('capture-error').textContent,mode==='timeout'?/GPS 3/:/accuracy/);
        h.requests[1].ok(h.position());await h.flush();assert.equal(h.posts(),0);
    }
});

test('leaving page cancels a pending punch location check without posting',async()=>{
    const h=harness();await h.flush();h.requests[0].ok(h.position());
    const pending=h.click('capture-submit');
    h.document.hidden=true;h.document.listeners.visibilitychange();await pending;
    h.requests[1].ok(h.position());await h.flush();
    assert.equal(h.posts(),0);
    assert.match(h.node('capture-error').textContent,/interrupted/);
});

test('30 m site: a 30.1 m fix must not pass by rounding; Mobile stays unrestricted', async()=>{
    const now=1800000000000;
    const check=(metres,policy)=>{
        const h=harness({siteRadius:30,policy});
        const p={timestamp:now,coords:{latitude:-6.2+metres/6371000*180/Math.PI,longitude:106.8,accuracy:3}};
        h.requests[0].ok(p);
        return h.node('capture-radius-chip').textContent;
    };
    assert.match(check(29.9,'ms'),/Inside geofence/i);
    assert.match(check(30.1,'ms'),/Outside 30 m/i);
    assert.match(check(1000,'mobile'),/Location ready/i);
});
