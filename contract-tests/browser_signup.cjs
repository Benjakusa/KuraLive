const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
    const frontendUrl = process.env.FRONTEND_URL || 'http://localhost:5174';
    const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_PATH });
    const mobile = process.env.VIEWPORT === 'mobile';
    const context = await browser.newContext(mobile ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : {});
    const page = await context.newPage();
    const authenticatedResponses = [];
    let signupSucceeded = false;

    page.on('response', (response) => {
        if (response.url().includes('/api/auth/signup') && response.status() === 201) {
            signupSucceeded = true;
            return;
        }
        if (signupSucceeded && response.url().includes('/api/')) {
            authenticatedResponses.push({ status: response.status(), url: response.url() });
        }
    });

    try {
        await page.goto(`${frontendUrl}/login`, { waitUntil: 'networkidle' });
        const reportDirectory = path.join(__dirname, '..', 'docs', 'migration', 'test-reports');
        if (process.env.SAVE_SCREENSHOTS === 'true') {
            fs.mkdirSync(reportDirectory, { recursive: true });
            await page.screenshot({ path: path.join(reportDirectory, mobile ? 'login-mobile.png' : 'login-desktop.png'), fullPage: true });
        }
        await page.getByText('Register', { exact: true }).click();
        await page.getByRole('button', { name: 'Manager' }).click();
        const email = `browser-e2e-${Date.now()}@example.test`;
        await page.getByPlaceholder('Full Name').fill('Browser E2E Manager');
        await page.getByPlaceholder('Email Address').fill(email);
        await page.locator('input[type=password]').fill('BrowserE2EPass1!');
        await page.getByRole('button', { name: 'Create Account' }).click();
        await page.waitForURL('**/manager', { timeout: 15000 });
        await page.getByText('Dashboard Overview', { exact: true }).waitFor();
        await page.waitForTimeout(1000);
        if (process.env.SAVE_SCREENSHOTS === 'true') {
            await page.screenshot({ path: path.join(reportDirectory, mobile ? 'manager-dashboard-mobile.png' : 'manager-dashboard-desktop.png'), fullPage: true });
        }

        if (authenticatedResponses.length === 0 || authenticatedResponses.some(({ status }) => status < 200 || status >= 300)) {
            throw new Error(`Post-signup API requests failed: ${JSON.stringify(authenticatedResponses)}`);
        }

        console.log(JSON.stringify({
            url: page.url(),
            email,
            title: await page.title(),
            authenticatedResponses,
            managerDashboardRendered: true,
            viewport: mobile ? '390x844' : 'desktop-default',
        }, null, 2));
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
