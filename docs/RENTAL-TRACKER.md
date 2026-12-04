# Rental tracker (Finance)

Admin → Finance → **Rental tracker**. Stage 1, built 4 Dec 2026. It replaces the long-term
rental workbook Finance kept in Excel: every long-term tenant, the rent, the day it falls
due and the day each month was paid.

It is a record of **money collected from tenants**. Bookings stay the record of **what was
earned** for the owner report. The tracker reads units and bookings and never changes them,
so a reported month stays frozen (ground rule 27).

## Who
- `rentals.manage` (add and edit a tenancy, record and void a payment, close a tenancy):
  Finance Team, Finance Manager, Admin.
- `rentals.view` (look only): the above plus Operation Manager.
- The front desk (Operation Team), Business Development and owners cannot open it.

## How Finance uses it
1. **+ Add a tenancy**: the unit, the tenant, the start and end dates of the agreement, the
   monthly rent, the due day (1 to 31), and if known the deposit, agent, eZee reservation
   and folio. A unit that is not in Homemoka yet can be typed by name.
2. The tracker page shows **Overdue** and **Due this week** on top, then one row per tenancy
   with January to December. A green cell carries the date paid; red is overdue; orange is
   due this week; grey means no rent is due that month. Each cell says its state in words.
3. Press a cell (or **Record**) to open the tenancy on that month, key in the date paid and
   the amount, and press **Record payment**. A tenant who pays a month in parts gets one
   line per sum; the month turns green when the lines add up to the rent.
4. Wrong payment? **Void this payment** with a reason. It stays on file, struck through, and
   counts for nothing. Then key the right one.
5. Renewal at the same rent: **Edit** and move the end date forward. Renewal at a new rent:
   close the tenancy and add a new one from the renewal date (changing the rent on a
   tenancy changes how every past month is judged).
6. The tenant has left: **Close tenancy** with the day they left. Rent stops falling due
   after that day; months not fully paid before it stay on the overdue list.

## The rules
- Rent falls due once a month on the due day. In a shorter month it is the last day
  (due day 31 in February is the 28th or 29th).
- A month's rent is due only when that due date is inside the tenancy: on or after the
  start date and on or before the end date (or the day the tenant left, if earlier). A
  12-month tenancy therefore has 12 rents wherever it starts. A first payment collected on
  move-in for a part month is not worked out by the tracker; key it on the month it is for.
- Paid = payments for the month add up to the rent (counted in sen). Less is part paid.
- Overdue = the due date has passed and the month is not fully paid.
  Due this week = due today or in the next 7 days and not fully paid.
- Ending soon = the end date is within 60 days. Agreement over = the end date has passed
  and the tenancy is not closed; no rent is counted after the end date until staff either
  extend it or close it.
- Nothing is deleted. Payments are voided; tenancies are closed. Every add, edit, payment,
  void, close and reopen is written to `data_logs` and shown under History on the tenancy.

## Code
- `App\Support\RentalTracker`: every rule and every write (`dueDate`, `isDue`, `month`,
  `ledger`, `board`, `pay`, `void`, `close`, `reopen`, `clean`).
- `Admin\RentalTrackerController`: only checks who may press what.
- `App\Models\RentalTenancy`, `App\Models\RentalPayment`; tables `rental_tenancies`,
  `rental_payments` (migration `2026_12_04_000004_create_rental_tracker_tables.php`).
- Views `admin/rentals/{index,show,form,_styles}.blade.php`.
- Tests: `php scripts/test-rental-tracker.php` (database in memory, made-up tenants).
- The pages are worked out when opened. There is no scheduled job in stage 1.

## Private data
Tenant names, payments and (later) agreements are private. They live only in the database
and private storage, never in this repository. Tests and examples use made-up names. A
loader for the workbook, when written, stays outside the repository with the workbook.

## Not built yet
- Loading the Excel workbook (waits for a copy of the file; a check sheet first, nothing
  loads without Sam's yes).
- Stage 2: utilities per month, feeding the move-out bill (Tenancy statements).
- Stage 3: agreement upload in private storage for staff only, and renewal reminders at
  60 and 30 days.
- A link from a tenancy to a guest profile, and a flag when the rent and the booking
  amount differ (today the bookings are shown side by side for reference only).
