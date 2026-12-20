# Jom — trip planner

Plan trips together: tentative (itinerary), member list, what to bring, budget.
Same stack as `uumit-csr`: plain PHP, no database. Data is JSON files locally (`data/`)
and Upstash Redis on Vercel.

## Features
- **Trips** created from the site. Each trip has its own page: `/?t=<trip>`.
- **One admin.** The first account created is the admin; sign-up then closes. Only the admin creates and edits
  trips. Everyone else just reads, without signing in.
- **Visibility** per trip (admin sets it in *Sunting maklumat*):
  - *Peribadi* (default): admin only.
  - *Sesiapa dengan pautan*: anyone with the link, not listed on the home page.
  - *Awam*: listed on the home page.
- **Sections**: Overview, Tentative (grouped by day, sorted by time), Members (going / maybe / not going,
  role, ride, paid), What to bring (shared gear with who brings it + packed, personal checklist ticked per device),
  Budget (whole-group or per-person costs, total and per-person share).
- **Join form** (optional): visitors add themselves to the member list.
- **Copy for WhatsApp** button on each section.
- Phone numbers, payment status and member notes are only shown to the admin.
- Changes from others appear within 30 seconds. Daily backups (30 days) and a change log.

## Run locally (XAMPP)
Open http://localhost/jom/ — data is written to `data/` (blocked from the web by `.htaccess`).

## Deploy to Vercel
1. Import the GitHub repo into Vercel (framework preset: *Other*). `vercel.json` sets up the PHP runtime.
2. Storage → add **Upstash Redis** (Marketplace) to the project. It sets `KV_REST_API_URL` and `KV_REST_API_TOKEN`.
3. Environment variables (Settings → Environment Variables):
   | Name | Required | Purpose |
   |---|---|---|
   | `JOM_SECRET` | recommended | Long random string used to sign login cookies. If missing, one is generated and kept in Redis. |
   | `JOM_SITE_NAME`, `JOM_TAGLINE`, `JOM_CURRENCY`, `JOM_TZ` | optional | Branding, default currency (RM), time zone. |
4. Deploy, open `/login.php` and register (*Daftar admin*) — the first account is the admin and sign-up closes after it.

## Files
- `app/` — PHP: `store.php` (files/Redis), `auth.php` (accounts, signed cookie), `trips.php` (model, permissions),
  `api.php` (JSON API), `home.php`, `trip.php`, `login.php`, `layout.php`, `config.php`
- `assets/` — CSS and JS (`trip.js` draws and edits the trip page)
- `index.php`, `login.php`, `data.php` — entry points for XAMPP; `api/*.php` — the same for Vercel
