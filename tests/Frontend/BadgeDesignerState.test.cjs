const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const blade = fs.readFileSync(path.resolve(__dirname,
    '../../resources/views/filament/resources/badge-templates/pages/design-badge-template.blade.php'), 'utf8');
const script = blade.match(/<script>\s*(function badgeDesigner\(config\)[\s\S]*?)<\/script>/)[1];
const keys = ['name', 'category', 'organization', 'position', 'badge_number', 'badge_type', 'qr_code', 'logo'];

function setup(overrides = {}) {
    const state = {
        width: 420, height: 620, enabled_elements: keys.filter(k => k !== 'logo'),
        render_mode: 'custom_v1', logo_enabled: true, logo_path: 'logo.png',
        logo_width: 80, logo_height: 60, qr_code_size: 120,
        name_font_family: 'Creato Display', name_font_weight: '700',
        name_font_size: 30, name_min_font_size: 8, name_max_width: 200,
        name_align: 'center', name_uppercase: true,
        ...Object.fromEntries(keys.flatMap(k => [[`${k}_x`, 100], [`${k}_y`, 150]])),
        ...overrides,
    };
    const writes = [];
    const measured = [];
    const context = {font: '', measureText(text) {
        measured.push({font: this.font, text});
        const size = Number(this.font.match(/(\d+)px/)[1]);
        return {width: text.length * size * (this.font.includes('Creato Display') ? 0.6 : 0.4)};
    }};
    const sandbox = {
        document: {createElement: () => ({getContext: () => context})},
    };
    const designer = vm.runInNewContext(`${script}\nbadgeDesigner`, sandbox)({
        width: 420, height: 620,
        elements: Object.fromEntries(keys.map(key => [key, {
            x: 100, y: 150, xField: `${key}_x`, yField: `${key}_y`, visible: true,
            mode: ['qr_code', 'logo'].includes(key) ? 'top-left' : 'center',
            width: key === 'logo' ? 80 : 120, height: key === 'logo' ? 60 : 120,
        }])),
    });
    designer.$wire = {
        get: key => state[key.slice(5)],
        set: (key, value, live) => {writes.push([key, value, live]); state[key.slice(5)] = value;},
    };
    designer.$refs = {participantName: {}, canvas: {getBoundingClientRect: () => ({left: 0, top: 0})}};
    designer.$nextTick = callback => callback();
    let fits = 0;
    designer.fitCanvas = () => {fits++;};
    designer.reconcileDesignState();
    return {designer, state, writes, measured, fits: () => fits};
}

test('form position updates for all six text elements, QR and logo are read without writes', () => {
    const {designer, state, writes} = setup();
    for (const key of keys) {state[`${key}_x`] = 230; state[`${key}_y`] = 320;}
    designer.reconcileDesignState();
    for (const key of keys) {assert.equal(designer.elements[key].x, 230); assert.equal(designer.elements[key].y, 320);}
    assert.equal(writes.length, 0);
});

test('numeric QR size and logo dimensions update the canvas style without duplicate writes', () => {
    const {designer, state, writes} = setup();
    state.qr_code_size = 180; state.logo_width = 105; state.logo_height = 45;
    designer.reconcileDesignState();
    assert.equal(designer.elementStyle('qr_code').width, '180px');
    assert.equal(designer.elementStyle('qr_code').height, '180px');
    assert.equal(designer.elementStyle('logo').width, '105px');
    assert.equal(designer.elementStyle('logo').height, '45px');
    assert.equal(writes.length, 0);
});

test('artwork dimensions update and refit once, without resetting unrelated selection', () => {
    const {designer, state, fits} = setup();
    designer.selectedKey = 'name';
    state.width = 736; state.height = 1307; state.name_x = 368;
    designer.reconcileDesignState(); designer.reconcileDesignState();
    assert.equal(designer.width, 736); assert.equal(designer.height, 1307);
    assert.equal(designer.elements.name.x, 368);
    assert.equal(designer.selectedKey, 'name'); assert.equal(fits(), 1);
});

