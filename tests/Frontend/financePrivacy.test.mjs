import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { maskIban, createInactivityMaskTimer } from '../../resources/js/utils/financePrivacy.js';

test('maskIban masks middle digits while preserving country prefix and last 4 chars', () => {
    const masked = maskIban('DE89 3704 0044 0532 0130 00');
    assert.ok(masked.startsWith('DE89 '));
    assert.ok(masked.endsWith(' 3000'));
    assert.ok(masked.includes('•'));
    assert.equal(maskIban(''), '');
});

test('createInactivityMaskTimer can be reset and stopped cleanly', () => {
    let triggered = false;
    const timer = createInactivityMaskTimer(5000, () => {
        triggered = true;
    });
    timer.reset();
    timer.stop();
    assert.equal(triggered, false);
});

test('AccessibleFinanceCardList supports RTL, keyboard navigation, and screenreader roles', () => {
    const filePath = path.resolve('resources/js/Components/Club/AccessibleFinanceCardList.vue');
    const source = fs.readFileSync(filePath, 'utf8');

    assert.ok(source.includes('dir="auto"'));
    assert.ok(source.includes('role="list"'));
    assert.ok(source.includes('role="listitem"'));
    assert.ok(source.includes('tabindex="0"'));
    assert.ok(source.includes('@keydown.enter.prevent'));
    assert.ok(source.includes('ms-2'));
});
