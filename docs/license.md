# Panel license

The panel checks its license and server IP with the FreeNetly billing app
(`https://freenetly.com`). When `PANEL_LICENSE_REQUIRED=true` (the default), the
panel needs an active license or an active trial:

- A new install gets a **14-day trial**. The start date is saved once in the
  `panel_settings` table (`license.trial_started_at`). `install.sh` starts the
  clock with `php artisan panel:trial-start`. An update from an older version
  also starts the trial once, on the first check.
- During the trial every page works, and a notice shows the days left. The
  License page shows the trial end date.
- After the trial ends, every signed-in page goes to the **License** page when
  there is no key, the key is wrong, the license is expired or revoked, or
  this server IP is not activated on the license.
- The API under `/api/v1` answers `403` with a `reason` value (`trial_expired`
  after the trial, `no_key` when the trial is off).
- Login, logout and the License page stay open, so the license can always be
  fixed.
- When a license key is saved, the panel checks the key and the trial is not
  used.

To start the trial again from today (for example on a test server), run
`php artisan panel:trial-start --restart` as the `www-data` user. Set
`PANEL_TRIAL_DAYS=0` to turn the trial off.

## Activate

1. Buy a plan on the billing website and copy the license key from the order
   page.
2. Open the License page in the panel (Account → License, admin menu →
   Maintenance → License, or `https://your-server:2083/license`).
3. Enter the license key and save. The panel sends its public IP
   (`PANEL_DNS_IP`) to `https://freenetly.com/api/v1/licenses/activate`.
4. When the server moves to a new IP, change the IP on the billing website
   under **My License**, then click **Check now** on the License page.

## Plans and features

The billing website sells two plans:

- **Free** ($0): for your own server. Personal use only. No hosting resale.
- **Pro** ($20/month or $216/year): adds API access and the reseller system,
  so you can sell hosting.

The panel gets `allows_api` and `allows_reseller` with the license answer.
When one is false, the panel returns 403 for the API and reseller routes
(`reason: pro_required`). Web pages show an upgrade page with a link to the
Pro plan on `freenetly.com/pricing`. The License page shows the feature as Pro
only. When `PANEL_LICENSE_REQUIRED=false`, all features are open.

## Checks and offline grace

The panel asks the billing app again every `PANEL_LICENSE_CHECK_MINUTES`
(60 by default) and keeps the last answer in the `panel_settings` table.
When the billing app cannot be reached, the panel still works for
`PANEL_LICENSE_GRACE_HOURS` (72 by default) after the last good check, then
locks. **Check now** on the License page asks the billing app at once.

When the billing app is unreachable during the grace period, the panel shows
"Active (offline)" on the License page.

## Settings

The license page saves the key in the `panel_settings` table
(`license.key`, `license.status`). The billing server URL is always
`https://freenetly.com`.

| Variable | Default | Meaning |
| --- | --- | --- |
| `PANEL_LICENSE_KEY` | empty | First license key to use |
| `PANEL_LICENSE_REQUIRED` | `true` | Set to `false` to turn the check off (for local work) |
| `PANEL_TRIAL_DAYS` | `14` | Days a new install works without a key. `0` turns the trial off |
| `PANEL_LICENSE_CHECK_MINUTES` | `60` | Minutes between license checks |
| `PANEL_LICENSE_GRACE_HOURS` | `72` | Hours the panel works without the billing app after a good check |

The panel server IP is `PANEL_DNS_IP` (the installer sets the main address of
the server). When it is empty, the panel uses the address of the request
(`SERVER_ADDR`).

## Files

- `app/Services/BillingLicense.php`: the license check, activation and saved
  state.
- `app/Http/Middleware/EnsureLicenseIsValid.php`: blocks signed-in pages and
  the API when the license is not active. It also blocks the API and the
  reseller routes when the license is not Pro. It is added to the `web` group
  in `bootstrap/app.php`.
- `app/Http/Controllers/LicenseController.php` and
  `resources/views/license/show.blade.php`: the License page.
- `routes/license.php`: the `/license` routes. They are loaded in
  `bootstrap/app.php` and stay open when the license is missing.
- `tests/Feature/LicenseTest.php`: tests with a fake billing server.

## Billing API used

- `POST https://freenetly.com/api/v1/licenses/activate` with `license_key`, `ip`
  and `domain`.
- `POST https://freenetly.com/api/v1/licenses/validate` with `license_key` and
  `ip`.

See `docs` in the billing app (`/docs/api`) for the full response format.
