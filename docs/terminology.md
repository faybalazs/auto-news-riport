# Terminológia

A felület és a dokumentáció egységes szóhasználata (0.13.3). A Google Sheet korszakából átvett fogalmak a táblázat végén.

| Kifejezés | Jelentés | Használat |
|---|---|---|
| Havi lista | egy hónap begyűjtött, értékelt cikkei a Havi cikkek oldalon | |
| Időszak | egy feldolgozott hónap vagy hét (hétfőtől vasárnapig); felirata pl. „2026. október” vagy „2026. 44. hét (okt. 26. – nov. 1.)” | a „Havi cikkek” oldal neve marad, heti időszaknál is |
| Időzítés | mikor fut magától a gyűjtés: havonta (a hónap N. napján) vagy hetente (a hét egy napján), 6:00-kor, mindig az előző lezárt időszakra | nem azonos a tárhely cronjával (az csak óránként elindítja az ellenőrzést) |
| Havi riport | a hónap interaktív, görgethető összefoglaló oldala (cikkek, döntések, összefoglaló, teendők); titkos linkkel, belépés nélkül nyílik, mindig friss | nem azonos a vezetői összefoglalóval (az a riport egyik része) és a havi e-maillel (abban a riport linkje van) |
| Titkos link | hosszú, kitalálhatatlan cím, amely belépés nélkül nyit meg egy oldalt (itt: a havi riportot); „Új link” után a régi megszűnik | nem jelszó, és nem a meghívó- vagy jelszólink |
| Javaslat | a Claude értékelése: `Erősen javasolt` / `Javasolt` / `Nem javasolt` / `Nem javasolt (már fent)` | a rendszer javaslata, **nem azonos a döntéssel** |
| Ügyfél döntése | `Mehet` / `LinkedIn poszt` / `Nem kell` (vagy nincs döntés) | pontosan ezekkel az értékekkel |
| Mehet | a cikk feltöltendő a weboldalra, magyarul és angolul | a Mehet önmagában még nem Publikálva |
| Publikálva | a cikk magyar és angol ajánlója kint van a weboldalon (régebben „Feltöltve”, „Kint”) | |
| Szövegek elkészítése / szárazfuttatás | futás írás, feltöltés és e-mail nélkül (`dry=1`); feltöltésnél a HU/EN szöveg elkészül, de a weboldalra nem kerül semmi | angolul: dry run |
| Feltöltés visszavonása | a cikk újra „Döntésre vár”; a weboldalról **nem** töröl | |
| Vezetői összefoglaló | a hónap rövid bevezetője és csoportjai: Újdonságok, Tények, számok, Trendek | cikkstatisztika nélkül |
| Poszt állapotai | Tervezet → Ügyfélnél (jóváhagyásra) → Jóváhagyva → Megjelent | a Jóváhagyva nem azonos a Megjelenttel |
| Poszt ID | `LI-YYMM-NN` (pl. `LI-2610-01`) | |
| Posztötlet ID | `OT-YYMM-NN` | |
| Posztszabályok | a posztgenerálás egyetlen szabályforrása, az alkalmazásban, ügyfelenként | régebben „LinkedIn szabályok” lap, „skill set” |
| Zárt / kibontott nézet | a poszt a „…több” előtt levágva / teljes egészében | |
| Próbaidőszakos (új) forrás | „Új forrás” jelölésű forrás; cikkei a Havi cikkekben külön jelölést kapnak | |
| Szerepkörök | Üzemeltető (Auris Dynamics Zrt.), Ügyfél-adminisztrátor, Tartalomkezelő, Olvasó | a felületen és a kézikönyvben így |
| Alkalmazásjelszó | a WordPress-profilban külön létrehozott, 24 karakteres jelszó a gépi belépéshez | **nem azonos** a WordPress-belépés jelszavával |
| Belépési kiegészítő | `wordpress/mu-plugins/xperion-auth-fejlec.php`; a WordPressbe kerül, a kiszűrt belépési fejlécet pótolja | |
| Üzemeltető | Balázs (Auris Dynamics Zrt.) | |
| Ügyfél | Xperion; ügyfél-adminisztrátor: Berényi Attila | |
| LinkedIn-kezelő | Emi (Xperion), tartalomkezelő szerepkörben | |

## A Google Sheet korszakából (csak az adatátvételhez)

| Kifejezés | Jelentés |
|---|---|
| Havi lap | a Sheet `YYMM` nevű munkalapja egy hónap cikkeivel (pl. `2609`) |
| Feltöltve | régi lapokon G = „Igen”, újakon J = „Feltöltve”; az alkalmazásban: Publikálva |
| LinkedIn szabályok lap | a posztszabályok forrása az átvétel előtt |
