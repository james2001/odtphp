<?php

declare(strict_types=1);

namespace Odtphp\Tests;

use Odtphp\Exceptions\OdfException;
use Odtphp\Odf;
use Odtphp\Segment;
use Odtphp\Zip\PclZipProxy;
use Odtphp\Zip\PhpZipProxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * Covers the public API used by james2001/odtbundle and the fixes made in this fork.
 */
final class OdfTest extends TestCase
{
    /** @var list<string> */
    private array $outputs = [];

    public static function zipProxyProvider(): iterable
    {
        yield 'ZipArchive' => [PhpZipProxy::class];
        yield 'PclZip' => [PclZipProxy::class];
    }

    #[DataProvider('zipProxyProvider')]
    public function testVariablesAreReplaced(string $zipProxy): void
    {
        $odf = new Odf($this->fixture('variables.odt'), ['ZIP_PROXY' => $zipProxy]);
        $odf->setVars('titre', 'Hello & <World> café');
        $odf->setVars('message', "line 1\nline 2");

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertStringContainsString('Hello &amp; &lt;World&gt; café', $content);
        self::assertStringContainsString('line 1<text:line-break/>line 2', $content);
        self::assertStringNotContainsString('{titre}', $content);
        self::assertStringNotContainsString('{message}', $content);
    }

    #[RequiresPhpExtension('mbstring')]
    public function testLatin1ValuesAreConvertedBeforeBeingEscaped(): void
    {
        $odf = new Odf($this->fixture('segment.odt'));
        $odf->setVars('titre', "R&D caf\xE9", true, 'ISO-8859-1');
        // 'ISO-8859' is the charset name used by odtphp 1.x.
        $odf->setVars('message', "d\xE9j\xE0 vu", true, 'ISO-8859');
        $articles = $odf->setSegment('articles');
        $articles->setVars('titreArticle', "Cr\xE8me & caf\xE9", true, 'ISO-8859');
        $articles->setVars('texteArticle', 42, true, 'ISO-8859-1');
        $articles->merge();
        $odf->mergeSegment($articles);

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertStringContainsString('R&amp;D café', $content);
        self::assertStringContainsString('déjà vu', $content);
        self::assertStringContainsString('Crème &amp; café', $content);
        self::assertStringContainsString('42', $content);
    }

    public function testEmptyAndScalarValues(): void
    {
        $odf = new Odf($this->fixture('segment.odt'));
        $odf->setVars('titre', null);
        $odf->setVariable('message', 3.5);
        $articles = $odf->setSegment('articles');
        $articles->setVars('titreArticle', null);
        $articles->setVars('texteArticle', 7);
        $articles->merge();
        $odf->mergeSegment($articles);

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertStringNotContainsString('{titre}', $content);
        self::assertStringNotContainsString('{titreArticle}', $content);
        self::assertStringContainsString('3.5', $content);
        self::assertStringContainsString('>7<', $content);
    }

    public function testUnknownVariableThrows(): void
    {
        $odf = new Odf($this->fixture('variables.odt'));

        $this->expectException(OdfException::class);
        $odf->setVars('unknown', 'value');
    }

    public function testVariableExists(): void
    {
        $odf = new Odf($this->fixture('variables.odt'));

        self::assertTrue($odf->variableExists('titre'));
        self::assertFalse($odf->variableExists('unknown'));
    }

    #[DataProvider('zipProxyProvider')]
    public function testSegmentIsRepeated(string $zipProxy): void
    {
        $odf = new Odf($this->fixture('segment.odt'), ['ZIP_PROXY' => $zipProxy]);
        $odf->setVars('titre', 'Articles');
        $odf->setVars('message', 'Some articles');

        self::assertTrue($odf->segmentExists('articles'));
        self::assertFalse($odf->segmentExists('unknown'));

        $articles = $odf->setSegment('articles');
        foreach (['PHP', 'MySQL', 'Apache'] as $title) {
            $articles->titreArticle($title);
            $articles->setVars('texteArticle', 'About ' . $title);
            $articles->merge();
        }
        $odf->mergeSegment($articles);

        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        foreach (['PHP', 'MySQL', 'Apache'] as $title) {
            self::assertStringContainsString('About ' . $title, $content);
        }
        self::assertSame(3, substr_count($content, 'About '));
        self::assertStringNotContainsString('[!-- BEGIN articles --]', $content);
        self::assertStringNotContainsString('{titreArticle}', $content);
    }

