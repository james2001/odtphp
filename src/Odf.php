<?php

declare(strict_types=1);

namespace Odtphp;

use Odtphp\Exceptions\OdfException;
use Odtphp\Zip\PclZipProxy;
use Odtphp\Zip\PhpZipProxy;
use Odtphp\Zip\ZipInterface;
use Odtphp\Segment;
use Odtphp\AllowDynamicProperties;

/**
 * ODT (OpenDocument Text) templating class.
 *
 * This class provides functionality to generate and manipulate ODT documents
 * through templating. It supports variable substitution, segment management,
 * and image handling within ODT files.
 *
 * @license GPL
 * @copyright 2008 - Julien Pauli - Cyril PIERRE de GEYER - Anaska
 */
#[AllowDynamicProperties]
class Odf {
  /**
   * Zip file handler.
   *
   * @var \Odtphp\Zip\ZipInterface
   */
  protected ZipInterface $file;

  /**
   * Conversion ratio from pixels to centimeters.
   */
  protected const PIXEL_TO_CM = 0.026458333;

  /**
   * Default configuration values.
   *
   * @var array<string, mixed>
   */
  protected array $config = [
        'ZIP_PROXY' => PhpZipProxy::class,
        'DELIMITER_LEFT' => '{',
        'DELIMITER_RIGHT' => '}',
        'PATH_TO_TMP' => NULL
    ];

  /**
   * Content of the content.xml file.
   */
  protected string $contentXml = '';

  /**
   * Content of the manifest.xml file.
   */
  protected string $manifestXml = '';

  /**
   * Content of the styles.xml file.
   */
  protected string $stylesXml = '';

  /**
   * Content of the meta.xml file.
   */
  protected string $metaXml = '';

  /**
   * Temporary file path.
   */
  protected string $tmpfile = '';

  /**
   * Array of images used in the document.
   *
   * @var array<string, mixed>
   */
  protected array $images = [];

  /**
   * Media type of each image, by name in Pictures/.
   *
   * @var array<string, string>
   */
  protected array $imageTypes = [];

  /**
   * Template variables.
   *
   * @var array<string, mixed>
   */
  protected array $vars = [];

  /**
   * Manifest variables for image tracking.
   *
   * @var array<string, string>
   */
  protected array $manifestVars = [];

  /**
   * Document segments.
   *
   * @var array<int, Segment>
   */
  protected array $segments = [];

  /**
   * Initialize ODT document handling.
   *
   * @param string $filename
   *   Path to the ODT template file to process.
   * @param array<string, mixed> $config
   *   Configuration options for document processing.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the ODT file cannot be initialized or processed.
   */
  public function __construct(
    protected readonly string $filename,
    array $config = [],
  ) {
    // Merge and validate configuration.
    $this->config = $this->mergeAndValidateConfig($config);

    // Set default temporary directory if not provided.
    if ($this->config['PATH_TO_TMP'] === NULL) {
      $this->config['PATH_TO_TMP'] = sys_get_temp_dir();
    }

    // Validate configuration components.
    $this->validateTemporaryDirectory();
    $this->validateZipProxy();

    // Initialize properties and process file.
    $this->initializeProperties();
    $this->processZipFile();
  }

  /**
   * Merge and validate configuration options.
   *
   * @param array<string, mixed> $config
   *   User-provided configuration.
   *
   * @return array<string, mixed>
   *   Validated configuration array with default values merged.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If configuration is invalid or cannot be processed.
   */
  private function mergeAndValidateConfig(array $config): array {
    // Start with default configuration.
    $mergedConfig = $this->config;

    // Merge user configuration.
    foreach ($config as $key => $value) {
      $mergedConfig[$key] = $value;
    }

    return $mergedConfig;
  }

  /**
   * Validate temporary directory configuration.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If the temporary directory is invalid or inaccessible.
   */
  private function validateTemporaryDirectory(): void {
    $path = $this->config['PATH_TO_TMP'];

    if (!is_string($path)) {
      throw new OdfException('Temporary directory path must be a string');
    }

    $path = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if (!is_dir($path)) {
      throw new OdfException('Temporary directory does not exist');
    }

    if (!is_writable($path)) {
      throw new OdfException('Temporary directory is not writable');
    }

    $this->config['PATH_TO_TMP'] = $path;
  }

