# ADR-0344: An unfinished unit keeps the verdicts it reached

**Status:** Accepted
**Date:** 2026-12-05
**Amends:** [0007](0007-a-proof-is-keyed-by-everything-its-verdict-reads.md): what the ledger records of a unit that did not run to the end
**Amends:** [0008](0008-a-run-spends-its-time-on-the-riskiest-code-first.md): what a time budget that ran out leaves for the next run

## Context

A unit becomes a proof only once every one of its mutants is judged: one
mutant left unjudged by a budget, flaky, or failing unmutated, and the ledger
records nothing for the unit. A run whose test files are cut into parts
spreads every unit over every shard, so a unit is finished only where every
shard reached the end of its share of it.

On the gate's own main branch no full run has finished since 2026-11-29. The
push run of 7e6d9870c cut 62,242 mutants over 22 shards of 2,170 to 2,870
seconds each; merged across the shards, 14,535 were killed, 5 survived and
47,702 were left unjudged by the budget. Of 2,456 units, 198 had no unjudged
mutant; the other 2,258 recorded nothing. The next run therefore starts again
from almost nothing: the push run of 728552ec5 scored `src` at 43.98%, and the
scheduled run of the same commit, with the same keys, scored it at 13.30%.
Each run is cut short before it can finish, and the 14,535 kills it reached
are lost with it.

## Decision

1. **A unit that did not run to the end is recorded as unfinished.** Under the
   same content key a proof of the unit would have (ADR-0007), the ledger
   keeps each mutant the run judged, with its status, its killers and its
   time, and leaves out each mutant that was unjudged, flaky or failed
   unmutated. Nothing else about the key changes, so a judged mutant stands on
   exactly what a finished unit's would.

2. **A run reads an unfinished record as part of the unit.** Where a unit's
   key matches an unfinished record, the run mutates only the mutants the
   record does not hold, and the unit's result is the record's mutants and
   the run's together. Where those judge every mutant, the unit is recorded
   as a proof and the unfinished record is replaced. Where they still leave
   some unjudged, the unfinished record grows by what the run judged. The
   patched Pest plugin leaves the record's mutants out. Infection and the
   native runner make them again, and the run's verdict of such a mutant
   stands over the record's.

3. **A mutant is matched by its id within the unit.** A mutant the record
   holds that the unit no longer makes is dropped; one the unit makes that the
   record does not hold is run. A changed key matches nothing, as for a proof.

4. **The verdict counts a record's mutants as the run's.** A tree's score, its
   survivors and what the report names come from the record and the run
   alike; a mutant still unjudged after both fails the verdict as today
   (ADR-0008).

5. **The plan prices only what is left.** The record says how many of its
   unit's mutants it does not hold. Where the runner leaves the record's
   mutants out, a unit's cost in the plan is its learned cost scaled to the
   mutants left to run; where it makes them again, the unit is priced whole.

## Alternatives considered

| Option | Why it lost |
|--------|-------------|
| **A proof for each mutant, keyed by what its killing tests read** | A narrower key carries more across changes, but needs a second key family, a reach per test and a ledger entry per mutant. Keeping the unit's key carries a run's work to the next run of the same inputs, which is what main lacks, at no new soundness question. |
| **Raise the budget of full runs** | Each run would still start from nothing; a codebase that outgrows the budget again is red again. |
| **Leave unjudged mutants out of the score** | A run that stopped early would read as better than it is (ADR-0008). |

## Consequences

- Repeated runs over the same inputs converge: each run judges what the
  records do not yet hold, until every unit is a proof.
- The ledger grows by the unfinished records; each is replaced by its proof
  once the unit finishes, and expires with the ledger's retention as a proof
  does.
- The ledger keeps the unfinished records in sections of their own, and its
  format stays. A gate that knows no such section passes over it, and a ledger
  without one holds no unfinished records.
- Over its size limit, a ledger drops its unfinished records before any proof:
  a dropped record costs only running its mutants again.
