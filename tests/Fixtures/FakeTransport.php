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

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * The transport of the mailer: its emails are kept by the fake mailer (or fail as it does), and counted.
 */
final class FakeTransport implements TransportInterface
{
  /**
   * The emails given to the transport itself, without the mailer.
   *
   * @var int
   */
  public int $count = 0;

  /**
   * FakeTransport constructor
   *
   * @param FakeMailer $mailer
   */
  public function __construct(private readonly FakeMailer $mailer)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return 'fake://';
  }

  /**
   * {@inheritDoc}
   */
  public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
  {
    ++$this->count;
    $this->mailer->send($message, $envelope);

    return null;
  }
}
