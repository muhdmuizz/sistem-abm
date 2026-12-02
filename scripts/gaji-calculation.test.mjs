import assert from 'node:assert/strict';
import '../public/gaji-calculation.js';

const calculate = overrides => globalThis.AbmPayroll.os11000({
    vacant: false, grade: 'N9', tpg: '1', salary: 200000n, median: 300000n,
    fixedIncrement: 20000n, ...overrides,
});

for (const [tpg, original, revised, total] of [
    ['1', 0, 12, 2640000n],
    ['4', 3, 9, 2580000n],
    ['7', 6, 6, 2520000n],
    ['10', 9, 3, 2460000n],
]) {
    const result = calculate({ tpg });
    assert.equal(result.originalMonths, original);
    assert.equal(result.newMonths, revised);
    assert.equal(result.first, 200000n * BigInt(original));
    assert.equal(result.second, 220000n * BigInt(revised));
    assert.equal(result.total, total);
}

for (const tpg of ['', '2']) assert.equal(calculate({ tpg }).total, null);
assert.equal(calculate({ salary: null }).total, null);
assert.equal(calculate({ fixedIncrement: null }).total, null);
assert.deepEqual(calculate({ vacant: true }), {
    asal: 300000n, originalMonths: 3, newMonths: null, kgt: null,
    baharu: null, first: 900000n, second: null, total: 900000n,
});
assert.equal(calculate({ vacant: true, median: null }).total, null);
assert.equal(calculate({ grade: 'VU7', salary: 1000050n }).kgt, 90005n);
assert.equal(calculate({ grade: 'VU7', salary: 2150000n }).kgt, 54000n);
assert.equal(calculate({ grade: 'VU7', salary: 2204000n }).kgt, 43763n);
console.log('OS11000 payroll calculation checks passed.');

const { os12000, annualise } = globalThis.AbmPayroll;
for (const [vacant, months] of [[false, 12n], [true, 3n]]) {
    assert.deepEqual(os12000(['100.25', '', '0', '10'], 50n, false, vacant), {
        annual: [10025n * months, null, 0n, 1000n * months],
        otherYearly: 50n * months,
        total: 11075n * months,
    });
    assert.equal(os12000(['100', 'invalid'], null, false, vacant).total, null);
    assert.equal(os12000(['100', ''], 50n, true, vacant).total, null);
    assert.equal(os12000(['', ''], null, false, vacant).total, null);
    assert.equal(os12000(['', ''], 50n, false, vacant).total, 50n * months);
    assert.equal(annualise(12345n, vacant), 12345n * months);
    assert.equal(annualise(0n, vacant), 0n);
    assert.equal(annualise(null, vacant), null);
}
console.log('OS12000 and OS13000 annualisation checks passed.');
