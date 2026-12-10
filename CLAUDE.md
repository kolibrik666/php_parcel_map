# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Stack

- `backend/`: plain PHP 8.4 without a framework: namespaced classes (`App\`, PSR-4 via Composer autoload), no runtime Composer packages; PHPUnit is the only dev dependency. JSON API under `/api`.
- `frontend/`: Vue 3 single-file components (`<script setup lang="ts">`), TypeScript, built with Vite. Map: Leaflet, plus MapLibre GL for the OpenFreeMap vector base map.

## Commands

Backend (port 8000). PHP 8.4 is installed with winget (`PHP.PHP.8.4`); its `php.ini` must enable `extension=openssl`, otherwise every ČÚZK call fails with 502. Also enable `extension=curl` (ČÚZK calls then run in parallel; without it they run one by one) and, for PHPUnit, `extension=mbstring`. A server started before a `php.ini` change keeps its old extensions, so restart it. Composer is not on PATH on this machine: `php %LOCALAPPDATA%\Programs\composer\composer.phar`.

```
cd backend && composer install                                  # autoloader + PHPUnit
php -S localhost:8000 -t backend/public backend/public/index.php  # from repo root (or: composer serve in backend/)
cd backend && vendor/bin/phpunit                                # offline, replays recorded ČÚZK answers
cd backend && RECORD_FIXTURES=1 vendor/bin/phpunit              # records missing answers from live ČÚZK
```

Frontend (from `frontend/`):

```
npm install
npm run dev      # Vite dev server, proxies /api to localhost:8000
npm run build    # vue-tsc type-check, then production build to frontend/dist
```

Tests: PHPUnit in `backend/tests`, mirroring `src/`. `tests/Api/ApiTest.php` runs the whole API (wired by `App::router()`) against ČÚZK answers recorded in `tests/fixtures/http` (`Support/ReplayHttpClient`, file name = `Request::cacheKey()`) and compares with `tests/fixtures/expected`, which were captured from the live API. There is no linter.

## Architecture

- `backend/public/index.php` is the single front controller: it loads the Composer autoloader, creates the rate limiter and calls `App\App::router(limiter: ...)->handle(...)->send()`. `src/App.php` is the composition root, the only place that creates objects; everything else gets its dependencies through the constructor.
- `src/Api`: `ApiController::routes()` maps `"METHOD /path"` to a `Route` (handler closure + browser cache max-age). Handlers only read and validate the query, then call a service. `Router` turns exceptions into JSON errors: `InvalidArgumentException` 400, `OutOfBoundsException` (e.g. `Ruian\ParcelNotFound`) 404, `Http\UpstreamUnavailable` 502, anything else 500 with the details only in the error log. A client over `Http\RateLimiter` (120 requests per minute per `REMOTE_ADDR`, counted in `backend/var/ratelimit`, wired in `public/index.php`) gets 429 with `Retry-After`; `App::router()` has no limit unless one is passed, so tests are not limited. Successful answers carry `Cache-Control: public, max-age=3600` (health: `no-store`), errors `no-store`.
- `src/Http`: infrastructure, knows nothing about parcels. `HttpClient` interface (`CurlHttpClient` with `curl_multi`, `StreamHttpClient` fallback), `FileCache` (`backend/var/cache`, git-ignored, outside the web root, created 0700; disabled when not writable), `RateLimiter` (same pattern), `TaskRunner` (see below).
- `src/Ruian`: `RuianClient` (requests, cache of valid answers, code-list domains) and one service per subject: `CadastralAreas`, `Parcels`, `Buildings`, `ProtectedAreas`, `AddressSearch`; value objects `ParcelNumber`, `AddressQuery`; `CzechText` helpers (no mbstring at runtime).
- Lookups that need several ČÚZK calls are generator tasks: a task yields a list of `Request`s and gets the answers back in order; `TaskRunner` sends what all tasks yield in one round together. `Parcels::load()` runs cadastral area, buildings and protected areas side by side (`ApiTest` checks the batch sizes).
- Parcels are **live, not stored**: every answer comes from ČÚZK at request time (cached on disk for 6 h). Parcel outlines on the map are the ČÚZK cadastral WMS, not data from this API.
- The home page (`docs/homepage.md`) uses RÚIAN from the ČÚZK ArcGIS REST service (`ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer`): `GET /api/search?q=` (parcels by place or cadastral area plus number, e.g. `Jilem u Sedletína 53/3`; cadastral areas by name prefix; addresses by street then house number), `GET /api/parcel?ku=&cislo=` and `GET /api/parcel-at?lat=&lng=` return one parcel with land type, land use, its buildings (RÚIAN StavebniObjekt + addresses), the protected areas it touches (RÚIAN layers 30–67 in one `identify` POST) and its outline as `[lat, lng]` rings for Leaflet.
- Owners and the LV number are not in the open ČÚZK services (only the paid WSDP), so the detail links to Nahlížení do KN.
- Frontend map (`frontend/src/components/MapView.vue`, Leaflet): three base maps, Mapa (OpenFreeMap vector tiles through MapLibre GL, a lazy-loaded chunk, in its own pane under the cadastre), Topografická (ČÚZK `ZTM_WM`, tiles zoom 7–19) and Letecká (ČÚZK `ORTOFOTO_WM`), plus the cadastral WMS from zoom 17. Without WebGL 2 or when the OpenFreeMap style fails, `setBase` falls back to the ČÚZK topographic map. Do not use `tile.openstreetmap.org`: its policy does not allow an app with real traffic.
- Frontend files: `App.vue` (state; the selected parcel lives in the URL as `?ku=<code>&parcela=<number>`, so a copied link reopens it), `components/SidePanel.vue` (search and parcel detail), `components/InfoTable.vue`, `components/MapView.vue`, `components/Icon.vue`, `api.ts` (typed `/api` calls; errors show the backend's `error` text), `texts.ts` (every Czech UI string).
- In development the browser talks only to Vite. `vite.config.ts` proxies `/api/*` to the PHP built-in server, so frontend code calls relative `/api/...` URLs and never needs CORS.
- `.browser-pilot/`, `.plugin-config/` and the dotted `.md` reports in the repo root are generated by Claude Code plugins, not part of the app.
