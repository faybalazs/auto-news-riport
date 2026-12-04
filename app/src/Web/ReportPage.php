<?php
declare(strict_types=1);

namespace Xperion\Web;

use Xperion\App;
use Xperion\Monthly\MonthReport;

/**
 * A havi riport nyilvános, belépés nélküli oldala (index.php?p=riport&t=<titkos kulcs>; a régi riport.php is ide visz).
 * A kulcs ügyfelet és hónapot azonosít; az oldal minden megnyitáskor a friss adatokból készül.
 * Érvénytelen vagy visszavont („Új link” után régi) kulcsra érthető hibaoldal jön, adat nélkül.
 */
final class ReportPage
{
    public static function render(App $app, string $token): never
    {
        header('Referrer-Policy: no-referrer');
        header('Content-Type: text/html; charset=utf-8');
        try {
            $link = $app->reportLinks()->open($token);
            if ($link === null) {
                usleep(200_000);
                self::fail(404, 'Ez a riportlink nem érvényes', 'Lehet, hogy a linket közben lecserélték egy újra, vagy hiányosan másolták ki. Kérje el az aktuális linket attól, aki küldte.');
            }
            $data = (new MonthReport($app->db(), $app->baseUrl()))->build($link['client_id'], $link['month']);
            $tpl = (string) file_get_contents(XPERION_ROOT . '/app/resources/riport-sablon.html');
        } catch (\Throwable $e) {
            error_log('Xperion riport: ' . $e->getMessage());
            self::fail(500, 'A riport most nem érhető el', 'Hiba történt a riport összeállításakor. Próbálja újra néhány perc múlva.');
        }
        // Az adat a sablon szkriptjébe kerül: a JSON_HEX_* jelzők miatt „</script>” vagy idézőjel nem törheti meg a kódot;
        // a megjelenítéskor a sablon minden szöveget maga escape-el, URL-ként csak http(s) címet fogad el.
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo str_replace('const RAW = __DATA__;', 'const RAW = ' . $json . ';', $tpl);
        exit;
    }

    public static function fail(int $code, string $title, string $msg): never
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo '<!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . htmlspecialchars($title, ENT_QUOTES) . '</title>'
            . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f4ef;color:#192a22;font:16px/1.6 system-ui,sans-serif;padding:24px">'
            . '<main style="max-width:520px"><h1 style="font-size:24px;margin:0 0 8px">' . htmlspecialchars($title, ENT_QUOTES) . '</h1><p style="margin:0;color:#5a6760">' . htmlspecialchars($msg, ENT_QUOTES) . '</p></main></body></html>';
        exit;
    }
}
