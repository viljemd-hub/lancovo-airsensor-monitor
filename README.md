# Lancovo AirSensor Monitor

*([Slovenian notes](NAVODILA.md) also available.)*

![Dashboard screenshot](docs/screenshot.jpg)

A self-hosted dashboard, threshold-based alerting, and admin toolkit built
around a [BleBox AirSensor](https://blebox.eu/en/) — no cloud account, no
subscription, your own history, your own rules for when a siren or other
relay output should fire.

Built for a small local community (Lancovo, Slovenia) dealing with real,
recurring wood-stove smoke pollution from a neighbor, and shared here as a
reusable, open-source companion — something anyone with the same device
and the same problem can stand up for themselves.

## Relationship to BleBox's own AirMap

BleBox already runs a free, global, crowd-sourced map of AirSensor readings
at **[airmap.blebox.eu](https://airmap.blebox.eu/en)** — if you want your
own device listed there too, that's a separate opt-in in BleBox's own cloud
settings, completely independent of this project (the device's local HTTP
API this project polls keeps working the same either way).

This project exists for everything that global map doesn't give you:

- **Your own history, forever** — a local SQLite database, not subject to
  whatever retention window BleBox's cloud applies.
- **Threshold alerting with real automation** — not just a number on a map,
  but a configurable PM2.5/PM10 threshold that can trigger an external
  siren/relay and stays on until you acknowledge it or air quality actually
  recovers.
- **An embeddable widget** you can drop on any of your own pages (a village
  site, a community forum, anywhere) with no backend of your own needed.
- **No account, no cloud dependency** for any of the above.

Both can run side by side on the same physical AirSensor at no conflict —
BleBox's own cloud reporting (if you enable it) and this project's local
polling are two independent consumers of the same device.

## Architecture

```
BleBox AirSensor (local LAN, e.g. 192.168.1.50)
  local HTTP/JSON API — no cloud, no login required
        |
        v  (cron, every minute)
collector.php -> SQLite (data/airsensor.sqlite)
        |                    |
        v                    v
index.php (public)    admin/index.php (your own auth)
api/current.php              - PM2.5/PM10 thresholds + hysteresis
api/history.php              - manual alarm acknowledge
widget.js / embed.php        - manual siren test
        |
        v (POST /relay, once wired)
ESP8266 + relay -> siren / other output
```

## BleBox API reference

Built against the device's actual local responses, then cross-checked
against BleBox's official OpenAPI spec for this device type
([technical.blebox.eu/openapi_airsensor](https://technical.blebox.eu/openapi_airsensor/openAPI_airSensor_20200831.html)).
A few corrections/clarifications that came out of that cross-check:

- `airQualityLevel` has **6** levels (Polish GIOŚ scale), not 4 as an
  earlier version of this code assumed: 1 Very Good, 2 Good, 3 Moderate,
  4 Sufficient, 5 Bad, 6 Very Bad — `lib/aql.php` is the single source of
  truth for the label/color mapping, used by the dashboard, embed page,
  and widget alike.
- Per-metric `qualityLevel` thresholds the device itself uses: Very Good
  PM10<20/PM2.5<13, Good PM10<50/PM2.5<35, Moderate PM10<80/PM2.5<55,
  Sufficient PM10<110/PM2.5<75, Bad PM10<150/PM2.5<110, else Very Bad.
  This project's own default alert thresholds (PM2.5 35, PM10 50) line up
  with the Good/Moderate boundary.
- `/s/kick` forces an immediate measurement (not used here — the device
  free-runs continuously in active mode already).
- `/api/settings/set` can set `air.mountingPlace` (0=outside, shown on
  BleBox's own public map; 1=indoor, not shown) and
  `sensorApi.makeGeolocationCoarse` — this is the actual mechanism behind
  opting a device into BleBox's global air-quality map, independent of
  anything in this project.
- No device-side "call another device on threshold" automation is exposed
  for this device type in the spec — confirms the threshold/siren logic
  needed to be built here rather than relying on the sensor itself.

## Setup

1. Clone this repo into your web root (e.g. `/var/www/html/airsensor/`).
2. Point `sensor_ip` (admin panel, or `settings` table default) at your own
   AirSensor's LAN IP.
3. Add a cron entry to run `collector.php` once a minute as your web
   server's user:
   ```
   * * * * * www-data /usr/bin/php /path/to/airsensor/collector.php >> /path/to/airsensor/data/collector.log 2>&1
   ```
4. Protect `admin/` with your own web server auth (HTTP Basic Auth,
   or wire it into whatever login your own site already has).
5. Deny direct web access to `data/` (it holds the SQLite file).
6. Open `index.php` — the public dashboard — and set your thresholds in
   `admin/`.

Requires PHP with `pdo_sqlite` and `curl`, nothing else.

## Alarm logic

- A threshold counts as crossed after `confirm_readings` consecutive
  readings above it (default 2) — avoids a false alarm from one noisy
  sample.
- The siren stays on until either: (a) an admin acknowledges it (silences
  it immediately, but won't re-trigger for the *same* ongoing exceedance —
  only re-arms once the value actually drops below the threshold minus
  hysteresis), or (b) the value itself drops below that same hysteresis-
  adjusted level for `confirm_readings` consecutive readings.

## Why POST, not GET, for the relay

The ESP firmware's `/relay` endpoint only accepts `POST`, by design — a
`GET` URL can fire by accident (a link preview, a proxy/access log replay,
a crawler), a `POST` with a JSON body can't.

## Embeddable widget

See the bottom of the public dashboard for ready-to-copy snippets — a JS
widget (`widget.js`) or a plain `<iframe>` (`embed.php`). **`widget.js`
deliberately has no hardcoded domain** — it derives its own API base from
its own `<script src>`, so moving the dashboard to a new domain needs no
code change, just an updated `src` wherever it's embedded. Both are
clickable through to the full dashboard.

## ESP8266 relay firmware

See `esp-firmware/` — a reference Arduino sketch for an ESP8266 + relay
module, exposing the `POST /relay` contract above. Supports multiple named
outputs (not just a siren) via a simple name→GPIO map, so a second relay is
a one-line addition. WiFi + a shared secret key are configured through a
WiFiManager captive portal on first boot.

## Status

Collector, public dashboard, admin toolkit, and embeddable widget are
built and running in production. The siren relay (ESP8266 + relay module)
is hardware-ready but not yet wired — `siren_enabled` defaults off, so the
collector only logs threshold crossings until you wire it up and flip
that on.
