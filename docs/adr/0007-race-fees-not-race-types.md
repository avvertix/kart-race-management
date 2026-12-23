---
status: accepted
---

# A different price is a fee on the Race, not a race type

For 2027 some races of a championship, the "Campionato Regionale" rounds, must cost less than the others, whatever the Category. The organizer asked for a new race type. We decided:

- A Race can have its own **Race Fee** (`registration_price`, in cents, like Categories and championships). Everyone registering for it pays that fee, whatever their Category. Tires are added on top and discounts apply to it as to any other fee.
- The fee is the Race's own when it has one, otherwise the Category's, otherwise the championship's, otherwise the platform default (`Race::feeFor()`). A Race fee of 0 makes the race free; only an empty fee falls back.
- A **race type** is added only when the application has to behave differently. "Campionato Regionale" behaves like a local race, with no out-of-zone handling, so it stays local.
- A cup counting only some races, like "Champions League", is an **award** over the selected races, not a race type.

The order is not the usual "most specific wins": a Category is more specific than a Race for a driver, yet the Race's fee wins. That is on purpose: the Race fee exists to set one price for a whole event, and it would be useless if each Category's fee still applied. There are no per-Category amounts within a Race.

## Considered Options

- **Fees attached to race types**, e.g. a fee per type in the configuration. Rejected: every price change would need a release, and all championships would share the same prices.
- **Named setups per championship**, e.g. "regional" with its own fee, tires and Categories, picked by each Race. Rejected: only the fee differs today, so the extra concept is not worth it.
- **A regional race type.** Rejected: it would behave exactly like a local race.
- **Category fees win over the Race fee.** Rejected: the organizer would have to clear or lower every Category fee for the regional rounds, and restore them afterwards.

## Consequences

Existing races have no fee of their own and keep the fees they have today. Changing a Race's fee doesn't change registrations already made: a Participant keeps the fee they registered with, until their Category changes or the organizer recalculates the Race.

The decision should be reopened if tires or Categories have to vary by kind of race, if regional races need out-of-zone handling, or if a kind of race needs a different interface.
