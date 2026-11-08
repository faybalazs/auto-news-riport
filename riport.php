<?php
declare(strict_types=1);

/**
 * A havi riport nyilvános, belépés nélküli oldala: riport.php?t=<titkos kulcs>.
 * A kulcs ügyfelet és hónapot azonosít; az oldal minden megnyitáskor a friss adatokból készül.
 * Érvénytelen vagy visszavont („Új link” után régi) kulcsra érthető hibaoldal jön, adat nélkül.
 */

use Xperion\Monthly\MonthReport;
use Xperion\Web\Http;

/** @var \Xperion\App $app */
$app = require __DIR__ . '/app/bootstrap.php';
Http::securityHeaders();
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

$fail = static function (int $code, string $title, string $msg): never {
    http_response_code($code);
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES) . '</title>'
        . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f4ef;color:#192a22;font:16px/1.6 system-ui,sans-serif;padding:24px">'
        . '<main style="max-width:520px"><h1 style="font-size:24px;margin:0 0 8px">' . htmlspecialchars($title, ENT_QUOTES) . '</h1><p style="margin:0;color:#5a6760">' . htmlspecialchars($msg, ENT_QUOTES) . '</p></main></body></html>';
    exit;
};

if (!$app->dbConfigured()) {
    $fail(503, 'A riport most nem érhető el', 'Az alkalmazás beállítása nincs kész. Próbálja később.');
}
try {
    $app->migrator()->migrate();
    $link = $app->reportLinks()->open((string) ($_GET['t'] ?? ''));
    if ($link === null) {
        usleep(200_000);
        $fail(404, 'Ez a riportlink nem érvényes', 'Lehet, hogy a linket közben lecserélték egy újra, vagy hiányosan másolták ki. Kérje el az aktuális linket attól, aki küldte.');
    }
    $data = (new MonthReport($app->db(), $app->baseUrl()))->build($link['client_id'], $link['month']);
    $tpl = (string) file_get_contents(__DIR__ . '/app/resources/riport-sablon.html');
} catch (\Throwable $e) {
    error_log('Xperion riport: ' . $e->getMessage());
    $fail(500, 'A riport most nem érhető el', 'Hiba történt a riport összeállításakor. Próbálja újra néhány perc múlva.');
}

// Az adat a sablon szkriptjébe kerül: a JSON_HEX_* jelzők miatt „</script>” vagy idézőjel nem törheti meg a kódot;
// a megjelenítéskor a sablon minden szöveget maga escape-el, URL-ként csak http(s) címet fogad el.
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
echo str_replace('const RAW = __DATA__;', 'const RAW = ' . $json . ';', $tpl);
