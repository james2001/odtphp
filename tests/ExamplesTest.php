<?php

namespace Odtphp\Tests;

use PHPUnit\Framework\TestCase;

/**
 * cybermonde/odtphp#30: the examples must run as they are, from their directory.
 *
 * Each example runs in a separate PHP process, which must print a document and
 * nothing on its error output (every notice and deprecation is reported).
 */
class ExamplesTest extends TestCase
{
    public static function exampleProvider()
    {
        $root = dirname(__DIR__);
        $examples = array();
        foreach (glob($root . '/examples/tutoriel*.php') as $file) {
            $examples[basename($file)] = array($root . '/examples', basename($file), '', 'Preprocessor');
        }
        $examples['tutoriel2.php'][3] = 'Anaska formation';
        $examples['tutoriel3.php'][3] = 'MySQL';
        $examples['tutoriel4.php'][3] = 'Article 3';
        $examples['tutoriel5.php'][3] = 'MySQL';
        $examples['tutoriel6.php'][3] = 'MySQL';
        $examples['formulaire.php'] = array(
            $root . '/exemple_form',
            'formulaire.php',
            '$_POST = array("invite" => "Madame", "prenom" => "H\xC3\xA9l\xC3\xA8ne", "nom" => "Lef\xC3\xA8vre", "total" => "12");',
            "Madame H\xC3\xA9l\xC3\xA8ne Lef\xC3\xA8vre",
        );

        return $examples;
    }

    /**
     * @dataProvider exampleProvider
     */
    public function testExampleOutputsADocument($directory, $script, $prelude, $expectedText)
    {
        $result = $this->runPhp($directory, $prelude . ' include ' . var_export($script, true) . ';');

        $this->assertSame('', $result['stderr'], 'The example should not print any error.');
        $this->assertSame(0, $result['status']);
        $this->assertSame("PK\x03\x04", substr($result['stdout'], 0, 4), 'The example should print an ODT document.');

        $file = tempnam(sys_get_temp_dir(), 'odtphp_example_');
        file_put_contents($file, $result['stdout']);
        $zip = new \PclZip($file);
        $extraction = $zip->extract(PCLZIP_OPT_BY_NAME, 'content.xml', PCLZIP_OPT_EXTRACT_AS_STRING);
        unlink($file);
        $this->assertTrue(is_array($extraction) && 1 === count($extraction), 'The document should have a content.xml.');
        $content = $extraction[0]['content'];

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $loaded = $document->loadXML($content);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertTrue($loaded, 'content.xml should be well-formed.');
        $this->assertTrue(false !== strpos($content, $expectedText), sprintf('The document should contain "%s".', $expectedText));
        $this->assertSame(0, preg_match('/\[!--\s(BEGIN|END)\s/', $content), 'Every segment should be merged.');
    }

    public function testFormIsDisplayedWithoutPostedData()
    {
        $result = $this->runPhp(dirname(__DIR__) . '/exemple_form', 'include "formulaire.php";');

        $this->assertSame('', $result['stderr']);
        $this->assertSame(0, $result['status']);
        $this->assertTrue(false !== strpos($result['stdout'], '<form'), 'The form should be displayed.');
    }

    private function runPhp($directory, $code)
    {
        $php = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $command = escapeshellarg($php) . ' -d display_errors=stderr -d error_reporting=-1 -d log_errors=0 -d date.timezone=UTC -r ' . escapeshellarg($code);
        $process = proc_open($command, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, $directory);
        $this->assertTrue(is_resource($process), 'PHP should start.');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return array('status' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr);
    }
}
