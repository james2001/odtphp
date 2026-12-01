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

    private function readFromOdt(string $file, string $name): string
    {
        $zip = new \PclZip($file);
        $extraction = $zip->extract(PCLZIP_OPT_BY_NAME, $name, PCLZIP_OPT_EXTRACT_AS_STRING);
        self::assertIsArray($extraction);
        self::assertCount(1, $extraction, sprintf('"%s" should exist in the document.', $name));

        return $extraction[0]['content'];
    }
}
