<?php

declare(strict_types=1);

namespace Odtphp\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * cybermonde/odtphp#30: the examples must run as they are, from their directory.
 *
 * Each example runs in a separate PHP process, which must print a document and
 * nothing on its error output (every notice and deprecation is reported).
 */
final class ExamplesTest extends TestCase
{
    public static function exampleProvider(): iterable
    {
        $examples = dirname(__DIR__) . '/examples';
        $expected = [
            'tutorial1.php' => 'PHP: Hypertext Preprocessor',
            'tutorial2.php' => 'Anaska formation',
            'tutorial3.php' => 'MySQL',
            'tutorial4.php' => 'Article 3',
            'tutorial5.php' => 'MySQL',
            'tutorial6.php' => 'MySQL',
            'tutorial7.php' => 'PHP: Hypertext Preprocessor',
        ];
        foreach (glob($examples . '/tutorial*.php') as $file) {
            yield basename($file) => [$examples, basename($file), '', $expected[basename($file)] ?? 'PHP'];
        }
        yield 'form.php' => [
            $examples,
            'form.php',
            '$_POST = ["invite" => "Mrs", "firstname" => "Hélène", "lastname" => "Lefèvre", "total" => "12"];',
            'Mrs Hélène Lefèvre',
        ];
    }

    #[DataProvider('exampleProvider')]
    public function testExampleOutputsADocument(string $directory, string $script, string $prelude, string $expectedText): void
    {
        $result = $this->runPhp($directory, $prelude . ' include ' . var_export($script, true) . ';');

        self::assertSame('', $result['stderr'], 'The example should not print any error.');
        self::assertSame(0, $result['status']);
        self::assertStringStartsWith("PK\x03\x04", $result['stdout'], 'The example should print an ODT document.');

        $file = (string) tempnam(sys_get_temp_dir(), 'odtphp_example_');
        file_put_contents($file, $result['stdout']);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        $content = $zip->getFromName('content.xml');
        $zip->close();
        unlink($file);
        self::assertIsString($content, 'The document should have a content.xml.');

        $previous = libxml_use_internal_errors(true);
        $loaded = (new \DOMDocument())->loadXML($content);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        self::assertTrue($loaded, 'content.xml should be well-formed.');
        self::assertStringContainsString($expectedText, $content);
        self::assertDoesNotMatchRegularExpression('/\[!--\s(BEGIN|END)\s/', $content, 'Every segment should be merged.');
    }

    public function testFormIsDisplayedWithoutPostedData(): void
    {
        $result = $this->runPhp(dirname(__DIR__) . '/examples', 'include "form.php";');

        self::assertSame('', $result['stderr']);
        self::assertSame(0, $result['status']);
        self::assertStringContainsString('<form', $result['stdout']);
    }

    /**
     * @return array{status: int, stdout: string, stderr: string}
     */
    private function runPhp(string $directory, string $code): array
    {
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', '-d', 'log_errors=0', '-d', 'date.timezone=UTC', '-r', $code];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        self::assertIsResource($process, 'PHP should start.');
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['status' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
