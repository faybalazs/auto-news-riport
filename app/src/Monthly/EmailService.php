<?php
declare(strict_types=1);

namespace Xperion\Monthly;

use Xperion\Auth\Access;
use Xperion\Auth\AuditLog;
use Xperion\Claude\ClaudeClient;
use Xperion\Db\Database;
use Xperion\Mail\MailException;
use Xperion\Mail\MailHtml;
use Xperion\Mail\Mailer;
use Xperion\Mail\Message;
use Xperion\Web\View;

/**
 * Havi e-mail az ügyfélnek (product.md 6.1/8–9, 6.4). A levél az ügyfél levélsablonjából készül (formázott HTML,
 * helyőrzőkkel; decisions 2026-12-01); az elválasztóvonal alatti AI-rész a vezetői összefoglalóból (a Claude írta
 * a futáskor), a számokat a program számolja. Csak az üzemeltető kap értesítést; az ügyfélnek a „Jóváhagyom, mehet”
 * után megy ki (vagy automatikus küldésnél azonnal), egyszer. Piszkozat nincs.
 */
final class EmailService
{
    public const STATUS = ['jovahagyasra_var' => 'Jóváhagyásra vár', 'kuldes' => 'Küldés folyamatban', 'elkuldve' => 'Elküldve', 'hiba' => 'Hiba'];

    /** A sablon helyőrzői és jelentésük (a szerkesztő „Helyőrző beszúrása” listája is ebből készül). */
    public const PLACEHOLDERS = [
        '{megszólítás}' => 'az első címzett keresztneve (ha van fiókja), különben „Kollégák”',
        '{ügyfél}' => 'az ügyfél neve',
        '{időszak}' => 'az időszak neve, pl. 2026. november vagy 2026. 48. hét',
        '{dátumok}' => 'az időszak dátumai, pl. 2026. november 1–30.',
        '{cikkek_link}' => 'a Havi cikkek oldal linkje (döntések)',
        '{riport_link}' => 'az interaktív riport titkos linkje',
        '{ai_szöveg}' => 'a vezetői összefoglalóból: fő téma, újdonságok, tények, trendek, erősen javasolt cikkek és a számok',
    ];

    public const DEFAULT_SUBJECT = 'Sajtófigyelés – {időszak}';

    public const DEFAULT_TEMPLATE = '<p>Kedves {megszólítás}!</p>'
        . '<p>Elkészült a sajtófigyelés összesítője: <strong>{ügyfél}, {időszak}</strong>. Kérjük, jelezzék a cikkeknél, hogyan szeretnék felhasználni őket (<strong>Mehet</strong> / <strong>LinkedIn-poszt</strong> / <strong>Nem kell</strong>).</p>'
        . '<p><strong>Időszak:</strong> {dátumok}</p>'
        . '<p><strong>A cikkek és a döntések:</strong> {cikkek_link}</p>'
        . '<p><strong>Interaktív riport</strong> (belépés nélkül megnyitható, továbbküldhető): {riport_link}</p>'
        . '<hr><p>{ai_szöveg}</p><hr>'
        . '<p>Üdvözlettel:<br>az Auris Dynamics csapata</p>'
        . '<p><em>Ez egy automatikus e-mail, kérjük, ne válaszoljon rá.</em></p>';

    public function __construct(
        private Database $db,
        private ClaudeClient $claude,
        private Mailer $mailer,
        private AuditLog $audit,
        private string $baseUrl,
    ) {
    }

    public function mailerReady(): bool
    {
        return $this->mailer->configured();
    }

    /** Ha nincs beállítva, miért nem (a felületre). */
    public function mailerProblem(): string
    {
        if ($this->mailer->configured()) {
            return '';
        }
        return $this->mailer instanceof \Xperion\Mail\SmtpMailer ? implode('; ', $this->mailer->problemList()) : 'nincs beállítva';
    }

