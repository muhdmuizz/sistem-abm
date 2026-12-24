// Deterministic client session lifecycle regression; no HTTP or database access.
import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const source = fs.readFileSync(new URL('../public/abm.js', import.meta.url), 'utf8');
const start = source.indexOf('    // Server remains authoritative.');
const end = source.indexOf('    for (const form of document.querySelectorAll', start);
assert(start >= 0 && end > start, 'Session lifecycle block must be present');
const sessionCode = source.slice(start, end);

function harness(minutes = 480) {
    let now = 10_000_000;
    const absolute = now + minutes * 60_000;
    let deadline = Math.min(now + 1_800_000, absolute);
    let mode = 'ok';
    const events = {}, requests = [], navigation = [], timers = new Map();
    let serial = 0;
    const makeText = () => ({textContent: ''});
    const action = {textContent: 'Teruskan Sesi', innerHTML: 'Teruskan Sesi', disabled: false};
    const token = {value: 'csrf-fixture'};
    const form = {
        action: '/sesi/teruskan',
        querySelector: selector => selector.startsWith('button') ? action : token,
        addEventListener: (type, handler) => events[type] = handler,
    };
    const warning = {
        open: false,
        dataset: {},
        querySelector: () => form,
        showModal() { this.open = true; },
        close() { this.open = false; },
        addEventListener: (type, handler) => events[type] = handler,
    };
    const elements = {
        'session-warning': warning,
        'session-description': makeText(),
        'session-limit': makeText(),
        'session-title': makeText(),
    };
    const document = {
        hidden: false,
        body: {dataset: {deadline: deadline / 1000, sessionStatusUrl: '/sesi/status', sessionLoginUrl: '/login'}},
        getElementById: id => elements[id],
        addEventListener: (type, handler) => events[type] = handler,
    };
    const context = {
        document,
        Date: {now: () => now},
        window: {location: {assign: url => navigation.push(url)}},
        AbortSignal,
        setTimeout: (callback, ms) => {
            const id = ++serial;
            timers.set(id, {callback, ms});
            return id;
        },
        clearTimeout: id => timers.delete(id),
        fetch: async (url, options) => {
            assert(['/sesi/teruskan', '/sesi/status'].includes(url), 'Unexpected network target');
            requests.push([url, options]);
            if (mode === 'network') throw Error('offline');
            if (mode === '429') return {ok: false, status: 429};
            if (mode === '403') return {ok: false, status: 403};
            if (mode === 'expired' || now >= deadline) return {type: 'opaqueredirect', ok: false};
            if (url === '/sesi/teruskan') {
                assert.equal(options.method, 'POST');
                assert.equal(options.headers['X-CSRF-TOKEN'], 'csrf-fixture');
                deadline = Math.min(now + 1_800_000, absolute);
            } else {
                assert.equal(options.method, 'GET');
            }
            return {ok: true, json: async () => ({deadline: deadline / 1000})};
        },
    };
    vm.runInNewContext(sessionCode, context);
    return {
        events, requests, navigation, timers, document, warning, action, elements,
        get now() { return now; },
        set now(value) { now = value; },
        get deadline() { return deadline; },
        set deadline(value) { deadline = value; },
        set mode(value) { mode = value; },
    };
}

const flush = () => new Promise(resolve => setImmediate(resolve));
const submit = h => h.events.submit({preventDefault() {}});

const h = harness();
h.now += 120_000;
h.events.input({isTrusted: false});
await flush();
assert.equal(h.requests.length, 0, 'Synthetic input does not renew');
h.document.hidden = true;
h.events.keydown({isTrusted: true});
await flush();
assert.equal(h.requests.length, 0, 'Hidden tab does not renew');
h.document.hidden = false;
h.events.keydown({isTrusted: true});
await flush();
assert.equal(h.requests.length, 1);
assert.equal(h.requests[0][0], '/sesi/teruskan');

h.now = h.deadline - 300_000;
h.events.visibilitychange();
await flush();
assert.equal(h.requests.at(-1)[0], '/sesi/status');
assert(h.warning.open);
assert.equal(h.warning.dataset.sessionLocked, undefined, 'Valid-session warning does not conceal the editor');
const old = h.deadline;
submit(h);
await flush();
assert.equal(h.requests.at(-1)[0], '/sesi/teruskan');
assert(h.deadline > old);
assert(!h.warning.open);
assert.equal(h.navigation.length, 0, 'Explicit renewal does not leave the editor');
assert.equal([...h.timers.values()][0].ms, 1_500_000, 'Renewal re-arms next five-minute warning');

// Other tab has advanced the server deadline; stale local warning must not expire it.
h.now = h.deadline - 300_000;
h.deadline += 600_000;
h.events.visibilitychange();
await flush();
assert(!h.warning.open);
assert.equal(h.navigation.length, 0);

// A rate-limited or unavailable check does not pretend that renewal succeeded.
h.now = h.deadline;
h.mode = '429';
h.events.visibilitychange();
await flush();
assert.equal(h.action.textContent, 'Semak sesi semula');
assert(h.warning.open);
assert.equal(h.warning.dataset.sessionLocked, 'true', 'Unverifiable session conceals the editor');
assert.equal(h.navigation.length, 0);
h.mode = 'network';
submit(h);
await flush();
assert.equal(h.action.textContent, 'Semak sesi semula');
assert(h.warning.open);
h.deadline += 1_200_000;
h.mode = 'ok';
submit(h);
await flush();
assert(!h.warning.open);
assert.equal(h.warning.dataset.sessionLocked, undefined, 'Verified recovery removes the privacy lock');
assert.equal(h.requests.at(-1)[0], '/sesi/status');
assert.equal(h.navigation.length, 0);

// Confirmed expiry locks interaction without automatically abandoning unsaved work.
h.now = h.deadline;
h.mode = 'expired';
h.events.visibilitychange();
await flush();
assert(h.warning.open);
assert.equal(h.navigation.length, 0);
assert.equal(h.action.textContent, 'Log masuk semula');
assert.equal(h.warning.dataset.sessionLocked, 'true', 'Expired session conceals the editor');
submit(h);
assert.equal(h.navigation.at(-1), '/login');

const near = harness(6);
near.now += 120_000;
near.events.keydown({isTrusted: true});
await flush();
const immutableDeadline = near.deadline;
for (let i = 0; i < 100; i++) {
    near.events.keydown({isTrusted: true});
    await flush();
}
assert.equal(near.requests.length, 1, 'No heartbeat storm near absolute expiry');
assert.equal(near.deadline, immutableDeadline, 'Renewal cannot push beyond absolute deadline');

const denied = harness();
denied.now += 120_000;
denied.mode = '403';
denied.events.keydown({isTrusted: true});
await flush();
assert(denied.warning.open);
assert.equal(denied.warning.dataset.sessionLocked, 'true', 'Denied session conceals the editor');
assert.equal(denied.elements['session-title'].textContent, 'Akses Tidak Dibenarkan');
assert.equal(denied.navigation.length, 0);

console.log('PASS: session activity, absolute deadline, warnings, CSRF, stale tab, rate limit, offline recovery, access denial and explicit reauthentication.');
