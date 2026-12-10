# Home page: Mapa parcel

Rozhodnutia z grilovania (2026-12-09).

## Účel
Nájsť katastrálnu parcelu v ČR a zobraziť jej základné údaje.

## Rozloženie (zvolený variant B · Boční panel)
- Návrhy: https://claude.ai/artifact/Gxzaw4KdhKdKiMJfctxF6i
- Home page = mapa cez celú obrazovku, žiadna landing page.
- Vľavo pevný panel (360–400 px): značka, vyhľadávanie, detail parcely, kredity.
- Vpravo dole: buttony s popiskami (na mobile len ikony, vpravo pod vyhľadávaním).
- Vľavo dole: mierka.
- Mobil (v1): vyhľadávanie cez celú šírku, buttony min. 44 px, detail ako panel zospodu (bottom sheet).
- Jazyk rozhrania: čeština, texty na jednom mieste (`frontend/src/texts.ts`).

## Mapa
- Knižnica: Leaflet. Predvolený zoom control skrytý, nahradený vlastnými Vue buttonmi.
- Myš: koliesko = zoom, ťahanie = posun, dvojklik = priblíženie. Klávesy: šípky, +/−.
- Podklad (prepínač Mapa / Topografická / Letecká): predvolená je vektorová mapa OpenFreeMap (dáta OpenStreetMap, zadarmo aj komerčne, bez kľúča a limitu), ďalej Základná topografická mapa ČÚZK a ortofoto ČÚZK (otvorené dáta CC BY 4.0). Verejné rastrové dlaždice tile.openstreetmap.org nie sú určené pre aplikácie s väčšou návštevnosťou, preto ich nepoužívame.
- OpenFreeMap beží z darov a nemá SLA. Knižnica MapLibre GL (asi 275 KB gzip) sa preto načíta až pre túto mapu a ak prehliadač nemá WebGL 2 alebo sa štýl nenačíta, mapa sa sama prepne na topografickú mapu ČÚZK.
- Vrstva: katastrálna mapa ČÚZK (WMS). Viditeľná až pri veľkom priblížení, inak nápoveda „Přibližte pro zobrazení parcel“.
- Vybraná parcela: obrys v sýtej farbe s tmavým lemom (čitateľný na OSM aj ortofote).

## Buttony (zhora nadol)
1. Přiblížit (+)
2. Oddálit (−)
3. Celá ČR: návrat na celé Česko
4. Moje poloha: geolokácia prehliadača
5. Podklad: Mapa / Letecká
6. Katastr: zapína a vypína katastrálnu vrstvu (prepínač so stavom)

## Vyhľadávanie
- Jedno pole: našepkáva adresy aj katastrálne územia.
- Po výbere územia sa pýta na číslo parcely.
- Klik do mapy otvorí parcelu pod kurzorom.

## Detail parcely
- Číslo parcely, katastrálne územie, výmera, druh pozemku, spôsob využitia.
- Button „Otevřít v Nahlížení do KN“.
- Button „Kopírovat odkaz“.
- Bez vlastníkov a LV (iba cez platené WSDP, mimo v1).

## Odkaz na parcelu
- URL `/?ku=<kód KÚ>&parcela=<číslo>` otvorí mapu na parcele s otvoreným detailom.
- Poloha mapy bez vybranej parcely sa do URL nedáva.

## Backend (PHP, `backend/public/index.php`)
- `GET /api/search?q=`: našepkávanie adries a katastrálnych území.
- `GET /api/parcel?ku=&cislo=`: parcela podľa územia a čísla (údaje + hranica).
- `GET /api/parcel-at?lat=&lng=`: parcela pod bodom.
- Zdroj (overené 2026-12-09): ČÚZK RÚIAN ArcGIS REST `ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer` (vrstvy 1 adresy, 5 parcely, 7 k. ú., 12 obce). LIKE je case-sensitive, preto backend skúša aj veľké prvé písmeno.
- Katastrálna WMS `services.cuzk.cz/wms/wms.asp` (vrstva KN) od mierky 1:5000 = zoom 17. Ortofoto `ORTOFOTO_WM` dlaždice vo Web Mercator.

## Vzhľad
- Žiadna vlastná značka: paletu a písmo vyberie design skill (typ software), svetlé rozhranie, mierne zaoblené rohy.
- Pracovný názov: „Mapa parcel“.

## Mimo v1
Meranie, kreslenie, obľúbené, vlastníci (WSDP), prepínač jazyka, celá obrazovka, otáčanie mapy, poloha mapy v URL.