    /** @return array{to:string, cc:string, style:string} */
    public function settings(int $clientId): array
    {
        $s = ['ugyfel_email' => '', 'ugyfel_cc' => '', 'email_stilus' => '', 'auto_kuldes' => '', 'email_sablon' => '', 'email_targy' => ''];
        foreach ($this->db->all("SELECT name, value FROM client_settings WHERE client_id = ? AND name IN ('ugyfel_email','ugyfel_cc','email_stilus','auto_kuldes','email_sablon','email_targy')", [$clientId]) as $r) {
            $s[(string) $r['name']] = trim((string) $r['value']);
        }
        return ['to' => $s['ugyfel_email'], 'cc' => $s['ugyfel_cc'], 'style' => $s['email_stilus'], 'auto' => $s['auto_kuldes'] === '1',
            'template' => $s['email_sablon'] !== '' ? $s['email_sablon'] : self::DEFAULT_TEMPLATE, 'subject' => $s['email_targy'] !== '' ? $s['email_targy'] : self::DEFAULT_SUBJECT,
            'template_custom' => $s['email_sablon'] !== ''];
    }

    /** @return array{to:string, cc:string, style:string} */
    public function saveSettings(Access $a, string $to, string $cc, string $style, ?bool $auto = null, ?string $template = null, ?string $subject = null): array
    {
        $a->require('ops');
        $cid = $this->clientOf($a);
        foreach ([...Message::parseList($to), ...Message::parseList($cc)] as $addr) {
            if (!Message::validAddress($addr)) {
                throw new \InvalidArgumentException('Érvénytelen e-mail-cím: ' . $addr);
            }
        }
        $now = Database::now();
        $toList = Message::parseList($to);
        if ($auto === true && !$toList) {
            throw new \InvalidArgumentException('Automatikus küldéshez adja meg a címzettet.');
        }
        $vals = ['ugyfel_email' => implode(', ', $toList), 'ugyfel_cc' => implode(', ', array_diff(Message::parseList($cc), $toList)), 'email_stilus' => mb_substr(trim($style), 0, 3000)];
        if ($auto !== null) {
            $vals['auto_kuldes'] = $auto ? '1' : '0';
        }
        if ($template !== null) {
            // üresen vagy az alapsablonnal azonos szöveggel az alapsablon marad érvényben (így a későbbi javításai is)
            $clean = MailHtml::sanitize($template);
            if (mb_strlen($clean) > 20000) {
                throw new \InvalidArgumentException('A levélsablon túl hosszú.');
            }
            $vals['email_sablon'] = $clean === MailHtml::sanitize(self::DEFAULT_TEMPLATE) ? '' : $clean;
        }
        if ($subject !== null) {
            $subj = mb_substr(trim(str_replace(["\r", "\n"], ' ', $subject)), 0, 255);
            $vals['email_targy'] = $subj === self::DEFAULT_SUBJECT ? '' : $subj;
        }
        foreach ($vals as $k => $v) {
            $this->db->run('INSERT INTO client_settings (client_id, name, value, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)', [$cid, $k, $v, $now]);
        }
        $saved = $this->settings($cid);
        $this->audit->add($cid, $a->userId(), 'Havi e-mail beállításai', 'Címzett: ' . ($saved['to'] !== '' ? $saved['to'] : '–') . ($saved['cc'] !== '' ? '; másolat: ' . $saved['cc'] : '') . '; automatikus küldés: ' . ($saved['auto'] ? 'be' : 'ki'));
        return $saved;
    }

    /** @return list<string> hónapok, amelyekhez levél írható (van lista vagy összefoglaló), a legfrissebb elöl */
    public function months(Access $a): array
    {
        $cid = $a->clientId();
        if ($cid === null) {
            return [];
        }
        $m = array_map(static fn ($r) => (string) $r['month'], $this->db->all('SELECT month FROM month_reports WHERE client_id = ? UNION SELECT DISTINCT month FROM articles WHERE client_id = ?', [$cid, $cid]));
        return Period::sortDesc($m);
    }

    /** @return array<string,mixed>|null */
    public function get(Access $a, string $month): ?array
    {
        $cid = $a->clientId();
        return $cid === null ? null : $this->row($cid, $month);
    }

