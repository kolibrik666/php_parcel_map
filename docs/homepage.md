# Home page: Mapa parcel

Rozhodnutia z grilovania (2026-12-09), doplnené podľa aktuálneho stavu (2026-12-10).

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
- Knižnica: Leaflet, pre vektorovú mapu MapLibre GL cez `@maplibre/maplibre-gl-leaflet`. Predvolený zoom control skrytý, nahradený vlastnými Vue buttonmi.
- Zoom 7–20 a posun obmedzený na okolie ČR: parcely existujú iba v ČR a mapa ČÚZK mimo nej nemá dlaždice.
- Myš: koliesko = zoom, ťahanie = posun, dvojklik = priblíženie. Klávesy: šípky, +/−.
- Podklad (prepínač Mapa / Topografická / Letecká): predvolená je vektorová mapa OpenFreeMap (dáta OpenStreetMap, zadarmo aj komerčne, bez kľúča a limitu), ďalej Základná topografická mapa ČÚZK a ortofoto ČÚZK (otvorené dáta CC BY 4.0). Verejné rastrové dlaždice tile.openstreetmap.org nie sú určené pre aplikácie s väčšou návštevnosťou, preto ich nepoužívame.
- OpenFreeMap beží z darov a nemá SLA. Knižnica MapLibre GL (asi 275 KB gzip) sa preto načíta až pre túto mapu a ak prehliadač nemá WebGL 2 alebo sa štýl nenačíta, mapa sa sama prepne na topografickú mapu ČÚZK.
- OpenFreeMap: štýl „liberty“, popisky po česky (`name:cs`, inak miestny názov). Vektorová mapa leží vo vlastnej vrstve pod katastrom.
- Dlaždice si cachuje prehliadač (`Cache-Control: max-age=86400` od OpenFreeMap aj ČÚZK), cez náš backend nejdú.
- Vrstva: katastrálna mapa ČÚZK (WMS). Viditeľná až pri veľkom priblížení (zoom 17), inak nápoveda „Přibližte mapu pro zobrazení parcel“.
- Vybraná parcela: obrys v sýtej farbe s tmavým lemom (čitateľný na všetkých podkladoch).

## Buttony (zhora nadol)
1. Podklad: Mapa / Topografická / Letecká (tri prepínače, vybraný je zvýraznený)
2. Katastr: zapína a vypína katastrálnu vrstvu (prepínač so stavom)
3. Celá ČR: návrat na celé Česko
4. Moje poloha: geolokácia prehliadača
5. Oddálit (−) a Přiblížit (+) vedľa seba (na mobile pod sebou)

## Vyhľadávanie
- Jedno pole: našepkáva adresy, katastrálne územia aj parcely zadané ako obec alebo k. ú. a číslo (`Jilem u Sedletína 53/3`, aj stavebné `st. 305`).
- Po výbere územia sa pýta na číslo parcely.
- Klik do mapy otvorí parcelu pod kurzorom; pri malom priblížení mapa najprv priblíži na miesto kliku.

## Detail parcely
- Informace o pozemku: číslo parcely, obec, katastrálne územie, výmera, druh číslovania, druh pozemku, spôsob využitia, mapový list, platí od.
- Ochrana přírody: národný park a jeho zóny, CHKO a jej zóny, rezervácie a pamiatky, Natura 2000 (EVL, vtáčia oblasť), ochranné pásma, pamätné stromy.
- Součásti je stavba: typ, číslo domu, časť obce, adresy a technické údaje budovy na parcele.
- Button „Otevřít v Nahlížení do KN“.
- Button „Kopírovat odkaz“.
- Bez vlastníkov a LV (iba cez platené WSDP, mimo v1).

## Odkaz na parcelu
- URL `/?ku=<kód KÚ>&parcela=<číslo>` otvorí mapu na parcele s otvoreným detailom.
- Poloha mapy bez vybranej parcely sa do URL nedáva.

## Backend (PHP, `backend/`, popis tried v README)
- `GET /api/search?q=`: našepkávanie parciel, adries a katastrálnych území.
- `GET /api/parcel?ku=&cislo=`: parcela podľa územia a čísla (údaje + hranica).
- `GET /api/parcel-at?lat=&lng=`: parcela pod bodom.
- Zdroj (overené 2026-12-09): ČÚZK RÚIAN ArcGIS REST `ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer` (vrstvy 1 adresy, 3 stavby, 4 ulice, 5 parcely, 7 k. ú., 8 městské části, 11 části obce, 12 obce, 30–67 ochrana prírody cez jeden `identify` POST). LIKE je case-sensitive, preto backend skúša aj veľké prvé písmeno.
- Katastrálna WMS `services.cuzk.cz/wms/wms.asp` (vrstva KN) od mierky 1:5000 = zoom 17. Ortofoto `ORTOFOTO_WM` a topografická mapa `ZTM_WM` sú dlaždice vo Web Mercator.

## Vzhľad
- Žiadna vlastná značka: paletu a písmo vyberie design skill (typ software), svetlé rozhranie, mierne zaoblené rohy.
- Pracovný názov: „Mapa parcel“.

## Mimo v1
Meranie, kreslenie, obľúbené, vlastníci (WSDP), prepínač jazyka, celá obrazovka, otáčanie mapy, poloha mapy v URL.
