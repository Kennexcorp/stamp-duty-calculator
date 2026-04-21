# PROCESS.md

## How long this actually took

Just under 3 hours from reading the brief to passing tests and a working browser build. Roughly:

- Reading the brief and planning the approach: 30 min
- Laravel setup and scaffolding: 20 min
- Config structure, service, and controller: 50 min
- React UI: 35 min
- Tests: 35 min
- Verification against HMRC: 20 min
- README and this file: 20 min

## How I used AI tooling

I used Claude Code throughout, for scaffolding, drafting code, and wiring the frontend to the backend.

The specific output I caught and corrected: the initial approach to the first-time buyer rate bands stored the upper cap (£500,000) as a band limit rather than a separate constraint on when FTB relief is available at all. This produced a subtle bug. A price of £500,001 would fall into a £300,001–£500,000 band at 5% and then silently stop, returning £10,000 instead of the correct £15,000 (which requires switching to standard rates entirely when the cap is exceeded). The fix was to make the price cap an explicit field in config and check it before resolving which band table to use, rather than letting the progressive band logic handle it implicitly. I verified the corrected output against HMRC's calculator before accepting it.

Two later suggestions I accepted without correction: introducing a `BuyerType` backed string enum to replace the hardcoded strings in the service and controller, and refactoring the three private methods that had multiple return points to use PHP `match` expressions instead. The enum change added a layer of type safety — the controller now validates with `Rule::enum()` and casts with `BuyerType::from()` before the value reaches the service. The `match` refactor was also structurally better than I had anticipated: because the match on `BuyerType` in `resolveBands()` exhausts all three enum cases explicitly, PHP will throw an `UnhandledMatchError` if a new case is ever added without updating the service — a safety property the original `if/else` chain did not have.

## How I verified the maths

Before writing any calculation logic, I researched the current rates from `gov.uk/stamp-duty-land-tax/residential-property-rates` directly rather than relying on memory or model knowledge. This is because SDLT rates changed on 1 April 2025 when the temporary reliefs introduced in 2022 reverted:

- FTB 0% threshold dropped from £425,000 back to £300,000
- FTB relief cap dropped from £625,000 back to £500,000
- The additional property surcharge had already risen from 3% to 5% in October 2024

Using stale rates (a real risk with LLM-generated code) would produce plausible but wrong outputs. Having the correct rates in hand before writing the service meant I could write concrete test expectations first, then verify them against HMRC's own calculator for the six main examples in the README. All six matched.

The boundary case I paid most attention to was £500,001 for first-time buyers. This is where the cap behaviour is most likely to go wrong, and it's the edge the brief hints at ("the interaction between first-time buyer relief and the price cap").

## Judgement calls

**What inputs to collect.** Purchase price and buyer type (three mutually exclusive options). Buyer type collapses the three rate scenarios into a single radio choice rather than separate "first-time buyer?" and "do you own other properties?" booleans, which avoids the nonsensical combination of both being true.

**How the rate config is structured.** Each band stores only its upper `limit`; the lower boundary is implied by the previous band's limit. Storing both `from` and `to` would duplicate data and risk them going out of sync on a rate change. The additional property surcharge is stored as a separate rate rather than pre-computing the blended bands, making it explicit in config that it's additive on top of standard rates.

**How the breakdown is displayed.** Plain English band labels ("Up to £125,000", "£125,001 to £250,000") with a one-sentence explanation that stamp duty is banded and each slice is taxed at its own rate — because the most common user misconception is that the headline rate applies to the whole price.

**AJAX over form POST.** Keeps the form and result on screen simultaneously so the user can see both. A full-page POST would lose the entered values or require re-rendering them from session. Client-side calculation was ruled out because the brief explicitly wanted the logic in a Laravel service.

**Pounds internally, not pence.** All rates are whole percentages applied to bands set at round pound values, so the arithmetic always produces whole pounds for any whole-pound input. No fractional penny problem to solve. Used `intdiv` rather than float division as a precaution.

**Nonsensical combinations.** With only two inputs there is one edge case worth defining: a first-time buyer with a price above the £500,000 cap. This is a valid scenario where relief simply does not apply. The service applies standard rates silently and the result shows the correct standard breakdown. No error is shown because no error has occurred.

## What I'd do with another hour

- Manual browser testing across all edge cases. I verified via HTTP tests and the HMRC calculator but did not click through every scenario by hand.
- Format the price input with commas on blur so the field shows 350,000 rather than 350000, reducing the chance of a digit being dropped or doubled when entering a large number.
- Add a result context label to the results card ("Stamp duty for a £350,000 standard purchase") so the result stays readable if the user scrolls away from the form before reading it.
- Add an `aria-live="polite"` region around the results so screen readers announce when a result appears, since the content is injected dynamically after submission.
