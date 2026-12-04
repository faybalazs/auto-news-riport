<?php
declare(strict_types=1);

namespace Xperion\Monthly;

use Xperion\Collect\CollectService;
use Xperion\Db\Database;

/**
 * A havi riport (interaktív riportoldal) adatai, mindig a friss adatbázis-állapotból.
 * A szerkezet a riportsablon (`app/resources/riport-sablon.html`) `__DATA__` helyére kerül; minta: docs/terv/riport-minta-adat.json.
 *
 * A riportban a hónap figyelt cikkei szerepelnek: az „Erősen javasolt” és a „Javasolt” cikkek, valamint minden cikk,
 * amelyről Mehet vagy LinkedIn-poszt döntés született. A „Nem javasolt” cikkek (a Havi cikkek lista zajának nagy része) kimaradnak.
 */
final class MonthReport
{
    public const MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    public const MONTHS_SHORT = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    private const POST_STATUS = ['tervezet' => 'Tervezet', 'ugyfelnel' => 'Jóváhagyásra vár', 'jovahagyva' => 'Jóváhagyva', 'megjelent' => 'Megjelent'];

    public function __construct(private Database $db, private string $baseUrl)
    {
    }

    /** @return array<string,mixed> */
    public function build(int $clientId, string $month): array
    {
        [$from, $to] = Period::range($month);
        $first = new \DateTimeImmutable($from);
        $prevKey = Period::previous($month);
        $week = Period::isWeek($month);
        $client = (string) $this->db->value('SELECT name FROM clients WHERE id = ?', [$clientId]);
        $ho = (int) $first->format('n');
        $days = (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1;

        $articles = $this->articles($clientId, $month);
        $prev = $this->articles($clientId, $prevKey);
        $count = static fn (array $list, callable $f): int => count(array_filter($list, $f));
        $isStrong = static fn (array $r): bool => $r['recommendation'] === 'Erősen javasolt';
        $isGo = static fn (array $r): bool => $r['decision'] === 'mehet';
        $isLi = static fn (array $r): bool => $r['decision'] === 'linkedin';

        $report = $this->db->one('SELECT details, topic, sections FROM month_reports WHERE client_id = ? AND month = ?', [$clientId, $month]);
        $sections = [];
        foreach (Summarizer::cleanSections(json_decode((string) ($report['sections'] ?? ''), true)) as $s) {
            $sections[$s['title']] = $s['points'];
        }

        $posts = array_map(static fn (array $p): array => [
            'kod' => (string) $p['code'],
            'cim' => (string) $p['topic'] !== '' ? (string) $p['topic'] : (string) $p['opening'],
            'allapot' => self::POST_STATUS[(string) $p['status']] ?? (string) $p['status'],
        ], $this->db->all('SELECT code, topic, opening, status FROM posts WHERE client_id = ? AND month = ? ORDER BY code', [$clientId, $month]));

        return [
            'ugyfel' => $client,
            'honap' => Period::label($month),
            'tipus' => $week ? 'het' : 'honap',
            // a sablon feliratai: cím („Október” / „A 44. hét”), jelző, előző időszak
            'cim' => $week ? 'A ' . (int) substr($month, 3, 2) . '. hét' : mb_convert_case(self::MONTHS[$ho - 1], MB_CASE_TITLE),
            'jelzo' => $week ? (int) substr($month, 3, 2) . '. heti' : self::MONTHS[$ho - 1] . 'i',
            'aktCim' => $week ? (int) substr($month, 3, 2) . '. hét' : mb_convert_case(self::MONTHS[$ho - 1], MB_CASE_TITLE),
            'elozoBen' => $week ? 'az előző héten' : self::MONTHS[(int) $first->modify('-1 month')->format('n') - 1] . 'ben',
            'elozoCim' => $week ? 'Előző hét' : mb_convert_case(self::MONTHS[(int) $first->modify('-1 month')->format('n') - 1], MB_CASE_TITLE),
            'napok' => self::days($from, $days),
            'honapNev' => self::MONTHS[$ho - 1],
            'honapRov' => self::MONTHS_SHORT[$ho - 1],
            'ev' => (int) $first->format('Y'),
            'ho' => $ho,
            'elozo' => self::MONTHS[(int) $first->modify('-1 month')->format('n') - 1],
            'appUrl' => $this->baseUrl !== '' ? $this->baseUrl . 'index.php?p=cikkek&honap=' . $month : '',
            'foTema' => trim((string) ($report['topic'] ?? '')),
            'osszegzes' => trim((string) ($report['details'] ?? '')) !== '' ? trim((string) $report['details'])
                : ($articles ? 'A vezetői összefoglaló ehhez az időszakhoz még nem készült el.' : ($week ? 'Ezen a héten' : 'Ebben a hónapban') . ' a figyelt forrásokon nem jelent meg cikk.'),
            'kpi' => [
                'cikk' => count($articles), 'cikkElozo' => count($prev),
                'eros' => $count($articles, $isStrong), 'erosElozo' => $count($prev, $isStrong),
                'mehet' => $count($articles, $isGo), 'mehetElozo' => $count($prev, $isGo),
                'li' => $count($articles, $isLi), 'liElozo' => $count($prev, $isLi),
            ],
            'cikkek' => array_map(static fn (array $r): array => [
                'nap' => self::day($r, $from, $to, $days),
                'forras' => (string) $r['source_name'] !== '' ? (string) $r['source_name'] : (string) (parse_url((string) $r['url'], PHP_URL_HOST) ?: 'Ismeretlen forrás'),
                'cim' => (string) $r['title'],
                'leiras' => (string) ($r['description'] ?? ''),
                'javaslat' => $r['recommendation'] === 'Erősen javasolt' ? 'eros' : 'jav',
                'dontes' => ['mehet' => 'mehet', 'linkedin' => 'li', 'nemkell' => 'nemkell'][(string) $r['decision']] ?? 'nincs',
                'url' => (string) $r['url'],
            ], $articles),
            'ujdonsag' => $sections['Újdonságok'] ?? [],
            'tenyek' => array_map(static fn (string $p): array => [self::figure($p), $p], $sections['Tények, számok'] ?? []),
            'trend' => $sections['Trendek'] ?? [],
            'posztok' => $posts,
        ];
    }

    /** A riportba kerülő cikkek, megjelenés szerint. @return list<array<string,mixed>> */
    private function articles(int $clientId, string $month): array
    {
        return $this->db->all("SELECT source_name, published_on, created_at, title, description, url, recommendation, decision FROM articles
            WHERE client_id = ? AND month = ? AND (recommendation IN ('Erősen javasolt', 'Javasolt') OR decision IN ('mehet', 'linkedin'))
            ORDER BY COALESCE(published_on, DATE(created_at)), id", [$clientId, $month]);
    }

    /** A cikk napja a hónapon belül (az idővonalhoz); a hónapon kívüli vagy hiányzó dátum a hónap széleire kerül. */
    private static function day(array $r, string $from, string $to, int $days): int
    {
        $d = (string) ($r['published_on'] ?? '');
        if ($d === '') {
            $d = substr((string) $r['created_at'], 0, 10);
        }
        if ($d < $from) {
            return 1;
        }
        return $d > $to ? $days : max(1, min($days, (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($d))->days + 1));
    }

    /** Az időszak napjai az idővonalhoz: a hónap napja, a hét napja (0 = vasárnap, mint a JS-ben) és rövid felirat. @return list<array{n:int, wd:int, rov:string}> */
    private static function days(string $from, int $days): array
    {
        $out = [];
        $d = new \DateTimeImmutable($from);
        for ($i = 0; $i < $days; $i++, $d = $d->modify('+1 day')) {
            $out[] = ['n' => (int) $d->format('j'), 'wd' => (int) $d->format('w'), 'rov' => self::MONTHS_SHORT[(int) $d->format('n') - 1] . ' ' . (int) $d->format('j') . '.'];
        }
        return $out;
    }

    /** A tényből kiemelt szám (pl. „38%”), ha van benne százalék; különben üres. */
    public static function figure(string $point): string
    {
        return preg_match('/(?<![\p{L}\p{N}])[−+-]?\d+(?:[.,]\d+)?\s?%/u', $point, $m) ? str_replace([' ', '-'], ['', '−'], $m[0]) : '';
    }
}
