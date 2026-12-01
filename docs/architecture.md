# Architektúra

PHP 8.1+ (a szerveren 8.2), MySQL/MariaDB, éles függőség nélkül (PDO, cURL, JSON, OpenSSL). Fejlesztéshez: Composer + PHPUnit (`vendor/` nem kerül a kiadásba).

## Belépési pontok

| Fájl | Mire | Védelem |
|---|---|---|
| `index.php` | Oldalak: `?p=attekintes`, `cikkek` (benne a havi riport linkje), `riport&t=<kulcs>` (havi riport belépés nélkül, `Web\ReportPage`), `posztok`, `poszt&kod=`, `otletek`, `otlet[&kod=]`, `szabalyok`, `forrasok`, `felhasznalok`, `ugyfelek`, `vezerlo`, `naplo`, `profil`, `osszefoglalo&honap=` (a vezetői összefoglaló nyomtatható, PDF-be menthető nézete, `app/views/print/osszefoglalo.php` + `assets/print.js`), `kezikonyv` (a felhasználói kézikönyv, `app/resources/kezikonyv.html`, minden belépett felhasználónak, saját CSP-vel), `wpkiegeszito` (a WordPress-oldali belépési kiegészítő letöltése, üzemeltető); belépés nélkül: `belepes`, `meghivo&t=`, `jelszo&t=`, első indításkor beállítóoldal | munkamenet (e-mail + jelszó); jogosultság oldalanként; CSRF minden POST-on |
| `api.php` | JSON-műveletek: `?m=felhasznalok`, `meghivas`, `felhasznalo`, `letiltas`, `torles`, `link`, `ugyfel`, `jelszocsere`, `futtatas`, `atvetel`, `gyujtes`, `havifutas`, `dontes`, `googlekulcs` (szolgáltatásfiók-kulcs feltöltése, üzemeltető), `sheetlink` (az aktuális ügyfél táblalinkje, üzemeltető), `email`, `emailgen`, `emailmentes`, `emailteszt`, `emailkuldes`, `emailbeallitas` (havi e-mail, üzemeltető), `wpellenorzes` (üzemeltető), `feltoltes`, `feltoltesujra`, `feltoltesvissza` (feltöltés, újrapróbálás, visszavonás; „upload” jog: üzemeltető, ügyféladmin, tartalomkezelő), `cikktorles`, `cikkvissza` (cikk törlése a listából és visszaállítása; „decide” jog), `osszefoglalo` (a vezetői összefoglaló újragenerálása; „decide” jog: üzemeltető, ügyféladmin), `osszefoglalokuldes` (az összefoglaló küldése e-mailben tetszőleges címzettnek; „decide” jog), `szabaly`, `szabalytorles`, `szabalysorrend`, `otlet`, `otlettorles`, `forras`, `forrastorles`, `forrasproba`, `utemezes` (időzítés: havonta/hetente, nap), `idoszakfutas` (a legutóbbi lezárt, feldolgozatlan időszak kézi lekérése), `riportlink` (új titkos link, a régi megszűnik), `riportkuldes` (riport küldése e-mailben), `kereses` (globális kereső a felső sávban; jogosultság szerint), `ertesitesek` (csengő: a napló legfrissebb bejegyzései), `forraskereses`, `javaslatfelvetel`, `javaslatelvetes` (új-forrás-figyelő; „sources” jog), `kulcsszo`, `kulcsszotorles`, `ugyfelbeallitas`, `posztkeres`, `posztkep`, `poszt`, `posztlepes`, `poszttorles` (posztok, szerepkör szerint) | munkamenet + `X-CSRF-Token`; minden művelet a szerveren ellenőrzi a jogosultságot és az ügyfélhatárt |
| `wordpress/mu-plugins/xperion-auth-fejlec.php` | Nem az alkalmazás része: a WordPress `wp-content/mu-plugins` mappájába kerül. Ha a tárhely kiszűri az Authorization fejlécet, az `X-Xperion-Auth` fejlécből visszateszi a belépést; a REST-indexben `xperion_auth_header` jelzi, hogy telepítve van | közvetlenül hívva nem fut (`ABSPATH`); a jelszót a WordPress ellenőrzi |
| `riport.php` | Régi riportcím (0.20.0): a már kiküldött `riport.php?t=` linkek miatt marad, a `Web\ReportPage`-re visz | a titkos kulcs |
| `cron.php` | Időzített futás: `?feladat=havi\|orankenti&k=<cron_key>[&dry=1]`, vagy `php cron.php havi [--dry]` | cron-kulcs; hibánál HTTP 500 |

