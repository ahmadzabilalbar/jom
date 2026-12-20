# Jom — trip planner

Plan trips together: tentative (itinerary), member list, what to bring, budget.
Same stack as `uumit-csr`: plain PHP, no database. Data is JSON files locally (`data/`)
and Upstash Redis on Vercel.

## Features
- **Trips** created from the site. Each trip has its own page: `/?t=<trip>`.
- **Visibility** per trip (owner sets it in *Edit details*):
  - *Private* (default): only the owner and people added in *Sharing* (they sign in).
  - *Anyone with the link*: not listed on the home page.
  - *Public*: listed on the home page.
- **Sharing**: add people by username as *Can edit* or *Can view*.
- **Sections**: Overview, Tentative (grouped by day, sorted by time), Members (going / maybe / not going,
  role, ride, paid), What to bring (shared gear with who brings it + packed, personal checklist ticked per device),
  Budget (whole-group or per-person costs, total and per-person share).
- **Join form** (optional): visitors add themselves to the member list.
- **Copy for WhatsApp** button on each section.
- Phone numbers, payment status and member notes are only shown to people on the trip's list.
- The first account created becomes **admin** (sees and edits every trip).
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
   | `JOM_SIGNUP_CODE` | optional | If set, people need this code to create an account. Leave empty for open sign-up. |
   | `JOM_SITE_NAME`, `JOM_TAGLINE`, `JOM_CURRENCY`, `JOM_TZ` | optional | Branding, default currency (RM), time zone. |
4. Deploy, open the site, and **create your account first** — it becomes the admin.

## Files
- `app/` — PHP: `store.php` (files/Redis), `auth.php` (accounts, signed cookie), `trips.php` (model, permissions),
  `api.php` (JSON API), `home.php`, `trip.php`, `login.php`, `layout.php`, `config.php`
- `assets/` — CSS and JS (`trip.js` draws and edits the trip page)
- `index.php`, `login.php`, `data.php` — entry points for XAMPP; `api/*.php` — the same for Vercel
