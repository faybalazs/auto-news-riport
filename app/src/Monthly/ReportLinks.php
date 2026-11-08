<?php
declare(strict_types=1);

namespace Xperion\Monthly;

use Xperion\Auth\Access;
use Xperion\Auth\AuditLog;
use Xperion\Db\Database;
use Xperion\Mail\Mailer;
use Xperion\Mail\Message;
use Xperion\Mail\TextToHtml;
use Xperion\Web\View;

/**
 * A havi riport titkos linkje: ügyfelenként és hónaponként egy érvényes, kitalálhatatlan link (256 bites véletlen kulcs).
 * Belépés nélkül nyílik (index.php?p=riport&t=…), és tovább lehet küldeni; „Új link” után a régi azonnal megszűnik.
 * Megnyitni mindenki tudja, aki az ügyfelet látja; új linket kérni és e-mailben küldeni a „decide” jog kell (ügyfél-adminisztrátor, üzemeltető).
 */
final class ReportLinks
{
    public function __construct(private Database $db, private AuditLog $audit, private Mailer $mailer, private string $baseUrl)
    {
    }

    /** A hónap érvényes linkje; ha még nincs, létrehozza. @return array{month:string, token:string, url:string, created_at:string, open_count:int, last_opened_at:string} */
    public function ensure(int $clientId, string $month, ?int $userId = null): array
    {
        self::checkMonth($month);
        $row = $this->active($clientId, $month);
        if ($row === null) {
            $this->db->insert('report_links', ['client_id' => $clientId, 'month' => $month, 'token' => self::newToken(), 'created_at' => Database::now(), 'created_by' => $userId]);
            $row = $this->active($clientId, $month) ?? throw new \RuntimeException('A riport linkje nem jött létre.');
        }
        return $this->shape($row);
    }

    /** A belépett felhasználó ügyfelének linkje a hónaphoz. */
    public function forAccess(Access $a, string $month): array
    {
        $cid = $a->clientId() ?? throw new \InvalidArgumentException('Nincs kiválasztott ügyfél.');
        return $this->ensure($cid, $month, $a->userId());
    }

    /** Új link: a régi azonnal érvénytelen lesz. */
    public function renew(Access $a, string $month): array
    {
        $a->require('decide');
        $cid = $a->clientId() ?? throw new \InvalidArgumentException('Nincs kiválasztott ügyfél.');
        self::checkMonth($month);
        $this->db->run('UPDATE report_links SET revoked_at = ? WHERE client_id = ? AND month = ? AND revoked_at IS NULL', [Database::now(), $cid, $month]);
        $link = $this->ensure($cid, $month, $a->userId());
        $this->audit->add($cid, $a->userId(), 'Havi riport: új link', $month . ' (a korábbi link megszűnt)');
        return $link;
    }

    /**
     * A titkos link feloldása megnyitáskor (index.php?p=riport&t=…). Érvénytelen, visszavont vagy rossz alakú kulcsra null.
     *
     * @return array{client_id:int, month:string}|null
     */
    public function open(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        $row = $this->db->one('SELECT id, client_id, month FROM report_links WHERE token = ? AND revoked_at IS NULL', [$token]);
        if ($row === null) {
            return null;
        }
        $this->db->run('UPDATE report_links SET open_count = open_count + 1, last_opened_at = ? WHERE id = ?', [Database::now(), $row['id']]);
        return ['client_id' => (int) $row['client_id'], 'month' => (string) $row['month']];
    }

    /**
     * Küldés e-mailben tetszőleges címzettnek: kísérőszöveg + a riport linkje + a vezetői összefoglaló bevezetője.
     *
     * @return list<string> a címzettek
     */
    public function send(Access $a, string $month, string $to, string $cc, string $note): array
    {
        $a->require('decide');
        if (!$this->mailer->configured()) {
            throw new \InvalidArgumentException('Az e-mail-küldés nincs beállítva (config.php: smtp). Szóljon az üzemeltetőnek.');
        }
        $toList = Message::parseList($to);
        $ccList = Message::parseList($cc);
        if (!$toList) {
            throw new \InvalidArgumentException('Adjon meg legalább egy címzettet (több cím vesszővel elválasztva).');
        }
        foreach ([...$toList, ...$ccList] as $addr) {
            if (!Message::validAddress($addr)) {
                throw new \InvalidArgumentException('Érvénytelen e-mail-cím: ' . $addr);
            }
        }
        $client = $a->client() ?? throw new \InvalidArgumentException('Nincs kiválasztott ügyfél.');
        $link = $this->forAccess($a, $month);
        if ($link['url'] === '') {
            throw new \InvalidArgumentException('Az alkalmazás webcíme nem ismert (config.php: app_url), ezért a linket nem lehet elküldeni.');
        }
        $label = self::label($month);
        $lead = trim((string) $this->db->value('SELECT details FROM month_reports WHERE client_id = ? AND month = ?', [$client['id'], $month]));
        $note = trim(mb_substr($note, 0, 4000));
        $body = ($note !== '' ? $note . "\n\n" : '')
            . "A(z) {$client['name']} {$label}i sajtófigyelésének interaktív riportja:\n{$link['url']}\n\n"
            . ($lead !== '' ? $lead . "\n\n" : '')
            . "A link belépés nélkül nyílik, és mindig a friss adatokat mutatja.\n";
        $subject = "Havi riport – {$client['name']}, {$label}";
        $this->mailer->send(new Message($toList, $subject, $body, TextToHtml::convert($body), $ccList));
        $this->audit->add((int) $client['id'], $a->userId(), 'Havi riport elküldve', $month . ' → ' . implode(', ', [...$toList, ...$ccList]));
        return [...$toList, ...$ccList];
    }

    /** @return array<string,mixed>|null */
    private function active(int $clientId, string $month): ?array
    {
        return $this->db->one('SELECT month, token, created_at, open_count, last_opened_at FROM report_links WHERE client_id = ? AND month = ? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1', [$clientId, $month]);
    }

    private function shape(array $row): array
    {
        return [
            'month' => (string) $row['month'],
            'token' => (string) $row['token'],
            'url' => $this->baseUrl !== '' ? $this->baseUrl . 'index.php?p=riport&t=' . $row['token'] : '',
            'created_at' => (string) $row['created_at'],
            'open_count' => (int) $row['open_count'],
            'last_opened_at' => (string) ($row['last_opened_at'] ?? ''),
        ];
    }

    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function checkMonth(string $month): void
    {
        if (!preg_match('/^\d{2}(0[1-9]|1[0-2])$/', $month)) {
            throw new \InvalidArgumentException('Érvénytelen hónap.');
        }
    }

    /** „2026. október” */
    public static function label(string $month): string
    {
        return View::monthHu(new \DateTimeImmutable(sprintf('20%s-%s-01', substr($month, 0, 2), substr($month, 2, 2))));
    }
}
