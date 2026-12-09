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

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A bus of Messenger that keeps the messages dispatched, or fails as a transport that cannot be reached.
 */
final class FakeBus implements MessageBusInterface
{
  /**
   * @var list<object>
   */
  public array $messages = [];

  /**
   * @var bool
   */
  public bool $fail = false;

  /**
   * {@inheritDoc}
   */
  public function dispatch(object $message, array $stamps = []): Envelope
  {
    if ($this->fail)
    {
      throw new TransportException('The transport "async" cannot be reached.');
    }
    $this->messages[] = $message;

    return new Envelope($message, $stamps);
  }
}