    /** Kézi generálás a Vezérlőpultról (üzemeltető). Szárazon csak megmutatja. @return array<string,mixed> */
    public function generate(Access $a, string $month, bool $dry): array
    {
        $a->require('ops');
        // Kézi generálásnál az üzemeltető épp a felületen van: külön értesítés nem kell.
        return $this->generateForClient($this->clientOf($a), $month, $dry, $a->userId(), false);
    }

    /**
     * A levél megírása (a havi futás élesben is ezt hívja). Élesben menti „Jóváhagyásra vár” állapotban,
     * és értesíti az üzemeltető(ke)t. Elküldött levelet nem ír felül.
     *
     * @return array<string,mixed> a levél adatai, plusz saved, notified, notice
     */
    public function generateForClient(int $cid, string $month, bool $dry, ?int $userId = null, bool $notify = true, bool $autoSend = false): array
    {
        self::checkMonth($month);
        $existing = $this->row($cid, $month);
        if ($existing !== null && in_array($existing['status'], ['elkuldve', 'kuldes'], true)) {
            throw new \InvalidArgumentException('Ennek a hónapnak a levele már ' . ($existing['status'] === 'elkuldve' ? 'elment' : 'küldés alatt van') . '; nem írom újra.');
        }
        $client = $this->db->one('SELECT id, name FROM clients WHERE id = ?', [$cid]) ?? throw new \InvalidArgumentException('Nincs ilyen ügyfél.');
        $report = $this->db->one('SELECT details, topic, sections FROM month_reports WHERE client_id = ? AND month = ?', [$cid, $month]);
        $arts = $this->db->all('SELECT source_name, title, recommendation FROM articles WHERE client_id = ? AND month = ? ORDER BY COALESCE(no, 9999), id', [$cid, $month]);
        if ($report === null && !$arts) {
            throw new \InvalidArgumentException('Ehhez az időszakhoz még nincs lista. Előbb kérje le az időszakot (Áttekintés → Cikkgyűjtés).');
        }
        $settings = $this->settings($cid);
        $link = $this->baseUrl !== '' ? $this->baseUrl . 'index.php?p=cikkek&honap=' . $month : '';
        // A riport titkos linkje (belépés nélkül nyílik, továbbküldhető); a futás itt hozza létre, ha még nincs.
        $reportUrl = $dry ? '' : (new ReportLinks($this->db, $this->audit, $this->mailer, $this->baseUrl))->ensure($cid, $month, $userId)['url'];
        $vars = [
            '{megszólítás}' => $this->salutation($settings['to']),
            '{ügyfél}' => (string) $client['name'],
            '{időszak}' => Period::shortLabel($month),
            '{dátumok}' => Period::span($month),
        ];
        $html = self::fill($settings['template'], $vars + [
            '{cikkek_link}' => $link !== '' ? self::a($link) : '',
            '{riport_link}' => $reportUrl !== '' ? self::a($reportUrl) : '',
            '{ai_szöveg}' => self::aiBlock($month, $report, $arts),
        ]);
        $subject = mb_substr(strtr($settings['subject'], $vars), 0, 255);
        $body = MailHtml::toText($html);
        $model = 'sablon';
        $out = ['month' => $month, 'subject' => $subject, 'body' => $body, 'body_html' => $html, 'status' => 'jovahagyasra_var', 'model' => $model, 'saved' => false, 'notified' => 0, 'notice' => ''];
        if ($dry) {
            $out['notice'] = 'Szárazfuttatás: a levél nincs mentve, értesítés nem ment.';
            return $out;
        }
        $now = Database::now();
        $this->db->run('INSERT INTO month_emails (client_id, month, subject, body, body_html, status, model, generated_at, edited_by, edited_at, error) VALUES (?, ?, ?, ?, ?, \'jovahagyasra_var\', ?, ?, NULL, NULL, \'\')
            ON DUPLICATE KEY UPDATE subject = VALUES(subject), body = VALUES(body), body_html = VALUES(body_html), status = \'jovahagyasra_var\', model = VALUES(model), generated_at = VALUES(generated_at), edited_by = NULL, edited_at = NULL, error = \'\'', [$cid, $month, $subject, $body, $html, $model, $now]);
        $this->audit->add($cid, $userId, 'Havi e-mail elkészült', $month . ' · ' . $subject);
        $out['saved'] = true;
        $out['sent'] = false;
        // Automatikus küldés (ügyfelenként bekapcsolható; decisions 2026-12-01): a futás után jóváhagyás nélkül kimegy,
        // az üzemeltető másolatként értesítést kap. Hiba vagy hiányzó címzett esetén a levél jóváhagyásra vár, mint eddig.
        if ($autoSend && $settings['auto']) {
            try {
                $this->sendRow($cid, $month, null);
                $out['sent'] = true;
                $out['status'] = 'elkuldve';
            } catch (\Throwable $e) {
                $out['notice'] = 'Az automatikus küldés nem sikerült: ' . $e->getMessage() . ' A levél jóváhagyásra vár.';
            }
        }
        if ($notify) {
            [$out['notified'], $n] = $out['sent']
                ? $this->notifyOperators($cid, (string) $client['name'], $month, $subject, $html, (string) ($this->row($cid, $month)['sent_to'] ?? ''))
                : $this->notifyOperators($cid, (string) $client['name'], $month, $subject, $html);
            $out['notice'] = trim($out['notice'] . ' ' . $n);
        }
        return $out + ['generated_at' => $now];
    }

