<?php

namespace Odtphp\Tests;

use Odtphp\Exceptions\OdfException;
use Odtphp\Odf;
use Odtphp\Segment;
use PHPUnit\Framework\TestCase;

/**
 * Written for every PHPUnit version from 4.8 to 9.6 (PHP 5.3 to 8.x):
 * no typed setUp(), no expectException(), no assertStringContainsString().
 */
class OdfTest extends TestCase
{
    private $outputs = array();

    public static function zipProxyProvider()
    {
        return array(
            'ZipArchive' => array('Odtphp\Zip\PhpZipProxy'),
            'PclZip' => array('Odtphp\Zip\PclZipProxy'),
        );
    }

    /**
     * @dataProvider zipProxyProvider
     */
    public function testVariablesAreReplaced($zipProxy)
    {
        $odf = new Odf($this->fixture('variables.odt'), array('ZIP_PROXY' => $zipProxy));
        $odf->setVars('titre', 'Hello & <World>', true, 'UTF-8');
        $odf->setVars('message', "line 1\nline 2", true, 'UTF-8');

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertContainsText('Hello &amp; &lt;World&gt;', $content);
        $this->assertContainsText('line 1<text:line-break/>line 2', $content);
        $this->assertNotContainsText('{titre}', $content);
        $this->assertNotContainsText('{message}', $content);
    }

    public function testLatin1ValuesAreConvertedToUtf8ByDefault()
    {
        $odf = new Odf($this->fixture('variables.odt'));
        $odf->setVars('titre', "R&D caf\xE9");
        $odf->setVars('message', "d\xC3\xA9j\xC3\xA0 vu", true, 'UTF-8');

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertContainsText("R&amp;D caf\xC3\xA9", $content);
        $this->assertContainsText("d\xC3\xA9j\xC3\xA0 vu", $content);
    }

    public function testSetVariableAcceptsEmptyValues()
    {
        $odf = new Odf($this->fixture('variables.odt'));
        $odf->setVariable('titre', null);
        $odf->setVariable('message', 'Text');

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertNotContainsText('{titre}', $content);
        $this->assertContainsText('Text', $content);
    }

    public function testUnknownVariableThrows()
    {
        $odf = new Odf($this->fixture('variables.odt'));

        try {
            $odf->setVars('unknown', 'value');
            $this->fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            $this->assertContainsText('unknown', $e->getMessage());
        }
    }

    public function testVariableExists()
    {
        $odf = new Odf($this->fixture('variables.odt'));

        $this->assertTrue($odf->variableExists('titre'));
        $this->assertFalse($odf->variableExists('unknown'));
    }

    /**
     * @dataProvider zipProxyProvider
     */
    public function testSegmentIsRepeated($zipProxy)
    {
        $odf = new Odf($this->fixture('segment.odt'), array('ZIP_PROXY' => $zipProxy));
        $odf->setVars('titre', 'Articles', true, 'UTF-8');
        $odf->setVars('message', 'Some articles', true, 'UTF-8');

        $this->assertTrue($odf->segmentExists('articles'));
        $this->assertFalse($odf->segmentExists('unknown'));

        $articles = $odf->setSegment('articles');
        foreach (array('PHP', 'MySQL', 'Apache') as $title) {
            $articles->titreArticle($title);
            $articles->setVars('texteArticle', 'About ' . $title, true, 'UTF-8');
            $articles->merge();
        }
        $odf->mergeSegment($articles);

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        foreach (array('PHP', 'MySQL', 'Apache') as $title) {
            $this->assertContainsText('About ' . $title, $content);
        }
        $this->assertSame(3, substr_count($content, 'About '));
        $this->assertNotContainsText('[!-- BEGIN articles --]', $content);
        $this->assertNotContainsText('{titreArticle}', $content);
    }

    public function testNestedSegments()
    {
        $odf = new Odf($this->fixture('nested-segments.odt'));
        $odf->setVars('titre', 'Catalogue');
        $categories = $odf->setSegment('categories');
        $this->assertTrue($categories->hasChildren());

        for ($j = 1; $j <= 2; ++$j) {
            $categories->setVars('TitreCategorie', 'Category ' . $j);
            for ($i = 1; $i <= 3; ++$i) {
                $categories->articles->titreArticle('Article ' . $j . '.' . $i);
                $categories->articles->date('2026-12-01');
                $categories->articles->merge();
            }
            for ($i = 1; $i <= 2; ++$i) {
                $categories->commentaires->texteCommentaire('Comment ' . $j . '.' . $i);
                $categories->commentaires->merge();
            }
            $categories->merge();
        }
        $odf->mergeSegment($categories);

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertContainsText('Category 2', $content);
        $this->assertContainsText('Article 2.3', $content);
        $this->assertContainsText('Comment 2.2', $content);
        $this->assertSame(6, substr_count($content, 'Article '));
        $this->assertNotContainsText('[!-- BEGIN', $content);
    }

