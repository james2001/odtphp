Changelog
=========

1.0.1
-----

Fixes for the issues reported on cybermonde/odtphp.

* Repair the tags that LibreOffice splits with formatting markup: a variable or a segment marker that
  was partly formatted, spell-checked or retyped was not found
  ([cybermonde/odtphp#29](https://github.com/cybermonde/odtphp/issues/29)).
* Images ([#9](https://github.com/cybermonde/odtphp/issues/9), [#14](https://github.com/cybermonde/odtphp/issues/14),
  [#16](https://github.com/cybermonde/odtphp/issues/16), [#32](https://github.com/cybermonde/odtphp/issues/32)):
  * each image is declared once in the manifest, before its closing tag, whatever the layout of the manifest:
    LibreOffice no longer asks to repair the document;
  * `Segment::setImage()` creates a valid frame: by default it anchored the image to an empty page
    number, at offsets without values;
  * two images with the same file name no longer overwrite each other, and a path without directory
    (`setImage('logo', 'logo.png')`) works;
  * the exception tells which file is invalid and why;
  * sizes are written without depending on the locale, a missing width or height follows the aspect ratio,
    and images anchored to a page get a 0 offset by default;
  * `Segment::merge()` no longer opens the document for every row: the images are added when saving.
* `Segment::getIterator()` walks through the child segments instead of throwing an exception
  ([#33](https://github.com/cybermonde/odtphp/issues/33)).
* `&amp;` or `&lt;` in the static text of a segment made the document unreadable.
* `$1` or `\1` in a value of a segment was read as a back reference.
* The examples load the classes with Composer ([#30](https://github.com/cybermonde/odtphp/issues/30)), and the
  form example handles accents.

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
