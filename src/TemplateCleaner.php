<?php

namespace Odtphp;

/**
 * Repairs the tags that an office suite split with formatting markup.
 *
 * LibreOffice often stores "{name}" as "{na<text:span ...>me</text:span>}"
 * (spell checking, autocorrection, editing session ids...), and odtphp could not
 * find the tag any more. The markup found inside a variable or a segment marker
 * is moved right after it: the visible text doesn't change, and the XML stays
 * well-formed because the tags keep their order.
 */
final class TemplateCleaner
{
    /**
     * Markup that may be found inside a tag.
     */
    const INLINE_TAG = '(?:<text:span\b[^>]*>|</text:span>|<text:bookmark(?:-start|-end)?\b[^>]*/>|<text:soft-page-break/>)';

    /**
     * Longest tag (delimiters included) that is repaired.
     */
    const MAX_LENGTH = 200;

    /**
     * @param string $xml   content.xml or styles.xml
     * @param string $left  left delimiter of the variables
     * @param string $right right delimiter of the variables
     *
     * @return string
     */
    public static function clean($xml, $left, $right)
    {
        if (!preg_match('#<text:span\b|<text:bookmark|<text:soft-page-break#', $xml)) {
            return $xml;
        }
        $tag = self::INLINE_TAG;
        $callback = array(__CLASS__, 'moveMarkup');

        $marker = '#' . self::literal('[!-- ') . $tag . '*(?:' . self::literal('BEGIN') . '|' . self::literal('END') . ')'
            . $tag . '*' . self::literal(' ') . '(?:[^\s<>\[\]]|' . $tag . ')+?' . self::literal(' --]') . '#';
        $cleaned = preg_replace_callback($marker, $callback, $xml);
        if ($cleaned !== null) {
            $xml = $cleaned;
        }

        $excluded = preg_quote($left . $right, '#');
        $variable = '#' . self::literal($left) . '(?:[^\s<>' . $excluded . ']|' . $tag . ')+?' . self::literal($right) . '#';
        $cleaned = preg_replace_callback($variable, $callback, $xml);

        return $cleaned !== null ? $cleaned : $xml;
    }

    /**
     * @internal callback of clean()
     *
     * @param array $match
     *
     * @return string
     */
    public static function moveMarkup(array $match)
    {
        if (false === strpos($match[0], '<')) {
            return $match[0];
        }
        $text = preg_replace('#<[^>]*>#', '', $match[0]);
        if (strlen($text) > self::MAX_LENGTH) {
            return $match[0];
        }
        preg_match_all('#<[^>]*>#', $match[0], $tags);

        return $text . implode('', $tags[0]);
    }

    /**
     * Regular expression matching $text, with inline markup allowed between its characters.
     *
     * @param string $text
     *
     * @return string
     */
    private static function literal($text)
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            $chars = str_split($text);
        }
        $quoted = array();
        foreach ($chars as $char) {
            $quoted[] = preg_quote($char, '#');
        }

        return implode(self::INLINE_TAG . '*', $quoted);
    }
}
