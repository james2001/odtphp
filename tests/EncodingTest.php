<?php

namespace Odtphp\Tests;

use Odtphp\Encoding;
use PHPUnit\Framework\TestCase;

class EncodingTest extends TestCase
{
    public function testKnownValues()
    {
        $this->assertSame('plain ascii', Encoding::latin1ToUtf8('plain ascii'));
        $this->assertSame("caf\xC3\xA9", Encoding::latin1ToUtf8("caf\xE9"));
        $this->assertSame("\xC2\x80\xC2\xBF\xC3\x80\xC3\xBF", Encoding::latin1ToUtf8("\x80\xBF\xC0\xFF"));
        $this->assertSame('', Encoding::latin1ToUtf8(null));
        $this->assertSame('42', Encoding::latin1ToUtf8(42));
    }

    public function testEscapeAndDecode()
    {
        $this->assertSame('R&amp;D &lt;b&gt; &quot;x&quot; &#039;y&#039; caf'."\xC3\xA9", Encoding::escape('R&D <b> "x" \'y\' caf'."\xC3\xA9"));
        $this->assertSame('', Encoding::escape(null));
        $this->assertSame('R&D <b> "x" \'y\'', Encoding::decode('R&amp;D &lt;b&gt; &quot;x&quot; &#039;y&#039;'));
    }

    public function testSameResultAsReferenceImplementations()
    {
        $latin1 = '';
        for ($code = 0; $code < 256; ++$code) {
            $latin1 .= chr($code);
        }

        $checked = 0;
        if (function_exists('mb_convert_encoding')) {
            $this->assertSame(mb_convert_encoding($latin1, 'UTF-8', 'ISO-8859-1'), Encoding::latin1ToUtf8($latin1));
            ++$checked;
        }
        if (function_exists('utf8_encode') && PHP_VERSION_ID < 80200) {
            $this->assertSame(utf8_encode($latin1), Encoding::latin1ToUtf8($latin1));
            ++$checked;
        }
        if (0 === $checked) {
            $this->markTestSkipped('Neither mbstring nor utf8_encode() is available.');
        }
    }
}
