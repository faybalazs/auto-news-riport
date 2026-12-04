<?php
declare(strict_types=1);

namespace Xperion\Monthly;

use Xperion\Auth\Access;
use Xperion\Auth\AuditLog;
use Xperion\Db\Database;

/**
 * Az ügyfél cikkgyűjtési időzítése (decisions 2026-12-01): havonta vagy hetente, melyik napon.
 * - havonta: a hónap N. napján (1–28) 6:00-kor feldolgozza az előző hónapot;
 * - hetente: a hét N. napján (1 = hétfő … 7 = vasárnap) 6:00-kor feldolgozza az előző hetet.
 * Az időzített futást az óránkénti cron indítja (App::runScheduled); kézzel az Áttekintés oldalról lehet lekérni.
 * Beállítani az ügyfél-adminisztrátor és az üzemeltető tudja („decide” jog).
 */
final class Schedule
{
    public const HOUR = 6;
    public const WEEKDAYS = [1 => 'hétfő', 2 => 'kedd', 3 => 'szerda', 4 => 'csütörtök', 5 => 'péntek', 6 => 'szombat', 7 => 'vasárnap'];

    public function __construct(private Database $db, private AuditLog $audit)
    {
    }

    /** @return array{type:string, day:int} */
    public function get(int $clientId): array
    {
        $s = [];
        foreach ($this->db->all("SELECT name, value FROM client_settings WHERE client_id = ? AND name IN ('utemezes', 'utemezes_nap')", [$clientId]) as $r) {
            $s[$r['name']] = (string) $r['value'];
        }
        $type = ($s['utemezes'] ?? '') === 'heti' ? 'heti' : 'havi';
        $day = (int) ($s['utemezes_nap'] ?? 1);
        return ['type' => $type, 'day' => max(1, min($type === 'heti' ? 7 : 28, $day))];
    }

    /** @return array{type:string, day:int} */
    public function save(Access $a, string $type, int $day): array
    {
        $a->require('decide');
        $cid = $a->clientId() ?? throw new \InvalidArgumentException('Nincs kiválasztott ügyfél.');
        if (!isset(Period::TYPES[$type])) {
            throw new \InvalidArgumentException('Válassza ki, hogy havonta vagy hetente készüljön az összesítés.');
        }
        if ($day < 1 || $day > ($type === 'heti' ? 7 : 28)) {
            throw new \InvalidArgumentException($type === 'heti' ? 'Válassza ki a hét napját.' : 'A hónap napja 1 és 28 között lehet.');
        }
        $now = Database::now();
        foreach (['utemezes' => $type, 'utemezes_nap' => (string) $day] as $k => $v) {
            $this->db->run('INSERT INTO client_settings (client_id, name, value, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)', [$cid, $k, $v, $now]);
        }
        $this->audit->add($cid, $a->userId(), 'Időzítés módosítva', self::text($type, $day));
        return ['type' => $type, 'day' => $day];
    }

    /** A legutóbbi lezárt időszak, ha még nincs feldolgozva (nincs listája és összefoglalója); különben null. */
    public function pending(int $clientId, \DateTimeImmutable $now): ?string
    {
        $key = Period::lastClosed($now, $this->get($clientId)['type']);
        return $this->processed($clientId, $key) ? null : $key;
    }

    /** Esedékes-e most időzített futás; ha igen, melyik időszakra. */
    public function due(int $clientId, \DateTimeImmutable $now): ?string
    {
        $s = $this->get($clientId);
        $key = $this->pending($clientId, $now);
        return $key !== null && $now >= self::runAt($key, $s['type'], $s['day']) ? $key : null;
    }

    /** Mikor fut (futott volna) le egy időszak feldolgozása: az időszak vége utáni N. napon 6:00-kor. */
    public static function runAt(string $key, string $type, int $day): \DateTimeImmutable
    {
        $after = (new \DateTimeImmutable(Period::range($key)[1]))->modify('+1 day'); // a következő hónap 1. napja, illetve hétfő
        return $after->modify('+' . ($day - 1) . ' days')->setTime(self::HOUR, 0);
    }

    /**
     * A felület adatai: időzítés szövegesen, a következő futás, a feldolgozatlan időszak és az utolsó feldolgozott.
     *
     * @return array<string,mixed>
     */
    public function describe(int $clientId, \DateTimeImmutable $now): array
    {
        $s = $this->get($clientId);
        $pending = $this->pending($clientId, $now);
        $next = $pending !== null ? self::runAt($pending, $s['type'], $s['day']) : self::runAt(Period::forDate($now, $s['type']), $s['type'], $s['day']);
        $last = null;
        foreach ($this->db->all('SELECT month FROM month_reports WHERE client_id = ? UNION SELECT DISTINCT month FROM articles WHERE client_id = ?', [$clientId, $clientId]) as $r) {
            $k = (string) $r['month'];
            if (Period::valid($k) && ($last === null || Period::start($k) > Period::start($last))) {
                $last = $k;
            }
        }
        $status = (string) $this->db->value('SELECT status FROM clients WHERE id = ?', [$clientId]);
        return $s + [
            'text' => self::text($s['type'], $s['day']),
            'pending' => $pending,
            'pending_label' => $pending !== null ? Period::label($pending) : '',
            'overdue' => $pending !== null && $now >= $next,
            'next' => $next->format('Y-m-d H:i'),
            'next_hu' => self::when($next),
            'next_period_label' => Period::shortLabel($pending ?? Period::forDate($now, $s['type'])),
            'last' => $last,
            'last_label' => $last !== null ? Period::label($last) : '',
            'active' => $status === 'aktiv',
        ];
    }

    public static function text(string $type, int $day): string
    {
        return $type === 'heti'
            ? 'Hetente, ' . ['', 'hétfőnként', 'keddenként', 'szerdánként', 'csütörtökönként', 'péntekenként', 'szombatonként', 'vasárnaponként'][$day] . ' ' . self::HOUR . ':00-kor, az előző hétről'
            : 'Havonta, a hónap ' . $day . '. napján ' . self::HOUR . ':00-kor, az előző hónapról';
    }

    private function processed(int $clientId, string $key): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM month_reports WHERE client_id = ? AND month = ?', [$clientId, $key])
            || (bool) $this->db->value('SELECT 1 FROM articles WHERE client_id = ? AND month = ? LIMIT 1', [$clientId, $key]);
    }

    private static function when(\DateTimeImmutable $d): string
    {
        return $d->format('Y. m. d.') . ' (' . self::WEEKDAYS[(int) $d->format('N')] . ') ' . $d->format('G:i');
    }
}
