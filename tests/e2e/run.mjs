// End-to-end tests against a real shop and a real Turmite server in demo mode.
//
//   node run.mjs VERSION [name filter]
//
// Run "install" first: it uploads the package with the installer of the shop and fills in the settings. The tests that
// start with "setting:" change shop settings and cannot run next to others.
//
// Start both first: turmite-testbed up, shop.sh build, shop.sh up, and ../../build.sh for the packages. Use the same
// TESTBED_NAME, TESTBED_PORT, SHOP_NAME and SHOP_PORT for each command. Screenshots go to SCREENSHOTS (default: none).
import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const versions = ['4.1.0.4', '4.0.2.3', '3.0.5.1', '3.0.3.9'];
const [version = versions[0], filter = ''] = process.argv.slice(2);
const four = version.startsWith('4');
const here = dirname(fileURLToPath(import.meta.url));
const name = process.env.SHOP_NAME ?? 'tm-opencart';
const dbPort = Number(process.env.SHOP_PORT ?? 18220);
const shop = `http://localhost:${dbPort + 1 + versions.indexOf(version)}`;
const shots = process.env.SCREENSHOTS;
if (shots) mkdirSync(shots, { recursive: true });

const run = (file, ...args) => execFileSync(file, args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] }).trim();
const testbed = (...args) => run(join(here, 'turmite-testbed'), ...args);
const sql = (query) =>
  run('docker', 'exec', `${name}-db`, 'mariadb', '-h127.0.0.1', `-P${dbPort}`, '-uroot', '-pshop', '-N', `oc_${version.replaceAll('.', '')}`, '-e', query);
const env = Object.fromEntries(testbed('env').split('\n').map((line) => line.split(/=(.*)/s).slice(0, 2)));
const config = (key) => sql(`select value from oc_setting where \`key\`='${key}' and store_id=0`);
const setConfig = (key, value) => sql(`update oc_setting set value='${value}' where \`key\`='${key}'`);
const route = (method) => `extension/${four ? 'turmite/' : ''}payment/turmite${four ? '.' : '/'}${method}`;

const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const assert = (ok, message) => {
  if (!ok) throw new Error(message);
};
const equal = (got, want, what) => assert(String(got) === String(want), `${what}: want ${want}, got ${got}`);
async function until(read, want, what) {
  let got;
  for (let i = 0; i < 60; i++) {
    got = read();
    if (String(got) === String(want)) return;
    await sleep(500);
  }
  equal(got, want, what);
}

const browser = await chromium.launch();
let page;
let email;
async function open(width, height) {
  const context = await browser.newContext({ viewport: { width, height }, locale: 'en-US' });
  // The shops load fonts and news from the internet. The tests do not need them.
  await context.route((url) => url.hostname !== 'localhost', (route) => route.abort());
  page = await context.newPage();
  page.setDefaultTimeout(20000);
}
const shot = (file) => shots && page.screenshot({ path: join(shots, `oc${version}-${file}.png`), fullPage: true });

