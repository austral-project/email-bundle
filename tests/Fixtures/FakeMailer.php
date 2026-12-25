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
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * A mailer that keeps the emails sent, or fails as an SMTP server that does not answer.
 */
final class FakeMailer implements MailerInterface
{
  /**
   * @var list<Email>
   */
  public array $sent = [];

  /**
   * @var bool
   */
  public bool $fail = false;

  /**
   * @var string
   */
  public string $failure = 'The SMTP server does not answer.';

  /**
   * The exception thrown instead of a TransportException.
   *
   * @var \Throwable|null
   */
  public ?\Throwable $exception = null;

  /**
   * {@inheritDoc}
   */
  public function send(RawMessage $message, ?Envelope $envelope = null): void
  {
    if ($this->fail)
    {
      throw $this->exception ?? new TransportException($this->failure);
    }
    if ($message instanceof Email)
    {
      $this->sent[] = $message;
    }
  }
}
