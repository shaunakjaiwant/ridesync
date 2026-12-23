// Comprehensive E2E Browser Test Suite (Desktop + Mobile + Dark Mode + Auth Flows + Trips + Network/Console Audit)
import http from 'node:http';
import { spawn } from 'node:child_process';
import fs from 'node:fs';

const CHROME_PATH = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const CDP_PORT = 9223;
const BASE_URL = 'http://localhost/ridesync';

function getJson(urlPath) {
    return new Promise((resolve, reject) => {
        const req = http.request({ hostname: '127.0.0.1', port: CDP_PORT, path: urlPath, method: 'GET' }, res => {
            let data = ''; res.on('data', c => data += c); res.on('end', () => { try { resolve(JSON.parse(data)); } catch (e) { resolve(data); } });
        });
        req.on('error', reject); req.end();
    });
}

function putJson(urlPath) {
    return new Promise((resolve, reject) => {
        const req = http.request({ hostname: '127.0.0.1', port: CDP_PORT, path: urlPath, method: 'PUT' }, res => {
            let data = ''; res.on('data', c => data += c); res.on('end', () => { try { resolve(JSON.parse(data)); } catch (e) { resolve(data); } });
        });
        req.on('error', reject); req.end();
    });
}

async function ensureChromeCDP() {
    try {
        const ver = await getJson('/json/version');
        if (ver && ver.webSocketDebuggerUrl) return;
    } catch (e) { }

    if (!fs.existsSync(CHROME_PATH)) {
        throw new Error(`Google Chrome not found at: ${CHROME_PATH}`);
    }

    const proc = spawn(CHROME_PATH, [
        '--headless=new',
        `--remote-debugging-port=${CDP_PORT}`,
        '--user-data-dir=C:\\Users\\shaun\\.chrome-e2e-profile',
        '--disable-gpu',
        'about:blank'
    ], { detached: true, stdio: 'ignore' });
    proc.unref();

    for (let i = 0; i < 20; i++) {
        await new Promise(r => setTimeout(r, 400));
        try {
            const ver = await getJson('/json/version');
            if (ver && ver.webSocketDebuggerUrl) return;
        } catch (e) { }
    }
    throw new Error('Failed to start Chrome CDP on port ' + CDP_PORT);
}

class CDPSession {
    constructor(ws) {
        this.ws = ws;
        this.nextId = 1;
        this.pending = new Map();
        this.consoleErrors = [];
        this.exceptions = [];
        this.httpErrors = [];

        ws.addEventListener('message', (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && this.pending.has(msg.id)) {
                const { resolve, reject } = this.pending.get(msg.id);
                this.pending.delete(msg.id);
                if (msg.error) reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else resolve(msg.result);
                return;
            }
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params?.type === 'error') {
                const text = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                this.consoleErrors.push(text);
            }
            if (msg.method === 'Runtime.exceptionThrown') {
                this.exceptions.push(msg.params?.exceptionDetails?.text || 'Uncaught exception');
            }
            if (msg.method === 'Network.responseReceived' && msg.params?.response?.status >= 400) {
                const url = msg.params.response.url || '';
                if (!url.includes('favicon.ico')) {
                    this.httpErrors.push(`${msg.params.response.status} ${url}`);
                }
            }
        });
    }

    send(method, params = {}) {
        const id = this.nextId++;
        return new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
            this.ws.send(JSON.stringify({ id, method, params }));
        });
    }

    async evalVal(expression) {
        const res = await this.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        return res?.result?.value;
    }

    async navigate(url, waitMs = 1000) {
        await this.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, waitMs));
    }
}

