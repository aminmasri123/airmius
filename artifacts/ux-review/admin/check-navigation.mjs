import fs from 'node:fs';
import assert from 'node:assert/strict';
import vm from 'node:vm';
const source = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Admin/Operations/Index.vue', 'utf8');
const body = source.match(/const onWorkspaceKeydown = \(event, index\) => \{([\s\S]*?)\n\}/)[1];
let selected, focused, prevented;
const buttons = [0, 1, 2].map(index => ({ focus() { focused = index } }));
for (const [direction, key, index, expected] of [
    ['ltr', 'ArrowRight', 2, 0], ['ltr', 'ArrowLeft', 0, 2],
    ['rtl', 'ArrowRight', 0, 2], ['rtl', 'ArrowLeft', 2, 0],
    ['ltr', 'Home', 2, 0], ['rtl', 'End', 0, 2],
]) {
    prevented = false;
    vm.runInNewContext(`(function(event, index) {${body}})(event, index)`, {
        event: { key, preventDefault() { prevented = true }, currentTarget: { parentElement: { querySelectorAll: () => buttons } } },
        index, getComputedStyle: () => ({ direction }),
        props: { workspaces: buttons.map((_, key) => ({ key })) },
        selectWorkspace: key => { selected = key },
    });
    assert.equal(selected, expected); assert.equal(focused, expected); assert.equal(prevented, true);
}
console.log('PASS: arrow wraparound, RTL direction, Home/End, focus and selection (6 cases).');
