import assert from 'node:assert/strict';
import { randomBytes, randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';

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
  let passwordChanges = 0;
  let logins = 0;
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
    if (path === '/api/v1/auth/refresh' || path === '/api/v1/auth/login') {
      if (path.endsWith('/refresh')) {
        restorations++;
        if (signedOut) return route.fulfill({ headers, status: 401, json: { status: 'fail', data: { message: 'Authentication required.' } } });
      } else {
        logins++;
        signedOut = false;
      }
      const now = Math.floor(Date.now() / 1000);
      return json({ access_token: 'synthetic.fixture.token', issued_at: now, expires_at: now + 900 });
    }
    if (path === '/api/v1/auth/password/change') {
      if (route.request().postDataJSON().current_password === 'Synthetic wrong password') {
        return route.fulfill({ headers, status: 400, json: { status: 'fail', data: { message: 'Invalid input.' } } });
      }
      passwordChanges++;
      signedOut = true;
      return json({ changed: true });
    }
    const name = path.startsWith('/api/v1/validations/') ? path.split('/').at(-1) : null;
    if (['login', 'password_change', 'invitation_activation'].includes(name)) {
      return json(JSON.parse(await readFile(new URL(`../../config/validations/${name}.validations.json`, import.meta.url))));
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
      const perPage = Number(url.searchParams.get('per_page'));
      return json({ page: Number(url.searchParams.get('page')), per_page: perPage,
        total_pages: Math.ceil(250 / perPage), total_records: 250, records: [] });
    }
    if (path.startsWith('/api/')) return route.abort();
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
  await page.goto(`${origin}/roles?fixture=keep`);
  await page.waitForURL((url) => url.searchParams.get('page') === '1');
  const normalizedAddress = page.url();
  const normalizedHistory = await page.evaluate(() => history.length);
  await page.getByRole('complementary').getByRole('link', { name: 'Roles', exact: true }).click();
  assert.equal(await page.evaluate(() => history.length), normalizedHistory, 'Active Roles added a duplicate history entry');
  assert.equal(page.url(), normalizedAddress, 'Active Roles changed the normalized URL');
  await page.evaluate(() => {
    const link = document.createElement('a');
    link.href = '/roles?fixture=keep&page=1';
    link.textContent = 'First Roles page';
    document.body.append(link);
  });
  const firstPage = page.getByRole('link', { name: 'First Roles page' });
  await firstPage.click();
  await page.waitForURL(normalizedAddress);
  assert.equal(await page.evaluate(() => history.length), normalizedHistory,
    'A sparse link to the active Roles query added a duplicate history entry');

  const nextPage = page.getByRole('button', { name: 'Next page' });
  await nextPage.waitFor();
  const tableQuery = seesPage('2');
  await nextPage.click();
  await tableQuery;
  assert.equal(new URL(page.url()).searchParams.get('fixture'), 'keep', 'Table paging dropped an unrelated query option');

  const sparseTransition = seesPage('1');
  await firstPage.click();
  await sparseTransition;
  assert.equal(page.url(), normalizedAddress, 'A distinct sparse destination did not restore the first Roles page');
  const beforeSparse = seesPage('2');
  await page.goBack();
  await beforeSparse;
  const afterSparse = seesPage('1');
  await page.goForward();
  await afterSparse;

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

  await page.goto(origin);
  await workspace.waitFor();
  const passwordDocument = await page.evaluate(() => window.__slimDocument = crypto.randomUUID());
  const passwordRestorations = restorations;
  const changeLink = page.getByRole('link', { name: 'Change password', exact: true });
  await changeLink.click();
  const currentPassword = page.getByLabel('Current password (required)', { exact: true });
  await currentPassword.fill('Synthetic example 0001');
  await page.getByLabel('New password (required)', { exact: true }).fill('Synthetic example 0002');
  const confirmation = page.getByLabel('Confirm new password (required)', { exact: true });
  const changePassword = page.getByRole('button', { name: 'Change password and sign out' });
  await confirmation.fill('Synthetic example 0003');
  await changePassword.click();
  await page.getByText('Error: Passwords must match.', { exact: true }).waitFor();
  assert.equal(passwordChanges, 0, 'A mismatched confirmation reached submission');
  await currentPassword.fill('Synthetic wrong password');
  await confirmation.fill('Synthetic example 0002');
  await changePassword.click();
  await page.getByText('Password change not confirmed', { exact: true }).waitFor();
  await currentPassword.fill('Synthetic example 0001');
  await page.getByLabel('New password (required)', { exact: true }).fill('Synthetic example 0002');
  await confirmation.fill('Synthetic example 0002');
  await changePassword.click();
  await page.waitForURL(`${origin}/sign-in`);
  await login.waitFor();
  await page.getByText('Password changed. Sign in with your new password.', { exact: true }).waitFor();
  assert.equal(passwordChanges, 1);
  await page.goBack();
  await login.waitFor();
  await page.goForward();
  await login.waitFor();
  assert.equal(restorations, passwordRestorations, 'History tried to restore the retired password-change session');
  await page.getByLabel('Email (required)', { exact: true }).fill('runner@example.test');
  await page.getByLabel('Password (required)', { exact: true }).fill('Synthetic example 0002');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await workspace.waitFor();
  await changeLink.click();
  await currentPassword.waitFor();
  assert.equal(logins, 1);
  assert.equal(restorations, passwordRestorations, 'Fresh sign-in and form reopening created another session owner');
  assert.equal(await page.evaluate(() => window.__slimDocument), passwordDocument);

  const script = page.waitForResponse((response) => response.ok() && /\/build\/assets\/[^/]+\.js$/.test(response.url()));
  const stylesheet = page.waitForResponse((response) => response.ok() && /\/build\/assets\/[^/]+\.css$/.test(response.url()));
  await page.goto(`${origin}/nested/missing-page`);
  await Promise.all([script, stylesheet]);
  await page.getByRole('heading', { name: /not found/i }).waitFor();
  console.log('Navigation passed: one document and session owner, sign-out and password-change retirement, fresh form reopening, active Roles and sparse query history, table query retention and restoration, React not-found.');

  // Use only synthetic fragment material. The fixture does not submit activation to any server.
  const activationUrl = `${origin}/activate`;
  await page.goto(`${activationUrl}#user_id=${randomUUID()}&credential=${randomBytes(32).toString('hex')}`)
    .catch(() => { throw new Error('Could not open the synthetic invitation'); });
  await page.getByRole('heading', { name: 'Make it yours.' }).waitFor();
  assert.ok(await page.evaluate(() => location.hash === '' && history.state === null),
    'Activation did not clear the fragment and history state');
  const activate = page.getByRole('button', { name: 'Activate account', exact: true });
  const unavailable = page.getByText('Activation is unavailable', { exact: true });
  await activate.or(unavailable).waitFor();
  assert.ok(await activate.isVisible(), 'A captured invitation must offer the form, not "Activation is unavailable"');
  const newPassword = page.getByLabel('New password (required)', { exact: true });
  await newPassword.focus();
  await newPassword.press('Tab');
  assert.ok(await page.getByLabel('Confirm new password (required)', { exact: true })
    .evaluate((input) => input === document.activeElement), 'Tab did not move to password confirmation');
  await page.reload();
  await page.getByText('This link cannot be used', { exact: true }).waitFor();
  assert.equal(await activate.count(), 0, 'Reload restored the one-time invitation');
  console.log('Activation passed: the synthetic invitation opened the password form, cleared history state and fragment, and did not survive reload.');
} finally {
  await browser.close();
}
