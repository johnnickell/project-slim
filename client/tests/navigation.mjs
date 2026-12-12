import assert from 'node:assert/strict';

// Use an existing Playwright install; the application does not depend on browser tooling.
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ?? 'playwright');
const origin = process.env.SLIM_BROWSER_ORIGIN;
assert.ok(origin, 'Set SLIM_BROWSER_ORIGIN to the isolated Slim loopback origin');
const browser = await chromium.launch();
try {
  const page = await browser.newPage();
  page.setDefaultTimeout(5000);
  const root = await page.request.get(origin);
  assert.equal(root.status(), 200);
  const shell = await root.text();
  const browserPolicy = { 'Content-Security-Policy': root.headers()['content-security-policy'] };
  assert.match(shell, /<div id="root"><\/div>/);
  let restorations = 0;
  let signedOut = false;
  const queries = [];
  await page.route(`${origin}/**`, async (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname;
    const headers = { 'Cache-Control': 'no-store' };
    const json = (data) => route.fulfill({ headers, json: { status: 'success', data } });
    if (path === '/api/v1/auth/csrf') {
      const expiry = Math.floor(Date.now() / 1000) + 900;
      return json({ proof: `${expiry}.${'a'.repeat(64)}`, expires_at: expiry });
    }
    if (path === '/api/v1/auth/refresh') {
      restorations++;
      if (signedOut) return route.fulfill({ headers, status: 401, json: { status: 'fail', data: { message: 'Authentication required.' } } });
      const now = Math.floor(Date.now() / 1000);
      return json({ access_token: 'synthetic.fixture.token', issued_at: now, expires_at: now + 900 });
    }
    if (path === '/api/v1/auth/logout') {
      signedOut = true;
      return json(null);
    }
    if (path === '/api/v1/me') return json({
      user_id: 'a71017e5-5d8d-4a65-a457-1e16b51d62eb', email: 'runner@example.test',
      roles: [], permissions: ['READ_OWN_SESSIONS', 'READ_ROLES'],
    });
    if (path === '/api/v1/me/sessions') return json({ page: 1, per_page: 25, total_pages: 1, total_records: 0, records: [] });
    if (path === '/api/v1/roles') {
      queries.push(url.searchParams);
      return json({ page: Number(url.searchParams.get('page')), per_page: Number(url.searchParams.get('per_page')),
        total_pages: 10, total_records: 100, records: [] });
    }
    if (route.request().isNavigationRequest()) return route.fulfill({
      headers: browserPolicy, contentType: 'text/html', body: shell.replace('<div id="root"></div>', '<div id="root" data-account-schema="2"></div>'),
    });
    return route.continue();
  });

  const workspace = page.getByRole('heading', { name: 'Project Slim workspace' });
  const sessions = page.getByRole('heading', { name: 'Active Sessions' });
  await page.goto(origin);
  await workspace.waitFor();
  const identity = await page.evaluate(() => {
    window.__slimDocument = crypto.randomUUID();
    return window.__slimDocument;
  });
  const initialRestorations = restorations;
  const nativeHandling = await page.evaluate(() => [
    ['/sessions', { ctrlKey: true }],
    ['/sessions', {}, 'download'],
    ['/sessions', {}, 'target'],
    ['https://example.test/sessions', {}],
    ['#local-workflow', {}],
    ['/activate#fixture', {}],
    ['/reset-password/complete#fixture', {}],
  ].map(([href, options, attribute]) => {
    const link = document.createElement('a');
    link.href = href;
    if (attribute) link.setAttribute(attribute, attribute === 'target' ? '_blank' : 'fixture');
    document.body.append(link);
    let native = false;
    window.addEventListener('click', (event) => {
      native = !event.defaultPrevented;
      event.preventDefault(); // Observe the browser default without opening a tab, downloading or leaving the fixture.
    }, { once: true });
    link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ...options }));
    link.remove();
    return native;
  }));
  assert.ok(nativeHandling.every(Boolean), 'The router intercepted a link that requires native browser handling');
  await page.getByRole('link', { name: 'Active sessions' }).click();
  await sessions.waitFor();
  assert.equal(await page.evaluate(() => window.__slimDocument), identity, 'Active sessions replaced the workspace document');
  assert.equal(restorations, initialRestorations, 'Active sessions restored a new session owner');
  await page.goBack();
  await workspace.waitFor();
  await page.goForward();
  await sessions.waitFor();
  assert.equal(restorations, initialRestorations);
  await page.goBack();
  await workspace.waitFor();
  const signedOutResponse = page.waitForResponse(`${origin}/api/v1/auth/logout`);
  await page.getByRole('button', { name: 'Sign out' }).click();
  await signedOutResponse;
  const login = page.getByRole('heading', { name: 'Good work starts here.' });
  await login.waitFor();
  assert.ok(signedOut);
  await page.goForward();
  await login.waitFor();
  assert.equal(restorations, initialRestorations, 'History attempted to restore a deliberately signed-out session');

  const seesPage = (pageNumber) => page.waitForRequest((request) => request.url().includes('/api/v1/roles?')
    && new URL(request.url()).searchParams.get('page') === pageNumber);
  signedOut = false;
  const coldQuery = seesPage('2');
  await page.goto(`${origin}/roles?page=2&per_page=25&sort=Name&order=asc&fixture=keep`);
  assert.deepEqual(Object.fromEntries(new URL((await coldQuery).url()).searchParams), {
    page: '2', per_page: '25', sort: 'Name', order: 'asc',
  });
  const queryLink = await page.evaluateHandle(() => {
    const link = document.createElement('a');
    link.href = '/roles?page=3&per_page=50&sort=ID&order=desc&fixture=keep';
    link.textContent = 'Table query fixture';
    document.body.append(link);
    return link;
  });
  const historyLength = await page.evaluate(() => history.length);
  const changed = seesPage('3');
  await queryLink.asElement().click();
  await changed;
  assert.equal(await page.evaluate(() => history.length), historyLength + 1);
  await queryLink.asElement().click();
  assert.equal(await page.evaluate(() => history.length), historyLength + 1, 'Same URL added a duplicate history entry');
  const backQuery = seesPage('2');
  await page.goBack();
  await backQuery;
  const forwardQuery = seesPage('3');
  await page.goForward();
  await forwardQuery;
  const reloaded = seesPage('3');
  await page.reload();
  await reloaded;
  assert.equal(new URL(page.url()).searchParams.get('fixture'), 'keep');
  assert.ok(queries.some((query) => query.get('page') === '3' && query.get('per_page') === '50'
    && query.get('sort') === 'ID' && query.get('order') === 'desc'));

  const script = page.waitForResponse((response) => response.ok() && /\/build\/assets\/[^/]+\.js$/.test(response.url()));
  const stylesheet = page.waitForResponse((response) => response.ok() && /\/build\/assets\/[^/]+\.css$/.test(response.url()));
  await page.goto(`${origin}/nested/missing-page`);
  await Promise.all([script, stylesheet]);
  await page.getByRole('heading', { name: /not found/i }).waitFor();
  console.log('Navigation passed: same document and session, retirement, table query history/reload, React not-found.');
} finally {
  await browser.close();
}
