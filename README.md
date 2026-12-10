# Mapa parcel

Katastrálna mapa Českej republiky: nájde parcelu podľa adresy, podľa obce alebo katastrálneho územia a čísla, alebo kliknutím do mapy, a ukáže údaje o pozemku, stavbe na ňom a o ochrane prírody (národný park, CHKO, rezervácie, Natura 2000, ochranné pásma, pamätné stromy). Dáta berie naživo z otvorených služieb ČÚZK, nič neukladá.

- `backend/`: čisté PHP 8.4 bez frameworku, malé triedy s menným priestorom `App\` (autoloading cez Composer, žiadne knižnice za behu, PHPUnit iba na testy). JSON API pod `/api`.
- `frontend/`: Vue 3 + TypeScript + Vite, mapa v Leaflete. Podklad: vektorová mapa OpenFreeMap (MapLibre GL), topografická mapa a ortofoto ČÚZK.

## Požiadavky

- **PHP 8.4** s rozšírením `openssl` (volania na ČÚZK idú cez HTTPS) a odporúčane `curl` (volania na ČÚZK potom bežia súbežne, detail parcely je asi 2× rýchlejší). Na Windowse: `winget install PHP.PHP.8.4` a v `php.ini` zapnúť `extension=openssl` a `extension=curl`. Či sú zapnuté, overíš príkazom `php -m`.
- **Composer** 2 ([getcomposer.org](https://getcomposer.org/download/)): autoloader a PHPUnit. Testy potrebujú v `php.ini` aj `extension=mbstring`.
- **Node.js** 20.19+ alebo 22.12+ (vyžaduje to Vite).
- Prístup na internet: mapové dlaždice (OpenFreeMap, ČÚZK) aj údaje o parcelách sa načítavajú naživo.

## Spustenie krok za krokom

Všetky príkazy sa píšu do terminálu (vo VS Code: Terminal → New Terminal). Potrebuješ dva terminály naraz: jeden pre backend, druhý pre frontend.

### 1. Inštalácia

Raz po stiahnutí repozitára a znovu po každom `git pull`, ktorý zmení `backend/composer.json` alebo `frontend/package.json`. Keď si nie si istý, spusti ju aj tak, nič nepokazí.

```
cd backend
composer install
cd ../frontend
npm install
```

`composer install` vytvorí `backend/vendor` (autoloader a PHPUnit), `npm install` vytvorí `frontend/node_modules` (Vue, Leaflet, MapLibre a ďalšie).

### 2. Backend (terminál 1, nechaj ho bežať)

```
cd backend
composer serve
```

`composer serve` spustí `php -S localhost:8000 -t public public/index.php`. Kontrola: http://localhost:8000/api/health vráti `{"status":"ok"}`.

### 3. Frontend (terminál 2)

Vývojová verzia, ktorá sa po každej úprave kódu sama obnoví:

```
cd frontend
npm run dev
```

Otvor http://localhost:5173. Vite presmeruje volania `/api/*` na PHP server na porte 8000, takže backend musí bežať. Parcelu otvoríš aj priamo odkazom, napríklad http://localhost:5173/?ku=727164&parcela=4079/1.

Alebo produkčný build, namiesto `npm run dev`:

```
cd frontend
npm run build
npm run preview
```

Otvor http://localhost:4173. `npm run build` najprv skontroluje typy (`vue-tsc`) a potom uloží hotové súbory do `frontend/dist`, `npm run preview` ich servíruje a volania `/api/*` posiela na port 8000 rovnako ako `npm run dev`. Zmena v kóde sa tu prejaví až po ďalšom `npm run build`.

### 4. Testy (kedykoľvek, netreba server ani internet)

```
cd backend
vendor/bin/phpunit
```

Podrobnosti sú v časti [Testy](#testy).

### 5. Ukončenie

V každom termináli stlač `Ctrl+C`.

## Nasadenie na server

Na serveri sa `npm run preview` ani `composer serve` nepoužívajú. Statické súbory a `/api` musia bežať na rovnakej doméne: webový server (napríklad nginx alebo Apache) servíruje `frontend/dist` z `npm run build` a požiadavky na `/api/*` posiela do `backend/public/index.php` (PHP-FPM). Backend na serveri nainštaluješ bez vývojových balíkov: `composer install --no-dev --optimize-autoloader` v priečinku `backend/`. Priečinok `backend/var` musí byť zapisovateľný pre PHP, inak beží bez cache a bez limitu požiadaviek.

## API

| Endpoint | Čo vráti |
|---|---|
| `GET /api/health` | stav servera |
| `GET /api/search?q=vinoh` | parcely podľa obce alebo k. ú. a čísla (`Jilem u Sedletína 53/3`), katastrálne územia podľa názvu a adresy podľa ulice a čísla (`Václavské nám. 68, Praha`) |
| `GET /api/parcel?ku=727164&cislo=4079/1` | parcelu podľa kódu územia a čísla (aj `st. 305`): údaje o pozemku, stavby na ňom s adresami, ochranu prírody a obrys |
| `GET /api/parcel-at?lat=50.0755&lng=14.4378` | parcelu pod bodom, s rovnakými údajmi |

Odpovede ČÚZK sa ukladajú na 6 hodín do priečinka `backend/var/cache` (je v `.gitignore` a mimo verejného priečinka `backend/public`), takže opakované zobrazenie parcely trvá desiatky milisekúnd namiesto sekundy. Úspešné odpovede API majú navyše `Cache-Control: public, max-age=3600`, takže si ich na hodinu pamätá aj prehliadač.

Na serveri musí mať používateľ, pod ktorým beží PHP, právo zapisovať do `backend/var` (napr. `chown www-data backend/var`). Bez neho aplikácia funguje ďalej, len bez cache na serveri.

Chybný vstup vráti 400, neexistujúca parcela 404, príliš veľa požiadaviek 429 (s hlavičkou `Retry-After`) a výpadok služby ČÚZK 502, vo všetkých prípadoch s JSON `{"error": "…"}`.

Jedna IP adresa môže poslať najviac 120 požiadaviek za minútu (`App::RATE_LIMIT_PER_MINUTE`). Človek, ktorý píše a kliká, sa k limitu nepriblíži, ale jeden návštevník nemôže cez API zahltiť ČÚZK. Počítadlá sú v `backend/var/ratelimit` a súbory sú pomenované hašom IP adresy, nie adresou. Za reverznou proxy (nginx, Cloudflare) vidí PHP iba adresu proxy, takže tam treba obmedzovať na proxy, napríklad `limit_req` v nginx.

## Architektúra

```
backend/
  public/index.php       vstupný bod: autoloader, limit požiadaviek, App::router()->handle(...)->send()
  src/
    App.php              composition root: jediné miesto, ktoré vytvára a prepája objekty
    Api/                 ApiController (routy + validácia vstupu), Router (limit → 429, výnimky → 400/404/502/500), Route, Response
    Http/                infraštruktúra bez znalosti parciel: HttpClient (curl / streams), FileCache, RateLimiter, TaskRunner
    Ruian/               RuianClient a služby CadastralAreas, Parcels, Buildings, ProtectedAreas, AddressSearch,
                         hodnotové objekty ParcelNumber a AddressQuery
  tests/                 PHPUnit, rovnaká štruktúra ako src/
```

Frontend:

```
frontend/src/
  App.vue                stav aplikácie; vybraná parcela je v URL (?ku=…&parcela=…), takže skopírovaný odkaz ju znova otvorí
  api.ts                 typované volania /api
  texts.ts               všetky české texty rozhrania na jednom mieste
  components/
    SidePanel.vue        vyhľadávanie a detail parcely
    InfoTable.vue        tabuľky v detaile
    MapView.vue          mapa: podklady, katastrálna vrstva, zvýraznená parcela, tlačidlá
```

Rozhodnutia:

- **Dáta sa neukladajú, berú sa naživo z ČÚZK.** Katastrálne dáta sú verejné a ČÚZK ich aktualizuje denne. Vlastná databáza by sa musela synchronizovať a stále by zaostávala.
- **Cache na dvoch miestach.** Na serveri (6 hodín) chráni ČÚZK a zrýchľuje parcely pre všetkých návštevníkov, v prehliadači (1 hodina) robí opakované zobrazenie okamžitým.
- **Súbežné volania.** Detail parcely potrebuje asi 9 dotazov na ČÚZK. Tie, ktoré na sebe nezávisia, idú naraz (`TaskRunner` a generátory), takže detail trvá 4 kolá namiesto 9 dotazov za sebou.
- **Závislosti cez konštruktor a rozhranie `HttpClient`.** Testy dosadia `ReplayHttpClient`, ktorý odpovedá zaznamenanými odpoveďami ČÚZK. Celé API sa tak testuje bez internetu a vždy na rovnakých dátach.
- **Limit požiadaviek na IP adresu.** API je verejné okno na ČÚZK, preto má každý klient limit 120 požiadaviek za minútu. Limiter aj cache bežia na súboroch, takže netreba Redis ani databázu, a keď do priečinka nemožno zapisovať, aplikácia ide ďalej bez nich.
- **Mapy bez kľúčov a limitov.** Verejné dlaždice tile.openstreetmap.org nie sú určené pre aplikácie s väčšou návštevnosťou. Predvolená je preto mapa OpenFreeMap (zadarmo aj komerčne), knižnica MapLibre sa načíta až pre ňu a pri výpadku alebo bez WebGL sa mapa sama prepne na topografickú mapu ČÚZK.
- **Žiadny framework ani knižnice za behu.** Backend má pár endpointov a framework by pridal viac kódu, než ušetrí.

## Testy

```
cd backend
vendor/bin/phpunit
```

Testy bežia offline: `tests/Api/ApiTest.php` púšťa celé API proti odpovediam ČÚZK zaznamenaným v `tests/fixtures/http` a výsledok porovnáva so snímkami v `tests/fixtures/expected`. Chýbajúce odpovede zaznamenáš zo živého ČÚZK príkazom `RECORD_FIXTURES=1 vendor/bin/phpunit`.

## Možné problémy

- **Každé volanie API vráti 502:** PHP nemá zapnuté `openssl`, alebo ČÚZK práve neodpovedá. Po úprave `php.ini` server reštartuj.
- **Hľadanie alebo detail parcely vo frontende nefunguje:** nebeží backend na porte 8000.
- **API vráti 429 „Příliš mnoho požadavků“:** z jednej IP adresy prišlo viac ako 120 požiadaviek za minútu. Počkaj minútu, alebo pri vývoji zmaž `backend/var/ratelimit`.
- **API vráti „Backend is not installed“:** v `backend/` chýba `composer install`.
- **`composer` nie je rozpoznaný ako príkaz:** Composer nie je v PATH. Nainštaluj ho podľa [getcomposer.org](https://getcomposer.org/download/) (na Windowse inštalátor `Composer-Setup.exe`), alebo spusti `php cesta/k/composer.phar install`. Po zmene PATH znovu otvor terminál (aj celé VS Code).
- **`npm run build` hlási „Cannot find module“ (napríklad `@maplibre/maplibre-gl-leaflet`):** v `frontend/` chýba `npm install`, typicky po `git pull`, ktorý pridal nový balík.
- **Prepínač je na „Topografická“, hoci si vybral „Mapa“:** prehliadač nemá WebGL 2 alebo OpenFreeMap neodpovedá, mapa sa preto prepla na mapu ČÚZK. Dôvod je v konzole prehliadača.
- **Katastrálne hranice v mape nevidno:** ČÚZK ich posiela až pri veľkom priblížení, zhruba na úroveň ulíc. Mapa vtedy ukáže nápovedu „Přibližte mapu pro zobrazení parcel“.

Viac o návrhu a rozhodnutiach je v [docs/homepage.md](docs/homepage.md).
