# Slotwise

One booking system for WordPress that covers three kinds of booking:

- **Appointments with staff.** Haircuts, massages, consultations, lessons and group classes.
- **Events with seats.** Tours, workshops and classes on set dates.
- **Rentals.** Rooms and cabins by the night, boats, bikes or kayaks by the day.

It comes with working hours, breaks, time off, buffers, custom booking forms, a full admin calendar and a booking widget that works on any page.

**Live demos in WordPress Playground:**

- [Customer view: the booking page →](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/slotwise/main/playground/blueprint.json)
- [Owner view: the admin app →](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/slotwise/main/playground/blueprint-admin.json)
- [With online payments (WooCommerce) →](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/slotwise/main/playground/blueprint-woocommerce.json). This one installs WooCommerce first, so allow a minute. Try the cabin to see a 30% deposit.

Both demos load a sample studio by the river:

- two hairdressers;
- a massage therapist with her own hours;
- a yoga class;
- guided tours on weekends;
- kayaks rented by the day;
- a cabin rented by the night.

Log in as `admin` / `password`.

## For customers

- **Pick a service.** Cards are grouped by category, with type, length and price ("€35 / person", "€70 / night").
- **Pick a person or "Anyone available".** With "Anyone available", the booking goes to the least busy staff member who is free at that time.
- **See only real free times.** A month calendar shows which days have room, and each day lists its free times grouped into morning, afternoon and evening. Group classes show how many places are left.
- **Event dates** show the seats left on each date.
- **Rentals** use a date-range picker. It respects the minimum and maximum stay, the arrival days and the units still free, and it won't let a stay run into a booked night.
- **Extras** are optional add-ons such as a hair wash, breakfast for each night or a boat for the stay. They can be one-offs or chosen in quantities.
- **A discount code** field shows the reason a code doesn't work, for example expired, used up, for another service or under the minimum.
- **A line-by-line price** comes from the server, so the customer sees exactly what they pay for, for example "Cabin, 3 nights €210 · Weekend nights +€28 · Breakfast +€24 · Code WELCOME10 −€26.20".
- **Online payment** charges the full amount or only a deposit, with the rest paid on the day. The place is held while the customer pays.
- **Booking form** asks for name, email and phone, plus any questions you add. Questions can apply to every service or to one.
- **Confirmation** gives a reference, "Add to Google Calendar", an .ics download and a private link to the booking.
- **Change or cancel online.** From the link in any email, customers can move a booking with the same calendar they booked with, or cancel it with an optional reason. Your limits apply, for example "until 24 hours before" or "move at most twice". A stay can even shift by a day over its own nights.
- **My bookings.** A page with upcoming, past and cancelled bookings and waiting lists. There is no password: customers enter their email and get a private link that works for 90 days. Logged-in WordPress users see their bookings straight away.
- **Waiting list.** Customers can join a list for a sold-out tour, a fully booked day or taken cabin dates. When a place frees up, everyone on the list gets an email with a link that opens the booking page on that date, and the first to book gets it.

## For the owner

- **Dashboard** shows today's bookings, requests waiting for approval (approve or reject them in place), the next 7 days, and this month's bookings and revenue.
- **Calendar** has three views:
  - **Day:** one column per staff member, with their working hours shaded and time off marked.
  - **Week:** rentals appear in an all-day row.
  - **Month:** a compact grid of the whole month.

  Click an empty time to add a booking there, already filled in with that person and time.
- **Booking drawer** lets you approve, reject, cancel, restore, mark a no-show or move a booking to another time, person, date or set of dates. Moves are checked like a new booking. You can also keep an internal note and see the customer's answers.
- **Phone and walk-in bookings** are added by staff. You can pick an existing customer as you type, and email is optional.
- **Services:**
  - All types: price per booking, person, night or stay; colour, image, category and location; how far ahead it can be booked; automatic or manual approval; closed days for that service only.
  - Appointments: duration, time before and after (buffers), how often start times are offered, and places per time slot (group classes).
  - Events: dates added one by one or as a weekly series, each with its own seats and guide; dates can be cancelled or reopened.
  - Rentals: number of units, rented by night or by day, check-in and check-out times, minimum and maximum stay, and arrival days.
