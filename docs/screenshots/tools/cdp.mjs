// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * A minimal Chrome DevTools Protocol client for the screenshot capture: no dependency beyond
 * Node, and Chrome driven over a pipe instead of a port.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {spawn} from 'node:child_process';
import {existsSync, mkdtempSync, rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';

const CHROME = process.env.CHROME_BIN || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// The signals that end a script by default.
const SIGNALS = ['SIGINT', 'SIGTERM', 'SIGHUP'];

/**
 * Launch a headless Chrome on a throwaway profile and connect to its browser target.
 *
 * Chrome and its profile go with browser.close(), and with this process when it ends first: an
 * uncaught error, process.exit() or one of SIGNALS. After a SIGKILL Chrome still ends by itself,
 * because its pipe closes, and only the profile is left in the temporary directory.
 *
 * @returns {Promise<Browser>}
 */
export const launch = async() => {
    if (!existsSync(CHROME)) {
        throw new Error(`No Chrome at ${CHROME}: install Google Chrome or set CHROME_BIN`);
    }
    const profile = mkdtempSync(join(tmpdir(), 'compass-capture-'));
    // A pipe and never a debugging port: when Docker publishes the port on 127.0.0.1, Chrome takes
    // the same one on [::1] without an error, and http://localhost of that stack answers 404.
    // Detached is a process group of its own: one signal then reaches Chrome and its helpers.
    const child = spawn(CHROME, [
        '--headless=new',
        '--remote-debugging-pipe',
        `--user-data-dir=${profile}`,
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-extensions',
        '--hide-scrollbars',
        '--force-color-profile=srgb',
        '--font-render-hinting=none',
        '--lang=en-GB',
        'about:blank',
    ], {detached: true, stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe']});

    // Synchronous throughout: nothing asynchronous runs in an "exit" listener.
    const discard = () => {
        process.off('exit', discard);
        SIGNALS.forEach((signal) => process.off(signal, onSignal));
        try {
            process.kill(-child.pid, 'SIGKILL');
        } catch {
            // Chrome has ended already, or never started.
        }
        try {
            rmSync(profile, {recursive: true, force: true, maxRetries: 10, retryDelay: 100});
        } catch {
            // Left for the OS to clean.
        }
    };
    const onSignal = (signal) => {
        discard();
        // End as the signal would have ended the script, unless the script listens for it too.
        if (process.listenerCount(signal) === 0) {
            process.kill(process.pid, signal);
        }
    };
    process.on('exit', discard);
    SIGNALS.forEach((signal) => process.on(signal, onSignal));

    const browser = new Browser(child.stdio[3], child.stdio[4], discard);
    try {
        await browser.send('Browser.getVersion', {}, undefined, 10000);
    } catch (error) {
        await browser.close();
        throw new Error(`Chrome did not start: ${error.message}`);
    }
    return browser;
};

/**
 * The browser connection: one pair of pipes, many flattened page sessions. Each message, in both
 * directions, is JSON followed by a NUL byte.
 */
class Browser {
    constructor(input, output, discard) {
        this.input = input;
        this.discard = discard;
        this.ended = false;
        this.id = 0;
        this.pending = new Map();
        this.listeners = new Set();
        // A message may span many chunks (a picture does), and a chunk may hold several messages.
        let partial = [];
        output.on('data', (chunk) => {
            let start = 0;
            for (let end = chunk.indexOf(0); end !== -1; end = chunk.indexOf(0, start)) {
                partial.push(chunk.subarray(start, end));
                const message = Buffer.concat(partial).toString();
                partial = [];
                start = end + 1;
                this.receive(JSON.parse(message));
            }
            partial.push(chunk.subarray(start));
        });
        output.on('close', () => {
            this.ended = true;
            this.pending.forEach(({reject}) => reject(new Error('Chrome has ended')));
            this.pending.clear();
        });
        // A broken pipe is Chrome ending, which the listener above reports to whoever waits.
        input.on('error', () => {});
        output.on('error', () => {});
    }

    receive(data) {
        if (data.id && this.pending.has(data.id)) {
            const {resolve, reject} = this.pending.get(data.id);
            this.pending.delete(data.id);
            if (data.error) {
                reject(new Error(`${data.error.message} ${data.error.data || ''}`));
            } else {
                resolve(data.result);
            }
        } else if (data.method) {
            this.listeners.forEach((listener) => listener(data));
        }
    }

    send(method, params = {}, sessionId = undefined, timeout = 60000) {
        if (this.ended) {
            return Promise.reject(new Error(`${method}: Chrome has ended`));
        }
        const id = ++this.id;
        this.input.write(`${JSON.stringify({id, method, params, sessionId})}\0`);
        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => {
                this.pending.delete(id);
                reject(new Error(`${method}: no answer in ${timeout / 1000} s`));
            }, timeout);
            this.pending.set(id, {
                resolve: (value) => {
                    clearTimeout(timer);
                    resolve(value);
                },
                reject: (error) => {
                    clearTimeout(timer);
                    reject(error);
                },
            });
        });
    }

    async newPage() {
        const {targetId} = await this.send('Target.createTarget', {url: 'about:blank'});
        const {sessionId} = await this.send('Target.attachToTarget', {targetId, flatten: true});
        const page = new Page(this, sessionId, targetId);
        await page.send('Page.enable');
        await page.send('Runtime.enable');
        await page.send('Network.enable');
        return page;
    }

    async close() {
        this.discard();
    }
}

