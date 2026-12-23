(() => {
    function vu7Increment(salary, policy = null) {
        if (salary === null || salary === 0n) return null;

        const maximumSalary = parseMoney(policy?.maximum ?? '22040.00');
        const maximumSalaryIncrement = parseMoney(policy?.kgm ?? '437.63');
        const percentBasisPoints = parseMoney(policy?.percent ?? '9.00');
        if (maximumSalary === null || maximumSalaryIncrement === null || percentBasisPoints === null) return null;
        const ordinaryIncrement = (salary * percentBasisPoints + 5000n) / 10000n;
        const gap = maximumSalary - salary;

        if (gap >= ordinaryIncrement) return ordinaryIncrement;
        return gap > maximumSalaryIncrement ? gap : maximumSalaryIncrement;
    }

    function os11000({ vacant, grade, tpg, salary, median, fixedIncrement, vu7Policy = null }) {
        const month = Number(tpg);
        const validTpg = [1, 4, 7, 10].includes(month);
        const originalMonths = vacant ? 3 : validTpg ? month - 1 : null;
        const newMonths = !vacant && validTpg ? 12 - originalMonths : null;
        const asal = vacant ? median : salary;
        const kgt = vacant ? null : grade === 'VU7' ? vu7Increment(asal, vu7Policy) : fixedIncrement;
        const baharu = newMonths !== null && asal !== null && kgt !== null ? asal + kgt : null;
        const first = asal === null || originalMonths === null ? null : asal * BigInt(originalMonths);
        const second = baharu === null ? null : baharu * BigInt(newMonths);
        const total = first !== null && (vacant || second !== null) ? first + (second ?? 0n) : null;

        return { asal, originalMonths, newMonths, kgt, baharu, first, second, total };
    }

    function parseMoney(value) {
        if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return null;
        const [whole, fraction = ''] = value.split('.');
        return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
    }

    function annualise(monthly, vacant) {
        return monthly === null ? null : monthly * (vacant ? 3n : 12n);
    }

    function os12000(monthlyValues, otherMonthly, otherInvalid, vacant) {
        const annual = monthlyValues.map(value => annualise(parseMoney(value.trim()), vacant));
        const otherYearly = annualise(otherMonthly, vacant);
        const invalid = otherInvalid || monthlyValues.some((value, index) => value.trim() && annual[index] === null);
        const amounts = [...annual, otherYearly].filter(amount => amount !== null);
        const total = invalid || amounts.length === 0 ? null : amounts.reduce((sum, amount) => sum + amount, 0n);
        return { annual, otherYearly, total };
    }

    function allowanceGrade(code) {
        const executiveGrade = /^(?:VU|VK)(\d+)$/.exec(code);
        if (executiveGrade) return { '5': 'A', '6': 'B', '7': 'C' }[executiveGrade[1]];
        return /^[A-Z]*(\d+)$/.exec(code)?.[1];
    }

    function allowanceLookup(referenceRows, workplaceDistrict) {
        const itjuRates = new Map([
            ['VU5', '2500.00'], ['VU6', '1500.00'], ['VU7', '1000.00'],
            ['VK5', '2500.00'], ['VK6', '1500.00'], ['VK7', '1000.00'],
        ]);

        const itkItkaRates = new Map();
        const housingRates = new Map();
        const livingRates = new Map();
        for (const [allowance, grade, location, , rate] of referenceRows) {
            if (allowance === 'Imbuhan Tetap Jawatan Utama dan Gred Khas (ITJU)') {
                itjuRates.set(grade, rate.replaceAll(',', ''));
            } else if (allowance === 'Imbuhan Tetap Keraian' || allowance === 'Imbuhan Tetap Khidmat Awam') {
                itkItkaRates.set(grade, rate.replaceAll(',', ''));
            } else if (allowance === 'Imbuhan Tetap Perumahan') {
                housingRates.set('ITP:' + grade, rate.replaceAll(',', ''));
            } else if (allowance === 'Bayaran Imbuhan Perumahan Wilayah') {
                housingRates.set(location + ':' + grade, rate.replaceAll(',', ''));
            } else if (allowance === 'Bayaran Imbuhan Sara Hidup') {
                livingRates.set(location + ':' + grade, rate.replaceAll(',', ''));
            } else if (allowance === 'Bayaran Imbuhan Wilayah') {
                livingRates.set('BIW:' + grade, rate.replaceAll(',', ''));
            }
        }

        const district = workplaceDistrict.trim();
        const otherDistricts = ['Besut', 'Hulu Terengganu', 'Kuala Nerus', 'Marang', 'Setiu'];
        const bipwLocality = ['Kuala Terengganu', 'Dungun'].includes(district) ? district
            : ['Kemaman', ...otherDistricts].includes(district) ? 'Kawasan lain' : '';
        const bishLocality = ['Kuala Terengganu', 'Dungun', 'Kemaman'].includes(district) ? district
            : otherDistricts.includes(district) ? 'Kawasan lain' : '';

        return (grade, housing, living) => {
            const referenceGrade = allowanceGrade(grade);
            const housingLocality = housing === 'BIPW' ? bipwLocality : housing;
            const livingLocality = living === 'BISH' ? bishLocality : living;
            return {
                itjuEligible: /^(?:VU|VK)\d+$/.test(grade),
                itju: itjuRates.get(grade) ?? '',
                // Grade 11 ITK requires qualifying university lecturer service.
                itkItka: referenceGrade === '11' ? '' : itkItkaRates.get(referenceGrade) ?? '',
                housing: housingRates.get(housingLocality + ':' + referenceGrade) ?? '',
                living: livingRates.get(livingLocality + ':' + referenceGrade) ?? '',
            };
        };
    }

    function lowestGrade(grades) {
        let lowest = '';
        let lowestRank = Infinity;
        for (const code of grades) {
            const match = /^([A-Z]+)(\d+)$/.exec(code);
            if (!match) continue;
            const [, scheme, number] = match;
            // Executive grades rank in the reverse numeric order.
            const rank = ['VU', 'VK'].includes(scheme) ? 100 - Number(number) : Number(number);
            if (rank < lowestRank) {
                lowest = code;
                lowestRank = rank;
            }
        }
        return lowest;
    }

    globalThis.AbmPayroll = Object.freeze({ os11000, os12000, annualise, parseMoney, allowanceLookup, lowestGrade });
})();
