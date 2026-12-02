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

    globalThis.AbmPayroll = Object.freeze({ os11000 });
})();