Minden webes kérés elején a `Migrator` lefuttatja a még hiányzó adatbázis-migrációkat (`app/migrations/*.sql`, MySQL `GET_LOCK`-kal).

## Modulok (`app/src`, névtér `Xperion\`)

| Modul | Felelősség | Kapcsolódik |
|---|---|---|
| `Config` | `config.php` (először a webgyökér fölötti `xperion-config.php`), állapotlista értékek nélkül | `bootstrap.php` |
| `App` | Szolgáltatás-tároló: adatbázis, migrátor, felhasználó- és ügyfélkezelés, napló, futtató | minden belépési pont |
| `Db\Database`, `Db\Migrator` | PDO (utf8mb4, UTC, előkészített lekérdezések), sémafrissítés | `app/migrations` |
| `Auth\Roles` | Szerepkörök (Üzemeltető, Ügyfél-adminisztrátor, Tartalomkezelő, Olvasó) és jogosultságmátrix | `Access`, felület |
| `Auth\Access` | A kérés hozzáférési köre: felhasználó, aktuális ügyfél (csak a tagságokból), szerepkör, `can()` | minden oldal és API-művelet |
| `Auth\UserAdmin` | Meghívás, szerkesztés, letiltás, törlés/eltávolítás, linkek, jelszó; ügyfélhatárok érvényesítése | `TokenService`, `AuditLog` |
| `Auth\ClientAdmin` | Ügyfelek létrehozása, módosítása (üzemeltető) | `AuditLog` |
| `Auth\TokenService` | Egyszer használható meghívó (7 nap) és jelszólink (24 óra); csak SHA-256 lenyomat tárolva | `UserAdmin` |
| `Auth\Authenticator` | Belépés, hibás próbálkozások korlátozása (IP-nként 5 / 15 perc) | `index.php` |
| `Auth\AuditLog` | Ki, mit, mikor; ügyfelenként szűrve; kategóriák a szűréshez; megőrzés 2 év; `notifications()`: a csengő listája (mások műveletei, jogosultság szerint, ugrólinkkel) | Napló oldal (üzemeltető: minden; ügyfél-adminisztrátor: a saját ügyfele) |
| `Collect\SourceService` | Források és kulcsszavak szerkesztése ügyfelenként, próbagyűjtés egy forrásból (mentés nélkül) | `forrasok` oldal |
| `Collect\SourceDiscovery` | Új-forrás-figyelő: a Claude webkereséssel (`modell_poszt`, alap Sonnet 5.5) a kulcsszavak és témák alapján még nem figyelt hírforrásokat keres; mindegyik próbagyűjtésen megy át, csak a működő kerül a `source_suggestions` listára; Felvétel → `SourceService::saveSource` („új forrás” jelöléssel), Elvetés → többé nem javasolja; a darabszám az `uj_forras_db` ügyfélbeállítás (1–10, alap 3) | `forrasok` oldal (Javasolt források fül) |
| `Web\GlobalSearch` | Globális kereső (⌘K): az aktuális ügyfél cikkei, posztjai, posztötletei, forrásai és a menüpontok között, jogosultság szerint, csoportonként ≤ 6 találat | `api.php?m=kereses`, felső sáv |
| `Web\Session`, `Web\Http`, `Web\View` | Munkamenet, CSRF, biztonsági fejlécek (CSP), sablonmegjelenítés | belépési pontok |
| `Task\*`, `Log\LocalLog` | Futások (havi, óránkénti), zárolás, helyi futásnapló (megőrzés 90 nap); hibás időzített futásnál `Runner::onFailure` → `App::notifyFailure` (e-mail az üzemeltetőknek, feladatonként óránként ≤ 1) | `cron.php`, Vezérlőpult |
| `Import\SheetParser`, `Import\Url` | A Sheet lapjainak értelmezése (régi és 2609+ havi formátum, posztok, ötletek, kulcs–érték lapok), linkek egységesítése | `SheetImporter` |
| `Import\SheetImporter`, `Import\ImportService` | Adatátvétel az aktuális ügyfél saját Sheetjéből: szárazon számol, élesben tranzakcióban upsert; zárolás, futás- és műveleti napló | `api.php?m=atvetel`, Ügyfelek oldal |
| `Collect\Collector` | Egy forrás cikkei: RSS/Atom → a listaoldal által hirdetett hírcsatorna → HubSpot `/rss.xml` → listaoldal-elemzés; dátum nélküli cikknél a cikkoldal (legfeljebb 10) | `CollectService` |
| `Collect\FeedParser`, `Collect\Html`, `Collect\DateText` | Hírcsatorna- és HTML-elemzés, dátumfelismerés (angol, magyar, gépi; Budapest szerinti nap) | `Collector` |
| `Collect\CollectService` | Havi gyűjtés ügyfelenként: aktív források, hónapszűrés, duplikátum (az adatbázis cikkei + a futáson belül), kizáró kulcsszavak; most nem ment | `api.php?m=gyujtes`, `MonthlyTask` (cron, minden nem szüneteltetett ügyfél) |
| `Claude\ClaudeClient` | Messages API közvetlen HTTP-vel (Composer nélkül): `anthropic-version: 2026-10-21`, strukturált JSON-kimenet (`output_config.format`), effort, gyorsítótárazott rendszerprompt, Sonnet/Opus esetén szerveroldali tartalék (`fallbacks: "default"`); elutasítás és `max_tokens` hibaként; `webSearchJson()`: webkeresés (`web_search_20260209`, `pause_turn` folytatással), a válasz végi JSON-blokk kiolvasásával (a keresés hivatkozásai miatt strukturált kimenet nélkül) | `Evaluator`, `Summarizer`, `SourceDiscovery` |
| `Monthly\Evaluator`, `Monthly\Summarizer` | Értékelés 20-as csomagokban (leírás, javaslat, indoklás; ügyfélleírás, kulcsszavak, korábbi döntések és feltöltött címek a rendszerpromptban); vezetői összefoglaló | `MonthlyService` |
| `Monthly\MonthlyService` | Havi futás ügyfelenként: gyűjtés → értékelés → összefoglaló → (élesben) mentés tranzakcióban; idempotens (összefoglaló vagy cikk a hónapban = kész); Claude-kulcs nélkül azonnal hibát ad | `api.php?m=havifutas`, `MonthlyTask` (cron: Aktív ügyfelek) |
| `Mail\SmtpMailer`, `Mail\StreamSmtpConnection`, `Mail\Message`, `Mail\TextToHtml` | SMTP-küldés Composer nélkül (SSL 465 / STARTTLS 587, AUTH PLAIN/LOGIN), multipart sima szöveg + HTML, címellenőrzés (fejlécbefecskendezés ellen) | `EmailService` |
| `Monthly\EmailService` | Havi e-mail: Claude (Sonnet 5.5) írja a hónap listájából, összefoglalójából és az ügyfél stílusából; élesben „Jóváhagyásra vár”, értesítés csak az üzemeltetőknek; szerkesztés, teszt e-mail a belépett felhasználónak; jóváhagyáskor azonnali, egyszeri küldés állapotváltásos zárolással; elküldött levél nem módosul | `api.php?m=email*`, `MonthlyService` (élő mentés után), Vezérlőpult, Ügyfelek |
| `Press\PressKey`, `Press\WpBridgeClient`, `Press\SourceText`, `Press\PressWriter` | A bővítmény kulcsképzése (PRESS_API.md); JSON-RPC hívás a `/wp-json/xperion-bridge/v1/press` végpontra alkalmazásjelszóval, újrapróbálás nélkül (401/403 = auth, 5xx/időtúllépés = transport, `isError` = tool); a forráscikk főszövege; HU/EN cím és ajánló a Claude-dal (Sonnet 5.5), bájthatár-ellenőrzéssel | `UploadService` |
| `Press\FeaturedImage` | Ha a WordPress a bővítmény képimportját elutasítja („not allowed to upload this file type”): a forráscikk og:image képét letölti, JPEG-re alakítja (GD, fehér háttér, max. 2000 px széles) és a nyilvános `kepek/` mappában `.jpg` címen közzéteszi (60 nap után törli); ha ez sem megy, az ügyfél `alap_kep` beállítása (WordPress-médiaazonosító) | `UploadService` |
| `Press\UploadService` | Élő feltöltés: Aktív ügyfelek Mehet cikkei sorban (futásonként ≤ 10, 1 mp szünet): get_pair → (fordítás, mentve) → deploy_pair → visszaírás; hibák a bővítmény táblája szerint (duplikátum, zárolt, részben kint, legfeljebb 3 próba); 401/403 vagy külső-link hiba esetén a futás megáll és az üzemeltető e-mailt kap; szárazon csak olvas és fordít | `HourlyTask` (cron), `api.php?m=feltoltes`, Vezérlőpult, Havi cikkek |
| `Posts\RuleService`, `Posts\IdeaService` | Posztszabályok (felvétel, szerkesztés, törlés, sorrend; a generálás egyetlen szabályforrása) és posztötletek (OT-ÉÉHH-NN), ügyfelenként | `szabalyok`, `otletek`, `otlet` oldal |
| `Posts\PostWriter` | A poszt a Claude-dal (alap: Opus 5.5, ügyfelenként `modell_linkedin`): a teljes szabálylista a rendszerpromptban, mintaposzt (LI-2609-01 vagy a legutóbbi jóváhagyott), a legutóbbi nyitó sorok, a módosítási kérés; a Sheet mezői + kép adatai; a link nem maradhat a szövegben | `PostService` |
| `Posts\ImageDesigner`, `Posts\ImageTemplates`, `Posts\SvgSanitizer`, `Posts\SvgFonts` | Posztkép: a Claude elrendezést választ (számpélda, pontok, kulcsszám, válogatás, kérdés) és megírja a szövegeket; a rajzot a program készíti rögzített sablonokból a jóváhagyott minta (`app/resources/poszt-kep-minta.svg`) arculatával, becsült Lato-szélességgel tördelve; a képszöveg javítása Claude nélkül újrarajzol; megjelenítéskor a Lato beágyazva (`app/resources/fonts`); szigorú tisztítás (csak rajzoló elemek, szkript, eseménykezelő, foreignObject, külső hivatkozás nélkül); a felület `<img>`-ként (data: URI) mutatja és PNG-t készít belőle | `PostService` |
| `Posts\PostService` | Generálási kérések (a Havi cikkek oldalon kijelölt cikkekből – csak döntési joggal –, ötletből, újragenerálás) gombra azonnal; a kész poszt magától Ügyfélnél állapotba kerül; módosítási kérésre azonnali újraírás; sikertelen kérés a `post_jobs`-ban marad, az óránkénti futás pótolja (≤ 3 próba, adathibánál nem); szerkesztés; állapotváltás Tervezet → Ügyfélnél → Jóváhagyva → Megjelent (és módosítási kérés) jogosultsággal és e-mail-értesítéssel; előzmények; törlés (a cikkek és az ötlet felszabadulnak) | `posztok`, `poszt` oldal, `HourlyTask`, Áttekintés |
| `Monthly\OverviewService` | Áttekintés: hónapok, a hónap számai (előző hónap, 6 havi trend), döntések megoszlása, cikkek forrásonként, teendők szerepkör szerint; csak az aktuális ügyfél adatai | `index.php?p=attekintes` |
| `Monthly\Period` | Feldolgozási időszak: havi `YYMM` vagy heti `YYWww` (ISO-hét) kulcs; tartomány, felirat („2026. 44. hét (okt. 26. – nov. 1.)”), a levél időszaka („2026. október 1–31.”), előző/következő, legutóbbi lezárt, időrendi rendezés | minden, ami időszakkal dolgozik |
| `Monthly\Schedule` | Az ügyfél időzítése (`client_settings`: `utemezes` havi/heti, `utemezes_nap`): esedékesség (az időszak vége utáni N. nap 6:00), feldolgozatlan időszak, a következő futás; mentés „decide” joggal, naplózva | `App::runScheduled` (óránkénti és havi cron), Áttekintés Cikkgyűjtés kártya, `api.php?m=utemezes`, `idoszakfutas` |
| `Web\ReportPage` | A havi riport nyilvános oldala: a titkos kulcsból ügyfél és hónap, a friss adatokkal kitöltött `app/resources/riport-sablon.html`; saját CSP, `no-referrer`; érvénytelen kulcsra 404-es magyarázó oldal | `index.php?p=riport&t=`, `riport.php` |
| `Monthly\MonthReport` | A havi riport adatai a riportsablon szerkezetében (minta: `docs/terv/riport-minta-adat.json`): cikkek (Erősen javasolt, Javasolt, illetve Mehet/LinkedIn döntésű) nappal, javaslattal, döntéssel; előző havi számok; a vezetői összefoglaló bevezetője, fő témája és csoportjai; a hónap posztjai | `Web\ReportPage` |
| `Monthly\ReportLinks` | A havi riport titkos linkje (ügyfelenként és hónaponként egy érvényes, 256 bites kulcs): létrehozás, új link (a régi visszavonva), megnyitás számlálással, küldés e-mailben; műveleti napló | Havi cikkek oldal (Havi riport panel), `api.php?m=riportlink`, `riportkuldes`, `Web\ReportPage`, havi e-mail |
| `Monthly\SummaryShare` | A vezetői összefoglaló nyomtatható nézetének adatai és küldése e-mailben (címzett, másolat, kísérőszöveg; műveleti napló) | `osszefoglalo` oldal, `api.php?m=osszefoglalokuldes` |
| `Monthly\ArticleService` | Havi listák, összefoglaló, döntések (csak az aktuális ügyfél cikkei, feltöltött cikk nem módosul, műveleti napló) | `index.php?p=cikkek`, `api.php?m=dontes` |
| `Google\*`, `Sheets\*` | Szolgáltatásfiókos Sheets-olvasás (`App::sheetsFor(id)`, ügyfelenként) | `ImportService` |