/**
 * One tab.
 */
class Page {
    constructor(browser, sessionId, targetId) {
        this.browser = browser;
        this.sessionId = sessionId;
        this.targetId = targetId;
        this.errors = [];
        browser.listeners.add((data) => {
            if (data.sessionId !== sessionId) {
                return;
            }
            if (data.method === 'Runtime.exceptionThrown') {
                this.errors.push(data.params.exceptionDetails.text);
            }
            if (data.method === 'Runtime.consoleAPICalled' && data.params.type === 'error') {
                this.errors.push(data.params.args.map((arg) => arg.value || arg.description).join(' '));
            }
        });
    }

    send(method, params = {}) {
        return this.browser.send(method, params, this.sessionId);
    }

    /**
     * Emulate a viewport.
     *
     * @param {number} width CSS pixels.
     * @param {number} height CSS pixels.
     * @param {boolean} mobile Phone emulation (touch, mobile viewport).
     */
    async viewport(width, height, mobile = false) {
        // Input events outside the real window are dropped: size the window as well as the emulation.
        const {windowId} = await this.browser.send('Browser.getWindowForTarget', {targetId: this.targetId});
        await this.browser.send('Browser.setWindowBounds', {windowId, bounds: {width: width + 40, height: height + 140}});
        await this.send('Emulation.setDeviceMetricsOverride', {width, height, deviceScaleFactor: 2, mobile});
        if (mobile) {
            await this.send('Emulation.setTouchEmulationEnabled', {enabled: true, maxTouchPoints: 5});
        }
    }

    /**
     * Grow the viewport to the page's full height, so that every element is on screen: lazy
     * images load, and pointer events reach elements that a scroll would otherwise have to find.
     *
     * @param {number} width CSS pixels.
     * @param {boolean} mobile Phone emulation.
     */
    async fit(width, mobile = false) {
        const height = await this.eval(`Math.max(document.documentElement.scrollHeight,
            (document.querySelector('#page') || document.body).scrollHeight + 70)`);
        await this.viewport(width, Math.min(Math.ceil(height), 8000), mobile);
        await sleep(400);
    }

    async cookie(origin, pair) {
        const [name, ...rest] = pair.split('=');
        await this.send('Network.setCookie', {name, value: rest.join('='), url: origin, httpOnly: true});
    }

    async goto(url) {
        const loaded = new Promise((resolve) => {
            const listener = (data) => {
                if (data.sessionId === this.sessionId && data.method === 'Page.loadEventFired') {
                    this.browser.listeners.delete(listener);
                    resolve();
                }
            };
            this.browser.listeners.add(listener);
        });
        await this.send('Page.navigate', {url});
        await loaded;
    }

