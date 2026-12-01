Changelog
=========

2.0.0
-----

Based on sboden/odtphp 3.2.1 (PHP 8 rewrite). See "Upgrading from 1.x" in the README.

* Requires PHP 8.1 or later; tested up to PHP 8.6.
* `setVars()` uses UTF-8 by default (was ISO-8859-1).
* New methods from sboden/odtphp: `setImageMm()`, `setImagePixel()`, `setCustomProperty()`,
  `customPropertyExists()`, `getAllConfig()`.
* Fix values in another charset being corrupted by `setVars()`: they are converted to UTF-8 before
  being escaped. The 1.x charset name `'ISO-8859'` is accepted as an alias of `'ISO-8859-1'`.
* Fix `Segment::setVars()` with a `null` value (deprecated since PHP 8.1).
* Fix `Odf::getConfig()` throwing a `TypeError` for an unknown key or a non-string value.
* Replace `is_integer()` in PclZip (deprecated in PHP 8.6).

1.0.0
-----

First release as `james2001/odtphp`, based on cybermonde/odtphp `master` and sboden/odtphp 2.2.1.

* Supports PHP 5.3.3 to 8.x, without deprecation notices up to PHP 8.6.
* Fix ISO-8859-1 values being emptied by `setVars()` (with the default charset) on PHP 5.4 and later:
  values are converted to UTF-8 before being escaped.
* Escaping and decoding use the same rules (UTF-8, `ENT_QUOTES | ENT_SUBSTITUTE`) on every PHP version.
* Fix `Odf::variableExists()`, which always returned `false`.
* Replace `utf8_encode()` (deprecated in PHP 8.2) and `is_integer()` (deprecated in PHP 8.6).
* Declare a conflict with `cybermonde/odtphp` and `sboden/odtphp`, which define the same classes.
* Add a PHPUnit test suite and a GitHub Actions CI.
