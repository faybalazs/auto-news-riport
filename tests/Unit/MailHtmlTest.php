<?php
declare(strict_types=1);

namespace Xperion\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Xperion\Mail\MailHtml;

final class MailHtmlTest extends TestCase
{
    public function testSanitizeKeepsFormattingAndDropsDangerousParts(): void
    {
        $in = '<div style="color:red" onclick="x()">Kedves <b>Attila</b>!</div><div><br></div>'
            . '<script>alert(1)</script><style>p{}</style><img src=x onerror=alert(1)><iframe src="https://evil.test"></iframe>'
            . '<p><a href="javascript:alert(1)">rossz</a> <a href="https://a.hu/x?a=1&b=2" target="_blank">jó</a> <a href="mailto:a@b.hu">levél</a></p>'
            . '<ul><li><i>egy</i></li><li><span style="font-size:40px">kettő</span></li></ul><hr><h2>Cím</h2>';
        self::assertSame('<p>Kedves <strong>Attila</strong>!</p><p>rossz <a href="https://a.hu/x?a=1&amp;b=2">jó</a> <a href="mailto:a@b.hu">levél</a></p>'
            . '<ul><li><em>egy</em></li><li>kettő</li></ul><hr><p>Cím</p>', MailHtml::sanitize($in));
        self::assertSame('&lt;b&gt; nem tag', MailHtml::sanitize('&lt;b&gt; nem tag'));
        self::assertSame('', MailHtml::sanitize('   '));
    }

    public function testTextVersionAndEmailWrapper(): void
    {
        $h = '<p>Kedves <strong>Attila</strong>!</p><p>Riport: <a href="https://r.test/x">https://r.test/x</a> és <a href="https://c.test">a cikkek</a></p><hr><ul><li><strong>Tény:</strong> 38%</li></ul>';
        self::assertSame("Kedves Attila!\n\nRiport: https://r.test/x és a cikkek (https://c.test)\n\n──────────\n\n- Tény: 38%", MailHtml::toText($h));
        $mail = MailHtml::email($h);
        self::assertStringContainsString('<p style="margin:0 0 12px 0">Kedves <strong>Attila</strong>!</p>', $mail);
        self::assertStringContainsString('<a style="color:#1d4ed8" href="https://r.test/x">', $mail);
        self::assertStringContainsString('<hr style="border:0;border-top:1px solid #d1d5db;margin:18px 0">', $mail);
    }

    public function testLegacyPlainTextIsConverted(): void
    {
        self::assertSame('<p>Szia!</p><ul><li><strong>Pont:</strong> egy</li><li>kettő</li></ul><p><a href="https://x.hu">https://x.hu</a></p>',
            MailHtml::fromText("Szia!\n\n- Pont: egy\n- kettő\nhttps://x.hu"));
    }
}