    public function testNestedSegments(): void
    {
        $odf = new Odf($this->fixture('nested-segments.odt'));
        $odf->setVars('titre', 'Catalogue');
        $categories = $odf->setSegment('categories');
        self::assertTrue($categories->hasChildren());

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

        self::assertStringContainsString('Category 2', $content);
        self::assertStringContainsString('Article 2.3', $content);
        self::assertStringContainsString('Comment 2.2', $content);
        self::assertSame(6, substr_count($content, 'Article '));
        self::assertStringNotContainsString('[!-- BEGIN', $content);
    }

    #[DataProvider('zipProxyProvider')]
    public function testImageIsEmbedded(string $zipProxy): void
    {
        $odf = new Odf($this->fixture('variables.odt'), ['ZIP_PROXY' => $zipProxy]);
        $odf->setImage('titre', $this->fixture('php.gif'));
        $odf->setVars('message', 'With a picture');

        $output = $this->save($odf);

        self::assertStringContainsString('xlink:href="Pictures/php.gif"', $this->readFromOdt($output, 'content.xml'));
        self::assertStringContainsString('manifest:full-path="Pictures/php.gif"', $this->readFromOdt($output, 'META-INF/manifest.xml'));
        self::assertSame(file_get_contents($this->fixture('php.gif')), $this->readFromOdt($output, 'Pictures/php.gif'));
    }

    public function testImageInSegmentIsEmbedded(): void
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