## Adatbázis

**001_alap:** `clients`, `users`, `memberships` (felhasználó × ügyfél × szerepkör), `user_tokens`, `login_attempts`, `audit_log`, `schema_migrations`. Az üzemeltető `users.is_operator = 1`, tagság nélkül minden ügyfélhez hozzáfér. A későbbi ügyféladatok (források, cikkek, posztok, szabályok) `client_id`-vel kapcsolódnak, és csak az `Access` által engedett ügyfélre kérdezhetők le.

**002_ugyfeladatok:** `clients.spreadsheet_id`; `sources`, `keywords`, `articles` (egyedi: ügyfél + egységesített link lenyomata), `posts` (ügyfél + kód), `post_ideas`, `post_rules`, `client_settings`. Mind `client_id`-vel, ügyfél törlésekor kaszkádolva.

**003_havi_futas:** `month_reports` (ügyfél + hónap: összefoglaló sorai, részletek, statisztika, modell); `articles.evaluated_by`.

**004_havi_email:** `month_emails` (ügyfél + hónap: tárgy, szöveg, állapot: jóváhagyásra vár / küldés / elküldve / hiba, generálás, szerkesztés, küldés ideje és címzettjei, hiba). A címzett, a másolat és a stílus a `client_settings` `ugyfel_email`, `ugyfel_cc`, `email_stilus` sora.

