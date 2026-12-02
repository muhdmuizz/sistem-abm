(() => {
    function vu7Increment(salary) {
        if (salary === null || salary === 0n) return null;

        const maximumSalary = 2204000n;
        const maximumSalaryIncrement = 43763n;
        const ordinaryIncrement = (salary * 9n + 50n) / 100n;
        const gap = maximumSalary - salary;

        if (gap >= ordinaryIncrement) return ordinaryIncrement;
        return gap > maximumSalaryIncrement ? gap : maximumSalaryIncrement;
    }

    function os11000({ vacant, grade, tpg, salary, median, fixedIncrement }) {
        const month = Number(tpg);
        const validTpg = [1, 4, 7, 10].includes(month);
        const originalMonths = vacant ? 3 : validTpg ? month - 1 : null;
        const newMonths = !vacant && validTpg ? 12 - originalMonths : null;
        const asal = vacant ? median : salary;
        const kgt = vacant ? null : grade === 'VU7' ? vu7Increment(asal) : fixedIncrement;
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

    globalThis.AbmPayroll = Object.freeze({ os11000, os12000, annualise, parseMoney });
})();
