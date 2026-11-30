import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const url = (await readFile(process.env.RUNNER_TEMP + '/badge-browser-url.txt', 'utf8')).trim();
assert.equal(new URL(url).origin, 'http://127.0.0.1:8000');
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1600, height: 1050 } });
const errors = [];
page.on('pageerror', e => errors.push(e.message));
const element = key => page.locator('[wire\\:key="badge-designer-element-' + key + '"]');
const field = key => page.locator('input').filter({ visible: true }).and(page.locator('input[id="data.' + key + '"], input[id$=".data.' + key + '"], input[id$=".' + key + '"]'));
async function select(key) {
    await element(key).click();
    await until(async () => await element(key).evaluate(el => el.classList.contains('is-selected')), 'Canvas selection did not activate: ' + key);
}
async function until(fn, message) {
    const deadline = Date.now() + 15000;
    do {
        if (await fn()) return;
        await page.waitForTimeout(100);
    } while (Date.now() < deadline);
    throw new Error(message);
}
async function edit(key, value) {
    await field(key).fill(String(value));
    await field(key).press('Tab');
}
async function left(key, value) {
    await until(async () => await element(key).evaluate(el => el.style.left) === value + 'px', 'Position did not update: ' + key);
}
try {
    await page.goto(url);
    await page.locator('input[type=email]').fill('badge-browser@example.invalid');
    await page.locator('input[type=password]').fill(process.env.BADGE_BROWSER_PASSWORD);
    await page.locator('button[type=submit]').click();
    await page.waitForURL(url);
    await element('name').waitFor({ state: 'visible' });
    await select('name');
    await field('name_x').waitFor({ state: 'visible' });
    await edit('name_x', 180);
    await left('name', 180);
    await edit('name_font_size', 36);
    await until(async () => await element('name').evaluate(el => parseFloat(getComputedStyle(el).fontSize)) === 36, 'Font size did not update');
    await select('category');
    await field('category_x').waitFor({ state: 'visible' });
    assert.equal(await field('category_x').inputValue(), '210');
    await select('name');
    await field('name_x').waitFor({ state: 'visible' });
    assert.equal(await field('name_x').inputValue(), '180');
    console.log('PASS: login, selection, independent text properties and numeric positioning');

    await select('qr_code');
    await field('qr_code_size').waitFor({ state: 'visible' });
    await edit('qr_code_size', 100);
    await until(async () => await element('qr_code').evaluate(el => el.style.width) === '100px', 'QR width did not update');
    console.log('PASS: numeric QR resize');

    await select('name');
    const before = Number(await field('name_x').inputValue());
    const rect = await element('name').boundingBox();
    assert.ok(rect);
    await page.mouse.move(rect.x + rect.width / 2, rect.y + rect.height / 2);
    await page.mouse.down();
    await page.mouse.move(rect.x + rect.width / 2 + 20, rect.y + rect.height / 2, { steps: 5 });
    await page.mouse.up();
    await until(async () => Number(await field('name_x').inputValue()) > before, 'Drag did not update position field');
    const savedX = await field('name_x').inputValue();
    console.log('PASS: drag updates numeric position');
    // Filament can invoke an action by its name or call the page method.
    // Observe actual Livewire calls rather than matching only the action name.
    const saveRequests = [];
    const observeSave = response => {
        if (response.request().method() !== 'POST' || !response.url().includes('livewire')) return;
        try {
            const payload = response.request().postDataJSON();
            const calls = (payload.components || []).flatMap(component => component.calls || []);
            if (calls.some(call => call.method === 'saveDesign')) saveRequests.push({response, calls});
        } catch {}
    };
    page.on('response', observeSave);
    await page.getByRole('button', { name: 'Save Design', exact: true }).click();
    await until(() => saveRequests.length > 0, 'No Livewire action response after Save Design click');
    const {response: saveResponse, calls: saveCalls} = saveRequests[0];
    page.off('response', observeSave);
    console.log('Save action methods:', JSON.stringify(saveCalls.map(call => call.method)));
    assert.ok(saveResponse.ok(), 'Save action HTTP status: ' + saveResponse.status());
    const savePayload = await saveResponse.json();
    for (const component of savePayload.components || []) {
        const snapshot = JSON.parse(component.snapshot || '{}');
        const validation = snapshot.memo?.errors || {};
        assert.equal(Object.keys(validation).length, 0, 'Save validation errors: ' + JSON.stringify(validation));
    }
    console.log('PASS: save request without validation errors');
    // Keep notification acceptance independent from persisted data acceptance.
    const notificationVisible = await page.getByText('Badge design saved', { exact: true })
        .waitFor({ state: 'visible', timeout: 5000 }).then(() => true, () => false);
    console.log('Save notification visible:', notificationVisible);
    if (!notificationVisible) {
        console.log('Save response effect keys:', JSON.stringify((savePayload.components || []).map(c => Object.keys(c.effects || {}))));
        console.log('Save dispatch events:', JSON.stringify((savePayload.components || []).flatMap(c => (c.effects?.dispatches || []).map(d => d.name))));
    }
    await page.reload();
    await select('name');
    await field('name_x').waitFor({ state: 'visible' });
    assert.equal(await field('name_x').inputValue(), savedX);
    assert.equal(await field('name_font_size').inputValue(), '36');
    await select('qr_code');
    await field('qr_code_size').waitFor({ state: 'visible' });
    assert.equal(await field('qr_code_size').inputValue(), '100');
    assert.deepEqual(errors, []);
    console.log('PASS: drag, save, reload and persisted properties');
    assert.ok(notificationVisible, 'Save persisted, but success notification was not visible');
} catch (error) {
    console.log('Browser diagnostics:', JSON.stringify(await page.evaluate(() => ({
        selected: [...document.querySelectorAll('.is-selected')].map(el => el.getAttribute('data-element-label')),
        inputs: [...document.querySelectorAll('input[type=number]')].map(el => ({id: el.id, visible: !!el.getClientRects().length})),
        validation: [...document.querySelectorAll('.fi-fo-field-wrp-error-message, [role=alert], .fi-no-notification')].filter(el => el.getClientRects().length).map(el => el.textContent.trim()),
        headings: [...document.querySelectorAll('h2,h3')].filter(el => el.getClientRects().length).map(el => el.textContent.trim()).slice(0,20),
    }))));
    console.log('Page errors:', errors);
    await page.screenshot({ path: process.env.RUNNER_TEMP + '/badge-browser-failure.png', fullPage: true });
    throw error;
} finally {
    await browser.close();
}