**005_feltoltes:** `articles` új mezői: `press_key`, `wp_state` (kint / duplikátum / hiba / zárolt / részben), HU/EN cím és ajánló, `wp_hu_id`, `wp_en_id`, `published_at`, `upload_attempts`, `upload_error` (a már meglévő `uploaded`, `url_hu`, `url_en` mellett).

**006_posztok:** `posts` új mezői: `source_kind` (cikkek / cikk / ötlet), `idea_id`, `model`, `change_request`, `status_at`; `post_ideas.created_by`; `post_events` (a poszt előzményei); `post_jobs` (függő generálási kérések).

**007_poszt_kep:** `posts.image_svg` (a Claude által tervezett, tisztított kép); `post_jobs.ref_hash` (a kijelölt cikkek listája miatt hosszabb hivatkozás). Ügyfélbeállítások: `modell_linkedin`, `linkedin_nev`, `linkedin_kovetok` (az előnézet fejlécéhez).

**008_cikk_torles:** `deleted_articles` (a listából törölt cikk teljes sora JSON-ban, ugyanazzal az azonosítóval visszaállítható; ki és mikor törölte).

**009_osszefoglalo_tagolt:** `month_reports.sections` (a vezetői összefoglaló csoportjai pontokkal, JSON; a `details` a bevezető), `month_reports.updated_at` (újragenerálás ideje).

