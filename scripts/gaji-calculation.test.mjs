import { readFileSync } from 'node:fs';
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

const { allowanceLookup } = globalThis.AbmPayroll;
const referenceRows = [
    ['Imbuhan Tetap Keraian', 'A', '', '', '4,000.00'],
    ['Imbuhan Tetap Keraian', '11', '', '', '500.00'],
    ['Imbuhan Tetap Khidmat Awam', '9', '', '', '300.00'],
    ['Imbuhan Tetap Perumahan', '9', '', '', '300.00'],
    ['Bayaran Imbuhan Perumahan Wilayah', '9', 'Dungun', '', '700.00'],
    ['Bayaran Imbuhan Perumahan Wilayah', '9', 'Kawasan lain', '', '600.00'],
    ['Bayaran Imbuhan Sara Hidup', '9', 'Kemaman', '', '300.00'],
    ['Bayaran Imbuhan Sara Hidup', '9', 'Kawasan lain', '', '250.00'],
    ['Bayaran Imbuhan Wilayah', '9', '', '', '500.00'],
];
const kemaman = allowanceLookup(referenceRows, 'Kemaman');
assert.deepEqual(kemaman('N9', 'BIPW', 'BISH'), {
    itjuEligible: false, itju: '', itkItka: '300.00', housing: '600.00', living: '300.00',
});
assert.equal(kemaman('VK5', '', '').itju, '2500.00');
assert.equal(kemaman('VU5', '', '').itkItka, '4000.00');
assert.equal(kemaman('N11', '', '').itkItka, '');
assert.equal(kemaman('N9', 'ITP', 'BIW').living, '500.00');
assert.equal(kemaman('N9', 'ITP', 'BIW').housing, '300.00');
assert.equal(allowanceLookup(referenceRows, ' Dungun ')('N9', 'BIPW', '').housing, '700.00');
assert.equal(allowanceLookup(referenceRows, 'Besut')('N9', '', 'BISH').living, '250.00');
assert.equal(allowanceLookup(referenceRows, '')('N9', 'BIPW', 'BISH').housing, '');
assert.equal(allowanceLookup(referenceRows, '')('N9', 'BIPW', 'BISH').living, '');
console.log('Allowance grade and locality checks passed.');

const ref08 = readFileSync(new URL('../docs/references/REF-08-kadar-elaun-imbuhan-tetap.md', import.meta.url), 'utf8')
    .split(/\r?\n/)
    .filter(line => line.startsWith('| '))
    .map(line => line.slice(1, -1).split('|').map(cell => cell.trim()));
for (const [district, housing, living] of [
    ['Kuala Terengganu', '350.00', '250.00'],
    ['Dungun', '350.00', '250.00'],
    ['Kemaman', '230.00', '250.00'],
    ['Besut', '230.00', '150.00'],
    ['Hulu Terengganu', '230.00', '150.00'],
    ['Kuala Nerus', '230.00', '150.00'],
    ['Marang', '230.00', '150.00'],
    ['Setiu', '230.00', '150.00'],
]) {
    const lookup = allowanceLookup(ref08, district);
    assert.deepEqual(lookup('N9', 'BIPW', 'BISH'), {
        itjuEligible: false, itju: '', itkItka: '300.00', housing, living,
    }, district);
    const ordinary = lookup('N9', 'ITP', 'BIW');
    assert.equal(ordinary.housing, '300.00', district);
    assert.equal(ordinary.living, '360.00', district);
}
const lookup = allowanceLookup(ref08, '');
for (const grade of ['VU5', 'VU6', 'VU7', 'VK5', 'VK6', 'VK7']) {
    const rate = ref08.find(row => row[0] === 'Imbuhan Tetap Jawatan Utama dan Gred Khas (ITJU)' && row[1] === grade);
    assert.ok(rate, grade);
    assert.equal(lookup(grade, '', '').itju, rate[4].replaceAll(',', ''), grade);
}
console.log('REF-08 district and ITJU consistency checks passed.');

const { lowestGrade } = globalThis.AbmPayroll;
assert.equal(lowestGrade(['WA14', 'WA13', 'WA10', 'WA9']), 'WA9');
assert.equal(lowestGrade(['N8', 'N4', 'N5', 'N1']), 'N1');
assert.equal(lowestGrade(['VU7']), 'VU7');
assert.equal(lowestGrade(['VU5', 'VU7', 'VU6']), 'VU7');
assert.equal(lowestGrade([]), '');
const vacancyGrade = lowestGrade(['WA14', 'WA9']);
assert.equal(calculate({ vacant: true, grade: vacancyGrade, median: 668000n }).total, 2004000n);
console.log('Lowest vacancy grade and median checks passed.');
