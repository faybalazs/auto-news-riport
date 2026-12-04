<?php
declare(strict_types=1);

namespace Xperion\Tests\Unit;

use Xperion\Auth\Access;
use Xperion\Auth\AccessDenied;
use Xperion\Auth\AuditLog;
use Xperion\Auth\ClientAdmin;
use Xperion\Auth\TokenService;
use Xperion\Auth\UserAdmin;
use Xperion\Db\Database;
use Xperion\Import\Url;
use Xperion\Monthly\MonthReport;
use Xperion\Monthly\ReportLinks;
use Xperion\Tests\DbTestCase;
use Xperion\Tests\FakeMailer;

final class MonthReportTest extends DbTestCase
{
    private int $op;
    private int $reader;
    private int $x;
    private int $m;
    private FakeMailer $mailer;
    private ReportLinks $links;

    protected function setUp(): void
    {
        parent::setUp();
        $audit = new AuditLog($this->db);
        $users = new UserAdmin($this->db, new TokenService($this->db), $audit);
        $this->op = $users->createFirstOperator('Balázs', 'b@pelda.hu', 'eleg-hosszu-jelszo');
        $clients = new ClientAdmin($this->db, $audit);
        $this->x = $clients->create(Access::forUser($this->db, $this->op, null), 'Xperion', 'xperion.hu');
        $this->m = $clients->create(Access::forUser($this->db, $this->op, null), 'Másik', 'masik.hu');
        $inv = $users->invite(Access::forUser($this->db, $this->op, $this->x), 'Olvasó Olga', 'olga@x.hu', $this->x, 'olvaso');
        $users->setPasswordWithToken((string) $inv['token'], TokenService::INVITE, 'jelszo-olvaso-11');
        $this->reader = (int) $inv['user_id'];

        $now = Database::now();
        $art = function (int $cid, string $month, string $src, ?string $date, string $title, string $rec, string $dec) use ($now): void {
            $u = 'https://' . strtolower(str_replace(' ', '', $src)) . '.test/' . md5($title . $month);
            $this->db->insert('articles', ['client_id' => $cid, 'month' => $month, 'source_name' => $src, 'published_on' => $date, 'title' => $title, 'description' => 'Leírás: ' . $title,
                'url' => $u, 'url_hash' => Url::hash($u), 'recommendation' => $rec, 'decision' => $dec, 'created_at' => '2026-10-31 08:00:00', 'updated_at' => $now]);
        };
        $art($this->x, '2610', 'Vemco', '2026-10-02', 'How a bank cut wait times', 'Erősen javasolt', '');
        $art($this->x, '2610', 'Qmatic', '2026-10-03', 'Q-Store adds AI analytics', 'Erősen javasolt', 'mehet');
        $art($this->x, '2610', 'invidis', '2026-10-05', 'DOOH screens and queuing', 'Javasolt', 'linkedin');
        $art($this->x, '2610', 'IDC', '2026-10-20', 'Display market outlook', 'Javasolt', 'nemkell');
        $art($this->x, '2610', 'Spam', '2026-10-21', 'Kimaradó cikk', 'Nem javasolt', '');
        $art($this->x, '2610', 'Régi', '2026-09-28', 'Hónapon kívüli dátum', 'Nem javasolt', 'mehet');
        $art($this->x, '2610', 'Dátum nélkül', null, 'Nincs dátuma', 'Javasolt', '');
        $art($this->x, '2609', 'Vemco', '2026-09-10', 'Előző havi', 'Erősen javasolt', 'mehet');
        $art($this->x, '2609', 'Qmatic', '2026-09-11', 'Előző havi kettő', 'Javasolt', '');
        $art($this->m, '2610', 'Más ügyfél', '2026-10-04', 'Nem látszhat', 'Erősen javasolt', '');
        $this->db->insert('month_reports', ['client_id' => $this->x, 'month' => '2610', 'summary_rows' => '[]', 'details' => 'Októberben a várakozás mérése volt a fő téma.', 'topic' => 'várakozásmérés, önkiszolgálás',
            'sections' => json_encode([['title' => 'Tények, számok', 'points' => ['A Deloitte szerint a vásárlók 38%-a online kezd.', 'Nincs benne szám.']], ['title' => 'Újdonságok', 'points' => ['A Qmatic új szolgáltatást vezetett be.']]], JSON_UNESCAPED_UNICODE),
            'stats' => '{}', 'model' => 'm', 'created_at' => $now]);
        foreach ([['LI-2610-01', 'ugyfelnel', 'Havi válogatás'], ['LI-2610-02', 'jovahagyva', 'Kijelzők a sorkezelésben']] as [$code, $st, $topic]) {
            $this->db->insert('posts', ['client_id' => $this->x, 'code' => $code, 'month' => '2610', 'status' => $st, 'topic' => $topic, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->mailer = new FakeMailer();
        $this->links = new ReportLinks($this->db, $audit, $this->mailer, 'https://app.test/');
    }

    private function as(int $user): Access
    {
        return Access::forUser($this->db, $user, $this->x);
    }

    public function testBuildMapsMonthDataForTheTemplate(): void
    {
        $d = (new MonthReport($this->db, 'https://app.test/'))->build($this->x, '2610');
        self::assertSame('Xperion', $d['ugyfel']);
        self::assertSame(['2026. október', 'október', 'okt.', 2026, 10, 'szeptember'], [$d['honap'], $d['honapNev'], $d['honapRov'], $d['ev'], $d['ho'], $d['elozo']]);
        self::assertSame('https://app.test/index.php?p=cikkek&honap=2610', $d['appUrl']);
        self::assertSame('várakozásmérés, önkiszolgálás', $d['foTema']);
        self::assertSame('Októberben a várakozás mérése volt a fő téma.', $d['osszegzes']);

        $titles = array_column($d['cikkek'], 'cim');
        self::assertNotContains('Kimaradó cikk', $titles, 'a Nem javasolt, döntés nélküli cikk kimarad');
        self::assertContains('Hónapon kívüli dátum', $titles, 'Mehet döntéssel a Nem javasolt is benne van');
        self::assertNotContains('Nem látszhat', $titles, 'más ügyfél cikke soha');
        self::assertSame(['cikk' => 6, 'cikkElozo' => 2, 'eros' => 2, 'erosElozo' => 1, 'mehet' => 2, 'mehetElozo' => 1, 'li' => 1, 'liElozo' => 0], $d['kpi']);

        $by = array_column($d['cikkek'], null, 'cim');
        self::assertSame(['nap' => 2, 'forras' => 'Vemco', 'javaslat' => 'eros', 'dontes' => 'nincs'], array_intersect_key($by['How a bank cut wait times'], array_flip(['nap', 'forras', 'javaslat', 'dontes'])));
        self::assertSame(['li', 'jav'], [$by['DOOH screens and queuing']['dontes'], $by['DOOH screens and queuing']['javaslat']]);
        self::assertSame('nemkell', $by['Display market outlook']['dontes']);
        self::assertSame(1, $by['Hónapon kívüli dátum']['nap'], 'a hónap előtti dátum az 1. napra kerül');
        self::assertSame(31, $by['Nincs dátuma']['nap'], 'dátum nélkül a felvétel napja (okt. 31.)');

        self::assertSame([['38%', 'A Deloitte szerint a vásárlók 38%-a online kezd.'], ['', 'Nincs benne szám.']], $d['tenyek']);
        self::assertSame(['A Qmatic új szolgáltatást vezetett be.'], $d['ujdonsag']);
        self::assertSame([], $d['trend']);
        self::assertSame([['kod' => 'LI-2610-01', 'cim' => 'Havi válogatás', 'allapot' => 'Jóváhagyásra vár'], ['kod' => 'LI-2610-02', 'cim' => 'Kijelzők a sorkezelésben', 'allapot' => 'Jóváhagyva']], $d['posztok']);

        $empty = (new MonthReport($this->db, ''))->build($this->m, '2609');
        self::assertSame('', $empty['appUrl']);
        self::assertSame(0, $empty['kpi']['cikk']);
        self::assertStringContainsString('nem jelent meg cikk', $empty['osszegzes']);
    }

    public function testFigureExtraction(): void
    {
        self::assertSame('−38%', MonthReport::figure('A várakozás −38%-kal csökkent.'));
        self::assertSame('12,5%', MonthReport::figure('Az arány 12,5 %.'), 'a szóköz kimarad');
        self::assertSame('10%', MonthReport::figure('5-10% közötti növekedés'), 'a kötőjeles tartomány nem negatív szám');
        self::assertSame('', MonthReport::figure('2026-ban 3 új termék.'));
    }

    public function testLinkLifecycleAndClientIsolation(): void
    {
        $l1 = $this->links->forAccess($this->as($this->reader), '2610');
        self::assertMatchesRegularExpression('#^https://app\.test/index\.php\?p=riport&t=[A-Za-z0-9_-]{43}$#', $l1['url']);
        self::assertSame($l1['token'], $this->links->forAccess($this->as($this->op), '2610')['token'], 'hónaponként egy link');
        self::assertNotSame($l1['token'], $this->links->ensure($this->m, '2610')['token'], 'ügyfelenként külön link');

        self::assertSame(['client_id' => $this->x, 'month' => '2610'], $this->links->open($l1['token']));
        self::assertSame(1, $this->links->forAccess($this->as($this->op), '2610')['open_count']);
        self::assertNull($this->links->open('rossz'));
        self::assertNull($this->links->open(str_repeat('A', 43)));

        try {
            $this->links->renew($this->as($this->reader), '2610');
            self::fail('olvasó nem kérhet új linket');
        } catch (AccessDenied) {
        }
        $l2 = $this->links->renew($this->as($this->op), '2610');
        self::assertNotSame($l1['token'], $l2['token']);
        self::assertNull($this->links->open($l1['token']), 'a régi link az új után megszűnik');
        self::assertSame('2610', $this->links->open($l2['token'])['month']);
        self::assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'Havi riport: új link'"));

        $this->expectException(\InvalidArgumentException::class);
        $this->links->ensure($this->x, '2613');
    }

    public function testSendByEmail(): void
    {
        try {
            $this->links->send($this->as($this->reader), '2610', 'vezeto@ceg.hu', '', '');
            self::fail('olvasó nem küldhet');
        } catch (AccessDenied) {
        }
        $to = $this->links->send($this->as($this->op), '2610', 'vezeto@ceg.hu, masik@ceg.hu', 'cc@ceg.hu', 'Kedves Kollégák!');
        self::assertSame(['vezeto@ceg.hu', 'masik@ceg.hu', 'cc@ceg.hu'], $to);
        $msg = $this->mailer->sent[0];
        self::assertSame('Havi riport – Xperion, 2026. október', $msg->subject);
        self::assertStringStartsWith('Kedves Kollégák!', $msg->text);
        self::assertStringContainsString($this->links->forAccess($this->as($this->op), '2610')['url'], $msg->text);
        self::assertStringContainsString('Októberben a várakozás mérése', $msg->text);
        self::assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'Havi riport elküldve'"));

        $this->expectException(\InvalidArgumentException::class);
        $this->links->send($this->as($this->op), '2610', 'nem-cim', '', '');
    }

    public function testWeeklyReportData(): void
    {
        $now = Database::now();
        foreach ([['2026-11-23', 'Hétfői cikk', 'mehet'], ['2026-11-29', 'Vasárnapi cikk', ''], ['2026-11-25', 'Szerdai cikk', 'linkedin']] as $i => [$date, $t, $dec]) {
            $u = 'https://w.test/' . $i;
            $this->db->insert('articles', ['client_id' => $this->x, 'month' => '26W48', 'source_name' => 'Vemco', 'published_on' => $date, 'title' => $t, 'url' => $u, 'url_hash' => Url::hash($u),
                'recommendation' => 'Javasolt', 'decision' => $dec, 'created_at' => $now, 'updated_at' => $now]);
        }
        $u = 'https://w.test/prev';
        $this->db->insert('articles', ['client_id' => $this->x, 'month' => '26W47', 'source_name' => 'Qmatic', 'published_on' => '2026-11-18', 'title' => 'Előző heti', 'url' => $u, 'url_hash' => Url::hash($u),
            'recommendation' => 'Erősen javasolt', 'decision' => '', 'created_at' => $now, 'updated_at' => $now]);
        $d = (new MonthReport($this->db, 'https://app.test/'))->build($this->x, '26W48');
        self::assertSame(['het', 'A 48. hét', '48. heti', 'az előző héten', 'Előző hét'], [$d['tipus'], $d['cim'], $d['jelzo'], $d['elozoBen'], $d['elozoCim']]);
        self::assertSame('2026. 48. hét (nov. 23. – 29.)', $d['honap']);
        self::assertCount(7, $d['napok']);
        self::assertSame(['n' => 23, 'wd' => 1, 'rov' => 'nov. 23.'], $d['napok'][0]);
        self::assertSame(['n' => 29, 'wd' => 0, 'rov' => 'nov. 29.'], $d['napok'][6]);
        self::assertSame([1, 3, 7], array_column($d['cikkek'], 'nap'), 'a nap a hét hányadik napja');
        self::assertSame(['cikk' => 3, 'cikkElozo' => 1, 'eros' => 0, 'erosElozo' => 1, 'mehet' => 1, 'mehetElozo' => 0, 'li' => 1, 'liElozo' => 0], $d['kpi']);
        $m = (new MonthReport($this->db, ''))->build($this->x, '2610');
        self::assertSame(['honap', 'Október', 'októberi', 'szeptemberben'], [$m['tipus'], $m['cim'], $m['jelzo'], $m['elozoBen']]);
        self::assertCount(31, $m['napok']);
    }
}