- **Staff:** profile, photo, services, their own weekly hours (or the business hours), breaks as extra periods, and time off (whole days or a few hours).
- **Settings:**
  - business hours and holidays;
  - approval mode;
  - default slot step;
  - whether customers choose staff;
  - required phone;
  - booking form builder;
  - categories and locations;
  - emails;
  - currency, 12/24-hour clock, first day of the week and accent colour.
- **Pricing:**
  - **Price rules** apply by date range, by weekday, from a number of guests or from a number of nights. Each rule changes the price by a percentage or an amount, or sets a fixed price, and the rules apply in order. Ready-made presets cover weekend price, high season, group discount and long-stay discount. Rentals are priced night by night.
  - **Discount codes** can be a percentage or an amount, with a validity period, a usage limit, a minimum booking and a list of services. Used codes are switched off instead of deleted.
- **Extras and payment per service:** a list of extras and their prices; whether customers pay online or on the spot; and a deposit as a percentage or an amount.
- **Payments in the booking:** every price line, the deposit, what has been paid (with a link to the WooCommerce order), what is left, and a "Record payment" button for money taken on the spot.
- **Customers:** everyone who booked, matched by email, with their booking count and history.
- **Waiting list:** who waits for what, who has been told a place is free and who booked. You can email someone by hand or remove them.
- **Emails:** sixteen emails, each with its own wording, which you edit with placeholders (`{first_name}`, `{when}`, `{details}`…). A live preview uses your latest booking, there is a test send to yourself, a reset to default and an on/off switch. Each booking shows its own email history, and a "Sent emails" log shows everything.
- **Reminders:** one or two reminders before a booking (for example 24 h and 2 h) and a thank-you email after it, with your review link. Each is sent once per booking, and a booking made inside the reminder window doesn't get one.
- **Google Calendar (two-way):** each staff member connects their own Google Calendar, and so can the business. Bookings appear there and follow every change: approved, moved, given to someone else, or deleted when cancelled. Busy times in that calendar (a dentist appointment, a day off) can no longer be booked online. Events marked "free" and events Slotwise made itself don't block anything. Slotwise uses **your own Google Cloud OAuth client**, so no keys are shared and your data goes only between your site and Google. The Integrations tab walks you through the five-minute setup and gives you the redirect address to copy.
- **Calendar links (iCal):** a private subscription link for all bookings and one per staff member, for Apple Calendar, Outlook or Google Calendar. "New link" stops the old one.
- **Webhooks:** send new, confirmed, cancelled, moved and paid bookings, and waiting-list sign-ups, to Zapier, Make, n8n or your own server. Each event is signed JSON. Deliveries run in the background, failed ones are retried three times, and there is a test button and a delivery log.
- **CSV export:** bookings by date and status, with your form questions as columns, and customers with their booking count and total. The files open cleanly in Excel, and customer text can't turn into a formula.
- **Changes & reminders settings:** online cancelling and moving on or off, how many hours before, how many moves, reminder times, review link and the waiting list.

## How it works