test('disabling selected element clears selection and prevents stale drag commits', () => {
    const {designer, state, writes} = setup();
    designer.dragStart({clientX: 100, clientY: 150, pointerId: 1}, 'name');
    state.enabled_elements = ['qr_code'];
    designer.reconcileDesignState();
    designer.dragEnd({pointerId: 1});
    assert.equal(designer.selectedKey, null); assert.equal(designer.activeKey, null);
    assert.equal(designer.elements.name.visible, false); assert.equal(writes.length, 0);
});

test('reenabling an element permits selection again, and logo removal clears its selection', () => {
    const {designer, state} = setup();
    state.enabled_elements = ['qr_code']; designer.reconcileDesignState();
    designer.selectElement('name'); assert.equal(designer.selectedKey, null);
    state.enabled_elements.push('name'); designer.reconcileDesignState();
    designer.selectElement('name'); assert.equal(designer.selectedKey, 'name');
    designer.selectElement('logo'); state.logo_path = []; designer.reconcileDesignState();
    assert.equal(designer.selectedKey, null);
});

test('drag is local at zoom and commits each final changed field once', () => {
    const {designer, state, writes} = setup();
    designer.scale = 0.5;
    designer.dragStart({clientX: 50, clientY: 75, pointerId: 3}, 'name');
    designer.dragMove({clientX: 100, clientY: 125, pointerId: 3});
    designer.reconcileDesignState();
    assert.equal(designer.elements.name.x, 200); assert.equal(designer.elements.name.y, 250);
    assert.equal(state.name_x, 100); assert.equal(writes.length, 0);
    designer.dragEnd({pointerId: 3});
    assert.deepEqual(writes, [['data.name_x', 200, false], ['data.name_y', 250, false]]);
    assert.equal(designer.activeKey, null);
});

test('pointer cancellation and unrelated pointers never persist a drag', () => {
    const {designer, state, writes} = setup();
    designer.dragStart({clientX: 100, clientY: 150, pointerId: 1}, 'name');
    designer.dragMove({clientX: 180, clientY: 200, pointerId: 2});
    assert.equal(designer.elements.name.x, 100);
    designer.dragEnd({pointerId: 2}); assert.equal(designer.activeKey, 'name');
    designer.dragMove({clientX: 180, clientY: 200, pointerId: 1});
    designer.cancelDrag({pointerId: 1});
    assert.equal(designer.elements.name.x, state.name_x); assert.equal(writes.length, 0);
});

test('canvas dimension changes during drag cancel draft instead of overwriting resized layout', () => {
    const {designer, state, writes} = setup();
    designer.dragStart({clientX: 100, clientY: 150, pointerId: 1}, 'name');
    designer.dragMove({clientX: 180, clientY: 200, pointerId: 1});
    state.width = 736; state.height = 1307; state.name_x = 368; state.name_y = 500;
    designer.reconcileDesignState(); designer.dragEnd({pointerId: 1});
    assert.equal(designer.elements.name.x, 368); assert.equal(designer.elements.name.y, 500);
    assert.equal(writes.length, 0);
});

test('QR slider clamps coordinates and native size uses the same state', () => {
    const {designer, state, writes} = setup({qr_code_x: 300, qr_code_y: 500});
    designer.resizeSelectedQr({target: {value: '200'}});
    assert.equal(state.qr_code_size, 200); assert.equal(state.qr_code_x, 220); assert.equal(state.qr_code_y, 420);
    assert.deepEqual(writes, [['data.qr_code_size', 200, false], ['data.qr_code_x', 220, false], ['data.qr_code_y', 420, false]]);
    designer.reconcileDesignState(); assert.equal(designer.elements.qr_code.width, 200);
});

test('typography and alignment are read independently per element', () => {
    const {designer, state} = setup();
    state.name_align = 'right'; state.name_color = '#007AB2';
    state.category_align = 'left'; state.category_font_size = 24;
    state.category_background = '#161943'; state.category_uppercase = false;
    assert.equal(designer.elementStyle('name').transform, 'translate(-100%, -50%)');
    assert.equal(designer.elementStyle('name').color, '#007AB2');
    assert.equal(designer.elementStyle('category').transform, 'translate(0, -50%)');
    assert.equal(designer.elementStyle('category').fontSize, '24px');
    assert.equal(designer.elementStyle('category').backgroundColor, '#161943');
    assert.equal(designer.elementStyle('category').textTransform, 'none');
});

