odtphp
======

[![CI](https://github.com/james2001/odtphp/actions/workflows/ci.yml/badge.svg?branch=1.x)](https://github.com/james2001/odtphp/actions/workflows/ci.yml)
[![Latest Stable Version](https://img.shields.io/packagist/v/james2001/odtphp)](https://packagist.org/packages/james2001/odtphp)
[![Total Downloads](https://img.shields.io/packagist/dt/james2001/odtphp)](https://packagist.org/packages/james2001/odtphp)
[![License](https://img.shields.io/packagist/l/james2001/odtphp)](LICENSE)

Fill OpenDocument Text (`.odt`) templates from PHP: replace `{variables}`, repeat
`[!-- BEGIN segment --]…[!-- END segment --]` blocks (nested blocks too) and insert images.
The generated documents open in LibreOffice, OpenOffice, Microsoft Word, etc.

`james2001/odtphp` is a maintained fork of [cybermonde/odtphp](https://github.com/cybermonde/odtphp)
that includes the work of [sboden/odtphp](https://github.com/sboden/odtphp).

Versions
--------

| Version | Branch | PHP           | Based on                                       | Status                 |
|---------|--------|---------------|------------------------------------------------|------------------------|
| 2.x     | `2.x`  | 8.1 and later | sboden/odtphp 3.2                              | Active                 |
| 1.x     | `1.x`  | 5.3.3 to 8.x  | cybermonde/odtphp `master` + sboden/odtphp 2.2 | Maintenance (bugfixes) |

You are reading the documentation of the **1.x** branch.

`composer require james2001/odtphp` installs the most recent version compatible with your PHP version.

For Symfony applications, see [james2001/odtbundle](https://github.com/james2001/odtbundle).

Installation
------------

```shell
composer require james2001/odtphp
```

The default ZIP backend needs the `zip` extension. Without it, use the bundled PclZip backend:
`new Odf('template.odt', array('ZIP_PROXY' => 'Odtphp\Zip\PclZipProxy'))`.

Usage
-----

In the template, write variables between braces (`{title}`) and surround repeated blocks with
`[!-- BEGIN articles --]` and `[!-- END articles --]`.

```php
use Odtphp\Odf;

$odf = new Odf('template.odt');
$odf->setVars('title', 'My articles', true, 'UTF-8');

$articles = $odf->setSegment('articles');
foreach ($items as $item) {
    $articles->setVars('name', $item['name'], true, 'UTF-8');
    $articles->setImage('picture', $item['picture_path']);
    $articles->merge();
}
$odf->mergeSegment($articles);

$odf->saveToDisk('/path/to/result.odt');
// or send it to the browser: $odf->exportAsAttachedFile('result.odt');
```

LibreOffice sometimes stores a tag in several pieces (`{na<text:span …>me</text:span>}`), for instance
after a spell check or when part of it was retyped. odtphp repairs these tags when it opens the template.

Images must be local files (`setImage($key, $path, $page = -1, $width = null, $height = null, $offsetX = null, $offsetY = null)`,
sizes in centimeters). Give only the width or only the height to keep the aspect ratio.

**Charset:** for backward compatibility, the 1.x branch expects **ISO-8859-1** strings by default.
Pass `'UTF-8'` as the fourth argument of `setVars()` for UTF-8 strings (2.x uses UTF-8 by default).

Configuration keys (second argument of `new Odf()`):

| Key               | Default                    | Description                                    |
|-------------------|----------------------------|------------------------------------------------|
| `ZIP_PROXY`       | `Odtphp\Zip\PhpZipProxy`   | ZIP backend (`Odtphp\Zip\PclZipProxy` also available) |
| `DELIMITER_LEFT`  | `{`                        | Left delimiter of variables                    |
| `DELIMITER_RIGHT` | `}`                        | Right delimiter of variables                   |
| `PATH_TO_TMP`     | `sys_get_temp_dir()`       | Directory of the temporary working files       |

More examples in the [`examples`](examples) directory and in the
[original documentation](documentation/odtphp_documentation.pdf) (French).

Migrating from another odtphp package
-------------------------------------

* From `cybermonde/odtphp` `dev-master` or `sboden/odtphp` 2.x: same classes, replace the package
  (`composer remove sboden/odtphp && composer require james2001/odtphp`).
* From `cybermonde/odtphp` 1.x: the classes are now namespaced, replace `Odf` by `Odtphp\Odf`
  and `Segment` by `Odtphp\Segment`.

These packages declare the same classes, so Composer refuses to install them together.

Tests
-----

```shell
composer install
vendor/bin/phpunit
```

Credits
-------

odtphp was created by Julien Pauli, Olivier Booklage and Vincent Brouté (odtphp.com, Anaska), with
Cyril Pierre de Geyer. It includes fixes by Vikas Mahajan, the packaging of
[cybermonde](https://github.com/cybermonde/odtphp) and the PHP 8 work of
[sboden](https://github.com/sboden/odtphp). The bundled PclZip library is by Vincent Blavet (LGPL).

License
-------

GPL-3.0, see [LICENSE](LICENSE).