  /**
   * Validate ZIP proxy configuration.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If the ZIP proxy class is invalid or does not implement the required interface.
   *
   * @return void
   *   Validates the ZIP proxy class configuration.
   */
  private function validateZipProxy(): void {
    $zipProxyClass = $this->config['ZIP_PROXY'];

    if (!class_exists($zipProxyClass)) {
      throw new OdfException("ZIP proxy class does not exist: $zipProxyClass");
    }

    if (!is_subclass_of($zipProxyClass, ZipInterface::class)) {
      throw new OdfException("$zipProxyClass must implement ZipInterface");
    }
  }

  /**
   * Initialize object properties with default values.
   *
   * @return void
   *   Initializes all internal object properties to their default values.
   */
  private function initializeProperties(): void {
    $this->contentXml = '';
    $this->manifestXml = '';
    $this->stylesXml = '';
    $this->metaXml = '';
    $this->tmpfile = '';
    $this->images = [];
    $this->vars = [];
    $this->manifestVars = [];
    $this->segments = [];
  }

  /**
   * Process the ZIP file and extract necessary XML contents.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If the file cannot be processed or XML contents cannot be extracted.
   *
   * @return void
   *   Processes the ZIP file and extracts required XML contents.
   */
  private function processZipFile(): void {
    // Validate file existence.
    if (!file_exists($this->filename)) {
      throw new OdfException("File '{$this->filename}' does not exist");
    }

    // Create ZIP handler.
    $zipHandlerClass = $this->config['ZIP_PROXY'];
    $this->file = new $zipHandlerClass($this->config['PATH_TO_TMP']);

    // Open ZIP file.
    if ($this->file->open($this->filename) !== TRUE) {
      throw new OdfException("Error opening file '{$this->filename}'");
    }

    // Extract XML contents.
    $this->extractXmlContents();

    // Close the ZIP file.
    $this->file->close();

    // Create a temporary copy of the file.
    $this->createTemporaryFileCopy();

    // Process row segments.
    $this->moveRowSegments();
  }

  /**
   * Extract XML contents from the ZIP file.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If XML content extraction fails or required files are missing.
   *
   * @return void
   *   Extracts and stores XML content from the ODT file.
   */
  private function extractXmlContents(): void {
    // Extract content.xml.
    $this->contentXml = $this->file->getFromName('content.xml');
    if ($this->contentXml === FALSE) {
      throw new OdfException("Error during content.xml extraction");
    }

    // Extract manifest.xml.
    $this->manifestXml = $this->file->getFromName('META-INF/manifest.xml');
    if ($this->manifestXml === FALSE) {
      throw new OdfException("Error during manifest.xml extraction");
    }

    // Extract styles.xml.
    $this->stylesXml = $this->file->getFromName('styles.xml');
    if ($this->stylesXml === FALSE) {
      throw new OdfException("Error during styles.xml extraction");
    }

    // Extract meta.xml, which is optional (only needed by the custom properties).
    $metaXml = $this->file->getFromName('meta.xml');
    $this->metaXml = $metaXml === FALSE ? '' : $metaXml;

    // Repair the tags split by the formatting of the office suite.
    $left = (string) $this->config['DELIMITER_LEFT'];
    $right = (string) $this->config['DELIMITER_RIGHT'];
    $this->contentXml = TemplateCleaner::clean($this->contentXml, $left, $right);
    $this->stylesXml = TemplateCleaner::clean($this->stylesXml, $left, $right);
  }

  /**
   * Create a temporary copy of the file for processing.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   If the temporary file cannot be created or copied.
   *
   * @return void
   *   Creates a temporary copy of the ODT file.
   */
  private function createTemporaryFileCopy(): void {
    $this->tmpfile = tempnam($this->config['PATH_TO_TMP'], 'odtphp_');
    if ($this->tmpfile === FALSE) {
      throw new OdfException('Error creating temporary file');
    }
    copy($this->filename, $this->tmpfile);
  }

  /**
   * Delete the temporary file when the object is destroyed.
   *
   * @return void
   *   Cleans up temporary files used during processing.
   */
  public function __destruct() {
    if (file_exists($this->tmpfile)) {
      unlink($this->tmpfile);
    }
  }

