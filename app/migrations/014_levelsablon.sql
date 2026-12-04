-- Formázott levél (decisions 2026-12-01): a levél HTML-je a sablonból és a vezetői összefoglalóból készül;
-- a `body` a sima szöveges változat marad (régi levelezőknek, értesítéshez). A régi leveleknél a body_html üres:
-- ilyenkor a felület és a küldés a sima szövegből állítja elő.
ALTER TABLE month_emails ADD COLUMN body_html MEDIUMTEXT NULL AFTER body;