| Part | Details |
| --- | --- |
| Data | Fourteen custom tables: services, categories, locations, staff, service–staff links, schedules, time off, event sessions, customers, bookings, discount codes, price rules, sent emails and the waiting list. Times are stored in the site's time zone. Every query is prepared. |
| Availability | For each staff member who does the service, Slotwise takes that day's working periods and removes time off. It then removes existing bookings with their own buffers, plus any event dates that person leads, and lays start times on the service's grid. Group services let bookings share a start time up to the number of places. |
| Rentals | Each date is a night (or a day) with N units. A stay is possible only if every date it covers has enough free units and is not closed. |
| Double booking | Every request is checked again right after it is saved, counting only bookings saved before it. If two people take the last place at the same moment, the second one gets a clear "just taken" message and goes back to pick another time. |
| Pricing | `SW_Pricing::quote()` turns a planned booking into lines: base price, the change from each rule (applied date by date, in order), extras, then the code. It also works out the total, the deposit and what is due now. The same quote is used for the customer's summary, the saved booking and re-pricing when a booking is moved. |
| Payments | Online payment goes through WooCommerce, so every gateway the shop has works. A booking becomes an order with one fee line for the amount due now. Paying confirms the booking, or leaves it waiting when the service needs approval. A failed or refunded order cancels the booking. Payment on the spot is recorded by staff. |
| Holds | While a customer pays, the place is held (`hold_until`). An expired hold stops counting immediately, and a five-minute cron job cancels it together with its order. If someone pays after the hold expired, the booking is restored when the place is still free. If it is not, the order is put on hold with a note to refund, so nothing is double-booked. |
| Customer changes | A move is checked exactly like a new online booking (notice, booking window, hours, seats), leaving out the customer's own place, and is priced again with the same extras and code. Cancelling and moving have their own deadlines, and both email you. |
| Emails | Templates are stored only where you changed them, so improved default wording still reaches everyone else. Placeholders are filled with escaped text, empty lines disappear, links become clickable. Every email is logged on its booking, which is also how reminders are sent only once. |
| Background job | Every five minutes: release unpaid holds, send due reminders and thank-yous, close past waiting-list entries and offer places that opened up for any reason (a cancellation, removed time off, more seats). Cancellations and moves also offer the freed place straight away. |
| Google Calendar | OAuth 2.0 with the site owner's client (offline access, so it keeps working). The token is refreshed when needed, and the page shows when access was removed in Google. Changes go to Google in the background after each booking event. Each event carries the booking ID, so it can be found, moved between calendars and recreated if someone deleted it by hand. Busy times are read every five minutes for the next 120 days, stored, and subtracted from working hours like time off, so availability never waits for Google. |
| Webhooks | `X-Slotwise-Event`, `X-Slotwise-Delivery` and `X-Slotwise-Signature: sha256=…` (an HMAC of the body with the webhook's secret). Retries after 1 minute, 10 minutes and 1 hour. |
| API | `slotwise/v1` with public routes for the catalog, availability, slots, booking and viewing your booking with its secret key, and `admin/*` routes (capability `manage_slotwise`) for everything in the admin app. |
| Spam | Hidden honeypot field and 10 attempts per IP address per 10 minutes. |
| Front end | Two React apps on WordPress's own React: the booking widget (`[slotwise]` shortcode or the Slotwise block) and the admin app. Both are bundled with esbuild into `build/`, with `*.asset.php` dependency files. |

```
slotwise.php
includes/
  class-sw-db.php            table names, query helpers, dates
  class-sw-install.php       tables, capability, default hours, booking page
  class-sw-settings.php      settings and custom form fields
  class-sw-catalog.php       services, categories, locations, staff
  class-sw-schedule.php      weekly hours, breaks, time off
  class-sw-availability.php  free times, event seats, rental units
  class-sw-pricing.php       extras, price rules, codes, deposits, quotes
  class-sw-payments.php      WooCommerce orders, holds, recording payments
  class-sw-bookings.php      booking, moving, statuses, customers
  class-sw-templates.php     editable email wording and placeholders
  class-sw-notify.php        sending emails and their history
  class-sw-account.php       customer cancelling and moving, My bookings links
  class-sw-waitlist.php      waiting lists and offers
  class-sw-reminders.php     reminders and thank-you emails
  class-sw-google.php        Google Calendar sync with your own OAuth client
  class-sw-feeds.php         iCal links and CSV export
  class-sw-webhooks.php      signed webhooks with retries
  class-sw-rest.php          public API
  class-sw-rest-admin.php    admin API
  class-sw-frontend.php      shortcode, block, booking page
  class-sw-admin.php         wp-admin screen
src/booking/                 booking widget
src/admin/                   admin app
tests/php/                   tests against a real SQLite database
playground/                  live demo
```

## Install

1. Download the repository as a ZIP and upload it in **Plugins → Add New → Upload**.
2. Activate it. A **Book online** page is created with the `[slotwise]` shortcode, and a **My bookings** page with `[slotwise_account]`. Monday–Friday 9–17 with a lunch break and Saturday 9–13 are set as starting business hours.
3. Open **Slotwise** in wp-admin, adjust your hours, add staff if you have any, and add your first service.

Shortcodes:

- `[slotwise]` shows all services.
- `[slotwise category="1"]`, `[slotwise service="3"]` or `[slotwise staff="2"]` narrow it down.

Requires WordPress 6.4+ and PHP 8.1+.

## Development

```bash
npm install
npm run build      # or: npm run start (watch)
php tests/php/test.php
php tests/php/test-pricing.php
php tests/php/test-account.php
php tests/php/test-integrations.php
```

The PHP tests create the tables from the plugin's own install SQL in an in-memory SQLite database and run the real code with a fixed clock. They cover the following:

- **Appointments:** slots with notice, breaks, own hours and staff filters; "anyone available" spreading the work; buffers.
- **Time off and closures:** staff, service and business closures; partial-day time off.
- **Group classes and simultaneous bookings.**
- **Events:** session series, seats, notice and cancelled dates.
- **Rentals:** nights and days, minimum and maximum stay, check-out day reuse, units, maintenance and arrival days.
- **Booking changes:** approval, moving, cancelling and restoring.
- **Customers and forms:** matching customers by email, custom fields, required phone.
- **Public API:** what is exposed, secret links, the spam limit.
- **Admin API:** search, paging and the calendar feed.

`test-pricing.php` covers the following:

- **Pricing:** extras; weekday, season, group and long-stay rules priced night by night; and discount codes with every limit.
- **Deposits.**
- **The full WooCommerce flow:** deposit paid, manual approval after payment, expired holds, paying late (place free or taken), failed payment and refund.
- **Re-pricing when a booking is moved.**

`test-account.php` covers the following:

- **Email templates:** filling, escaping, custom wording, reset, switching off, history.
- **Customer changes:** cancelling and moving within the limits, a stay moved over its own nights, only with the right key.
- **My bookings:** links that tell nothing about unknown emails, expiry after 90 days, logged-in users.
- **Reminders:** two reminders and a thank-you, each once, none for late bookings or old visits.
- **Waiting lists:** events, appointment days and rental dates; offers on cancellation; places that free up when time off is removed.
- **Admin:** preview and test emails.

`test-integrations.php` covers the following, against a fake Google and fake webhook receivers:

- **iCal:** time zones, escaping, line folding, per-staff feeds, new links.
- **CSV:** quotes, commas, line breaks, formula protection, phone numbers, filters.
- **Webhooks:** signing, background delivery, three retries, which events go where, the log.
- **Google Calendar:** the owner's own client, a forged or refused connection, events created, moved, moved between calendars and people, recreated and deleted; busy times (time zones, all-day, "free" and own events) blocking booking and "anyone" picking someone else; access removed in Google; disconnecting.

### Hooks

- `slotwise_booking_created` (booking row), `slotwise_booking_status` (row, old status, changed by), `slotwise_booking_moved` (new row, old row).
- `slotwise_quote` (filter) changes a price breakdown, for example to add your own line.
- `slotwise_booking_paid` (action) runs when an online payment arrives.
- `slotwise_booking_rescheduled` (new row, old row) runs when a customer moves a booking; `slotwise_waitlist_joined` (entry) when someone joins a waiting list.
- `slotwise_send_email` (filter) can stop any email.
- `slotwise_google_event` (filter) changes the Google Calendar event for a booking.
- `slotwise_staff_busy` (filter) adds busy periods for a staff member on a date, e.g. from another calendar system.
- `slotwise_rate_limit` (filter) sets attempts per 10 minutes (booking, waiting list, sign-in links).
- `slotwise_booking_response`, `slotwise_booking_view` (filters) add data to the booking API responses.
- Define `SLOTWISE_KEEP_DATA` to keep data when the plugin is uninstalled.

## Roadmap

1. ~~**Pricing and payments**~~, done in 0.2.
2. ~~**Customer account, reminders, email templates and waiting lists**~~, done in 0.3.
3. ~~**Integrations:** two-way Google Calendar sync, iCal links, webhooks and CSV export~~, done in 0.4.

Possible next steps: SMS reminders (Twilio), Zoom/Google Meet links for online appointments, packages and memberships, and translations.

## License

GPL-2.0-or-later