  /**
   * Assign a template variable.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Replacement value for the variable.
   * @param bool $encode
   *   Whether to encode special XML characters for safe XML output.
   * @param string $charset
   *   Character set encoding of the input value (defaults to UTF-8).
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the variable is not found in the document.
   *
   * @return $this
   *   The current ODT object for method chaining.
   */
  public function setVars($key, $value, $encode = TRUE, $charset = 'UTF-8'): self {
    $tag = $this->config['DELIMITER_LEFT'] . $key . $this->config['DELIMITER_RIGHT'];
    if (strpos($this->contentXml, $tag) === FALSE && strpos($this->stylesXml, $tag) === FALSE) {
      throw new OdfException("var $key not found in the document");
    }

    // Convert to UTF-8 first: htmlspecialchars() expects UTF-8.
    if ($charset !== 'UTF-8') {
      // 'ISO-8859' was the charset name of odtphp 1.x.
      $value = is_array($value) ? $value : (string) ($value ?? '');
      $value = mb_convert_encoding($value, 'UTF-8', $charset === 'ISO-8859' ? 'ISO-8859-1' : $charset);
    }

    // Handle encoding.
    $value = $encode ? $this->recursiveHtmlspecialchars($value) : $value;

    $this->vars[$tag] = str_replace("\n", "<text:line-break/>", $value);
    return $this;
  }

  /**
   * Set the value of a variable in a template.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Replacement value for the variable.
   * @param bool $encode
   *   Whether to encode special XML characters for safe XML output.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the variable is not found in the document.
   *
   * @return $this
   *   The current ODT object for method chaining.
   */
  public function setVariable($key, $value, $encode = TRUE): self {
    return $this->setVars($key, $value, $encode);
  }

  /**
   * Check if a variable exists in the template.
   *
   * @param string $key
   *   Name of the variable to check for in the template.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the variable check operation fails.
   *
   * @return bool
   *   TRUE if the variable exists in the document, FALSE otherwise.
   */
  public function variableExists($key): bool {
    $tag = $this->config['DELIMITER_LEFT'] . $key . $this->config['DELIMITER_RIGHT'];
    return strpos($this->contentXml, $tag) !== FALSE || strpos($this->stylesXml, $tag) !== FALSE;
  }

  /**
   * Assign a template variable as a picture.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Absolute or relative path to the picture file.
   * @param int $page
   *   Page number to anchor the image to (-1 for as-char anchoring).
   * @param int|null $width
   *   Width of the picture in cm (null to keep original).
   * @param int|null $height
   *   Height of the picture in cm (null to keep original).
   * @param int|null $offsetX
   *   Horizontal offset in cm (ignored if $page is -1).
   * @param int|null $offsetY
   *   Vertical offset in cm (ignored if $page is -1).
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the image cannot be added or processed.
   *
   * @return $this
   *   The current ODT object for method chaining.
   */
  public function setImage($key, $value, $page = -1, $width = NULL, $height = NULL, $offsetX = NULL, $offsetY = NULL): self {
    $this->assertVariableExists($key);
    $xml = $this->imageFrame((string) $value, $page, $width, $height, $offsetX, $offsetY);
    $this->manifestVars[] = $this->imageName((string) $value);
    $this->setVars($key, $xml, FALSE);
    return $this;
  }

  /**
   * Adds an image to the document and returns the frame that displays it.
   *
   * @internal Used by setImage() and Segment::setImage().
   *
   * @param string $path
   *   Path to a local image file.
   * @param int|null $page
   *   Page number to anchor the image to (-1 or NULL for as-char anchoring).
   * @param float|int|null $width
   *   Width in cm (computed from the height, or from the image, if empty).
   * @param float|int|null $height
   *   Height in cm (computed from the width, or from the image, if empty).
   * @param float|int|null $offsetX
   *   Horizontal offset in cm (page anchoring only).
   * @param float|int|null $offsetY
   *   Vertical offset in cm (page anchoring only).
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the file is not a readable image.
   *
   * @return string
   *   The draw:frame element.
   */
  public function imageFrame(string $path, $page = -1, $width = NULL, $height = NULL, $offsetX = NULL, $offsetY = NULL): string {
    [$file, $size] = $this->registerImage($path);
    if (!$width && !$height) {
      [$width, $height] = $size;
      $width *= $this->getPixelToCm();
      $height *= $this->getPixelToCm();
    }
    elseif (!$height) {
      $height = $width * $size[1] / $size[0];
    }
    elseif (!$width) {
      $width = $height * $size[0] / $size[1];
    }
    $offsetX ??= 0;
    $offsetY ??= 0;
    $anchor = $this->isInline($page) ? 'text:anchor-type="as-char"' : "text:anchor-type=\"page\" text:anchor-page-number=\"{$page}\" svg:x=\"{$offsetX}cm\" svg:y=\"{$offsetY}cm\"";
    return $this->frameXml($file, $anchor, "{$width}cm", "{$height}cm");
  }

