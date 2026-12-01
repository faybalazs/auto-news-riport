-- Heti vagy havi feldolgozási időszak (decisions 2026-12-01). A `month` oszlopok az időszak kulcsát tárolják:
-- havi `YYMM` (pl. 2610), heti `YYWww` (pl. 26W44, ISO-hét). A heti kulcs 5 karakter, ezért az oszlopok szélesebbek lesznek.
-- A meglévő havi adatok változatlanok. Az ügyfél időzítése a client_settings-ben (utemezes, utemezes_nap).

ALTER TABLE articles MODIFY month VARCHAR(7) NOT NULL;
ALTER TABLE posts MODIFY month VARCHAR(7) NOT NULL DEFAULT '';
ALTER TABLE month_reports MODIFY month VARCHAR(7) NOT NULL;
ALTER TABLE month_emails MODIFY month VARCHAR(7) NOT NULL;
ALTER TABLE deleted_articles MODIFY month VARCHAR(7) NOT NULL;
ALTER TABLE report_links MODIFY month VARCHAR(7) NOT NULL;