/** Fills a cart and goes to the last step of the checkout as a guest. */
async function checkout(product = 40) {
  await open(1280, 1000);
  email = `ada-${process.pid}-${Date.now()}@example.com`;
  await page.goto(`${shop}/index.php?route=product/product&product_id=${product}`);
  await Promise.all([page.waitForResponse((r) => /checkout\/cart[./]add/.test(decodeURIComponent(r.url()))), page.click('#button-cart')]);
  await page.goto(`${shop}/index.php?route=checkout/checkout`);
  await (four ? details4() : details3());
}
async function details4() {
  await page.locator('#input-guest').check({ force: true });
  await page.fill('#input-firstname', 'Ada');
  await page.fill('#input-lastname', 'Miller');
  await page.fill('#input-email', email);
  await page.fill('#input-shipping-address-1', '1 Main Street');
  await page.fill('#input-shipping-city', 'Sheridan');
  await page.fill('#input-shipping-postcode', '82801');
  await page.selectOption('#input-shipping-country', '223');
  await page.locator('#input-shipping-zone option', { hasText: 'Wyoming' }).waitFor({ state: 'attached' });
  await page.selectOption('#input-shipping-zone', { label: 'Wyoming' });
  await page.click('#button-register');
  await page.locator('#alert .alert-success, .alert-success').first().waitFor();
  await page.click('#button-shipping-methods');
  await page.locator('#modal-shipping input[type=radio]').first().check();
  await page.click('#button-shipping-method');
  await page.locator('#modal-shipping').waitFor({ state: 'hidden' });
  await page.click('#button-payment-methods');
  await page.locator('#modal-payment input[type=radio]').first().waitFor();
}
async function details3() {
  // A click during the animation of a step does nothing, so wait until the step is open.
  const step = (id) => page.locator(`#collapse-${id}.in`).waitFor();
  await step('checkout-option');
  await page.locator('input[name=account][value=guest]').check();
  await page.click('#button-account');
  await step('payment-address');
  await page.fill('#input-payment-firstname', 'Ada');
  await page.fill('#input-payment-lastname', 'Miller');
  await page.fill('#input-payment-email', email);
  await page.fill('#input-payment-telephone', '3075550100');
  await page.fill('#input-payment-address-1', '1 Main Street');
  await page.fill('#input-payment-city', 'Sheridan');
  await page.fill('#input-payment-postcode', '82801');
  await page.selectOption('#input-payment-country', '223');
  await page.locator('#input-payment-zone option', { hasText: 'Wyoming' }).waitFor({ state: 'attached' });
  await page.selectOption('#input-payment-zone', { label: 'Wyoming' });
  await page.click('#button-guest');
  await step('shipping-method');
  await page.click('#button-shipping-method');
  await step('payment-method');
}
const methods = () => page.locator(four ? '#modal-payment input[type=radio]' : 'input[name=payment_method]').evaluateAll((all) => all.map((one) => one.value.split('.')[0]));

async function pay() {
  if (four) {
    await page.locator('#modal-payment input[value="turmite.turmite"]').check();
    await page.click('#button-payment-method');
    await page.locator('#modal-payment').waitFor({ state: 'hidden' });
  } else {
    await page.locator('input[name=payment_method][value=turmite]').check();
    const agree = page.locator('input[name=agree]');
    if (await agree.count()) await agree.check();
    await page.click('#button-payment-method');
    await page.locator('#collapse-checkout-confirm.in').waitFor();
  }
  await page.getByText('The next page shows the amount and the address.').waitFor();
  await shot('checkout');
  await page.click('#button-confirm');
}

/** Places an order with the checkout of the shop. Returns the order as the database has it. */
async function order(product) {
  await checkout(product);
  await pay();
  await page.waitForURL(`${env.TURMITE_URL}/i/**`);
  const [id, total] = sql(`select order_id, round(total*currency_value,2) from oc_order where email='${email}'`).split('\t');
  equal(state(id), WAITING, 'status of the new order');
  return { id, total: Number(total), invoice: sql(`select invoice_id from oc_turmite_invoice where order_id=${id}`) };
}
const state = (id) => sql(`select order_status_id from oc_order where order_id=${id}`);
const comments = (o) => sql(`select comment from oc_order_history where order_id=${o.id} order by order_history_id`).split('\n');
const events = (o) => sql(`select group_concat(status,':',action,':',note,':',applied order by turmite_event_id) from oc_turmite_event where order_id=${o.id}`);

function ipn(body, { secret = env.TURMITE_IPN_SECRET, time = Math.floor(Date.now() / 1000), headers } = {}) {
  const raw = typeof body === 'string' ? body : JSON.stringify(body);
  return fetch(`${shop}/index.php?route=${route('ipn')}`, {
    method: 'POST',
    redirect: 'manual',
    body: raw,
    headers: headers ?? {
      'content-type': 'application/json',
      'x-turmite-timestamp': String(time),
      'x-turmite-signature': `v1=${createHmac('sha256', secret).update(`${time}.${raw}`).digest('hex')}`,
    },
  }).then(async (r) => {
    // A PHP notice in the answer is an error too.
    equal(JSON.parse(await r.text()).ok, r.status === 200, 'answer body');
    return r.status;
  });
}
let nextPayment = Date.now() * 1000;
const payment = (o, status, change = {}) => ({
  payment_id: nextPayment++, payment_status: status, order_id: o.id, invoice_id: Number(o.invoice), price_amount: o.total, price_currency: 'usd',
  pay_amount: 0.001, actually_paid: 0.001, pay_currency: 'btc', network: 'btc', payin_hash: null, updated_at: new Date().toISOString(), ...change,
});