  /**
   * Name in Pictures/ of an image added with imageFrame().
   *
   * @internal
   *
   * @param string $path
   *   Path of the image.
   *
   * @return string|null
   *   The name, NULL if the image was not added.
   */
  public function imageName(string $path): ?string {
    $realpath = realpath($path);
    return $realpath !== FALSE && isset($this->images[$realpath]) ? $this->images[$realpath] : NULL;
  }

  /**
   * Checks an image file and registers it in the document.
   *
   * @param string $path
   *   Path to a local image file.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the file is not a readable image.
   *
   * @return array{0: string, 1: array<int|string, mixed>}
   *   The name of the image in Pictures/ and the result of getimagesize().
   */
  protected function registerImage(string $path): array {
    if ($path === '' || !is_file($path) || !is_readable($path)) {
      throw new OdfException("Invalid image '$path': the file does not exist or is not readable");
    }
    $size = @getimagesize($path);
    if ($size === FALSE || empty($size[0]) || empty($size[1])) {
      throw new OdfException("Invalid image '$path': unsupported image format");
    }
    $realpath = (string) realpath($path);
    if (!isset($this->images[$realpath])) {
      $name = $this->uniqueImageName(basename($path));
      $this->images[$realpath] = $name;
      $this->imageTypes[$name] = $size['mime'];
    }
    return [$this->images[$realpath], $size];
  }

