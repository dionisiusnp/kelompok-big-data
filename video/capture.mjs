import { chromium } from 'playwright';

const BASE = 'http://127.0.0.1:8000';
const OUT = '/Users/dionisiusnp/Sites/kelompok-big-data/video/screenshots';

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1600, height: 1000 } });
const page = await context.newPage();

// login
await page.goto(`${BASE}/login`);
await page.fill('input[name=email]', 'admin@example.com');
await page.fill('input[name=password]', 'password123');
await page.click('button[type=submit]');
await page.waitForURL(`${BASE}/admin`);

// scene 3: dashboard compare
await page.goto(`${BASE}/?view=compare`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene03_compare.png`, fullPage: true });

await page.goto(`${BASE}/?view=lda`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene03_lda.png`, fullPage: true });

await page.goto(`${BASE}/?view=bertopic`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene03_bertopic.png`, fullPage: true });

// scene 4: admin panel
await page.goto(`${BASE}/admin`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene04_admin_top.png`, fullPage: false });

// open the help modal
await page.click('.help-fab');
await page.waitForTimeout(300);
await page.screenshot({ path: `${OUT}/scene04_help_modal.png`, fullPage: false });
await page.click('.help-close');

// scene 5: pipeline trace
await page.goto(`${BASE}/admin/pipeline`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene05_pipeline.png`, fullPage: true });

// scene 8: admin panel status data (mismatch numbers) - scroll to top where numbers are
await page.goto(`${BASE}/admin`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene08_mismatch.png`, fullPage: false });

// scene 8 extra: pipeline trace showing a mismatch badge
await page.goto(`${BASE}/admin/pipeline?clean_id=1`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${OUT}/scene08_pipeline_badge.png`, fullPage: true });

await browser.close();
console.log('Done.');