**010_poszt_utasitas:** `posts.instr_text`, `posts.instr_image`, `post_jobs.instr_text`, `post_jobs.instr_image` (a felhasználó utasítása a poszt szövegéhez és képéhez).

**011_forras_javaslat:** `source_suggestions` (ügyfél + egységesített cím lenyomata egyedi; név, típus, témák, indoklás, próbagyűjtés eredménye és mintacímek, állapot: javasolt / felveve / elvetve, ki és mikor döntött). Ügyfélbeállítás: `uj_forras_db`.

## Felület

`app/views/layout.php` (app shell a v2 design szerint: sötétzöld oldalsáv számlálókkal, felső sáv ügyfélváltóval, globális keresővel, téma- és sűrűségkapcsolóval, profilmenüvel), `app/views/auth/*` (belépés nélküli oldalak), `app/views/pages/*`; `assets/app.css`, `assets/app.js` generált fájlok (forrás és építés: `tools/felulet/`, leírás: `tools/felulet/README.md`). Az `app.css` két rétegből áll: alul `@layer legacy` az Auris admin sablon v1.8.0 és a projekt régi stílusai (`app-extra.css`), fölötte rétegen kívül a v2 design (`tools/felulet/app-v2.css`: a Figma Make „Adminfelület vizuális megújítása” `src/index.css`-e, Tailwind nélkül, és az „X. XPERION” kiegészítések), így a v2 szabályok mindig nyernek. A téma (`data-theme`: light/dark) és a sűrűség (`data-density`) a gyökérelemen; a fejléc inline szkriptje villanás nélkül állítja be. Komponenskatalógus: `docs/terv/komponens-katalogus.html` (újragenerálás: `tools/katalogus/`).