// The statuses of a new shop. "install" selects a different one for "on hold".
const [WAITING, PAID, HOLD, EXPIRED, REFUNDED] = [1, 2, 10, 7, 11];

let token;
async function admin() {
  await open(1440, 1100);
  await page.goto(`${shop}/admin/`);
  await page.fill('#input-username', 'admin');
  await page.fill('#input-password', 'turmite-testbed-only');
  await page.click('button[type=submit]');
  await page.waitForURL(/user_token=/);
  token = new URL(page.url()).searchParams.get('user_token');
}
const adminUrl = (path) => `${shop}/admin/index.php?route=${path}&user_token=${token}`;

/** Uploads the package in the admin and installs the payment method, if it is not installed. */
async function install() {
  await page.goto(adminUrl('marketplace/installer'));
  const file = join(here, '../../dist', four ? 'turmite.ocmod.zip' : 'turmite-oc3.ocmod.zip');
  const done = page.locator('#progress-bar.bg-success, #progress-bar.progress-bar-success, .alert-success').first();
  if (!four || sql("select count(*) from oc_extension_install where code='turmite'") === '0') {
    const chooser = page.waitForEvent('filechooser');
    await page.click('#button-upload');
    await (await chooser).setFiles(file);
    await done.waitFor();
  }
  if (four) {
    await page.goto(adminUrl('marketplace/installer'));
    const row = page.locator('tr', { hasText: 'Turmite' });
    await row.waitFor();
    if (await row.locator('a.btn-success').count()) {
      await row.locator('a.btn-success').click();
      await done.waitFor();
    }
    equal(sql("select status from oc_extension_install where code='turmite'"), 1, 'extension install');
  }
  if (sql("select count(*) from oc_extension where type='payment' and code='turmite'") !== '0') return;
  await page.goto(`${adminUrl('marketplace/extension')}&type=payment`);
  await page.locator(four ? '#extension a.btn-success[href*="code=turmite"]' : '#extension a.btn-success[href*="extension=turmite"]').click();
  await until(() => sql("select count(*) from oc_extension where type='payment' and code='turmite'"), 1, 'payment method install');
}