    /** @return array<string,mixed> */
    public function update(Access $a, string $month, string $subject, string $body, ?string $html = null): array
    {
        $a->require('ops');
        $cid = $this->clientOf($a);
        $row = $this->row($cid, $month) ?? throw new \InvalidArgumentException('Ehhez a hónaphoz még nincs levél.');
        if (in_array($row['status'], ['elkuldve', 'kuldes'], true)) {
            throw new \InvalidArgumentException('Az elküldött levél nem módosítható.');
        }
        $subject = mb_substr(trim(str_replace(["\r", "\n"], ' ', $subject)), 0, 255);
        $clean = $html !== null ? MailHtml::sanitize($html) : MailHtml::fromText(trim(str_replace("\r\n", "\n", $body)));
        $body = MailHtml::toText($clean);
        if ($subject === '' || $body === '') {
            throw new \InvalidArgumentException('A tárgy és a szöveg nem lehet üres.');
        }
        $this->db->run("UPDATE month_emails SET subject = ?, body = ?, body_html = ?, edited_by = ?, edited_at = ?, status = IF(status = 'hiba', 'jovahagyasra_var', status) WHERE client_id = ? AND month = ? AND status IN ('jovahagyasra_var','hiba')",
            [$subject, $body, $clean, $a->userId(), Database::now(), $cid, $month]);
        $this->audit->add($cid, $a->userId(), 'Havi e-mail szerkesztve', $month . ' · ' . $subject);
        return $this->row($cid, $month) ?? [];
    }

    /** Teszt e-mail csak a bejelentkezett felhasználónak. @return string a címzett */
    public function sendTest(Access $a, string $month): string
    {
        $a->require('ops');
        $cid = $this->clientOf($a);
        $row = $this->row($cid, $month) ?? throw new \InvalidArgumentException('Ehhez a hónaphoz még nincs levél.');
        $me = (string) $this->db->value('SELECT email FROM users WHERE id = ?', [$a->userId()]);
        $s = $this->settings($cid);
        $note = "[Teszt: ez a levél csak Önnek ment ki. Élesben a címzett: " . ($s['to'] !== '' ? $s['to'] : 'nincs megadva') . ($s['cc'] !== '' ? ', másolat: ' . $s['cc'] : '') . ".]";
        $html = '<p><em>' . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . '</em></p>' . $row['body_html'];
        $this->mailer->send(new Message([$me], '[Teszt] ' . $row['subject'], $note . "\n\n" . $row['body'], MailHtml::email($html)));
        $this->audit->add($cid, $a->userId(), 'Havi e-mail: teszt', $month . ' → ' . $me);
        return $me;
    }