    async eval(expression) {
        const result = await this.send('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
        if (result.exceptionDetails) {
            throw new Error(`${expression.slice(0, 120)}: ${result.exceptionDetails.exception?.description}`);
        }
        return result.result.value;
    }

    /**
     * Wait until an expression is truthy.
     *
     * @param {string} expression JavaScript.
     * @param {number} timeout Milliseconds.
     */
    async until(expression, timeout = 20000) {
        const end = Date.now() + timeout;
        while (Date.now() < end) {
            if (await this.eval(`!!(${expression})`)) {
                return;
            }
            await sleep(150);
        }
        throw new Error(`Timed out waiting for ${expression}`);
    }

    /**
     * The page-coordinates box of the first element matching a selector, or of several, united.
     *
     * @param {string|string[]} selectors CSS selectors.
     * @param {number} pad CSS pixels around.
     * @returns {Promise<{x:number,y:number,width:number,height:number}>}
     */
    async box(selectors, pad = 0) {
        const list = JSON.stringify([].concat(selectors));
        const box = await this.eval(`(() => {
            const rects = ${list}.map((s) => document.querySelector(s)).filter(Boolean)
                .map((e) => e.getBoundingClientRect());
            if (!rects.length) { return null; }
            const x = Math.min(...rects.map((r) => r.left)), y = Math.min(...rects.map((r) => r.top));
            const r = Math.max(...rects.map((r) => r.right)), b = Math.max(...rects.map((r) => r.bottom));
            return {x: x + scrollX, y: y + scrollY, width: r - x, height: b - y};
        })()`);
        if (!box) {
            throw new Error(`No element for ${list}`);
        }
        return {x: box.x - pad, y: box.y - pad, width: box.width + 2 * pad, height: box.height + 2 * pad};
    }

    /**
     * The viewport centre of an element, scrolled into view first.
     *
     * @param {string} selector CSS selector.
     */
    async centre(selector) {
        return this.eval(`(() => {
            const e = document.querySelector(${JSON.stringify(selector)});
            e.scrollIntoView({block: 'nearest', inline: 'nearest'});
            const r = e.getBoundingClientRect();
            return {x: r.left + r.width / 2, y: r.top + r.height / 2};
        })()`);
    }

    async hover(selector) {
        const {x, y} = await this.centre(selector);
        await this.send('Input.dispatchMouseEvent', {type: 'mouseMoved', x, y});
    }

    async click(selector) {
        const {x, y} = await this.centre(selector);
        await this.send('Input.dispatchMouseEvent', {type: 'mouseMoved', x, y});
        await this.send('Input.dispatchMouseEvent', {type: 'mousePressed', x, y, button: 'left', clickCount: 1});
        await this.send('Input.dispatchMouseEvent', {type: 'mouseReleased', x, y, button: 'left', clickCount: 1});
    }

    async tap(selector) {
        const {x, y} = await this.centre(selector);
        await this.send('Input.dispatchTouchEvent', {type: 'touchStart', touchPoints: [{x, y}]});
        await this.send('Input.dispatchTouchEvent', {type: 'touchEnd', touchPoints: []});
    }

    async mouseAway() {
        await this.send('Input.dispatchMouseEvent', {type: 'mouseMoved', x: 1, y: 1});
    }

    /**
     * A PNG of a page region at the emulated device scale.
     *
     * @param {{x:number,y:number,width:number,height:number}} clip Page coordinates.
     * @returns {Promise<Buffer>}
     */
    async shot(clip) {
        const {data} = await this.send('Page.captureScreenshot', {
            format: 'png',
            captureBeyondViewport: false,
            clip: {...clip, scale: 1},
        });
        return Buffer.from(data, 'base64');
    }

    /**
     * A PNG of what the viewport shows, fixed elements where the screen has them.
     *
     * @returns {Promise<Buffer>}
     */
    async screen() {
        const {data} = await this.send('Page.captureScreenshot', {format: 'png'});
        return Buffer.from(data, 'base64');
    }

    async close() {
        await this.browser.send('Target.closeTarget', {targetId: this.targetId});
    }
}

export {sleep};