async function run() {
    await ensureChromeCDP();
    const target = await putJson('/json/new?' + encodeURIComponent(`${BASE_URL}/index.php`));
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });

    const cdp = new CDPSession(ws);
    await cdp.send('Page.enable');
    await cdp.send('Runtime.enable');
    await cdp.send('Network.enable');

    const failures = [];
    const assert = (cond, msg) => {
        if (cond) {
            console.log(`[OK] ${msg}`);
        } else {
            console.error(`[FAIL] ${msg}`);
            failures.push(msg);
        }
    };

    try {
        // 1. Seed verified demo account
        const seedRes = await fetch(`${BASE_URL}/api/seed_verified_account.php`);
        const seedJson = await seedRes.json();
        assert(seedJson.ok === true, 'Seed verified demo account via API');

        // 2. Desktop Landing Page + Theme Toggle Persistence
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
        await cdp.navigate(`${BASE_URL}/index.php`, 1000);
        const beforeTheme = await cdp.evalVal(`document.documentElement.getAttribute('data-theme')`);
        await cdp.evalVal(`document.querySelector('.theme-toggle-btn').click()`);
        await new Promise(r => setTimeout(r, 200));
        const afterFirstClick = await cdp.evalVal(`document.documentElement.getAttribute('data-theme')`);
        assert(afterFirstClick !== beforeTheme, `Theme toggle switches data-theme (${beforeTheme} -> ${afterFirstClick})`);
        await cdp.evalVal(`document.querySelector('.theme-toggle-btn').click()`);
        await new Promise(r => setTimeout(r, 200));
        const afterSecondClick = await cdp.evalVal(`document.documentElement.getAttribute('data-theme')`);
        assert(afterSecondClick === beforeTheme, `Theme toggle switches back (${afterFirstClick} -> ${afterSecondClick})`);

        // 3. Authenticated Rider Login -> Dashboard -> Search -> Trips (my_rides & my_matches)
        await cdp.navigate(`${BASE_URL}/pages/login.php`, 900);
        await cdp.evalVal(`(() => {
            document.querySelector('input[name="email"]').value = 'ridesync@driver.com';
            document.querySelector('input[name="password"]').value = '12345678';
            document.querySelector('form[action*="login_action"]').submit();
        })()`);
        await new Promise(r => setTimeout(r, 1500));
        assert((await cdp.evalVal(`window.location.pathname`)).includes('dashboard.php'), 'Rider login redirects to dashboard.php');

        for (const tripsPath of ['/pages/my_rides.php', '/pages/my_matches.php']) {
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
            await cdp.navigate(`${BASE_URL}${tripsPath}`, 1000);
            const desktopInfo = await cdp.evalVal(`(() => {
                const cards = Array.from(document.querySelectorAll('.ride-manage-card, .match-card'));
                let overlaps = 0;
                for (const card of cards) {
                    const summary = card.querySelector('.ride-manage-summary, .match-card-top h3');
                    const actions = card.querySelector('.ride-manage-actions, .match-card-top .status-badge');
                    if (summary && actions) {
                        const r1 = summary.getBoundingClientRect();
                        const r2 = actions.getBoundingClientRect();
                        const horizOverlap = r1.left < r2.right && r1.right > r2.left;
                        const vertOverlap = r1.top < r2.bottom && r1.bottom > r2.top;
                        if (horizOverlap && vertOverlap) overlaps++;
                    }
                }
                return {
                    scrollWidth: document.documentElement.scrollWidth,
                    innerWidth: window.innerWidth,
                    overlaps,
                    phpError: /Fatal error|Parse error|Warning:|Notice:/i.test(document.body.innerText)
                };
            })()`);
            assert(!desktopInfo.phpError, `No PHP errors on ${tripsPath}`);
            assert(desktopInfo.overlaps === 0, `Zero summary/action overlaps on ${tripsPath} (found ${desktopInfo.overlaps})`);
            assert(desktopInfo.scrollWidth <= desktopInfo.innerWidth + 2, `Desktop 1280px no overflow on ${tripsPath}`);

            await cdp.send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true });
            await new Promise(r => setTimeout(r, 300));
            const mobileInfo = await cdp.evalVal(`({ scrollWidth: document.documentElement.scrollWidth, innerWidth: window.innerWidth })`);
            assert(mobileInfo.scrollWidth <= mobileInfo.innerWidth + 2, `Mobile 390px no overflow on ${tripsPath} (${mobileInfo.scrollWidth} <= ${mobileInfo.innerWidth})`);
        }

        // 4. Console / Exception / HTTP >= 400 Audit
        assert(cdp.consoleErrors.length === 0, `Zero console.error messages (found ${cdp.consoleErrors.length})`);
        assert(cdp.exceptions.length === 0, `Zero uncaught JS exceptions (found ${cdp.exceptions.length})`);
        assert(cdp.httpErrors.length === 0, `Zero HTTP >= 400 asset/API errors (found ${cdp.httpErrors.length}: ${cdp.httpErrors.join('; ')})`);
    } finally {
        ws.close();
        try { await getJson(`/json/close/${target.id}`); } catch (e) { }
    }

    if (failures.length > 0) {
        console.error(`\nE2E Suite FAILED (${failures.length} failure(s)).`);
        process.exit(1);
    }
    console.log('\nRideSync Comprehensive E2E Suite PASSED.');
}

run().catch(err => {
    console.error('E2E execution error:', err);
    process.exit(1);
});
