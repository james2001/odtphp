<?php

declare(strict_types=1);

namespace Odtphp;

/**
 * Recursive iterator over the child segments of a segment.
 *
 * Segment::getIterator() wraps it in a \RecursiveIteratorIterator, so that a
 * foreach walks through the children, then their own children.
 *
 * @implements \RecursiveIterator<int, Segment>
 */
class SegmentIterator implements \RecursiveIterator, \Countable {
  /**
   * Current position in the iterator.
   */
  private int $position = 0;

  /**
   * The segments, indexed from 0.
   *
   * @var array<int, Segment>
   */
  private readonly array $segments;

  /**
   * Constructor.
   *
   * @param array<array-key, Segment> $segments
   *   The segments to iterate over (keyed by name or by position).
   */
  public function __construct(array $segments) {
    $this->segments = array_values($segments);
  }

  /**
   * Rewind the iterator to the first element.
   */
  public function rewind(): void {
    $this->position = 0;
  }

  /**
   * Return the current segment.
   *
   * @return \Odtphp\Segment
   *   The current segment.
   */
  public function current(): Segment {
    return $this->segments[$this->position];
  }

  /**
   * Return the key of the current element.
   *
   * @return int
   *   The current position.
   */
  public function key(): int {
    return $this->position;
  }

  /**
   * Move forward to next element.
   */
  public function next(): void {
    ++$this->position;
  }

  /**
   * Check if current position is valid.
   *
   * @return bool
   *   TRUE if the current position is valid.
   */
  public function valid(): bool {
    return isset($this->segments[$this->position]);
  }

  /**
   * Whether the current segment has child segments.
   *
   * @return bool
   *   TRUE if it has children.
   */
  public function hasChildren(): bool {
    return $this->valid() && $this->current()->count() > 0;
  }

  /**
   * Iterator over the children of the current segment.
   *
   * @return self
   *   The iterator.
   */
  public function getChildren(): self {
    return new self($this->current()->getChildren());
  }

  /**
   * Count elements of the iterator.
   *
   * @return int
   *   The number of segments.
   */
  public function count(): int {
    return count($this->segments);
  }

}