    /**
     * Jóváhagyás és azonnali küldés az ügyfélnek (címzett + másolat). Egy levél egyszer megy ki.
     *
     * @return array<string,mixed> a levél új állapota
     */
    public function approveAndSend(Access $a, string $month): array
    {
        $a->require('ops');
        return $this->sendRow($this->clientOf($a), $month, $a->userId());
    }

    /** A levél elküldése az ügyfél címzettjeinek (jóváhagyáskor, vagy automatikus küldésnél felhasználó nélkül). @return array<string,mixed> */
    private function sendRow(int $cid, string $month, ?int $userId): array
    {
        $row = $this->row($cid, $month) ?? throw new \InvalidArgumentException('Ehhez az időszakhoz még nincs levél.');
        if ($row['status'] === 'elkuldve') {
            throw new \InvalidArgumentException('Ez a levél már elment: ' . View::dateHu((string) $row['sent_at']) . '.');
        }
        $s = $this->settings($cid);
        $to = Message::parseList($s['to']);
        $cc = array_values(array_diff(Message::parseList($s['cc']), $to));
        if (!$to) {
            throw new \InvalidArgumentException('Nincs megadva az ügyfél e-mail-címe. Ügyfelek → Havi e-mail beállításai.');
        }
        if (!$this->mailer->configured()) {
            throw new MailException('Az e-mail-küldés nincs beállítva: ' . $this->mailerProblem() . '. A levél nem ment el.');
        }
        $message = new Message($to, $row['subject'], $row['body'], MailHtml::email($row['body_html']), $cc);
        // Zárolás állapotváltással: csak egy kérés küldheti el (a 15 percnél régebbi, félbemaradt küldés újrapróbálható).
        $now = Database::now();
        $locked = $this->db->run("UPDATE month_emails SET status = 'kuldes', sent_at = ?, sent_by = ?, error = '' WHERE client_id = ? AND month = ?
            AND (status IN ('jovahagyasra_var','hiba') OR (status = 'kuldes' AND sent_at < ?))", [$now, $userId, $cid, $month, gmdate('Y-m-d H:i:s', time() - 900)])->rowCount();
        if ($locked !== 1) {
            throw new \InvalidArgumentException('A levél küldése már folyamatban van.');
        }
        $sentTo = implode(', ', $to) . ($cc ? ' (másolat: ' . implode(', ', $cc) . ')' : '');
        try {
            $this->mailer->send($message);
        } catch (\Throwable $e) {
            $this->db->run("UPDATE month_emails SET status = 'hiba', sent_at = NULL, error = ? WHERE client_id = ? AND month = ?", [mb_substr($e->getMessage(), 0, 1000), $cid, $month]);
            $this->audit->add($cid, $userId, 'Havi e-mail küldése sikertelen', $month . ' · ' . $e->getMessage());
            throw new MailException('A levél nem ment el: ' . $e->getMessage());
        }
        $this->db->run("UPDATE month_emails SET status = 'elkuldve', sent_at = ?, sent_to = ? WHERE client_id = ? AND month = ?", [Database::now(), mb_substr($sentTo, 0, 1000), $cid, $month]);
        $this->audit->add($cid, $userId, $userId === null ? 'Havi e-mail automatikusan elküldve' : 'Havi e-mail elküldve', $month . ' → ' . $sentTo);
        return $this->row($cid, $month) ?? [];
    }

    /** Teendőhöz: jóváhagyásra váró vagy hibás levelek száma az ügyfélnél. @return list<array{month:string, status:string}> */
    public function waiting(int $clientId): array
    {
        return array_map(static fn ($r) => ['month' => (string) $r['month'], 'status' => (string) $r['status']], $this->db->all("SELECT month, status FROM month_emails WHERE client_id = ? AND status IN ('jovahagyasra_var','hiba') ORDER BY month DESC", [$clientId]));
    }

    /** @return array{0:int, 1:string} értesített címek száma, megjegyzés */
    private function notifyOperators(int $cid, string $clientName, string $month, string $subject, string $html, string $sentTo = ''): array
    {
        if (!$this->mailer->configured()) {
            return [0, 'Értesítés nem ment: az e-mail-küldés nincs beállítva (' . $this->mailerProblem() . ').'];
        }
        $ops = array_map(static fn ($r) => (string) $r['email'], $this->db->all("SELECT email FROM users WHERE is_operator = 1 AND status = 'aktiv'"));
        if (!$ops) {
            return [0, 'Nincs aktív üzemeltető, akit értesíteni lehetne.'];
        }
        $link = $this->baseUrl !== '' ? $this->baseUrl . 'index.php?p=vezerlo' : 'a Vezérlőpulton';
        $head = $sentTo !== ''
            ? ["A(z) {$clientName} " . self::monthLabel($month) . " levele automatikusan elment (jóváhagyás nélkül; az Ügyfelek oldal Havi e-mail fülén kapcsolható ki).", "Címzett: {$sentTo}", 'Másolat · Tárgy: ' . $subject]
            : ["Elkészült a(z) {$clientName} " . self::monthLabel($month) . ' levele. Az ügyfél még nem kapta meg.', "Jóváhagyás vagy szerkesztés: {$link} (Vezérlőpult → Havi e-mail az ügyfélnek → Jóváhagyom, mehet)", 'Előnézet · Tárgy: ' . $subject];
        $headHtml = implode('', array_map(static fn ($l) => '<p>' . preg_replace('~https?://\S+~', '<a href="$0">$0</a>', htmlspecialchars($l, ENT_QUOTES, 'UTF-8')) . '</p>', $head)) . '<hr>';
        $text = implode("\n\n", $head) . "\n\n" . MailHtml::toText($html);
        try {
            $this->mailer->send(new Message($ops, ($sentTo !== '' ? 'Elküldve: ' : 'Jóváhagyásra vár: ') . $subject, $text, MailHtml::email(MailHtml::sanitize($headHtml) . $html)));
            return [count($ops), 'Értesítés elküldve: ' . implode(', ', $ops) . '.'];
        } catch (\Throwable $e) {
            $this->audit->add($cid, null, 'Havi e-mail: értesítés sikertelen', $e->getMessage());
            return [0, 'A levél elkészült, de az értesítés nem ment el: ' . $e->getMessage()];
        }
    }

    /** @return array<string,mixed>|null */
    /** A sablon kitöltése: a helyőrzők szöveges értéke escape-elve, a linkek és az AI-rész kész HTML. @param array<string,string> $vars */
    public static function fill(string $template, array $vars): string
    {
        $html = MailHtml::sanitize($template);
        $safe = [];
        foreach ($vars as $k => $v) {
            $isHtml = in_array($k, ['{cikkek_link}', '{riport_link}', '{ai_szöveg}'], true);
            $safe[htmlspecialchars($k, ENT_QUOTES, 'UTF-8')] = $isHtml ? $v : htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        }
        // a blokkszintű AI-rész nem maradhat bekezdésben
        $ai = $safe['{ai_szöveg}'] ?? null;
        if ($ai !== null) {
            $html = str_replace('<p>{ai_szöveg}</p>', $ai, $html);
        }
        return strtr($html, $safe);
    }

    private static function a(string $url): string
    {
        $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<a href="' . $u . '">' . $u . '</a>';
    }

    /**
     * Az elválasztóvonal alatti rész: a vezetői összefoglalóból (a Claude írta a futáskor) fő téma, újdonságok, tények,
     * trendek, az erősen javasolt cikkek, majd a számok. Fontos részek félkövérrel.
     *
     * @param array<string,mixed>|null $report @param list<array<string,mixed>> $arts
     */
    public static function aiBlock(string $month, ?array $report, array $arts): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $unit = Period::isWeek($month) ? 'A hét' : 'A hónap';
        $items = [];
        $topic = trim((string) ($report['topic'] ?? ''));
        $lead = trim((string) ($report['details'] ?? ''));
        if ($topic !== '') {
            $items[] = ['Fő téma', $topic];
        } elseif ($lead !== '') {
            $items[] = ['Összefoglaló', $lead];
        }
        $label = ['Újdonságok' => 'Újdonság', 'Tények, számok' => 'Tény', 'Trendek' => 'Trend'];
        foreach (Summarizer::cleanSections(json_decode((string) ($report['sections'] ?? ''), true)) as $sec) {
            foreach ($sec['points'] as $pt) {
                $items[] = [$label[$sec['title']] ?? $sec['title'], $pt];
            }
        }
        $strong = array_map(static fn ($r) => trim((string) $r['source_name'] . ' – ' . (string) $r['title'], ' –'), array_filter($arts, static fn ($r) => $r['recommendation'] === 'Erősen javasolt'));
        if ($strong) {
            $items[] = ['Erősen javasolt cikkek', implode('; ', array_slice(array_values($strong), 0, 8))];
        }
        $out = '';
        if ($items) {
            $out .= '<p><strong>' . $unit . ' főbb megállapításai:</strong></p><ul>'
                . implode('', array_map(static fn ($i) => '<li><strong>' . $e($i[0]) . ':</strong> ' . $e($i[1]) . '</li>', $items)) . '</ul>';
        }
        $by = array_count_values(array_column($arts, 'recommendation'));
        $src = array_count_values(array_map(static fn ($r) => (string) $r['source_name'] !== '' ? (string) $r['source_name'] : 'Ismeretlen forrás', $arts));
        arsort($src);
        $nums = [['Cikkek', (string) count($arts)]];
        foreach (['Erősen javasolt', 'Javasolt', 'Nem javasolt'] as $k) {
            $nums[] = [$k, (string) (($by[$k] ?? 0) + ($k === 'Nem javasolt' ? ($by['Nem javasolt (már fent)'] ?? 0) : 0))];
        }
        if ($src) {
            $nums[] = ['Források', implode(', ', array_map(static fn ($n, $c) => $n . ' ' . $c, array_keys(array_slice($src, 0, 5, true)), array_slice($src, 0, 5, true)))];
        }
        $out .= '<p><strong>' . $unit . ' számai:</strong></p><ul>' . implode('', array_map(static fn ($n) => '<li><strong>' . $e($n[0]) . ':</strong> ' . $e($n[1]) . '</li>', $nums)) . '</ul>';
        return $out;
    }

