<?php

/*
 * This file is part of the Austral Email Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\EmailBundle\Tests\Fixtures;

use Psr\Log\AbstractLogger;

/**
 * A logger that keeps its records: level and message.
 */
final class MemoryLogger extends AbstractLogger
{
  /**
   * @var list<array{level: string, message: string, context: array<array-key, mixed>}>
   */
  public array $records = [];

  /**
   * {@inheritDoc}
   *
   * @param array<array-key, mixed> $context
   */
  public function log($level, string|\Stringable $message, array $context = []): void
  {
    $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
  }

  /**
   * levels
   *
   * @return list<string>
   */
  public function levels(): array
  {
    return array_map(static fn (array $record): string => $record['level'], $this->records);
  }
}
