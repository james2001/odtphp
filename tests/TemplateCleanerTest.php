<?php

namespace Odtphp\Tests;

use Odtphp\TemplateCleaner;
use PHPUnit\Framework\TestCase;

class TemplateCleanerTest extends TestCase
{
    public static function provider()
    {
        $bold = '<text:span text:style-name="T1">';

        return array(
            'variable' => array(
                '<text:p>{na' . $bold . 'me</text:span>}</text:p>',
                '<text:p>{name}' . $bold . '</text:span></text:p>',
            ),
            'variable across two spans' => array(
                '<text:p>' . $bold . 'x {na</text:span>' . $bold . 'me} y</text:span></text:p>',
                '<text:p>' . $bold . 'x {name}</text:span>' . $bold . ' y</text:span></text:p>',
            ),
            'delimiter split' => array(
                '<text:p>{' . $bold . 'name</text:span>}</text:p>',
                '<text:p>{name}' . $bold . '</text:span></text:p>',
            ),
            'bookmark' => array(
                '<text:p>{na<text:bookmark text:name="b"/>me}</text:p>',
                '<text:p>{name}<text:bookmark text:name="b"/></text:p>',
            ),
            'segment marker' => array(
                '<text:p>[!-- ' . $bold . 'BEGIN</text:span> ro' . $bold . 'ws</text:span> --]</text:p>',
                '<text:p>[!-- BEGIN rows --]' . $bold . '</text:span>' . $bold . '</text:span></text:p>',
            ),
            'end marker' => array(
                '<text:p>[!-- E' . $bold . 'ND rows --</text:span>]</text:p>',
                '<text:p>[!-- END rows --]' . $bold . '</text:span></text:p>',
            ),
            'tags already whole' => array(
                '<text:p>' . $bold . '{name}</text:span> [!-- BEGIN rows --]</text:p>',
                '<text:p>' . $bold . '{name}</text:span> [!-- BEGIN rows --]</text:p>',
            ),
            'braces around text with spaces' => array(
                '<text:p>{not ' . $bold . 'a</text:span> tag}</text:p>',
                '<text:p>{not ' . $bold . 'a</text:span> tag}</text:p>',
            ),
            'paragraph boundary' => array(
                '<text:p>{na</text:p><text:p>me}</text:p>',
                '<text:p>{na</text:p><text:p>me}</text:p>',
            ),
        );
    }

    /**
     * @dataProvider provider
     */
    public function testClean($xml, $expected)
    {
        $this->assertSame($expected, TemplateCleaner::clean($xml, '{', '}'));
    }

    public function testCustomDelimiters()
    {
        $xml = '<text:p>[[na<text:span text:style-name="T1">me]</text:span>]</text:p>';

        $this->assertSame(
            '<text:p>[[name]]<text:span text:style-name="T1"></text:span></text:p>',
            TemplateCleaner::clean($xml, '[[', ']]')
        );
    }
}
