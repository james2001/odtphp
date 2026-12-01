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
     * cybermonde/odtphp#29: LibreOffice splits the tags with formatting markup.
     */
    public function testTagsSplitByLibreOfficeAreRepaired()
    {
        $odf = new Odf($this->fixture('split-tags.odt'));
        $this->assertTrue($odf->variableExists('name'));
        $this->assertTrue($odf->segmentExists('items'));

        $odf->setVars('name', 'World', true, 'UTF-8');
        $items = $odf->setSegment('items');
        foreach (array('first', 'second') as $item) {
            $items->setVars('item', $item, true, 'UTF-8');
            $items->merge();
        }
        $odf->mergeSegment($items);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertContainsText('Hello World<text:span text:style-name="T1"></text:span>!', $content);
        $this->assertContainsText('- first', $content);
        $this->assertContainsText('- second', $content);
        $this->assertNotContainsText('[!--', $content);
        $this->assertWellFormed($content);
    }

    /**
     * cybermonde/odtphp#33
     */
    public function testIteratorWalksThroughTheChildSegments()
    {
        $odf = new Odf($this->fixture('iterator.odt'));
        $names = array();
        foreach ($odf->setSegment('index')->getIterator() as $segment) {
            $names[] = $segment->getName();
        }

        $this->assertSame(array('c1', 'c2'), $names);
    }

    /**
     * cybermonde/odtphp#32
     */
    public function testInvalidImagesAreExplained()
    {
        $odf = new Odf($this->fixture('images.odt'));
        try {
            $odf->setImage('logo', '/nonexistent/photo.jpg');
            $this->fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            $this->assertContainsText("'/nonexistent/photo.jpg': the file does not exist", $e->getMessage());
        }
        try {
            $odf->setImage('logo', $this->fixture('variables.odt'));
            $this->fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            $this->assertContainsText('unsupported image format', $e->getMessage());
        }
    }

    /**
     * cybermonde/odtphp#14 and #16: the images must be declared in the manifest, once,
     * whatever its layout (this one is on a single line, with another attribute order).
     *
     * @dataProvider zipProxyProvider
     */
    public function testImagesAreDeclaredOnceInTheManifest($zipProxy)
    {
        $odf = new Odf($this->fixture('images.odt'), array('ZIP_PROXY' => $zipProxy));
        $odf->setImage('logo', $this->fixture('images/red.png'));
        $odf->setImage('other', $this->fixture('images/other/red.png'));
        // Saving twice must not declare the images twice.
        $this->save($odf);
        $output = $this->save($odf);

        $manifest = $this->readFromOdt($output, 'META-INF/manifest.xml');
        $this->assertWellFormed($manifest);
        $this->assertSame(1, substr_count($manifest, 'manifest:full-path="Pictures/red.png" manifest:media-type="image/png"'));
        $this->assertSame(1, substr_count($manifest, 'manifest:full-path="Pictures/red-2.png" manifest:media-type="image/png"'));
        // Two images with the same name don't overwrite each other.
        $this->assertSame(file_get_contents($this->fixture('images/red.png')), $this->readFromOdt($output, 'Pictures/red.png'));
        $this->assertSame(file_get_contents($this->fixture('images/other/red.png')), $this->readFromOdt($output, 'Pictures/red-2.png'));
    }

    /**
     * cybermonde/odtphp#9: images in a repeated segment.
     *
     * @dataProvider zipProxyProvider
     */
    public function testImagesInARepeatedSegment($zipProxy)
    {
        $odf = new Odf($this->fixture('segment-images.odt'), array('ZIP_PROXY' => $zipProxy));
        $rows = $odf->setSegment('rows');
        foreach (array('one', 'two', 'three') as $name) {
            $rows->setVars('name', $name, true, 'UTF-8');
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
        }
        $odf->mergeSegment($rows);
        $output = $this->save($odf);

        $content = $this->readFromOdt($output, 'content.xml');
        $this->assertWellFormed($content);
        $this->assertSame(3, substr_count($content, 'text:anchor-type="as-char"'));
        $this->assertSame(3, substr_count($content, 'xlink:href="Pictures/red.png"'));
        $manifest = $this->readFromOdt($output, 'META-INF/manifest.xml');
        $this->assertSame(1, substr_count($manifest, 'Pictures/red.png'));
    }

    public function testImageFrameAttributes()
    {
        $odf = new Odf($this->fixture('images.odt'));
        $odf->setImage('logo', $this->fixture('images/red.png'), 2);
        $odf->setImage('other', $this->fixture('php.gif'), -1, 4);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertContainsText('text:anchor-type="page" text:anchor-page-number="2" svg:x="0cm" svg:y="0cm"', $content);
        // The height follows the width when only the width is given.
        $size = getimagesize($this->fixture('php.gif'));
        $height = rtrim(rtrim(number_format(4 * $size[1] / $size[0], 4, '.', ''), '0'), '.');
        $this->assertContainsText('svg:width="4cm" svg:height="' . $height . 'cm"', $content);
    }

    public function testImagePathWithoutDirectory()
    {
        $odf = new Odf($this->fixture('images.odt'));
        $cwd = getcwd();
        chdir($this->fixture('images'));
        try {
            $odf->setImage('logo', 'red.png');
        } catch (\Exception $e) {
            chdir($cwd);
            throw $e;
        }
        chdir($cwd);
        $output = $this->save($odf);

        $this->assertContainsText('xlink:href="Pictures/red.png"', $this->readFromOdt($output, 'content.xml'));
        $this->assertSame(file_get_contents($this->fixture('images/red.png')), $this->readFromOdt($output, 'Pictures/red.png'));
    }

    /**
     * The static text of a segment stays escaped, and the values are not read as
     * back references.
     */
    public function testSegmentWithEntitiesAndDollarSigns()
    {
        $odf = new Odf($this->fixture('segment-entities.odt'));
        $rows = $odf->setSegment('rows');
        foreach (array('$10', 'C:\\1\\0') as $price) {
            $rows->setVars('price', $price, true, 'UTF-8');
            $rows->merge();
        }
        $odf->mergeSegment($rows);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        $this->assertWellFormed($content);
        $this->assertContainsText('Q&amp;A &lt;b&gt; $10', $content);
        $this->assertContainsText('Q&amp;A &lt;b&gt; C:\\1\\0', $content);
    }

    public function testTemplateWithoutMetaXml()
    {
        $odf = new Odf($this->fixture('without-meta.odt'));
        $odf->setVars('title', 'No meta', true, 'UTF-8');

        $this->assertContainsText('No meta', $this->readFromOdt($this->save($odf), 'content.xml'));
    }

    /**
     * Variables of the headers and footers are in styles.xml.
     */
    public function testVariablesOfHeadersAndFooters()
    {
        $odf = new Odf($this->fixture('header.odt'));
        $this->assertTrue($odf->variableExists('company'));

        $odf->setVars('company', 'ACME', true, 'UTF-8');
        $styles = $this->readFromOdt($this->save($odf), 'styles.xml');

        $this->assertContainsText('<style:header><text:p>ACME</text:p></style:header>', $styles);
    }

    /**
     * The entries added to the manifest use the prefix of the manifest.
     */
    public function testManifestWithAnotherPrefix()
    {
        $odf = new Odf($this->fixture('manifest-other-prefix.odt'));
        $odf->setImage('logo', $this->fixture('images/red.png'));
        $manifest = $this->readFromOdt($this->save($odf), 'META-INF/manifest.xml');

        $this->assertWellFormed($manifest);
        $this->assertContainsText('<m:file-entry m:full-path="Pictures/red.png" m:media-type="image/png"/>', $manifest);
    }

    /**
     * PHP < 8 prints floats with the decimal separator of the locale.
     */
    public function testImageSizesDoNotDependOnTheLocale()
    {
        $previous = setlocale(LC_ALL, 0);
        $locale = setlocale(LC_ALL, array('de_DE.UTF-8', 'de_DE.utf8', 'de_DE', 'fr_FR.UTF-8', 'fr_FR.utf8', 'fr_FR'));
        $conventions = localeconv();
        if ($locale === false || $conventions['decimal_point'] !== ',') {
            setlocale(LC_ALL, $previous);
            $this->markTestSkipped('No locale with a decimal comma is installed.');
        }
        try {
            $odf = new Odf($this->fixture('images.odt'));
            $odf->setImage('logo', $this->fixture('images/red.png'));
            $odf->setImage('other', $this->fixture('php.gif'), 1, 1.5, null, 0.5, 2.25);
            $content = $this->readFromOdt($this->save($odf), 'content.xml');
        } catch (\Exception $e) {
            setlocale(LC_ALL, $previous);
            throw $e;
        }
        setlocale(LC_ALL, $previous);

        $this->assertWellFormed($content);
        $this->assertSame(0, preg_match('/svg:(?:x|y|width|height)="[^"]*,/', $content), 'Lengths must use a decimal point.');
        $this->assertContainsText('svg:x="0.5cm" svg:y="2.25cm" svg:width="1.5cm"', $content);
    }

    /**
     * cybermonde/odtphp#37: no notice nor deprecation on recent PHP versions, with both ZIP backends.
     *
     * @dataProvider zipProxyProvider
     */
    public function testNoNoticeNorDeprecation($zipProxy)
    {
        $errors = array();
        set_error_handler(function ($level, $message, $file, $line) use (&$errors) {
            if (error_reporting() & $level) {
                $errors[] = "$message at $file:$line";
            }

            return true;
        });
        $previous = error_reporting(-1);
        try {
            $odf = new Odf($this->fixture('nested-segments.odt'), array('ZIP_PROXY' => $zipProxy));
            $odf->setVars('titre', "Caf\xE9");
            $categories = $odf->setSegment('categories');
            foreach ($categories as $child) {
                $child->getName();
            }
            $categories->setVars('TitreCategorie', 'Category', true, 'UTF-8');
            $categories->articles->titreArticle('Article');
            $categories->articles->date(null);
            $categories->articles->merge();
            $categories->commentaires->texteCommentaire('Comment');
            $categories->commentaires->merge();
            $categories->merge();
            $odf->mergeSegment($categories);
            $output = $this->save($odf);

            $odf = new Odf($this->fixture('segment-images.odt'), array('ZIP_PROXY' => $zipProxy));
            $rows = $odf->setSegment('rows');
            $rows->setVars('name', 'Name', true, 'UTF-8');
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
            $odf->mergeSegment($rows);
            $this->save($odf);
        } catch (\Exception $e) {
            error_reporting($previous);
            restore_error_handler();
            throw $e;
        }
        error_reporting($previous);
        restore_error_handler();

        $this->assertSame(array(), $errors);
        $this->assertContainsText('Article', $this->readFromOdt($output, 'content.xml'));
    }

    /**
     * cybermonde/odtphp#23: PclZip must not write in the working directory.
     */
    public function testPclZipDoesNotWriteInTheWorkingDirectory()
    {
        $this->assertSame(rtrim(sys_get_temp_dir(), '/\\') . '/', PCLZIP_TEMPORARY_DIR);

        $directory = sys_get_temp_dir() . '/odtphp_cwd_' . uniqid();
        mkdir($directory);
        $cwd = getcwd();
        chdir($directory);
        chmod($directory, 0555);
        try {
            $odf = new Odf($this->fixture('segment-images.odt'), array('ZIP_PROXY' => 'Odtphp\Zip\PclZipProxy'));
            $rows = $odf->setSegment('rows');
            $rows->setVars('name', 'Name', true, 'UTF-8');
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
            $odf->mergeSegment($rows);
            $output = $this->save($odf);
        } catch (\Exception $e) {
            chdir($cwd);
            chmod($directory, 0755);
            rmdir($directory);
            throw $e;
        }
        chdir($cwd);
        chmod($directory, 0755);
        $left = array_values(array_diff(scandir($directory), array('.', '..')));
        foreach ($left as $file) {
            @unlink($directory . '/' . $file);
        }
        @rmdir($directory);

        $this->assertSame(array(), $left);
        $this->assertContainsText('Pictures/red.png', $this->readFromOdt($output, 'META-INF/manifest.xml'));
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

    private function assertWellFormed($xml)
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $loaded = $document->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertTrue($loaded, 'The XML should be well-formed.');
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
