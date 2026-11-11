const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { pathToFileURL } = require('node:url');

const file = path.resolve(process.argv[2]);
const destination = path.resolve(process.argv[3]);
fs.mkdirSync(destination, { recursive: true });
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'eclipse-admin-browser-'));
const browser = spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', [
    '--headless', '--disable-gpu', '--no-first-run', '--allow-file-access-from-files',
    '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'
], { windowsHide: true, stdio: 'ignore' });
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;

(async () => {
    let port;
    for (let attempt = 0; attempt < 100; attempt++) {
        try {
            port = fs.readFileSync(path.join(profile, 'DevToolsActivePort'), 'utf8').split('\n')[0];
            break;
        } catch {
            await delay(100);
        }
    }
    const targets = await (await fetch('http://127.0.0.1:' + port + '/json')).json();
    socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let sequence = 0;
    const pending = new Map();
    const exceptions = [];
    socket.onmessage = event => {
        const response = JSON.parse(event.data);
        if (response.id) {
            const call = pending.get(response.id);
            pending.delete(response.id);
            response.error ? call.reject(new Error(JSON.stringify(response.error))) : call.resolve(response.result);
        }
        if (response.method === 'Runtime.exceptionThrown') exceptions.push(response.params.exceptionDetails.text);
    };
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++sequence;
        pending.set(id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    await send('Runtime.enable');
    await send('Page.enable');
    await send('Page.navigate', { url: pathToFileURL(file).href });
    await delay(1000);
    await evaluate('document.fonts.ready.then(() => true)');
    const report = [];
    for (const width of [390, 768, 1024, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1200, deviceScaleFactor: 1, mobile: false });
        await delay(200);
        const state = await evaluate(`({
            width: innerWidth,
            scroll: document.documentElement.scrollWidth,
            fonts: document.fonts.check('16px Cinzel') && document.fonts.check('16px "Source Sans 3"'),
            overflowing: Array.from(document.querySelectorAll('body *')).map(element => ({
                tag: element.tagName, className: String(element.className), width: element.getBoundingClientRect().width,
                right: element.getBoundingClientRect().right
            })).filter(element => element.right > innerWidth + 1 && element.width > 0).slice(0, 12)
        })`);
        assert.ok(state.scroll <= width + 1, JSON.stringify(state));
        assert.ok(state.fonts);
        report.push(state);
        if ([390, 1440].includes(width)) {
            const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
            fs.writeFileSync(path.join(destination, path.basename(file, '.html') + '-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
        }
    }
    assert.deepEqual(exceptions, []);
    fs.writeFileSync(path.join(destination, path.basename(file, '.html') + '-report.json'), JSON.stringify(report, null, 2));
    console.log('Admin browser passed in four widths, fonts and JS');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(() => {
    socket?.close();
    browser.kill();
});
