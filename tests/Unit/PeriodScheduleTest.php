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
use Xperion\Monthly\Period;
use Xperion\Monthly\Schedule;
use Xperion\Tests\DbTestCase;

final class PeriodScheduleTest extends DbTestCase
{
    private int $op;
    private int $admin;
    private int $content;
    private int $x;
    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $audit = new AuditLog($this->db);
        $users = new UserAdmin($this->db, new TokenService($this->db), $audit);
        $this->op = $users->createFirstOperator('Balázs', 'b@pelda.hu', 'eleg-hosszu-jelszo');
        $this->x = (new ClientAdmin($this->db, $audit))->create(Access::forUser($this->db, $this->op, null), 'Xperion', 'xperion.hu');
        foreach (['ugyfeladmin' => 'admin', 'tartalom' => 'content'] as $role => $prop) {
            $inv = $users->invite(Access::forUser($this->db, $this->op, $this->x), $role, $role . '@x.hu', $this->x, $role);
            $users->setPasswordWithToken((string) $inv['token'], TokenService::INVITE, 'jelszo-' . $role . '-11');
            $this->{$prop} = (int) $inv['user_id'];
        }
        $this->schedule = new Schedule($this->db, $audit);
    }

    private function as(int $user): Access
    {
        return Access::forUser($this->db, $user, $this->x);
    }

    public function testPeriodKeysLabelsAndRanges(): void
    {
        self::assertTrue(Period::valid('2610'));
        self::assertTrue(Period::valid('26W44'));
        self::assertTrue(Period::valid('26W53'), '2026-ban 53 ISO-hét van');
        self::assertFalse(Period::valid('25W53'));
        self::assertFalse(Period::valid('2613'));
        self::assertFalse(Period::valid('26W00'));
        self::assertSame(['2026-10-26', '2026-11-01'], Period::range('26W44'));
        self::assertSame('2026. 44. hét (okt. 26. – nov. 1.)', Period::label('26W44'));
        self::assertSame('2026. október 26. – november 1.', Period::span('26W44'));
        self::assertSame('2026. október 1–31.', Period::span('2610'));
        self::assertSame('2025. december 29. – 2026. január 4.', Period::span('26W01'));
        self::assertSame('25W52', Period::previous('26W01'));
        self::assertSame(['2611', '26W44', '2610'], Period::sortDesc(['2610', '2611', '26W44']), 'havi és heti kulcs időrendben');
        $now = new \DateTimeImmutable('2026-12-01 10:00');
        self::assertSame('2611', Period::lastClosed($now, 'havi'));
        self::assertSame('26W48', Period::lastClosed($now, 'heti'));
    }

    public function testScheduleSaveRequiresDecideAndValidates(): void
    {
        self::assertSame(['type' => 'havi', 'day' => 1], $this->schedule->get($this->x), 'alapértelmezés: havonta, 1-jén');
        try {
            $this->schedule->save($this->as($this->content), 'heti', 1);
            self::fail('tartalomkezelő nem állíthat időzítést');
        } catch (AccessDenied) {
        }
        self::assertSame(['type' => 'heti', 'day' => 3], $this->schedule->save($this->as($this->admin), 'heti', 3), 'az ügyfél-adminisztrátor állíthatja');
        self::assertSame(['type' => 'heti', 'day' => 3], $this->schedule->get($this->x));
        self::assertSame('Hetente, szerdánként 6:00-kor, az előző hétről', Schedule::text('heti', 3));
        self::assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'Időzítés módosítva'"));
        $this->expectException(\InvalidArgumentException::class);
        $this->schedule->save($this->as($this->op), 'havi', 29);
    }

    public function testDueMonthlyAndWeekly(): void
    {
        // havonta, 1-jén 6:00-kor az előző hónap
        self::assertNull($this->schedule->due($this->x, new \DateTimeImmutable('2026-12-01 05:59')), 'még nem esedékes');
        self::assertSame('2611', $this->schedule->due($this->x, new \DateTimeImmutable('2026-12-01 06:00')));
        self::assertSame('2611', $this->schedule->pending($this->x, new \DateTimeImmutable('2026-12-01 05:00')), 'kézzel már lekérhető');
        $u = 'https://a.test/1';
        $this->db->insert('articles', ['client_id' => $this->x, 'month' => '2611', 'url' => $u, 'url_hash' => Url::hash($u), 'created_at' => Database::now(), 'updated_at' => Database::now()]);
        self::assertNull($this->schedule->due($this->x, new \DateTimeImmutable('2026-12-01 07:00')), 'feldolgozott időszak nem fut újra');
        $d = $this->schedule->describe($this->x, new \DateTimeImmutable('2026-12-01 07:00'));
        self::assertSame(['2611', null, '2027. 01. 01. (péntek) 6:00'], [$d['last'], $d['pending'], $d['next_hu']]);

        // hetente, kedden: hétfőn még nem, kedden 6:00-tól az előző hét (nov. 30. – dec. 6. → 26W49)
        $this->schedule->save(Access::forUser($this->db, $this->op, $this->x), 'heti', 2);
        self::assertNull($this->schedule->due($this->x, new \DateTimeImmutable('2026-12-07 10:00')));
        self::assertSame('26W49', $this->schedule->due($this->x, new \DateTimeImmutable('2026-12-08 06:00')));
        self::assertSame('2026-12-08 06:00', Schedule::runAt('26W49', 'heti', 2)->format('Y-m-d H:i'));
    }
}
