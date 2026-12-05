# Official result readiness by OS

The submission gate distinguishes source completeness from a current official result. Payroll OS11000, OS12000 and OS13000 use the separate revision-linked payroll outputs. OS14000 calculates one result per complete officer row within the locked submission transaction before the snapshot is taken. The readiness page can check the same calculation without writing. Existing drafts retain their source IDs and totals, with legacy days per occurrence multiplied by monthly occurrences when displayed or calculated.

OS14000: hourly rate × hours per day × days per month × months with final two-decimal half-up rounding. Programme-linked dates and duration are display context only. Non-programme rows do not show date inputs.

Catalogue review: OS15000, OS21000, OS22000, OS23000, OS24000, OS25000, OS26000, OS27000, OS28000, OS29000 and OS42000 all take the non-payroll path. Complete sources in these families still require an existing official result before submission. The catalogue supplies context-specific editor definitions, not evidence of an official output writer. Check each variant's documented result cardinality and mapping before connecting its writer. The OS26000 Pukal completeness branch explicitly reports that it is not covered. Excluded or unmapped variants do not become eligible through this change.