## Tárhely és védelem

- `storage/` (futáskor jön létre, saját `.htaccess`-szel): futásnapló, zár, Google-token, a felületen feltöltött szolgáltatásfiók-kulcs (`google-service-account.json`, 0600; elsőbbséget élvez a `config.php` beállításával szemben).
- `kepek/` (nyilvános, saját `.htaccess`: csak `<40 hex>.jpg` érhető el): a WordPress-importhoz átalakított kiemelt képek; a repóba nem kerülnek.
- `.htaccess`: a `config*.php`, `*.json`, `*.md` stb. kívülről nem elérhető; az `app/`, `docs/`, `tests/` mappa tiltott.

**012_havi_riport:** `report_links` (ügyfél + hónap + titkos kulcs, létrehozó, visszavonás ideje, megnyitások száma és utolsó ideje); `month_reports.topic` (a hónap fő témája néhány szóban, a vezetői összefoglaló készítésekor).

**013_idoszak:** a `month` oszlopok (`articles`, `posts`, `month_reports`, `month_emails`, `deleted_articles`, `report_links`) `VARCHAR(7)`: havi `YYMM` vagy heti `YYWww` időszakkulcs. Az időzítés a `client_settings`-ben (`utemezes`, `utemezes_nap`).

**Időzített gyűjtés:** az óránkénti futás elején (és a havi cronnál is) `App::runScheduled` minden Aktív ügyfélnél megnézi, esedékes-e a legutóbbi lezárt időszak; óránként legfeljebb egy ügyfelet dolgoz fel, szárazfuttatásban csak jelzi. A levél ezután is jóváhagyásra vár.

**Automatikus küldés:** `client_settings.auto_kuldes` = `1` esetén `EmailService::generateForClient(..., autoSend: true)` (csak a gyűjtés utáni hívás) a mentés után azonnal elküldi a levelet (`sendRow`, felhasználó nélkül, naplóban „Havi e-mail automatikusan elküldve”), az üzemeltetők „Elküldve:” másolatot kapnak.

**014_levelsablon:** `month_emails.body_html` (a formázott levél; a `body` a sima szöveges változat). A régi, csak szöveges leveleknél a felület és a küldés a szövegből állítja elő (`MailHtml::fromText`).

**Levélsablon:** `client_settings.email_sablon` (tisztított HTML; üresen az `EmailService::DEFAULT_TEMPLATE`) és `email_targy`. `EmailService::fill` tölti ki a helyőrzőket (`PLACEHOLDERS`), `aiBlock` állítja össze a vezetői összefoglalóból az AI-részt. `Mail\MailHtml`: tisztítás (engedett elemek: p, br, strong, em, u, ul, ol, li, a[href http/https/mailto], hr), levélbe illő beágyazott stílusok, sima szöveges változat. Felület: `app/views/pages/_rte.php` (formázó szerkesztő, contenteditable), az Ügyfelek oldal Havi e-mail fülén (sablon) és a Vezérlőpult levélszerkesztésénél.