    /** Megszólítás: az első címzett keresztneve (magyar névsorrend: az utolsó szó), ha van fiókja; különben „Kollégák”. */
    private function salutation(string $to): string
    {
        $first = Message::parseList($to)[0] ?? '';
        $name = $first !== '' ? trim((string) $this->db->value('SELECT name FROM users WHERE email = ?', [$first])) : '';
        if ($name === '') {
            return 'Kollégák';
        }
        $parts = preg_split('/\s+/u', $name) ?: [$name];
        return (string) end($parts);
    }

    private function row(int $cid, string $month): ?array
    {
        $r = $this->db->one('SELECT e.month, e.subject, e.body, e.body_html, e.status, e.model, e.generated_at, e.edited_at, e.sent_at, e.sent_to, e.error, u.name AS edited_by_name
            FROM month_emails e LEFT JOIN users u ON u.id = e.edited_by WHERE e.client_id = ? AND e.month = ?', [$cid, $month]);
        if ($r === null) {
            return null;
        }
        $r['body_html'] = trim((string) ($r['body_html'] ?? '')) !== '' ? (string) $r['body_html'] : MailHtml::fromText((string) $r['body']);
        $r['status_label'] = self::STATUS[$r['status']] ?? $r['status'];
        foreach (['generated_at', 'edited_at', 'sent_at'] as $k) {
            $r[$k . '_hu'] = $r[$k] ? View::dateHu((string) $r[$k]) : '';
        }
        return $r;
    }

    private function clientOf(Access $a): int
    {
        return $a->clientId() ?? throw new \InvalidArgumentException('Nincs kiválasztott ügyfél.');
    }

    private static function checkMonth(string $month): void
    {
        Period::check($month);
    }

    public static function monthLabel(string $month): string
    {
        return Period::label($month);
    }
}
