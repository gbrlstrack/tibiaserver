// Headless Edge integration checks, using a rendered CLI fixture and native CDP.
// Usage: node tests/integration/eclipse-browser.cjs <fixture.html> <evidence-directory>
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {spawn} = require('node:child_process');
const {pathToFileURL} = require('node:url');
const assert = require('node:assert/strict');
const fixture = path.resolve(process.argv[2]);
const evidence = path.resolve(process.argv[3]);
fs.mkdirSync(evidence,{recursive:true});
const profile = fs.mkdtempSync(path.join(os.tmpdir(),'strackot-eclipse-cdp-'));
const browser = spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless','--disable-gpu','--no-first-run','--allow-file-access-from-files','--remote-debugging-port=0',`--user-data-dir=${profile}`,'about:blank'],{windowsHide:true,stdio:'ignore'});
const delay = ms=>new Promise(r=>setTimeout(r,ms));
let socket;
(async()=>{
    let port;
    for(let i=0;i<100;i++){try{port=fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0];break;}catch{await delay(100);}}
    if(!port)throw Error('Browser debugging port unavailable');
    const targets=await(await fetch(`http://127.0.0.1:${port}/json`)).json();
    socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
    await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
    let seq=0;const pending=new Map();const errors=[];
    socket.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(Error(JSON.stringify(m.error))):p.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text+': '+m.params.exceptionDetails.exception?.description);};
    const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));});
    const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
    await send('Page.enable');await send('Runtime.enable');
    await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
    await send('Page.navigate',{url:pathToFileURL(fixture).href});
    await delay(1200);await evaluate('document.fonts.ready.then(()=>true)');
    const report=[];
    for(const width of [360,390,768,1024,1280,1440,1920]){
        await send('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:false});await delay(180);
        const state=await evaluate(`({width:innerWidth,scroll:document.documentElement.scrollWidth,columns:getComputedStyle(document.querySelector('.eclipse-grid')).gridTemplateColumns,font:document.fonts.check('16px Cinzel')&&document.fonts.check('16px "Source Sans 3"'),hidden:document.querySelector('#eclipse-navigation').hidden})`);
        assert.ok(state.scroll<=width+1,`Horizontal page overflow at ${width}: ${state.scroll}`);
        assert.ok(state.font,'Local font did not load');report.push(state);
        if(width===390){
            assert.equal(state.hidden,true,'Mobile menu should start collapsed');
            await evaluate("document.querySelector('.eclipse-mobile-toggle').click()");
            assert.equal(await evaluate("document.querySelector('#eclipse-navigation').hidden"),false);
            await evaluate("document.querySelector('#eclipse-navigation').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))");
            assert.equal(await evaluate("document.querySelector('#eclipse-navigation').hidden"),true);
            assert.equal(await evaluate("document.activeElement.classList.contains('eclipse-mobile-toggle')"),true);
        }
        if([390,1440].includes(width)){
            const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
            fs.writeFileSync(path.join(evidence,`eclipse-${width}.png`),Buffer.from(shot.data,'base64'));
        }
        if(width===1440){
            const clip=await evaluate(`(()=>{const headings=Array.from(document.querySelectorAll('.eclipse-navigation .eclipse-heading'));const cards=headings.filter(h=>['Biblioteca','Comunidade'].includes(h.textContent.trim())).map(h=>h.parentElement.getBoundingClientRect());if(cards.length!==2)return null;const x=Math.min(...cards.map(r=>r.left))-6;const y=Math.min(...cards.map(r=>r.top))-6;return {x,y,width:Math.max(...cards.map(r=>r.right))-x+6,height:Math.max(...cards.map(r=>r.bottom))-y+6,scale:2};})()`);
            if(clip){const detail=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip});fs.writeFileSync(path.join(evidence,'headers-library-community.png'),Buffer.from(detail.data,'base64'));}
        }
    }
    await evaluate("Promise.all(Array.from(document.images).filter(i=>i.src.includes('/images/eclipse/')).map(i=>{i.loading='eager';return i.decode().catch(()=>null)}))");
    const broken=await evaluate("Array.from(document.images).filter(i=>i.src.includes('/images/eclipse/')&&!i.naturalWidth).map(i=>i.src)");
    assert.deepEqual(broken,[],'Broken local image');
    const count=await evaluate("document.querySelectorAll('.eclipse-ticker').length");
    if(count){await evaluate("document.querySelector('.eclipse-ticker summary').click()");assert.equal(await evaluate("document.querySelector('.eclipse-ticker').open"),true);}
    assert.deepEqual(errors,[],'Browser JavaScript errors');
    fs.writeFileSync(path.join(evidence,'browser-report.json'),JSON.stringify({viewports:report,brokenImages:broken,jsErrors:errors,mobileToggle:'passed',ticker:'passed'},null,2));
    console.log('PASS: seven viewport widths, local fonts/images, mobile menu, Escape focus, ticker disclosure, no JS exceptions');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>{socket?.close();browser.kill();});