const tests = {
  async 'install'() {
    if (sql("select count(*) from oc_setting where code='payment_turmite'") !== '0') return;
    await admin();
    await install();
    await page.goto(adminUrl(`extension/${four ? 'turmite/' : ''}payment/turmite`));
    const save = async (what) => {
      await page.click('button[form=form-payment]');
      if (what) await page.getByText(what).first().waitFor();
      else await page.locator('.alert-success').first().waitFor();
    };
    if (four) await page.locator('#input-status').check();
    else await page.selectOption('#input-status', '1');
    await page.fill('#input-url', 'ftp://nope');
    await save('must look like https://pay.example.com');
    await save('Fill in this field to turn the payment method on.');
    await page.fill('#input-url', `${env.TURMITE_URL}/`);
    await page.fill('#input-api-key', env.TURMITE_API_KEY);
    await page.fill('#input-ipn-secret', env.TURMITE_IPN_SECRET);
    await page.selectOption('#input-hold-status', String(HOLD));
    await save();
    equal(config('payment_turmite_url'), env.TURMITE_URL, 'saved URL');
    await page.goto(adminUrl(`extension/${four ? 'turmite/' : ''}payment/turmite`));
    const html = await page.content();
    assert(!html.includes(env.TURMITE_API_KEY) && !html.includes(env.TURMITE_IPN_SECRET), 'the page shows no secret');
    await shot('settings');
    await save();
    equal(config('payment_turmite_api_key'), env.TURMITE_API_KEY, 'an empty field keeps the key');
    equal([config('payment_turmite_waiting_status_id'), config('payment_turmite_paid_status_id'), config('payment_turmite_expired_status_id'), config('payment_turmite_refunded_status_id')], [WAITING, PAID, EXPIRED, REFUNDED], 'default statuses');
  },

  async 'paid, and the same IPN again'() {
    const o = await order();
    const stock = () => sql('select quantity from oc_product where product_id=40');
    const paid = JSON.parse(testbed('pay', o.id));
    await until(() => state(o.id), PAID, 'status');
    assert(comments(o).at(-1).startsWith(`Crypto payment ${paid.payment_id} received: ${Number(paid.actually_paid)} BTC.`), 'the history has the payment');
    await page.goto(`${shop}/index.php?route=${route('success')}`);
    assert((await page.locator('#content').innerText()).includes('We received your crypto payment.'), 'the return page says paid');
    const before = [events(o), comments(o).length, stock()];
    equal(await ipn(payment(o, 'finished', { payment_id: Number(paid.payment_id), actually_paid: paid.actually_paid, updated_at: paid.updated_at })), 200, 'repeat');
    equal([events(o), comments(o).length], before.slice(0, 2), 'order after the repeat');
  },

  async 'two IPNs at the same moment'() {
    // No other test buys this product, so the stock count is exact.
    const stock = () => Number(sql('select quantity from oc_product where product_id=29'));
    const before = stock();
    const o = await order(29);
    const body = payment(o, 'finished');
    equal(await Promise.all([1, 2, 3, 4].map(() => ipn(body))), '200,200,200,200', 'answers');
    equal(state(o.id), PAID, 'status');
    equal(comments(o).length, 2, 'history');
    equal(stock(), before - 1, 'stock');
    equal(await ipn(payment(o, 'finished')), 200, 'a second payment');
    equal(comments(o).length, 2, 'history after the second payment');
    assert(events(o).endsWith('finished:none:double:1'), 'the second payment has a note');
  },

  async 'return page before the payment, half paid, then the rest'() {
    const o = await order();
    const invoiceUrl = page.url();
    await page.goto(`${shop}/index.php?route=checkout/cart`);
    assert(!(await page.locator('#content').innerText()).includes('Your shopping cart is empty'), 'the cart stays until the customer returns from the payment');
    await page.goto(`${shop}/index.php?route=${route('success')}`);
    assert((await page.locator('#content').innerText()).includes('The payment is not confirmed yet.'), 'the return page says not confirmed');
    equal(await page.getByRole('link', { name: 'Open the payment page' }).getAttribute('href'), invoiceUrl, 'payment link');
    await shot('return');
    await page.goto(`${shop}/index.php?route=checkout/cart`);
    assert((await page.locator('#content').innerText()).includes('Your shopping cart is empty'), 'the cart is empty after the return');
    equal(state(o.id), WAITING, 'status after the return page');
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => state(o.id), HOLD, 'status after half');
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => state(o.id), PAID, 'status after the rest');
  },

  async 'refunded'() {
    const o = await order();
    testbed('pay', o.id);
    await until(() => state(o.id), PAID, 'status');
    testbed('action', o.id, 'refunded');
    await until(() => state(o.id), REFUNDED, 'status after the refund');
  },

  async 'expired, then a late payment'() {
    const o = await order();
    const old = payment(o, 'waiting');
    equal(await ipn(old), 200, 'first coin');
    const current = payment(o, 'waiting');
    equal(await ipn(current), 200, 'second coin');
    equal(await ipn({ ...old, payment_status: 'expired' }), 200, 'the first coin expires');
    equal(state(o.id), WAITING, 'status after the older payment expired');
    equal(await ipn({ ...current, payment_status: 'expired' }), 200, 'the second coin expires');
    equal(state(o.id), EXPIRED, 'status');
    equal(await ipn({ ...current, payment_status: 'finished', updated_at: new Date().toISOString() }), 200, 'late payment');
    equal(state(o.id), PAID, 'status after the late payment');
    equal(await ipn({ ...current, payment_status: 'partially_paid', updated_at: '2020-01-01T00:00:00.000Z' }), 200, 'an old update');
    equal(state(o.id), PAID, 'status after an old update');
  },

  async 'back to the shop without a payment'() {
    // No other test buys this product, so the stock count is exact.
    const stock = () => Number(sql('select quantity from oc_product where product_id=31'));
    const before = stock();
    const o = await order(31);
    await page.getByRole('link', { name: /return to/i }).click();
    await page.waitForURL(/checkout(\/|%2F)checkout/);
    equal(state(o.id), EXPIRED, 'status');
    equal(stock(), before, 'stock after the return');
    await page.goto(`${shop}/index.php?route=checkout/cart`);
    assert(!(await page.locator('#content').innerText()).includes('Your shopping cart is empty'), 'the cart has the products');
    equal(await ipn(payment(o, 'finished')), 200, 'late payment');
    equal(state(o.id), PAID, 'status after the late payment');
  },

  async 'refused IPNs'() {
    const o = await order();
    const body = payment(o, 'finished');
    equal(await ipn(body, { secret: 'wrong' }), 401, 'wrong signature');
    equal(await ipn(body, { headers: { 'content-type': 'application/json' } }), 401, 'no signature');
    equal(await ipn(body, { time: Math.floor(Date.now() / 1000) - 301 }), 401, 'old timestamp');
    equal(await ipn('nope'), 400, 'not JSON');
    equal(await ipn({ message: 'Test event from Turmite.' }), 200, 'test event');
    equal(await ipn({ ...body, order_id: '99999999' }), 404, 'unknown order');
    equal(await ipn({ ...body, order_id: 'x' }), 404, 'order ID that is not a number');
    equal(state(o.id), WAITING, 'status');
  },

  async 'wrong amount, currency and invoice'() {
    for (const [change, field] of [[{ price_amount: 1 }, 'price_amount'], [{ price_currency: 'eur' }, 'price_currency'], [{ invoice_id: 1 }, 'invoice_id']]) {
      const o = await order();
      equal(await ipn(payment(o, 'finished', change)), 200, field);
      equal(state(o.id), HOLD, `status with a wrong ${field}`);
      assert(comments(o).at(-1).includes(`does not agree with the order: ${field}.`), 'the history has the reason');
    }
  },

  async 'a change that failed runs again'() {
    const o = await order();
    const body = payment(o, 'finished');
    // The state after an error between the event and the change of the order.
    sql(`insert into oc_turmite_event set order_id=${o.id}, payment_id='${body.payment_id}', status='finished', actually_paid='0.001', pay_amount='0.001', pay_currency='btc', network='btc', payin_hash='', payment_updated_at='${body.updated_at}', action='pay', note='', mismatch='', applied=0, date_added=now()`);
    equal(await ipn(body), 200, 'answer');
    equal(state(o.id), PAID, 'status');
    equal(events(o), 'finished:pay::1', 'event');
    // The state after an error between the change of the order and the end of the request.
    sql(`update oc_turmite_event set applied=0 where order_id=${o.id}`);
    equal(await ipn(body), 200, 'answer');
    equal(events(o), 'finished:pay::1', 'event');
    equal(comments(o).length, 2, 'history');
  },

  async 'order page in the admin'() {
    const o = await order();
    equal(await ipn(payment(o, 'partially_paid', { actually_paid: 0.0004, updated_at: '2026-01-01T00:00:01.000Z' })), 200, 'part');
    equal(await ipn(payment(o, 'finished', { payin_hash: '4a5e1e4baab89f3a32518a88c31bc87f618f76673e2cc77ab2127b7afdeda33b' })), 200, 'rest');
    equal(await ipn(payment(o, 'finished', { price_amount: 1 })), 200, 'wrong amount after the payment');
    equal(state(o.id), PAID, 'status');
    await page.context().close();
    await admin();
    await page.goto(`${adminUrl(`sale/order${four ? '.' : '/'}info`)}&order_id=${o.id}`);
    await page.locator('a[href="#tab-turmite"]').click();
    const text = await page.locator('#tab-turmite').innerText();
    for (const want of [`Invoice ${o.invoice}`, 'The customer can send the rest', '0.0004 of 0.001 BTC', 'Transaction: 4a5e', 'Does not agree with the order: price_amount']) {
      assert(text.includes(want), `the tab has "${want}"`);
    }
    await shot('order');
  },

  async 'setting: Turmite refuses the invoice'() {
    setConfig('payment_turmite_api_key', 'tm_wrong');
    try {
      await checkout();
      await pay();
      await page.getByText('The crypto payment could not start.').waitFor();
      await shot('error');
      equal(sql(`select order_status_id from oc_order where email='${email}'`), 0, 'the order is not placed');
      const log = run('docker', 'exec', `${name}-${version}`, 'sh', '-c', 'cat /var/www/html/system/storage/logs/error.log');
      assert(log.includes('Turmite: no invoice for order') && log.includes('HTTP 401'), 'the log has the reason');
      assert(!log.includes(env.TURMITE_API_KEY) && !log.includes(env.TURMITE_IPN_SECRET), 'the log has no secret');
    } finally {
      setConfig('payment_turmite_api_key', env.TURMITE_API_KEY);
    }
  },

  async 'setting: update of the extension'() {
    const o = await order();
    const settings = sql("select `key`, value, store_id from oc_setting where code='payment_turmite'").split('\n');
    await page.context().close();
    await admin();
    page.on('dialog', (dialog) => dialog.accept());
    const gone = (query, what) => until(() => sql(query), 0, what);
    if (four) {
      await page.goto(`${adminUrl('marketplace/extension')}&type=payment`);
      await page.locator('#extension a.btn-danger[href*="code=turmite"]').click();
      await gone("select count(*) from oc_extension where code='turmite'", 'the payment method');
      equal(config('payment_turmite_url'), '', 'settings after the uninstall');
    }
    await page.goto(adminUrl('marketplace/installer'));
    const row = page.locator('tr', { hasText: /turmite/i }).first();
    if (four) {
      await row.locator('a.btn-warning').click();
      await until(() => sql("select status from oc_extension_install where code='turmite'"), 0, 'the files');
      await page.goto(adminUrl('marketplace/installer'));
    }
    await row.locator('.btn-danger').click();
    await gone(`select count(*) from oc_extension_install where ${four ? "code='turmite'" : "filename like 'turmite%'"}`, 'the package');
    equal(await ipn(payment(o, 'finished')).catch(() => 'no answer'), 'no answer', 'an IPN without the extension');
    await install();
    if (four) for (const [key, value] of settings.map((line) => line.split('\t'))) sql(`insert into oc_setting set store_id=0, code='payment_turmite', \`key\`='${key}', value='${value}', serialized=0`);
    equal(config('payment_turmite_url'), env.TURMITE_URL, 'settings after the update');
    equal(await ipn(payment(o, 'finished')), 200, 'IPN for an order from before the update');
    equal(state(o.id), PAID, 'status');
  },

  async 'setting: maintenance mode'() {
    const o = await order();
    setConfig('config_maintenance', 1);
    try {
      // OpenCart 4 answers with its maintenance page, so Turmite sends the IPN again later.
      if (four) equal((await fetch(`${shop}/index.php?route=${route('ipn')}`, { method: 'POST' })).status, 503, 'answer');
      else equal(await ipn(payment(o, 'finished')), 200, 'answer');
      equal(state(o.id), four ? WAITING : PAID, 'status');
    } finally {
      setConfig('config_maintenance', 0);
    }
  },

  async 'setting: one status for waiting and on hold'() {
    setConfig('payment_turmite_hold_status_id', WAITING);
    try {
      const o = await order();
      equal(await ipn(payment(o, 'partially_paid')), 200, 'part');
      equal(comments(o).length, 2, 'history');
      await page.goto(`${shop}/index.php?route=${route('cancel')}`);
      equal(state(o.id), WAITING, 'a partly paid order stays open when the customer comes back');
      equal(await ipn(payment(o, 'finished')), 200, 'rest');
      equal(state(o.id), PAID, 'status');
    } finally {
      setConfig('payment_turmite_hold_status_id', HOLD);
    }
  },

  async 'setting: not configured'() {
    setConfig('payment_turmite_url', '');
    try {
      await checkout();
      const shown = await methods();
      assert(shown.length > 0 && !shown.includes('turmite'), `payment methods: ${shown}`);
    } finally {
      setConfig('payment_turmite_url', env.TURMITE_URL);
    }
  },
};

let failed = 0;
for (const [title, test] of Object.entries(tests)) {
  if (!title.includes(filter)) continue;
  const start = Date.now();
  try {
    await test();
    console.log(`ok    ${title} (${((Date.now() - start) / 1000).toFixed(1)} s)`);
  } catch (e) {
    failed++;
    console.log(`FAIL  ${title}: ${e.message}\n      at ${page?.url()}`);
    await Promise.resolve(shot(`failed-${title.replace(/\W+/g, '-')}`)).catch(() => {});
  }
  await page?.context().close();
  page = undefined;
}
await browser.close();
process.exit(failed ? 1 : 0);
