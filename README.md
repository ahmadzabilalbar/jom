# Jom — trip planner

Plan trips together: tentative (itinerary), member list, what to bring, budget.
Same stack as `uumit-csr`: plain PHP, no database. Data is JSON files locally (`data/`)
and Upstash Redis on Vercel.

## Features
- **Trips** created from the site. Each trip has its own page: `/<year>/<name>`, e.g. `/2026/jalan-jalan-putrajaya`
  (a second trip with the same name that year gets `-2`). Old `/?t=<name>-8aab` links redirect there.
- **Admin like uumit-csr.** No accounts. Everyone views. Add `?zabil` to a link to show the edit buttons (`ADMIN_PARAM` in `app/auth.php`);
  the first save asks for the key (`~~`, or `JOM_UPDATE_KEY` on Vercel). The browser then remembers it for 30 days
  ("Log keluar" in the top bar forgets it).
- **Trip admins.** The superadmin (`?zabil` + main key) can add admins to one trip under *Pautan*, e.g. `zafri`
  with their own key. They open the trip with `?zafri` and can add and change things on that trip only:
  no deleting, no visibility/section settings, no other admins, and no phone, age, OKU, payment or member notes.
  Giving a name a new key, or removing it, signs that admin out.
- **Visibility** per trip (set in *Sunting maklumat*):
  - *Peribadi* (default): needs the key to view.
  - *Sesiapa dengan pautan*: anyone with the link, not listed on the home page.
  - *Awam*: listed on the home page.
- **Sections**: Overview, Tentative (grouped by day, sorted by time), Members (going / maybe / not going,
  role, ride, paid), What to bring (shared gear with who brings it + packed, personal checklist ticked per device),
  Budget (whole-group or per-person costs, total and per-person share).
- **Join form** (optional): visitors add themselves to the member list.
- **Trip type** (camping, travel, explore, beach, family) sets the page's colour theme.
- **Documents**: upload PDFs, images, Word/Excel/PowerPoint or text (up to 4 MB each, 50 per trip) for everyone
  to view or download. A document can be marked *Admin sahaja* (admin only). Files are served through `data.php`,
  which checks who may see the trip, so documents of a private trip stay private.
- **Copy for WhatsApp** button on each section.
- Phone numbers, payment status and member notes are only shown to the admin.
- Changes from others appear within 30 seconds. Daily backups (30 days) and a change log.

## Run locally (XAMPP)
Open http://localhost/jom/ — data is written to `data/` (blocked from the web by `.htaccess`).

## Deploy to Vercel
1. Import the GitHub repo into Vercel (framework preset: *Other*). `vercel.json` sets up the PHP runtime.
2. Storage → add **Upstash Redis** (Marketplace) to the project. It sets `KV_REST_API_URL` and `KV_REST_API_TOKEN`.
3. Storage → add **Blob** (choose *Private*) and connect it to the project. It sets `BLOB_STORE_ID`; the app
   signs in with the Vercel OIDC token each request carries (older setups: `BLOB_READ_WRITE_TOKEN`).
   Document uploads need it. Without it uploads show an error; everything else works.
4. Environment variables (Settings → Environment Variables):
   | Name | Required | Purpose |
   |---|---|---|
   | `JOM_UPDATE_KEY` | optional | Key for changes. Default `~~`. |
   | `JOM_SECRET` | optional | Random string that signs the admin cookie. Generated and kept in Redis if missing. |
   | `JOM_SITE_NAME`, `JOM_TAGLINE`, `JOM_CURRENCY`, `JOM_TZ` | optional | Branding, default currency (RM), time zone. |
5. Deploy, open `/?zabil`, create a trip and enter the key when asked.

## Files
- `app/` — PHP: `store.php` (files/Redis), `files.php` (documents: data/files or Vercel Blob), `auth.php` (accounts, signed cookie), `trips.php` (model, permissions),
  `api.php` (JSON API), `home.php`, `trip.php`, `login.php`, `layout.php`, `config.php`
- `assets/` — CSS and JS (`trip.js` draws and edits the trip page)
- `index.php`, `login.php`, `data.php` — entry points for XAMPP; `api/*.php` — the same for Vercel