    /**
     * @dataProvider zipProxyProvider
     */
    public function testImageIsEmbedded($zipProxy)
    {
        $odf = new Odf($this->fixture('variables.odt'), array('ZIP_PROXY' => $zipProxy));
        $odf->setImage('titre', $this->fixture('php.gif'));
        $odf->setVars('message', 'With a picture');

        $output = $this->save($odf);

        $this->assertContainsText('xlink:href="Pictures/php.gif"', $this->readFromOdt($output, 'content.xml'));
        $this->assertContainsText('manifest:full-path="Pictures/php.gif"', $this->readFromOdt($output, 'META-INF/manifest.xml'));
        $this->assertSame(file_get_contents($this->fixture('php.gif')), $this->readFromOdt($output, 'Pictures/php.gif'));
    }

    public function testImageInSegmentIsEmbedded()
    {
        $odf = new Odf($this->fixture('segment-image.odt'));
        $odf->setVars('titre', 'Articles');
        $odf->setVars('message', 'With pictures');
        $articles = $odf->setSegment('articles');
        $articles->titreArticle('PHP');
        $articles->texteArticle('Text');
        $articles->setImage('image', $this->fixture('php.gif'));
        $articles->merge();
        $odf->mergeSegment($articles);

        $output = $this->save($odf);

        $this->assertContainsText('xlink:href="Pictures/php.gif"', $this->readFromOdt($output, 'content.xml'));
        $this->assertSame(file_get_contents($this->fixture('php.gif')), $this->readFromOdt($output, 'Pictures/php.gif'));
    }

    public function testSegmentCanBeBuiltDirectly()
    {
        $odf = new Odf($this->fixture('segment.odt'));
        $segment = new Segment('articles', '<text:p>{titreArticle}</text:p>', $odf);

        $this->assertSame('articles', $segment->getName());
        $segment->titreArticle('Direct');
        $this->assertSame('<text:p>Direct</text:p>', $segment->merge());
    }

    public function testConfiguration()
    {
        $odf = new Odf($this->fixture('variables.odt'), array('DELIMITER_LEFT' => '[[', 'UNKNOWN' => 'ignored'));

        $this->assertSame('[[', $odf->getConfig('DELIMITER_LEFT'));
        $this->assertSame('}', $odf->getConfig('DELIMITER_RIGHT'));
        $this->assertFalse($odf->getConfig('UNKNOWN'));
    }

    public function testInvalidZipProxyThrows()
    {
        try {
            new Odf($this->fixture('variables.odt'), array('ZIP_PROXY' => 'stdClass'));
            $this->fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            $this->assertContainsText('ZipInterface', $e->getMessage());
        }
    }

    public function testMissingTemplateThrows()
    {
        try {
            new Odf(__DIR__ . '/fixtures/missing.odt');
            $this->fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            $this->assertInstanceOf('Odtphp\Exceptions\OdfException', $e);
        }
    }

    public function testTemporaryFileIsRemoved()
    {
        $odf = new Odf($this->fixture('variables.odt'));
        $tmpfile = $odf->getTmpfile();
        $this->assertTrue(file_exists($tmpfile));

        unset($odf);

        $this->assertFalse(file_exists($tmpfile));
    }

    /**
     * Not tearDown(): its signature differs between PHPUnit 4 and PHPUnit 8+.
     *
     * @after
     */
    public function removeGeneratedDocuments()
    {
        foreach ($this->outputs as $output) {
            if (file_exists($output)) {
                unlink($output);
            }
        }
        $this->outputs = array();
    }

    private function fixture($name)
    {
        return __DIR__ . '/fixtures/' . $name;
    }

    private function save(Odf $odf)
    {
        $output = tempnam(sys_get_temp_dir(), 'odtphp_test_') . '.odt';
        $this->outputs[] = $output;
        $odf->saveToDisk($output);
        $this->assertTrue(is_file($output), 'The document should have been saved.');

        return $output;
    }

    private function readFromOdt($file, $name)
    {
        $zip = new \PclZip($file);
        $extraction = $zip->extract(PCLZIP_OPT_BY_NAME, $name, PCLZIP_OPT_EXTRACT_AS_STRING);
        $this->assertTrue(is_array($extraction) && 1 === count($extraction), sprintf('"%s" should exist in the document.', $name));

        return $extraction[0]['content'];
    }

    private function assertContainsText($needle, $haystack)
    {
        $this->assertTrue(false !== strpos($haystack, $needle), sprintf('Failed asserting that the text contains "%s".', $needle));
    }

    private function assertNotContainsText($needle, $haystack)
    {
        $this->assertTrue(false === strpos($haystack, $needle), sprintf('Failed asserting that the text does not contain "%s".', $needle));
    }
}
