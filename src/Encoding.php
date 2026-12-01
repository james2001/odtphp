<?php

namespace Odtphp;

/**
 * Charset helpers.
 *
 * @internal
 */
final class Encoding
{
    /**
     * Converts an ISO-8859-1 string to UTF-8.
     *
     * Same result as utf8_encode(), which is deprecated since PHP 8.2,
     * without requiring the mbstring or iconv extensions.
     *
     * @param string $value
     *
     * @return string
     */
    public static function latin1ToUtf8($value)
    {
        $value = (string) $value;
        $result = '';
        $length = strlen($value);
        for ($i = 0; $i < $length; ++$i) {
            $code = ord($value[$i]);
            if ($code < 0x80) {
                $result .= $value[$i];
            } else {
                $result .= chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F));
            }
        }

        return $result;
    }

    /**
     * Escapes special XML characters of a UTF-8 string.
     *
     * Same flags and charset on every PHP version (PHP 8.1 defaults), as the
     * defaults of htmlspecialchars() changed in PHP 5.4 and 8.1.
     *
     * @param string $value
     *
     * @return string
     */
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, self::flags(), 'UTF-8');
    }

    /**
     * Decodes HTML entities of a UTF-8 string, with the same rules as escape().
     *
     * @param string $value
     *
     * @return string
     */
    public static function decode($value)
    {
        return html_entity_decode((string) $value, self::flags(), 'UTF-8');
    }

    private static function flags()
    {
        // ENT_SUBSTITUTE only exists since PHP 5.4.
        return defined('ENT_SUBSTITUTE') ? ENT_QUOTES | ENT_SUBSTITUTE : ENT_QUOTES;
    }
}
