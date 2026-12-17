---
version: 1
slug: "resources-js-pages-salary-index-tsx"
primary_target: "resources/js/pages/salary/index.tsx"
related_targets: []
---

# Salary calculation

Mode: Operate.

Scope: the Salary calculation screen (rail entry "Salary calculation"): a Slovenian employee payslip, a UK sole
trader's yearly Self Assessment bill, and a Slovenia vs UK comparison of the same income.

Audience and job: the owner, negotiating a construction job in Slovenia and weighing UK self-employment as a
programmer. Jobs, all first-class: compare offers, understand the payslip line by line, negotiate (what I get vs
what it costs the employer), plan UK tax, and see where the same income is taxed less.

Constraints: light and dark; phone and desktop; every payslip line stays visible; on-brand with the rest of
SpendLess; the owner finds green-on-white-only too bland and wants colour to separate the parts.

## Direction contract

THESIS: Money as a flow, not a list: the screen leads with what reaches your account and one coloured bar that splits
everything the employer spends into you, income tax, your contributions and employer contributions; it refuses the
plain stack of white panels with green-only accents.

OWN-WORLD: SpendLess as documented: sage canvas, white 20px cards, hairlines, mint hero, Roboto with Light money
figures. Colour does a job: one role per money destination, taken from the chart series in both themes: you
chart-1 forest, income tax chart-3 amber, your contributions and health chart-4 slate, employer contributions
chart-5 stone; deductions rose with a true minus. Compare view bands: Slovenia forest, United Kingdom slate.

STORY: The visitor sets the amount, sees at once what lands in the account and what the employer pays, reads the
split by colour, checks every payslip line, compares neighbouring offers in one table, and switches to Compare to see
the same income in Slovenia and the UK with a plain verdict.

FIRST VIEWPORT: Desktop 1440: rail with Salary calculation selected; 40px title, a country switch top-right
(Slovenia, United Kingdom, Compare). Left 2/3: mint hero with "To your account each month" in Light, employer
spend top-right, then the money-flow bar (4 coloured segments with % labels) and a legend row of amounts; under it one
panel "Where it goes" with three colour-labelled columns (Your pay, Taken by the state, Employer adds). Right 1/3:
"Your details" form, sticky. Below the fold: Compare offers table (five amounts around yours, yours highlighted) and
the full payslip with colour-keyed sections. Phone 390: switch under the title, hero and bar first, then details.
Signature move: the money-flow bar, repeated as each section's colour key.

FORM: Option A "Money flow", plus the Slovenia vs UK comparison (option B) as the Compare view and the offers table
(option C). Position 4 on the ranked list of 7. seed:7eb85a8472fb8945

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
