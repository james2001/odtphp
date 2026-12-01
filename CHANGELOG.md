Changelog
=========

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
