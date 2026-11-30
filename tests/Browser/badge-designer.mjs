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
    const custom = page.locator('.elive-draggable-badge-element[data-element-label="Custom Text"]');
    const add = page.getByRole('button', {name: 'Add custom text', exact: true});
    // Wait for each Livewire round trip before another repeater mutation.
    // Optimistic Alpine text is not proof that the server accepted the edit.
    async function customRequest(action) {
        const response = page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('livewire'));
        await action();
        const result = await response;
        assert.ok(result.ok(), 'Custom text HTTP status: ' + result.status());
        await result.finished();
    }
    const textFields = page.locator('input[id*="custom_texts"][id$=".text"]');
    await customRequest(() => add.click());
    await until(async () => await textFields.count() === 1, 'First repeater item missing');
    const firstId = await textFields.first().getAttribute('id');
    const firstInput = page.locator('input[id="' + firstId + '"]');
    await firstInput.fill('Welcome');
    await customRequest(() => firstInput.press('Tab'));
    await until(async () => await custom.count() === 1 && await custom.first().textContent() === 'Welcome', 'Custom text not displayed');
    await customRequest(() => add.click());
    await until(async () => await textFields.count() === 2, 'Second repeater item missing');
    const ids = await textFields.evaluateAll(fields => fields.map(field => field.id));
    const secondId = ids.find(id => id !== firstId);
    assert.ok(secondId, 'Second repeater item must have a distinct field ID');
    const secondInput = page.locator('input[id="' + secondId + '"]');
    assert.equal(await firstInput.inputValue(), 'Welcome', 'Adding a second item changed first input');
    await secondInput.fill('Conference');
    await customRequest(() => secondInput.press('Tab'));
    await until(async () => {
        const values = await custom.allTextContents();
        return values.length === 2 && values.includes('Welcome') && values.includes('Conference');
    }, 'Both independent custom texts must remain visible');
    const firstCustom = custom.filter({hasText: 'Welcome'});
    const secondCustom = custom.filter({hasText: 'Conference'});
    const firstBefore = parseFloat(await firstCustom.evaluate(el => el.style.left));
    const customRect = await firstCustom.boundingBox();
    assert.ok(customRect);
    // The two default positions overlap. Move the second using its numeric field first.
    const customX = page.locator('input[id="' + secondId.replace(/\.text$/, '.x') + '"]');
    await customX.fill('300');
    await customRequest(() => customX.press('Tab'));
    await until(async () => await secondCustom.evaluate(el => el.style.left) === '300px', 'Second custom text numeric positioning failed');
    const dragRect = await firstCustom.boundingBox();
    assert.ok(dragRect);
    await page.mouse.move(dragRect.x + dragRect.width / 2, dragRect.y + dragRect.height / 2);
    await page.mouse.down();
    await page.mouse.move(dragRect.x + dragRect.width / 2 + 25, dragRect.y + dragRect.height / 2, {steps: 5});
    await page.mouse.up();
    await until(async () => parseFloat(await firstCustom.evaluate(el => el.style.left)) > firstBefore, 'Custom text drag failed');
    const customSavedX = await firstCustom.evaluate(el => el.style.left);
    assert.equal(await secondCustom.evaluate(el => el.style.left), '300px');
    console.log('PASS: add, edit, independently position and drag two custom texts');
    // Duplicate then delete a copy, preserving both original elements.
    const duplicate = page.getByRole('button', {name: 'Duplicate text', exact: true});
    await customRequest(() => duplicate.first().click());
    await until(async () => await custom.count() === 3, 'Duplicate text not added');
    const copies = await custom.allTextContents();
    assert.equal(copies.filter(value => value === 'Welcome').length + copies.filter(value => value === 'Conference').length, 3);
    const duplicateIds = await textFields.evaluateAll(fields => fields.map(field => field.id));
    const copyId = duplicateIds.find(id => id !== firstId && id !== secondId);
    assert.ok(copyId, 'Duplicate must have an independent field identifier');
    const copyIndex = duplicateIds.indexOf(copyId);
    const remove = page.getByRole('button', {name: 'Delete', exact: true});
    await customRequest(() => remove.nth(copyIndex).click());
    await until(async () => await custom.count() === 2, 'Duplicate text not removed');
    assert.equal(await firstInput.inputValue(), 'Welcome');
    assert.equal(await secondInput.inputValue(), 'Conference');
    console.log('PASS: duplicate and delete custom text independently');

    const photo = page.locator('.elive-draggable-badge-element[data-element-label="Participant Photo"]');
    assert.equal(await photo.isVisible(), false, 'Photo should be disabled by default');
    const photoSection = page.getByRole('heading', {name: 'Participant Photo', exact: true});
    await photoSection.click();
    const photoToggle = page.getByRole('switch', {name: 'Show participant photo'});
    await customRequest(() => photoToggle.click());
    await photo.waitFor({state: 'visible'});
    await photo.click();
    await until(async () => await photo.evaluate(el => el.classList.contains('is-selected')), 'Photo selection failed');
    await field('photo_width').waitFor({state: 'visible'});
    await field('photo_width').fill('100');
    await customRequest(() => field('photo_width').press('Tab'));
    await until(async () => await photo.evaluate(el => el.style.width) === '100px', 'Photo width did not update');
    const photoBefore = parseFloat(await photo.evaluate(el => el.style.left));
    const photoRect = await photo.boundingBox();
    assert.ok(photoRect);
    await page.mouse.move(photoRect.x + photoRect.width / 2, photoRect.y + photoRect.height / 2);
    await page.mouse.down();
    await page.mouse.move(photoRect.x + photoRect.width / 2 + 25, photoRect.y + photoRect.height / 2 + 10, {steps: 5});
    await page.mouse.up();
    await until(async () => parseFloat(await photo.evaluate(el => el.style.left)) > photoBefore, 'Photo drag did not update position');
    const resize = page.getByRole('button', {name: 'Resize participant photo'});
    const handle = await resize.boundingBox();
    assert.ok(handle);
    await page.mouse.move(handle.x + handle.width / 2, handle.y + handle.height / 2);
    await page.mouse.down();
    await page.mouse.move(handle.x + handle.width / 2 + 20, handle.y + handle.height / 2 + 20, {steps: 5});
    await page.mouse.up();
    await until(async () => parseFloat(await photo.evaluate(el => el.style.width)) > 100, 'Photo resize handle failed');
    const photoSaved = await photo.evaluate(el => ({left: el.style.left, top: el.style.top, width: el.style.width, height: el.style.height}));
    console.log('PASS: participant photo enable, numeric width, drag and resize handle');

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
    await until(async () => await custom.count() === 2 && (await custom.allTextContents()).includes('Welcome') && (await custom.allTextContents()).includes('Conference'), 'Custom texts missing after reload');
    assert.equal(await custom.filter({hasText: 'Welcome'}).evaluate(el => el.style.left), customSavedX);
    assert.equal(await custom.filter({hasText: 'Conference'}).evaluate(el => el.style.left), '300px');
    console.log('PASS: custom text save and reload');
    await photo.waitFor({state: 'visible'});
    assert.deepEqual(await photo.evaluate(el => ({left: el.style.left, top: el.style.top, width: el.style.width, height: el.style.height})), photoSaved);
    console.log('PASS: participant photo position and dimensions persist after reload');
    assert.deepEqual(errors, []);
    console.log('PASS: drag, save, reload and persisted properties');
    assert.ok(notificationVisible, 'Save persisted, but success notification was not visible');
    // Exercise responsive layout and Filament's persisted theme initialization.
    for (const theme of ['dark', 'light']) {
        await page.emulateMedia({colorScheme: theme});
        await page.evaluate(() => localStorage.removeItem('theme'));
        await page.evaluate(() => localStorage.setItem('theme', 'system'));
        await page.reload();
        await photo.waitFor({state: 'visible'});
        await until(async () => await page.locator('html').evaluate(el => el.classList.contains('dark')) === (theme === 'dark'), 'Theme did not apply: ' + theme);
        for (const viewport of [{width: 390, height: 844}, {width: 1600, height: 1050}]) {
            await page.setViewportSize(viewport);
            await photo.scrollIntoViewIfNeeded();
            const rect = await photo.boundingBox();
            assert.ok(rect && rect.width > 0 && rect.height > 0, 'Photo canvas unavailable at ' + viewport.width);
            assert.deepEqual(await photo.evaluate(el => ({left: el.style.left, top: el.style.top, width: el.style.width, height: el.style.height})), photoSaved);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
            assert.ok(overflow <= 2, 'Horizontal document overflow at ' + viewport.width + ' / ' + theme + ': ' + overflow);
            console.log('PASS: responsive photo canvas at ' + viewport.width + 'px, ' + theme + ' theme');
        }
    }
    const attendeeUrl = (await readFile(process.env.RUNNER_TEMP + '/attendee-photo-url.txt', 'utf8')).trim();
    assert.equal(new URL(attendeeUrl).origin, 'http://127.0.0.1:8000');
    await page.goto(attendeeUrl);
    const photoMenu = page.getByRole('button', {name: 'Participant photo', exact: true});
    const choosePhotoAction = async name => {
        await photoMenu.click();
        await page.getByText(name, {exact: true}).filter({visible: true}).click();
    };
    const uploadPhoto = async name => {
        await choosePhotoAction('Upload / replace photo');
        const dialog = page.locator('.fi-modal-window').filter({visible: true});
        await dialog.waitFor({state: 'visible'});
        await dialog.locator('input[type=file]').waitFor({state: 'attached'});
        console.log('PASS: participant photo upload modal opened');
        const completed = page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('upload-file'));
        await dialog.locator('input[type=file]').setInputFiles(process.env.RUNNER_TEMP + '/attendee-photo-' + name + '.png');
        assert.ok((await completed).ok(), 'Photograph upload HTTP request failed');
        const submit = dialog.getByRole('button', {name: 'Submit', exact: true});
        await until(async () => await submit.isEnabled() && await dialog.locator('.filepond--item[data-filepond-item-state="processing-complete"]').count() > 0, 'Photo upload did not complete');
        await submit.click();
        await page.getByText('Participant photo saved', {exact: true}).waitFor({state: 'visible'});
        await dialog.waitFor({state: 'hidden'});
    };
    const previewPhoto = async () => {
        await choosePhotoAction('View photo');
        const img = page.getByAltText('Participant photograph');
        await img.waitFor({state: 'visible'});
        await until(async () => await img.evaluate(el => el.complete && el.naturalWidth > 0), 'Photo preview failed to load');
        const pixel = await img.evaluate(el => {
            const c = document.createElement('canvas');
            c.width = c.height = 1;
            const ctx = c.getContext('2d');
            ctx.drawImage(el, 0, 0, 1, 1);
            return Array.from(ctx.getImageData(0, 0, 1, 1).data);
        });
        await page.getByRole('button', {name: 'Close', exact: true}).filter({visible: true}).last().click();
        await img.waitFor({state: 'hidden'});
        return pixel;
    };
    await uploadPhoto('first');
    await page.reload();
    const firstPixel = await previewPhoto();
    assert.ok(firstPixel[0] > 150 && firstPixel[2] < 80, 'Uploaded photo did not persist');
    await uploadPhoto('second');
    await page.reload();
    const secondPixel = await previewPhoto();
    assert.ok(secondPixel[2] > 150 && secondPixel[0] < 80, 'Replacement photo did not persist');
    await choosePhotoAction('Remove photo');
    await page.locator('.fi-modal-window').filter({visible: true}).getByRole('button', {name: 'Confirm', exact: true}).click();
    await page.getByText('Participant photo removed', {exact: true}).waitFor({state: 'visible'});
    await page.reload();
    await photoMenu.click();
    assert.equal(await page.getByText('View photo', {exact: true}).filter({visible: true}).count(), 0);
    assert.equal(await page.getByText('Remove photo', {exact: true}).filter({visible: true}).count(), 0);
    console.log('PASS: attendee photo upload, private preview, replacement and removal across reloads');
    assert.deepEqual(errors, []);
} catch (error) {
    console.log('Browser diagnostics:', JSON.stringify(await page.evaluate(() => ({
        selected: [...document.querySelectorAll('.is-selected')].map(el => el.getAttribute('data-element-label')),
        inputs: [...document.querySelectorAll('input[type=number]')].map(el => ({id: el.id, visible: !!el.getClientRects().length})),
        validation: [...document.querySelectorAll('.fi-fo-field-wrp-error-message, [role=alert], .fi-no-notification')].filter(el => el.getClientRects().length).map(el => el.textContent.trim()),
        modals: [...document.querySelectorAll('.fi-modal-window, [role=dialog]')].filter(el => el.getClientRects().length).map(el => ({role: el.getAttribute('role'), buttons: [...el.querySelectorAll('button')].map(b => ({text: b.textContent.trim(), label: b.getAttribute('aria-label'), disabled: b.disabled})), files: el.querySelectorAll('input[type=file]').length})),
        headings: [...document.querySelectorAll('h2,h3')].filter(el => el.getClientRects().length).map(el => el.textContent.trim()).slice(0,20),
    }))));
    console.log('Page errors:', errors);
    await page.screenshot({ path: process.env.RUNNER_TEMP + '/badge-browser-failure.png', fullPage: true });
    throw error;
} finally {
    await browser.close();
}