        self::assertStringContainsString('xlink:href="Pictures/php.gif"', $this->readFromOdt($output, 'content.xml'));
        self::assertSame(file_get_contents($this->fixture('php.gif')), $this->readFromOdt($output, 'Pictures/php.gif'));
    }

    public function testSegmentCanBeBuiltDirectly(): void
    {
        $odf = new Odf($this->fixture('segment.odt'));
        $segment = new Segment('articles', '<text:p>{titreArticle}</text:p>', $odf);

        self::assertSame('articles', $segment->getName());
        $segment->titreArticle('Direct');
        self::assertSame('<text:p>Direct</text:p>', $segment->merge());
    }

    public function testConfiguration(): void
    {
        $odf = new Odf($this->fixture('variables.odt'), ['DELIMITER_LEFT' => '[[']);

        self::assertSame('[[', $odf->getConfig('DELIMITER_LEFT'));
        self::assertSame('}', $odf->getConfig('DELIMITER_RIGHT'));
        self::assertFalse($odf->getConfig('UNKNOWN'));
    }

    public function testInvalidZipProxyThrows(): void
    {
        $this->expectException(OdfException::class);
        new Odf($this->fixture('variables.odt'), ['ZIP_PROXY' => \stdClass::class]);
    }

    public function testMissingTemplateThrows(): void
    {
        $this->expectException(OdfException::class);
        new Odf(__DIR__ . '/fixtures/missing.odt');
    }

    public function testTemporaryFileIsRemoved(): void
    {
        $odf = new Odf($this->fixture('variables.odt'));
        $tmpfile = $odf->getTmpfile();
        self::assertFileExists($tmpfile);

        unset($odf);

        self::assertFileDoesNotExist($tmpfile);
    }

    /**
     * cybermonde/odtphp#29: LibreOffice splits the tags with formatting markup.
     */
    public function testTagsSplitByLibreOfficeAreRepaired(): void
    {
        $odf = new Odf($this->fixture('split-tags.odt'));
        self::assertTrue($odf->variableExists('name'));
        self::assertTrue($odf->segmentExists('items'));

        $odf->setVars('name', 'World');
        $items = $odf->setSegment('items');
        foreach (['first', 'second'] as $item) {
            $items->setVars('item', $item);
            $items->merge();
        }
        $odf->mergeSegment($items);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertStringContainsString('Hello World<text:span text:style-name="T1"></text:span>!', $content);
        self::assertStringContainsString('- first', $content);
        self::assertStringContainsString('- second', $content);
        self::assertStringNotContainsString('[!--', $content);
        self::assertWellFormed($content);
    }

    /**
     * cybermonde/odtphp#33
     */
    public function testIteratorWalksThroughTheChildSegments(): void
    {
        $odf = new Odf($this->fixture('iterator.odt'));
        $names = [];
        foreach ($odf->setSegment('index')->getIterator() as $segment) {
            $names[] = $segment->getName();
        }

        self::assertSame(['c1', 'c2'], $names);
    }

    /**
     * cybermonde/odtphp#32
     */
    public function testInvalidImagesAreExplained(): void
    {
        $odf = new Odf($this->fixture('images.odt'));
        try {
            $odf->setImage('logo', '/nonexistent/photo.jpg');
            self::fail('An OdfException should have been thrown.');
        } catch (OdfException $e) {
            self::assertStringContainsString("'/nonexistent/photo.jpg': the file does not exist", $e->getMessage());
        }

        $this->expectException(OdfException::class);
        $this->expectExceptionMessage('unsupported image format');
        $odf->setImageMm('logo', $this->fixture('variables.odt'));
    }

    /**
     * cybermonde/odtphp#14 and #16: the images must be declared in the manifest, once,
     * whatever its layout (this one is on a single line, with another attribute order).
     */
    #[DataProvider('zipProxyProvider')]
    public function testImagesAreDeclaredOnceInTheManifest(string $zipProxy): void
    {
        $odf = new Odf($this->fixture('images.odt'), ['ZIP_PROXY' => $zipProxy]);
        $odf->setImage('logo', $this->fixture('images/red.png'));
        $odf->setImagePixel('other', $this->fixture('images/other/red.png'));
        // Saving twice must not declare the images twice.
        $this->save($odf);
        $output = $this->save($odf);

        $manifest = $this->readFromOdt($output, 'META-INF/manifest.xml');
        self::assertWellFormed($manifest);
        self::assertSame(1, substr_count($manifest, 'manifest:full-path="Pictures/red.png" manifest:media-type="image/png"'));
        self::assertSame(1, substr_count($manifest, 'manifest:full-path="Pictures/red-2.png" manifest:media-type="image/png"'));
        // Two images with the same name don't overwrite each other.
        self::assertSame(file_get_contents($this->fixture('images/red.png')), $this->readFromOdt($output, 'Pictures/red.png'));
        self::assertSame(file_get_contents($this->fixture('images/other/red.png')), $this->readFromOdt($output, 'Pictures/red-2.png'));
    }

    /**
     * cybermonde/odtphp#9: images in a repeated segment.
     */
    #[DataProvider('zipProxyProvider')]
    public function testImagesInARepeatedSegment(string $zipProxy): void
    {
        $odf = new Odf($this->fixture('segment-images.odt'), ['ZIP_PROXY' => $zipProxy]);
        $rows = $odf->setSegment('rows');
        foreach (['one', 'two', 'three'] as $name) {
            $rows->setVars('name', $name);
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
        }
        $odf->mergeSegment($rows);
        $output = $this->save($odf);

        $content = $this->readFromOdt($output, 'content.xml');
        self::assertWellFormed($content);
        self::assertSame(3, substr_count($content, 'text:anchor-type="as-char"'));
        self::assertSame(3, substr_count($content, 'xlink:href="Pictures/red.png"'));
        self::assertSame(1, substr_count($this->readFromOdt($output, 'META-INF/manifest.xml'), 'Pictures/red.png'));
    }

    public function testImageFrameAttributes(): void
    {
        $odf = new Odf($this->fixture('images.odt'));
        $odf->setImage('logo', $this->fixture('images/red.png'), 2);
        $odf->setImageMm('other', $this->fixture('php.gif'), -1, 40);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertStringContainsString('text:anchor-type="page" text:anchor-page-number="2" svg:x="0cm" svg:y="0cm"', $content);
        // The height follows the width when only the width is given.
        [$width, $height] = getimagesize($this->fixture('php.gif'));
        self::assertStringContainsString(sprintf('svg:width="40.00mm" svg:height="%smm"', number_format(40 * $height / $width, 2, '.', '')), $content);
    }

    public function testImagePathWithoutDirectory(): void
    {
        $odf = new Odf($this->fixture('images.odt'));
        $cwd = getcwd();
        chdir($this->fixture('images'));
        try {
            $odf->setImage('logo', 'red.png');
        } finally {
            chdir($cwd);
        }
        $output = $this->save($odf);

        self::assertStringContainsString('xlink:href="Pictures/red.png"', $this->readFromOdt($output, 'content.xml'));
        self::assertSame(file_get_contents($this->fixture('images/red.png')), $this->readFromOdt($output, 'Pictures/red.png'));
    }

    /**
     * The static text of a segment stays escaped, and the values are not read as
     * back references.
     */
    public function testSegmentWithEntitiesAndDollarSigns(): void
    {
        $odf = new Odf($this->fixture('segment-entities.odt'));
        $rows = $odf->setSegment('rows');
        foreach (['$10', 'C:\\1\\0'] as $price) {
            $rows->setVars('price', $price);
            $rows->merge();
        }
        $odf->mergeSegment($rows);
        $content = $this->readFromOdt($this->save($odf), 'content.xml');

        self::assertWellFormed($content);
        self::assertStringContainsString('Q&amp;A &lt;b&gt; $10', $content);
        self::assertStringContainsString('Q&amp;A &lt;b&gt; C:\\1\\0', $content);
    }

    public function testTemplateWithoutMetaXml(): void
    {
        $odf = new Odf($this->fixture('without-meta.odt'));
        $odf->setVars('title', 'No meta');

        self::assertStringContainsString('No meta', $this->readFromOdt($this->save($odf), 'content.xml'));
    }

    /**
     * Variables of the headers and footers are in styles.xml.
     */
    public function testVariablesOfHeadersAndFooters(): void
    {
        $odf = new Odf($this->fixture('header.odt'));
        self::assertTrue($odf->variableExists('company'));

        $odf->setVars('company', 'ACME');
        $styles = $this->readFromOdt($this->save($odf), 'styles.xml');

        self::assertStringContainsString('<style:header><text:p>ACME</text:p></style:header>', $styles);
    }

    /**
     * The entries added to the manifest use the prefix of the manifest.
     */
    public function testManifestWithAnotherPrefix(): void
    {
        $odf = new Odf($this->fixture('manifest-other-prefix.odt'));
        $odf->setImage('logo', $this->fixture('images/red.png'));
        $manifest = $this->readFromOdt($this->save($odf), 'META-INF/manifest.xml');

        self::assertWellFormed($manifest);
        self::assertStringContainsString('<m:file-entry m:full-path="Pictures/red.png" m:media-type="image/png"/>', $manifest);
    }

    /**
     * The lengths must use a decimal point whatever the locale.
     */
    public function testImageSizesDoNotDependOnTheLocale(): void
    {
        $previous = (string) setlocale(LC_ALL, '0');
        $locale = setlocale(LC_ALL, ['de_DE.UTF-8', 'de_DE.utf8', 'de_DE', 'fr_FR.UTF-8', 'fr_FR.utf8', 'fr_FR']);
        if ($locale === false || localeconv()['decimal_point'] !== ',') {
            setlocale(LC_ALL, $previous);
            self::markTestSkipped('No locale with a decimal comma is installed.');
        }
        try {
            $odf = new Odf($this->fixture('images.odt'));
            $odf->setImage('logo', $this->fixture('images/red.png'));
            $odf->setImage('other', $this->fixture('php.gif'), 1, 1.5, null, 0.5, 2.25);
            $content = $this->readFromOdt($this->save($odf), 'content.xml');
        } finally {
            setlocale(LC_ALL, $previous);
        }

        self::assertWellFormed($content);
        self::assertDoesNotMatchRegularExpression('/svg:(?:x|y|width|height)="[^"]*,/', $content, 'Lengths must use a decimal point.');
        self::assertStringContainsString('svg:x="0.5cm" svg:y="2.25cm" svg:width="1.5cm"', $content);
    }

    /**
     * cybermonde/odtphp#37: no notice nor deprecation, with both ZIP backends.
     */
    #[DataProvider('zipProxyProvider')]
    public function testNoNoticeNorDeprecation(string $zipProxy): void
    {
        $errors = [];
        set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$errors): bool {
            if (error_reporting() & $level) {
                $errors[] = "$message at $file:$line";
            }

            return true;
        });
        $previous = error_reporting(-1);
        try {
            $odf = new Odf($this->fixture('nested-segments.odt'), ['ZIP_PROXY' => $zipProxy]);
            $odf->setVars('titre', "Caf\xE9", true, 'ISO-8859-1');
            $categories = $odf->setSegment('categories');
            foreach ($categories as $child) {
                $child->getName();
            }
            $categories->setVars('TitreCategorie', 'Category');
            $categories->articles->titreArticle('Article');
            $categories->articles->date(null);
            $categories->articles->merge();
            $categories->commentaires->texteCommentaire('Comment');
            $categories->commentaires->merge();
            $categories->merge();
            $odf->mergeSegment($categories);
            $output = $this->save($odf);

            $odf = new Odf($this->fixture('segment-images.odt'), ['ZIP_PROXY' => $zipProxy]);
            $rows = $odf->setSegment('rows');
            $rows->setVars('name', 'Name');
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
            $odf->mergeSegment($rows);
            $this->save($odf);
        } finally {
            error_reporting($previous);
            restore_error_handler();
        }

        self::assertSame([], $errors);
        self::assertStringContainsString('Article', $this->readFromOdt($output, 'content.xml'));
    }

    /**
     * cybermonde/odtphp#23: PclZip must not write in the working directory.
     */
    public function testPclZipDoesNotWriteInTheWorkingDirectory(): void
    {
        self::assertSame(rtrim(sys_get_temp_dir(), '/\\') . '/', PCLZIP_TEMPORARY_DIR);

        $directory = sys_get_temp_dir() . '/odtphp_cwd_' . uniqid();
        mkdir($directory);
        $cwd = (string) getcwd();
        chdir($directory);
        chmod($directory, 0555);
        try {
            $odf = new Odf($this->fixture('segment-images.odt'), ['ZIP_PROXY' => PclZipProxy::class]);
            $rows = $odf->setSegment('rows');
            $rows->setVars('name', 'Name');
            $rows->setImage('pic', $this->fixture('images/red.png'));
            $rows->merge();
            $odf->mergeSegment($rows);
            $output = $this->save($odf);
        } finally {
            chdir($cwd);
            chmod($directory, 0755);
            $left = array_values(array_diff((array) scandir($directory), ['.', '..']));
            foreach ($left as $file) {
                @unlink($directory . '/' . $file);
            }
            @rmdir($directory);
        }

        self::assertSame([], $left);
        self::assertStringContainsString('Pictures/red.png', $this->readFromOdt($output, 'META-INF/manifest.xml'));
    }

    protected function tearDown(): void
    {
        foreach ($this->outputs as $output) {
            if (file_exists($output)) {
                unlink($output);
            }
        }
        $this->outputs = [];
    }

    private function fixture(string $name): string
    {
        return __DIR__ . '/fixtures/' . $name;
    }

    private function save(Odf $odf): string
    {
        $output = tempnam(sys_get_temp_dir(), 'odtphp_test_') . '.odt';
        $this->outputs[] = $output;
        $odf->saveToDisk($output);
        self::assertFileExists($output);

        return $output;
    }

    private static function assertWellFormed(string $xml): void
    {
        $previous = libxml_use_internal_errors(true);
        $loaded = (new \DOMDocument())->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        self::assertTrue($loaded, 'The XML should be well-formed.');
    }

    private function readFromOdt(string $file, string $name): string
    {
        $zip = new \PclZip($file);
        $extraction = $zip->extract(PCLZIP_OPT_BY_NAME, $name, PCLZIP_OPT_EXTRACT_AS_STRING);
        self::assertIsArray($extraction);
        self::assertCount(1, $extraction, sprintf('"%s" should exist in the document.', $name));

        return $extraction[0]['content'];
    }
}
