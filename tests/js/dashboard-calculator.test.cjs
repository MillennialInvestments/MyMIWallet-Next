'use strict';

const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(
    __dirname, '../../app/Modules/User/Views/Calculator/form.php'
), 'utf8');
const script = source.split('<script<?= script_nonce_attr() ?>>')[1].split('</script>')[0];

function fixture() {
    const display = { value: '' };
    const output = { textContent: '' };
    let listener;
    const keypad = {
        contains: button => button.inside,
        addEventListener: (type, fn) => {
            assert.equal(type, 'click');
            listener = fn;
        }
    };
    const root = {
        matches: selector => selector === '[data-simple-calculator]',
        querySelector: selector => ({
            '#calculatorButtons': keypad,
            '#display': display,
            '#result': output
        })[selector] ?? null
    };

    vm.runInNewContext(script, {
        document: { currentScript: { previousElementSibling: root } }
    });
    assert.equal(typeof listener, 'function');

    return {
        display, output,
        press(key, inside = true) {
            listener({ target: { closest: () => ({
                inside, dataset: { calculatorKey: key }
            }) } });
        },
        enter(expression) {
            for (const key of expression) this.press(key);
            this.press('=');
            return output.textContent;
        }
    };
}

test('actual rendered keypad script calculates precedence and decimals', () => {
    for (const [expression, expected] of [
        ['7+8', 'Result: 15.00'],
        ['2+3*4', 'Result: 14.00'],
        ['9/3-1', 'Result: 2.00'],
        ['.5+1.25', 'Result: 1.75'],
        ['-3*2', 'Result: -6.00'],
        ['8/2/2', 'Result: 2.00']
    ]) {
        assert.equal(fixture().enter(expression), expected);
    }
});

test('invalid syntax and division by zero fail without executing code', () => {
    for (const expression of ['', '2+', '1..2', '1/0', '*4']) {
        assert.equal(fixture().enter(expression), 'Invalid calculation');
    }
    const f = fixture();
    f.press('alert(1)');
    f.press('9', false);
    assert.equal(f.display.value, '');
});

test('clear resets both display and result, expression is bounded', () => {
    const f = fixture();
    assert.equal(f.enter('4+5'), 'Result: 9.00');
    f.press('C');
    assert.equal(f.display.value, '');
    assert.equal(f.output.textContent, '');
    for (let i = 0; i < 140; i++) f.press('1');
    assert.equal(f.display.value.length, 128);
});