test('name fitting uses current font and produces reactive font size, respects minimum', () => {
    const {designer, state, measured} = setup();
    designer.sampleName = 'A LONG PARTICIPANT NAME';
    designer.fitParticipantName(); const first = designer.fittedNameSize;
    assert.equal(designer.elementStyle('name').fontSize, `${first}px`);
    state.name_font_family = 'Bebas Neue'; state.name_font_weight = '400';
    designer.fitParticipantName(); assert.ok(designer.fittedNameSize > first);
    assert.ok(measured.at(-1).font.includes('400'));
    assert.ok(measured.at(-1).font.includes('Bebas Neue'));
    state.name_max_width = 100; state.name_min_font_size = 20;
    designer.fitParticipantName(); assert.equal(designer.fittedNameSize, 20);
    assert.equal(designer.nameOverflow, true);
});

test('same-value edits do not dispatch writes and centring uses current geometry', () => {
    const {designer, state, writes} = setup();
    designer.syncField('name_x', 100); assert.equal(writes.length, 0);
    state.name_align = 'right'; designer.selectElement('name'); designer.centerSelectedText('horizontal');
    assert.equal(state.name_align, 'center'); assert.equal(state.name_x, 210);
    designer.centerQr('horizontal'); assert.equal(state.qr_code_x, 150);
});

test('custom text elements render independently and deletion clears selection', () => {
    const {designer, state} = setup({custom_texts: {
        a: {text: 'Welcome', x: 50, y: 60, width: 200, font_size: 24, color: '#007AB2'},
        b: {text: 'Conference', x: 150, y: 200, width: 150, font_size: 18, align: 'right'},
    }});
    assert.equal(designer.customTextKeys().length, 2);
    assert.equal(designer.customTextValue('custom:a'), 'Welcome');
    assert.equal(designer.customTextStyle('custom:a').color, '#007AB2');
    assert.equal(designer.customTextStyle('custom:b').transform, 'translate(-100%, -50%)');
    designer.selectElement('custom:a');
    delete state.custom_texts.a;
    designer.reconcileDesignState();
    assert.equal(designer.selectedKey, null);
    assert.equal(designer.customTextKeys().length, 1);
    assert.equal(designer.customTextValue('custom:b'), 'Conference');
});

test('custom text drag and numeric coordinates remain independent', () => {
    const {designer, state, writes} = setup({custom_texts: {
        a: {text: 'One', x: 100, y: 150},
        b: {text: 'Two', x: 200, y: 250},
    }});
    // Match Livewire nested property reads and deferred writes.
    designer.$wire.get = key => key.slice(5).split('.').reduce((v, k) => v?.[k], state);
    designer.$wire.set = (key, value, live) => {
        writes.push([key, value, live]);
        const parts = key.slice(5).split('.');
        const field = parts.pop();
        parts.reduce((v, k) => v[k], state)[field] = value;
    };
    designer.dragStart({clientX: 100, clientY: 150, pointerId: 1}, 'custom:a');
    designer.dragMove({clientX: 160, clientY: 180, pointerId: 1});
    assert.equal(writes.length, 0);
    designer.dragEnd({pointerId: 1});
    assert.equal(state.custom_texts.a.x, 160);
    assert.equal(state.custom_texts.a.y, 180);
    assert.equal(state.custom_texts.b.x, 200);
    assert.equal(state.custom_texts.b.y, 250);
    state.custom_texts.a.x = 80;
    designer.reconcileDesignState();
    assert.equal(designer.elements['custom:a'].x, 80);
});

test('switching to legacy mode hides custom elements and cancels their drag', () => {
    const {designer, state, writes} = setup({custom_texts: {a: {text: 'One', x: 100, y: 150}}});
    designer.dragStart({clientX: 100, clientY: 150, pointerId: 1}, 'custom:a');
    state.render_mode = 'legacy';
    designer.reconcileDesignState();
    designer.dragEnd({pointerId: 1});
    assert.equal(designer.customTextKeys().length, 0);
    assert.equal(designer.activeKey, null);
    assert.equal(writes.length, 0);
});
