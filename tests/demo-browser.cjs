// Run against an ephemeral Laravel kernel. No listening port, external mail or shared database.
const { chromium } = require('playwright');
const fs = require('node:fs'),
    os = require('node:os'),
    path = require('node:path');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const assert = require('node:assert/strict');
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'agriscope-'));
const origin = 'http://agriscope.test';
const password = randomBytes(24).toString('hex') + '!Aa1';
const env = {
    ...process.env,
    APP_ENV: 'testing',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    APP_URL: origin,
    APP_DEBUG: 'false',
    AUTH_TWO_FACTOR_ENABLED: 'false',
    TURNSTILE_ENABLED: 'false',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: path.join(root, 'test.sqlite'),
    DB_URL: '',
    SESSION_DRIVER: 'database',
    SESSION_LIFETIME: '5256000',
    SESSION_DOMAIN: 'null',
    SESSION_SECURE_COOKIE: 'false',
    BCRYPT_ROUNDS: '4',
    CACHE_STORE: 'database',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    LOG_CHANNEL: 'stderr',
};
fs.writeFileSync(env.DB_DATABASE, '');
function request(data) {
    const out = execFileSync(
        'php',
        ['-d', 'display_errors=stderr', 'tests/browser-request.php'],
        {
            input: JSON.stringify(data),
            env,
            maxBuffer: 16 * 1024 * 1024,
            encoding: 'utf8',
        },
    );
    return JSON.parse(out.slice(out.indexOf('{')));
}
async function run() {
    const urls = request({ setup: password });
    const browser = await chromium.launch({ channel: 'chrome' });
    try {
        const page = await browser.newPage({
            viewport: { width: 1440, height: 1024 },
        });
        page.setDefaultTimeout(15000);
        const pageErrors = [];
        page.on('pageerror', (error) => pageErrors.push(error.message));
        page.on('dialog', (dialog) => dialog.accept());
        const cookies = {};
        await page.route('**/*', async (route) => {
            const req = route.request(),
                url = new URL(req.url());
            if (url.origin !== origin) return route.abort();
            if (
                /^\/(build\/assets\/[\w.-]+|favicon\.\w+|demo-dashboard\.jpg)$/.test(
                    url.pathname,
                )
            )
                return route.fulfill({ path: 'public' + url.pathname });
            const headers = req.headers();
            const payload = {
                url: req.url(),
                method: req.method(),
                fields: {},
                cookies,
                headers,
                body: req.postDataBuffer()?.toString('base64') ?? '',
            };
            if (headers['content-type']?.startsWith('multipart/form-data')) {
                const form = await new Response(req.postDataBuffer(), {
                    headers,
                }).formData();
                for (const [key, value] of form) {
                    if (typeof value === 'string') payload.fields[key] = value;
                    else
                        payload.file = {
                            name: value.name,
                            body: Buffer.from(
                                await value.arrayBuffer(),
                            ).toString('base64'),
                        };
                }
            }
            let result = request(payload);

            Object.assign(cookies, result.cookies);
            for (
                let i = 0;
                i < 4 && result.headers.Location && headers['x-inertia'];
                i++
            ) {
                const target = result.headers.Location[0];
                result = request({
                    url: target,
                    method: 'GET',
                    fields: {},
                    cookies,
                    headers: {
                        'x-inertia': 'true',
                        'x-inertia-version': headers['x-inertia-version'] ?? '',
                        accept: 'text/html',
                    },
                    body: '',
                });
                Object.assign(cookies, result.cookies);
            }
            const responseHeaders = Object.fromEntries(
                Object.entries(result.headers).map(([key, value]) => [
                    key.toLowerCase(),
                    value.join(', '),
                ]),
            );
            if (result.status >= 400)
                console.error(url.pathname, result.status);

            return route.fulfill({
                status: result.status,
                headers: responseHeaders,
                body: Buffer.from(result.body, 'base64'),
            });
        });
        const capture = async (name) => {
            await page.evaluate(() => document.fonts.ready);
            await page.locator('#nprogress').waitFor({ state: 'detached' });
            if (process.env.CAPTURE_DEMO === '1')
                await page.screenshot({
                    path: 'public/' + name + '.jpg',
                    quality: 87,
                    type: 'jpeg',
                });
        };
        const fill = (name, value) =>
            page.locator('[name="' + name + '"]').fill(value);
        const click = (name) =>
            page.getByRole('button', { name, exact: true }).click();
        try {
            await page.goto(origin);
            await page
                .getByRole('link', { name: 'Create demo account' })
                .click();
            await page.waitForURL(/register/);
            await fill('name', 'Robin Fields');
            await fill('email', 'robin@example.test');
            await fill('password', password);
            await fill('password_confirmation', password);
            await click('Create account');
            await page.waitForURL(/email\/verify/);
            for (const key of Object.keys(cookies)) delete cookies[key];
            await page.context().clearCookies();
            await page.goto(origin + '/login');
            await fill('email', 'jordan@example.test');
            await fill('password', password);
            await click('Log in');
            await page.waitForURL(/dashboard/);
            await page.locator('h1').waitFor();
            await capture('demo-dashboard');
            await page.goto(urls.upload);
            const [download] = await Promise.all([
                page.waitForEvent('download'),
                click('Download sample workbook'),
            ]);
            await page.locator('input[type=file]').setInputFiles({
                name: download.suggestedFilename(),
                mimeType:
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                buffer: fs.readFileSync(await download.path()),
            });
            await click('Preview workbook');
            await page.getByText('Added boxes', { exact: true }).waitFor();
            await capture('demo-preview');
            await click('Confirm quantities');
            await page.getByText(/production batches confirmed/).waitFor();
            await page.setViewportSize({ width: 390, height: 844 });
            assert.ok(
                await page.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            );
            await page.goto(urls.publish);
            await click('Select all unpublished farms');
            await page
                .getByRole('button', { name: /Publish to customers/ })
                .click();
            await page.getByText('Selected farms published.').waitFor();
            assert.deepEqual(pageErrors, []);
            console.log(
                'Passed registration, login, dashboard, sample download, upload, preview, confirmation, mobile report and publication.',
            );
        } catch (error) {
            console.error(
                page.url(),
                (await page.locator('body').innerText()).slice(-500),
            );
            throw error;
        }
    } finally {
        await browser.close();
    }
}
run()
    .catch((error) => {
        console.error(error.message);
        process.exitCode = 1;
    })
    .finally(() => fs.rmSync(root, { recursive: true, force: true }));
