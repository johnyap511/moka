# MOKA loyalty card: test version

Built 29 November 2026 after Sam approved the design. It follows the MOKABACK returning-guest code (10% off).
This is a small test, by invitation, not a launch.

## The card in one line
**5 direct nights, then 1 free night.** MOKA pays for the free night, not the owner.

## Who has a card
- Only invited guests. The test is limited to **30 open cards** (config `loyalty.max_cards`).
- A manager presses **Draw the test group** once (Loyalty cards > Test group). Homemoka picks 30 guests by
  chance from those with a Malaysian mobile, 3 or 4 direct daily nights in the last 12 months, and a number
  used under one guest name only. The other eligible guests are kept only to compare. They are not contacted.
- **The draw sends nothing.** Staff send each invited guest the card message by WhatsApp, one by one.
- A manager can also make one card by hand, up to the limit.

## What the guest sees
A private link, `homemoka.com/card/…`. No app, no password. The page shows a first name, the last four digits of
the mobile, five circles and a WhatsApp button. It shows no booking, no unit and no full number. It can be saved
to the phone's home screen and then opens like an app.

## Which nights count (Homemoka counts them, staff do not stamp)
| Counts | Does not count |
|---|---|
| Direct booking (Website: WhatsApp, phone, walk-in) | Booking.com, Agoda, Airbnb and other sites |
| Stay of 1 to 6 nights | Weekly and monthly stays (7 nights or more) |
| Guest has checked out | Cancelled, no-show, or on an Extra Room |
| Normal rate | Any night with a discount in eZee (MOKABACK included) |
| Peak nights too | |

- **The mobile must be keyed in eZee.** Homemoka finds the card by the mobile on the booking. No mobile, no stamp.
- Two rooms on the same night are one stamp.
- Nights from before the card was made count up to 4 stamps, so nobody starts with a free night.
- Stamps are counted every morning at 7:10 (`loyalty:count`), and when staff press "Count again now".

## What staff do
1. **Send the card.** Open the card, press Copy message, send it from the front desk WhatsApp. Once only.
2. **A stay did not count because the mobile was not keyed.** Open the card, type the RES number, press
   "Add this stay to the card". The guest name must be the card's name. A different name or a different mobile
   needs a manager and a reason.
3. **The guest wants to use the free night.**
   - Book the stay in eZee as a normal direct booking, with the guest's mobile.
   - Key the free night at the **normal rate, with no discount**.
   - Settle that night's room charge as **MOKA Loyalty**, not as guest money.
   - The guest pays the cleaning fee and the deposit as usual, and any room rate above the card's limit.
   - After the next sync, open the card, type the RES number, choose the night, tick the box, press
     "Use the free night here".

## Why the free night must have no discount
The owner report takes rate × nights. A discount in eZee lowers the rate, so the owner would be paid less.
Keyed at the normal rate, the owner is paid in full, eZee and Homemoka agree, and the owner report needs no
change. Homemoka refuses to record a free night on a booking that carries a discount.

## The free night
- Worth up to the average room rate of the five stamped nights. Above that, the guest pays the difference.
- Not on peak nights (the MOKABACK list, in `config/loyalty.php`). Update the list when the Islamic holidays
  and Deepavali are announced.
- To be used within 6 months of being earned. One free night per card in this test.
- Only for a booking under the card's own mobile. Anything else needs a manager and a reason.

## Finance
Loyalty cards > Free nights lists each month's free nights: night, unit, RES, what MOKA pays, and a CSV
download. "Mark recorded" is Finance's own tick; it changes no booking. The page also shows free nights earned
but not used yet.

## What to measure
On the Test group page: of the invited and of the not invited, how many booked direct again since the draw.
Also: messages sent, cards opened, free nights earned and used, and the cost in RM. On the Cards page: the
share of direct daily stays with the mobile keyed. Read it at one month and again at three months.

## Who may do what
| Permission | Who | What |
|---|---|---|
| `loyalty.view` | Operations, Finance, managers, admin | See cards, copy the guest's message |
| `loyalty.manage` | Operations, managers, admin | Add a stay, record a free night |
| `loyalty.override` | Managers, admin | Switch on or off, make or close a card, draw the test group, confirm a stay under another mobile |
| `finance.manage` | Finance | Mark a free night as recorded |

## To settle (not checked at build time)
- eZee: a payment type called "MOKA Loyalty". The front desk or eZee to confirm it can be made.
- SST on a free night: who bears it. The Finance page shows the figure; Finance to decide.
- The wording of the WhatsApp message and of the guest page (`Loyalty::message`, `resources/views/loyalty/card.blade.php`).
- Inviting past guests by WhatsApp, against the privacy notice.
- The 2% sales commission also counts the free night's room charge. Left as it is.
- Choices made at build time, for Sam to confirm: two rooms on one night are one stamp; the free night is
  valid for 6 months; the head start is at most 4 stamps.

## For the next developer
- Rules: `app/Support/Loyalty.php`. Numbers and peak nights: `config/loyalty.php`.
- New tables only: `loyalty_cards`, `loyalty_stamps`, `loyalty_rewards`, `loyalty_test_group`, `loyalty_log`.
  The code reads bookings, eZee records and listings and never writes to them, so a reported month (ground
  rule 27) cannot be changed from here.
- A card belongs to a mobile number (`Guests::e164`). It is never joined to a guest profile and never renames
  one. Relay numbers never match a card.
- The on/off switch is kept in `app_settings` (`loyalty.on`), set from the page. Off by default.
- Tests: `php scripts/test-loyalty.php` (database in memory only, mail faked).
- Homemoka cannot read the word "MOKABACK" from eZee: the sync stores no remark. It only sees that a discount exists.