  /**
   * Name of a new image in Pictures/.
   *
   * Safe characters only, and never the name of another image of the document
   * or of the template.
   *
   * @param string $basename
   *   File name of the image.
   *
   * @return string
   *   The name to use in Pictures/.
   */
  private function uniqueImageName(string $basename): string {
    $basename = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $basename);
    $extension = pathinfo($basename, PATHINFO_EXTENSION);
    $filename = pathinfo($basename, PATHINFO_FILENAME);
    if ($filename === '') {
      $filename = 'image';
    }
    $suffix = $extension === '' ? '' : '.' . $extension;
    $name = $filename . $suffix;
    for ($i = 2; in_array($name, $this->images, TRUE) || str_contains($this->manifestXml, 'full-path="Pictures/' . $name . '"'); ++$i) {
      $name = $filename . '-' . $i . $suffix;
    }
    return $name;
  }

  /**
   * Whether an image is anchored as a character rather than to a page.
   *
   * @param mixed $page
   *   The page argument of the setImage*() methods.
   *
   * @return bool
   *   TRUE for -1 or NULL.
   */
  private function isInline($page): bool {
    return $page === NULL || $page == -1;
  }

  /**
   * The draw:frame element of an image.
   *
   * @param string $file
   *   Name of the image in Pictures/.
   * @param string $anchor
   *   Anchor attributes.
   * @param string $width
   *   Width, with its unit.
   * @param string $height
   *   Height, with its unit.
   *
   * @return string
   *   The XML of the frame.
   */
  private function frameXml(string $file, string $anchor, string $width, string $height): string {
    $frameName = strtok($file, '.');
    return <<<IMG
<draw:frame draw:style-name="fr1" draw:name="$frameName" {$anchor} svg:width="{$width}" svg:height="{$height}" draw:z-index="3"><draw:image xlink:href="Pictures/$file" xlink:type="simple" xlink:show="embed" xlink:actuate="onLoad"/></draw:frame>
IMG;
  }

  /**
   * Throws an exception when a variable is not in the document.
   *
   * @param string $key
   *   Name of the variable.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the variable is not found.
   */
  private function assertVariableExists($key): void {
    if (!$this->variableExists($key)) {
      throw new OdfException("var $key not found in the document");
    }
  }

  /**
   * Assign a template variable as a picture using millimeter measurements.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Path to the picture.
   * @param int $page
   *   Page number to anchor the image to (-1 for as-char anchoring)
   * @param float|null $width
   *   Width of the picture in millimeters (null to keep original)
   * @param float|null $height
   *   Height of the picture in millimeters (null to keep original)
   * @param float $offsetX
   *   Horizontal offset in millimeters (ignored if $page is -1)
   * @param float $offsetY
   *   Vertical offset in millimeters (ignored if $page is -1)
   *
   * @throws \Odtphp\Exceptions\OdfException
   *
   * @return Odf
   *   The Odf document so you can chain functions.
   */
  public function setImageMm($key, $value, $page = -1, $width = NULL, $height = NULL, $offsetX = 0, $offsetY = 0): self {
    $this->assertVariableExists($key);
    [$file, $size] = $this->registerImage((string) $value);

    if (!$width && !$height) {
      // Convert pixels to mm (1 inch = 25.4 mm, 1 inch = 96 pixels)
      $mmPerPixel = 25.4 / 96;
      $width = $size[0] * $mmPerPixel;
      $height = $size[1] * $mmPerPixel;
    }
    elseif (!$height) {
      $height = $width * $size[1] / $size[0];
    }
    elseif (!$width) {
      $width = $height * $size[0] / $size[1];
    }

    // Format to 2 decimal places.
    $width = number_format((float) $width, 2, '.', '');
    $height = number_format((float) $height, 2, '.', '');
    $offsetX = number_format((float) $offsetX, 2, '.', '');
    $offsetY = number_format((float) $offsetY, 2, '.', '');

    $anchor = $this->isInline($page) ? 'text:anchor-type="as-char"' :
        "text:anchor-type=\"page\" text:anchor-page-number=\"{$page}\" svg:x=\"{$offsetX}mm\" svg:y=\"{$offsetY}mm\"";

    $this->manifestVars[] = $file;
    $this->setVars($key, $this->frameXml($file, $anchor, "{$width}mm", "{$height}mm"), FALSE);
    return $this;
  }

  /**
   * Assign a template variable as a picture using pixel measurements.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Path to the picture.
   * @param int $page
   *   Page number to anchor the image to (-1 for as-char anchoring)
   * @param int|null $width
   *   Width of the picture in pixels (null to keep original)
   * @param int|null $height
   *   Height of the picture in pixels (null to keep original)
   * @param int $offsetX
   *   Horizontal offset in pixels (ignored if $page is -1)
   * @param int $offsetY
   *   Vertical offset in pixels (ignored if $page is -1)
   *
   * @throws \Odtphp\Exceptions\OdfException
   *
   * @return Odf
   *   The Odf document so you can chain functions.
   */
  public function setImagePixel($key, $value, $page = -1, $width = NULL, $height = NULL, $offsetX = 0, $offsetY = 0): self {
    $this->assertVariableExists($key);
    [$file, $size] = $this->registerImage((string) $value);

    if (!$width && !$height) {
      [$width, $height] = $size;
    }
    elseif (!$height) {
      $height = $width * $size[1] / $size[0];
    }
    elseif (!$width) {
      $width = $height * $size[0] / $size[1];
    }
    $offsetX ??= 0;
    $offsetY ??= 0;

    // Convert pixels to mm (1 inch = 25.4 mm, 1 inch = 96 pixels)
    $mmPerPixel = 25.4 / 96;
    $widthMm = $width * $mmPerPixel;
    $heightMm = $height * $mmPerPixel;
    $offsetXMm = $offsetX * $mmPerPixel;
    $offsetYMm = $offsetY * $mmPerPixel;

    // Format to 2 decimal places.
    $widthMm = number_format($widthMm, 2, '.', '');
    $heightMm = number_format($heightMm, 2, '.', '');
    $offsetXMm = number_format($offsetXMm, 2, '.', '');
    $offsetYMm = number_format($offsetYMm, 2, '.', '');

    $anchor = $this->isInline($page) ? 'text:anchor-type="as-char"' :
        "text:anchor-type=\"page\" text:anchor-page-number=\"{$page}\" svg:x=\"{$offsetXMm}mm\" svg:y=\"{$offsetYMm}mm\"";

    $this->manifestVars[] = $file;
    $this->setVars($key, $this->frameXml($file, $anchor, "{$widthMm}mm", "{$heightMm}mm"), FALSE);
    return $this;
  }

  /**
   * Move segment tags for lines of tables.
   *
   * Called automatically within the constructor.
   *
   * @return void
   *   Modifies the internal XML content by moving segment tags.
   */
  private function moveRowSegments(): void {
    // Search all possible rows in the document.
    $reg1 = "#<table:table-row[^>]*>(.*)</table:table-row>#smU";
    preg_match_all($reg1, $this->contentXml, $matches);
    for ($i = 0, $size = count($matches[0]); $i < $size; $i++) {
      // Check if the current row contains a segment row.*.
      $reg2 = '#\[!--\sBEGIN\s(row.[\S]*)\s--\](.*)\[!--\sEND\s\\1\s--\]#smU';
      if (preg_match($reg2, $matches[0][$i], $matches2)) {
        $balise = str_replace('row.', '', $matches2[1]);
        // Move segment tags around the row.
        $replace = [
              '[!-- BEGIN ' . $matches2[1] . ' --]'   => '',
              '[!-- END ' . $matches2[1] . ' --]'     => '',
              '<table:table-row'                          => '[!-- BEGIN ' . $balise . ' --]<table:table-row',
              '</table:table-row>'                        => '</table:table-row>[!-- END ' . $balise . ' --]'
          ];
        $replacedXML = str_replace(array_keys($replace), array_values($replace), $matches[0][$i]);
        $this->contentXml = str_replace($matches[0][$i], $replacedXML, $this->contentXml);
      }
    }
  }

  /**
   * Merge template variables.
   *
   * Called automatically for a save operation.
   *
   * @return void
   *   Processes and updates the internal XML content with merged variables.
   */
  private function parse(): void {
    $this->contentXml = str_replace(array_keys($this->vars), array_values($this->vars), $this->contentXml);
    $this->stylesXml  = str_replace(array_keys($this->vars), array_values($this->vars), $this->stylesXml);
  }

  /**
   * Add the merged segment to the document.
   *
   * @param \Odtphp\Segment $segment
   *   The segment to merge.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the segment cannot be merged or has not been set.
   *
   * @return $this
   *   The current ODT object instance.
   */
  public function mergeSegment(Segment $segment): self {
    if (!array_key_exists($segment->getName(), $this->segments)) {
      throw new OdfException($segment->getName() . ' cannot be parsed, has it been set yet?');
    }
    $string = preg_quote($segment->getName(), '@');
    $reg = '@\[!--\sBEGIN\s' . $string . '\s--\](.*)\[!--.+END\s' . $string . '\s--\]@smU';
    // A callback, so that "$1" or "\1" in the values are not read as back references.
    $parsed = $segment->getXmlParsed();
    $this->contentXml = (string) preg_replace_callback($reg, static fn(): string => $parsed, $this->contentXml);
    foreach ($segment->manifestVars as $val) {
      // Copy all segment image names into current array.
      $this->manifestVars[] = $val;
    }
    return $this;
  }

  /**
   * Display all the current template variables.
   *
   * @return string
   *   The formatted string containing all template variables.
   */
  public function printVars(): string {
    return print_r('<pre>' . print_r($this->vars, TRUE) . '</pre>', TRUE);
  }

  /**
   * Display the XML content of the file from ODT document as it is at the moment.
   *
   * @return string
   *   The XML content of the ODT document.
   */
  public function __toString(): string {
    return $this->contentXml;
  }

  /**
   * Display loop segments declared with setSegment().
   *
   * @return string
   *   Space-separated list of declared segments.
   */
  public function printDeclaredSegments(): string {
    return '<pre>' . print_r(implode(' ', array_keys($this->segments)), TRUE) . '</pre>';
  }

  /**
   * Check if the specified segment exists in the document.
   *
   * @param string $segment
   *   The name of the segment to check.
   *
   * @return bool
   *   TRUE when segment exists, FALSE otherwise.
   */
  public function segmentExists($segment): bool {
    $quoted = preg_quote((string) $segment, '#');
    $reg = "#\[!--\sBEGIN\s$quoted\s--](.*?)\[!--\sEND\s$quoted\s--]#smU";
    return preg_match($reg, $this->contentXml) === 1;
  }

  /**
   * Declare a segment in order to use it in a loop.
   *
   * @param string $segment
   *   The name of the segment to declare.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the segment cannot be found in the document.
   *
   * @return \Odtphp\Segment
   *   The requested segment object for use in a loop.
   */
  public function setSegment($segment): Segment {
    if (array_key_exists($segment, $this->segments)) {
      return $this->segments[$segment];
    }
    $quoted = preg_quote((string) $segment, '#');
    $reg = "#\[!--\sBEGIN\s$quoted\s--\](.*?)\[!--\sEND\s$quoted\s--\]#smU";
    // The XML is not decoded: "&amp;" or "&lt;" in the segment must stay escaped.
    if (preg_match($reg, $this->contentXml, $m) == 0) {
      throw new OdfException("'$segment' segment not found in the document");
    }
    $this->segments[$segment] = new Segment($segment, $m[1], $this);
    return $this->segments[$segment];
  }

  /**
   * Save the ODT file to disk.
   *
   * @param string|null $file
   *   Name of the desired file. If null, uses the original filename.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the file cannot be saved to disk.
   *
   * @return void
   *   Saves the ODT file to the specified location.
   */
  public function saveToDisk($file = NULL): void {
    $this->saveInternal();
    if ($file === NULL) {
      $file = $this->filename;
    }
    copy($this->tmpfile, $file);
  }

  /**
   * Export the file as an attached file via HTTP.
   *
   * @param string $name
   *   Optional name for the downloaded file.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the file cannot be exported or sent via HTTP.
   *
   * @return void
   *   Sends the ODT file as an HTTP attachment.
   */
  public function exportAsAttachedFile($name = ""): void {
    $this->saveInternal();
    if (empty($name)) {
      $name = basename($this->filename);
    }
    header('Content-type: application/vnd.oasis.opendocument.text');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    readfile($this->tmpfile);
  }

  /**
   * Save internal ODT file state.
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the internal file state cannot be saved.
   *
   * @return void
   *   Updates the internal ODT file state with current changes.
   */
  private function saveInternal(): void {
    $this->file->open($this->tmpfile);
    $this->parse();
    if (!$this->file->addFromString('content.xml', $this->contentXml) || !$this->file->addFromString('styles.xml', $this->stylesXml)) {
      throw new OdfException('Error during file export addFromString');
    }
    if (!$this->file->addFromString('META-INF/manifest.xml', $this->buildManifest())) {
      throw new OdfException('Error during manifest file export');
    }
    foreach ($this->images as $imageKey => $imageValue) {
      $this->file->addFile($imageKey, 'Pictures/' . $imageValue);
    }
    // Seems to bug on windows CLI sometimes.
    $this->file->close();
  }

  /**
   * The manifest of the template, plus one entry per added image.
   *
   * Always built from the manifest of the template, so that saving twice
   * doesn't declare the images twice. The entries are added before the closing
   * tag, whatever the layout of the manifest (one line, attribute order...).
   *
   * @throws \Odtphp\Exceptions\OdfException
   *   When the manifest has no closing tag.
   *
   * @return string
   *   The content of META-INF/manifest.xml.
   */
  private function buildManifest(): string {
    $entries = '';
    foreach ($this->images as $name) {
      if (!str_contains($this->manifestXml, 'full-path="Pictures/' . $name . '"')) {
        $entries .= ' <manifest:file-entry manifest:full-path="Pictures/' . $name . '" manifest:media-type="' . $this->imageTypes[$name] . '"/>' . "\n";
      }
    }
    if ($entries === '') {
      return $this->manifestXml;
    }
    if (!preg_match('#</([A-Za-z_][\w.-]*:)?manifest>\s*$#', $this->manifestXml, $match, PREG_OFFSET_CAPTURE)) {
      throw new OdfException('The closing tag of META-INF/manifest.xml was not found');
    }
    $prefix = isset($match[1]) && $match[1][1] >= 0 ? $match[1][0] : '';
    if ($prefix !== 'manifest:') {
      $entries = str_replace('manifest:', $prefix, $entries);
    }
    return substr($this->manifestXml, 0, $match[0][1]) . $entries . substr($this->manifestXml, $match[0][1]);
  }

  /**
   * Returns a variable of configuration.
   *
   * @param string $configKey
   *   The name of the configuration variable to retrieve.
   *
   * @return mixed
   *   The requested configuration value, FALSE when the key does not exist.
   */
  public function getConfig($configKey): mixed {
    if (array_key_exists($configKey, $this->config)) {
      return $this->config[$configKey];
    }
    return FALSE;
  }

  /**
   * Get the current configuration.
   *
   * @return array<string, mixed>
   *   The complete configuration array.
   */
  public function getAllConfig(): array {
    return $this->config;
  }

  /**
   * Returns the temporary working file.
   *
   * @return string
   *   The path to the temporary working file.
   */
  public function getTmpfile(): string {
    return $this->tmpfile;
  }

  /**
   * Get the pixel to centimeter conversion ratio.
   *
   * @return float
   *   The pixel to centimeter conversion ratio.
   */
  public function getPixelToCm(): float {
    return self::PIXEL_TO_CM;
  }

  /**
   * Recursive htmlspecialchars.
   *
   * @param mixed $value
   *   The value to convert.
   *
   * @return mixed
   *   The converted value.
   */
  protected function recursiveHtmlspecialchars($value): mixed {
    if (is_array($value)) {
      return array_map([$this, 'recursiveHtmlspecialchars'], $value);
    }
    else {
      return htmlspecialchars((string) ($value ?? ''));
    }
  }

  /**
   * Function to set custom properties in the ODT file's meta.xml.
   *
   * @param string $key
   *   Name of the variable within the template.
   * @param string $value
   *   Replacement value for the variable.
   * @param bool $encode
   *   Whether to encode special XML characters for safe XML output.
   * @param string $charset
   *   Character set encoding of the input value (defaults to UTF-8).
   */
  public function setCustomProperty($key, $value, $encode = TRUE, $charset = 'UTF-8'): self {
    if (!is_string($key) || !is_string($value)) {
      throw new OdfException('Key and value must be strings');
    }

    if ($encode) {
      $value = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, $charset);
    }

    // Convert to UTF-8 if not already.
    if ($charset !== 'UTF-8') {
      $value = mb_convert_encoding($value, 'UTF-8', $charset);
    }

    try {
      // Create the pattern to match the existing custom property.
      $pattern = '/<meta:user-defined\s+([^>]*?)meta:name="' . preg_quote($key, '/') . '"([^>]*?)>.*?<\/meta:user-defined>/';

      // Check if property exists and update it.
      if (preg_match($pattern, $this->metaXml, $matches)) {
        // Preserve the existing attributes.
        $attributes = $matches[1] . 'meta:name="' . $key . '"' . $matches[2];

        // Create the replacement custom property with preserved attributes.
        $replacement = '<meta:user-defined ' . $attributes . '>' . $value . '</meta:user-defined>';

        // Replace the property.
        $this->metaXml = preg_replace($pattern, $replacement, $this->metaXml);

        // Open the temporary file and update meta.xml.
        if ($this->file->open($this->tmpfile) !== TRUE) {
          throw new OdfException('Error opening file');
        }

        if (!$this->file->addFromString('meta.xml', $this->metaXml)) {
          throw new OdfException('Error updating meta.xml file');
        }

        $this->file->close();
      }
      else {
        throw new OdfException("Custom property '$key' not found in meta.xml");
      }

      return $this;
    }
    catch (\ValueError $e) {
      throw new OdfException('Error during metadata operation');
    }
  }

  /**
   * Get the ZIP file handler.
   *
   * @return \Odtphp\Zip\ZipInterface
   *   The ZIP file handler.
   */
  public function getFile(): ZipInterface {
    return $this->file;
  }

  /**
   * Get the meta XML content.
   *
   * @return string
   *   The meta XML content.
   */
  public function getMetaXml(): string {
    return $this->metaXml;
  }

  /**
   * Check if a custom property exists in the ODT file.
   *
   * @param string $key The name of the custom property to check
   * @return bool TRUE if the property exists, FALSE otherwise
   */
  public function customPropertyExists(string $key): bool
  {
      // HTML encode the key for XML comparison
      $encodedKey = htmlspecialchars($key, ENT_QUOTES | ENT_XML1);
      
      // Pattern to match custom property with the given name
      $pattern = '/<meta:user-defined\s+([^>]*?)meta:name="' . preg_quote($encodedKey, '/') . '"([^>]*?)>/';
      
      // Check if the pattern exists in metaXml
      return (bool) preg_match($pattern, $this->metaXml);
  }

}
