<?php
declare(strict_types=1);

namespace Xperion\Monthly;

/**
 * Feldolgozási időszak (decisions 2026-12-01): havi vagy heti. Az adatbázis `month` oszlopai az időszak kulcsát tárolják:
 * - havi: `YYMM`, pl. 2026. október → `2610` (a régi adatok mind ilyenek);
 * - heti (ISO-hét, hétfőtől vasárnapig): `YYWww`, pl. 2026. 44. hét → `26W44` (az ISO-év két jegye).
 */
final class Period
{
    public const MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    public const MONTHS_SHORT = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    public const TYPES = ['havi' => 'Havonta', 'heti' => 'Hetente'];

    public static function valid(string $key): bool
    {
        return (bool) preg_match('/^\d{2}(0[1-9]|1[0-2])$/', $key) || (bool) preg_match('/^\d{2}W(0[1-9]|[1-4]\d|5[0-3])$/', $key) && self::weekExists($key);
    }

    public static function check(string $key): void
    {
        if (!self::valid($key)) {
            throw new \InvalidArgumentException('Érvénytelen időszak: ' . $key);
        }
    }

    public static function isWeek(string $key): bool
    {
        return isset($key[2]) && $key[2] === 'W';
    }

    /** Az időszak első és utolsó napja. @return array{0:string,1:string} Y-m-d */
    public static function range(string $key): array
    {
        $s = self::start($key);
        $e = self::isWeek($key) ? $s->modify('+6 days') : $s->modify('last day of this month');
        return [$s->format('Y-m-d'), $e->format('Y-m-d')];
    }

    public static function start(string $key): \DateTimeImmutable
    {
        self::check($key);
        if (self::isWeek($key)) {
            return (new \DateTimeImmutable('2000-01-01'))->setISODate(2000 + (int) substr($key, 0, 2), (int) substr($key, 3, 2), 1)->setTime(0, 0);
        }
        return new \DateTimeImmutable(sprintf('20%s-%s-01', substr($key, 0, 2), substr($key, 2, 2)));
    }

    /** Az időszak, amelybe a nap esik. */
    public static function forDate(\DateTimeInterface $d, string $type): string
    {
        return $type === 'heti' ? sprintf('%02dW%s', (int) $d->format('o') % 100, $d->format('W')) : $d->format('ym');
    }

    public static function previous(string $key): string
    {
        $s = self::start($key);
        return self::isWeek($key) ? self::forDate($s->modify('-7 days'), 'heti') : $s->modify('-1 month')->format('ym');
    }

    public static function next(string $key): string
    {
        $s = self::start($key);
        return self::isWeek($key) ? self::forDate($s->modify('+7 days'), 'heti') : $s->modify('+1 month')->format('ym');
    }

    /** A legutóbbi lezárt időszak (az, amelyik a mostani előtti). */
    public static function lastClosed(\DateTimeInterface $now, string $type): string
    {
        return self::previous(self::forDate($now, $type));
    }

    /** Felirat: „2026. október” vagy „2026. 44. hét (okt. 26. – nov. 1.)”. */
    public static function label(string $key): string
    {
        $s = self::start($key);
        if (!self::isWeek($key)) {
            return $s->format('Y') . '. ' . self::MONTHS[(int) $s->format('n') - 1];
        }
        return sprintf('20%s. %d. hét (%s)', substr($key, 0, 2), (int) substr($key, 3, 2), self::shortSpan($key));
    }

    /** Rövid felirat választóba és címbe: „2026. október” / „2026. 44. hét”. */
    public static function shortLabel(string $key): string
    {
        return self::isWeek($key) ? sprintf('20%s. %d. hét', substr($key, 0, 2), (int) substr($key, 3, 2)) : self::label($key);
    }

    /** „okt. 26. – nov. 1.” */
    public static function shortSpan(string $key): string
    {
        [$a, $b] = array_map(static fn ($d) => new \DateTimeImmutable($d), self::range($key));
        $f = static fn (\DateTimeImmutable $d): string => self::MONTHS_SHORT[(int) $d->format('n') - 1] . ' ' . (int) $d->format('j') . '.';
        return $a->format('n') === $b->format('n') ? $f($a) . ' – ' . (int) $b->format('j') . '.' : $f($a) . ' – ' . $f($b);
    }

    /** Az időszak teljes dátumokkal, a levélbe: „2026. október 1–31.”, „2026. október 26. – november 1.”. */
    public static function span(string $key): string
    {
        [$a, $b] = array_map(static fn ($d) => new \DateTimeImmutable($d), self::range($key));
        $m = static fn (\DateTimeImmutable $d): string => self::MONTHS[(int) $d->format('n') - 1];
        if ($a->format('Y-n') === $b->format('Y-n')) {
            return $a->format('Y') . '. ' . $m($a) . ' ' . (int) $a->format('j') . '–' . (int) $b->format('j') . '.';
        }
        if ($a->format('Y') === $b->format('Y')) {
            return $a->format('Y') . '. ' . $m($a) . ' ' . (int) $a->format('j') . '. – ' . $m($b) . ' ' . (int) $b->format('j') . '.';
        }
        return $a->format('Y') . '. ' . $m($a) . ' ' . (int) $a->format('j') . '. – ' . $b->format('Y') . '. ' . $m($b) . ' ' . (int) $b->format('j') . '.';
    }

    /** Időrendi rendezés (a havi és heti kulcsok szövegként nem rendezhetők együtt), legújabb elöl. @param list<string> $keys @return list<string> */
    public static function sortDesc(array $keys): array
    {
        usort($keys, static fn ($a, $b) => self::start($b) <=> self::start($a) ?: strcmp($b, $a));
        return $keys;
    }

    private static function weekExists(string $key): bool
    {
        $y = 2000 + (int) substr($key, 0, 2);
        return (int) substr($key, 3, 2) <= (int) (new \DateTimeImmutable($y . '-12-28'))->format('W');
    }
}
