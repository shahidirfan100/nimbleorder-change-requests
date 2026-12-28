'use strict';

const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const origin = process.env.WP_ORIGIN;
assert.equal(new URL(origin).hostname, '127.0.0.1', 'Only the disposable loopback WordPress site is allowed');
const fixture = JSON.parse(fs.readFileSync(process.env.FIXTURE_PATH, 'utf8'));
const artifacts = process.env.QA_ARTIFACTS;
fs.mkdirSync(artifacts, { recursive: true });
const viewports = [{ width: 1440, height: 1000 }, { width: 768, height: 1024 }, { width: 390, height: 844 }];
const slug = process.env.PLUGIN_SLUG;
const assetPrefix = '/wp-content/plugins/' + slug + '/';
const safeUrl = value => {
  try { const parsed = new URL(value); return parsed.origin + parsed.pathname; }
  catch { return String(value); }
};
const local = value => { try { return new URL(value).origin === origin; } catch { return false; }};
function wpEval(code) {
  return JSON.parse(execFileSync('wp', ['--path=' + process.env.WP_SITE, '--context=cli', 'eval', code], { encoding: 'utf8' }));
}
async function createPage(browser, size, label) {
  const context = await browser.newContext({ viewport: size, acceptDownloads: true, serviceWorkers: 'block' });
  await context.route('**/*', route => {
    const url = route.request().url();
    return local(url) || /^(data:|blob:|about:)/.test(url) ? route.continue() : route.abort('blockedbyclient');
  });
  await context.tracing.start({ screenshots: true, snapshots: true, sources: false });
  const page = await context.newPage();
  page.setDefaultTimeout(15000);
  const errors = [], warnings = [], requests = [], blocked = [], timings = [], audit = [];
  const cdp = await context.newCDPSession(page);
  const network = new Map();
  await Promise.all([cdp.send('Network.enable'), cdp.send('Runtime.enable'), cdp.send('Log.enable')]);
  cdp.on('Network.requestWillBeSent', e => {
    network.set(e.requestId, { url: e.request.url, type: e.type });
    requests.push({ url: safeUrl(e.request.url), type: e.type });
    if (!local(e.request.url) && !/^(data:|blob:|about:)/.test(e.request.url)) {
      blocked.push(safeUrl(e.request.url));
      const stack = e.initiator?.stack?.callFrames || [];
      if (stack.some(frame => frame.url.includes(assetPrefix))) errors.push('Plugin initiated external request: ' + safeUrl(e.request.url));
    }
  });
  cdp.on('Network.responseReceived', e => {
    if (local(e.response.url) && e.response.status >= 400) errors.push('HTTP ' + e.response.status + ' ' + safeUrl(e.response.url));
  });
  cdp.on('Network.loadingFailed', e => {
    const req = network.get(e.requestId);
    if (!req || !local(req.url)) return; // Explicitly blocked third parties are listed separately.
    if (e.canceled && !req.url.includes(assetPrefix)) { warnings.push('Navigation cancelled ' + safeUrl(req.url)); return; }
    errors.push('Network ' + e.errorText + ' ' + safeUrl(req.url));
  });
  cdp.on('Log.entryAdded', ({ entry }) => {
    if (entry.level === 'warning') warnings.push(entry.text);
    if (entry.level !== 'error') return;
    if (entry.source === 'network' && entry.url && !local(entry.url)) return;
    if (entry.source === 'network' && /ERR_ABORTED/.test(entry.text)) return;
    errors.push('DevTools ' + entry.text);
  });
  cdp.on('Runtime.exceptionThrown', e => errors.push('Runtime exception ' + (e.exceptionDetails.exception?.description || e.exceptionDetails.text)));
  page.on('pageerror', error => errors.push('Page error ' + error.message));
  page.on('crash', () => errors.push('Page crashed'));
  page.on('console', msg => {
    if (msg.type() === 'warning') warnings.push(msg.text());
    if (msg.type() === 'error' && !(!local(msg.location().url) && /ERR_BLOCKED_BY_CLIENT/.test(msg.text()))) errors.push('Console ' + msg.text());
  });
  async function inspect(selector, shot) {
    const root = page.locator(selector).first();
    await root.waitFor({ state: 'visible' });
    await page.waitForLoadState('load');
    const layout = await root.evaluate(el => ({ width: el.clientWidth, scrollWidth: el.scrollWidth, viewport: innerWidth, right: el.getBoundingClientRect().right, left: el.getBoundingClientRect().left }));
    assert.ok(layout.width > 0 && layout.scrollWidth <= layout.width + 3 && layout.right <= layout.viewport + 3 && layout.left >= -3,
      'Plugin layout overflows viewport: ' + JSON.stringify(layout));
    await page.addScriptTag({ path: require.resolve('axe-core/axe.min.js') });
    const result = await page.evaluate(async selector => {
      const out = await window.axe.run(selector, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
      return out.violations.map(v => ({ id: v.id, impact: v.impact, nodes: v.nodes.map(n => n.target) }));
    }, selector);
    audit.push({ shot, layout, violations: result });
    const perf = await page.evaluate(() => {
      const n = performance.getEntriesByType('navigation')[0];
      return n && { url: location.pathname, ttfbMs: n.responseStart, domMs: n.domContentLoadedEventEnd, loadMs: n.loadEventEnd, resources: performance.getEntriesByType('resource').length };
    });
    timings.push({ shot, ...perf });
    // Broad timeout budget catches broken/hanging pages without benchmarking a shared runner.
    assert.ok(perf && perf.loadMs > 0 && perf.loadMs < 15000, 'Page load exceeded 15s: ' + JSON.stringify(perf));
    await page.screenshot({ path: path.join(artifacts, label + '-' + shot + '.png'), fullPage: true });
    assert.deepEqual(result.filter(x => x.impact === 'critical' || x.impact === 'serious'), [], 'Serious accessibility violations');
  }
  async function finish() {
    await page.waitForTimeout(300);
    const report = { errors: [...new Set(errors)], warnings: [...new Set(warnings)], requests, intentionallyBlockedThirdParty: [...new Set(blocked)], timings, audit };
    fs.writeFileSync(path.join(artifacts, label + '.json'), JSON.stringify(report, null, 2));
    try { if (errors.length) await page.screenshot({ path: path.join(artifacts, label + '-error.png'), fullPage: true }); }
    finally {
      await context.tracing.stop({ path: path.join(artifacts, label + '-trace.zip') });
      await context.close();
    }
    assert.deepEqual([...new Set(errors)], [], 'Chromium DevTools failures: ' + label);
  }
  return { page, context, inspect, finish, requests };
}
async function login(page, username) {
  await page.goto(origin + '/wp-login.php');
  await page.locator('#user_login').fill(username);
  await page.locator('#user_pass').fill('ci-only-local-password');
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#wp-submit').click()]);
  assert.ok(!page.url().includes('/wp-login.php'), 'Fixture login failed for ' + username);
}
async function goto(page, url) {
  const response = await page.goto(url, { waitUntil: 'load' });
  assert.ok(response && response.ok(), 'Unable to load ' + safeUrl(url));
}
async function checkSubscriber(browser, url, selector) {
  const ctx = await browser.newContext();
  await ctx.route('**/*', route => local(route.request().url()) ? route.continue() : route.abort('blockedbyclient'));
  try {
    const page = await ctx.newPage();
    await login(page, 'ci-subscriber');
    const response = await page.goto(url);
    assert.ok(response && [200, 403].includes(response.status()), 'Unexpected subscriber denial status');
    assert.equal(await page.locator(selector).count(), 0, 'Subscriber can see merchant-only content');
  } finally { await ctx.close(); }
}

const settings = origin + '/wp-admin/admin.php?page=ocrw-settings';
const queue = origin + '/wp-admin/admin.php?page=ocrw-requests';
const readOrder = id => wpEval('$o=wc_get_order(' + id + '); $r=get_posts(array("post_type"=>"ocrw_change_request","post_status"=>"private","numberposts"=>-1,"meta_key"=>"_ocrw_order_id","meta_value"=>' + id + ')); echo wp_json_encode(array("city"=>$o->get_shipping_city(),"total"=>$o->get_total(),"state"=>count($r)?get_post_meta($r[0]->ID,"_ocrw_state",true):"","count"=>count($r),"id"=>count($r)?$r[0]->ID:0));');
async function run(browser) {
  await checkSubscriber(browser, queue, '.ocrw-admin');
  for (const [i, size] of viewports.entries()) {
    const order = fixture.orders[i], label = String(size.width);
    const guest = await createPage(browser, size, label + '-guest');
    try {
      const { page, inspect, requests } = guest;
      await goto(page, order.url);
      assert.ok((await page.locator('.ocrw-request-form').count()) === 1, 'Signed request unavailable');
      await inspect('.ocrw-request-panel', 'form');
      await page.locator('[name="ocrw_address[shipping_city]"]').fill('Salem');
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('.ocrw-request-submit').click()]);
      await page.getByRole('heading', { name: 'Your request is with the store' }).waitFor();
      assert.equal(readOrder(order.id).city, 'Portland');
      assert.equal(readOrder(order.id).state, 'pending');
      assert.equal(readOrder(order.id).count, 1);
      await goto(page, order.url);
      await page.getByRole('heading', { name: 'A request is already open' }).waitFor();
      for (const url of [fixture.lockedUrl, fixture.expiredUrl, order.url.replace(/signature=[^&]+/, 'signature=invalid')]) {
        await goto(page, url);
        await page.getByRole('heading', { name: 'Delivery detail request unavailable' }).waitFor();
        assert.equal(await page.locator('.ocrw-request-form').count(), 0);
      }
      requests.length = 0;
      await goto(page, origin + '/');
      assert.ok(!requests.some(req => req.url.includes(assetPrefix)), 'Request assets loaded on unrelated frontend');
    } catch (e) {
      await guest.page.screenshot({ path: path.join(artifacts, label + '-guest-failure.png'), fullPage: true }).catch(() => {});
      throw e;
    } finally { await guest.finish(); }
    const admin = await createPage(browser, size, label + '-merchant');
    try {
      const { page, inspect } = admin;
      await login(page, 'ci-manager');
      await goto(page, settings);
      await inspect('.ocrw-admin', 'settings');
      await page.locator('#ocrw-request-window').fill('8');
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('.ocrw-settings-form [type=submit]').click()]);
      assert.equal(await page.locator('#ocrw-request-window').inputValue(), '8');
      await goto(page, queue);
      await inspect('.ocrw-admin', 'queue');
      const record = readOrder(order.id);
      assert.equal(record.count, 1);
      await goto(page, queue + '&request_id=' + record.id);
      await inspect('.ocrw-admin', 'review');
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('button[value=approve]').click()]);
      const approved = readOrder(order.id);
      assert.equal(approved.state, 'approved');
      assert.equal(approved.city, 'Salem');
      assert.equal(approved.total, order.total);
      assert.equal(approved.count, 1);
    } catch (e) {
      await admin.page.screenshot({ path: path.join(artifacts, label + '-merchant-failure.png'), fullPage: true }).catch(() => {});
      throw e;
    } finally { await admin.finish(); }
  }
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  try { await run(browser); }
  finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
