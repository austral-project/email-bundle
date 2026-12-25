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

namespace Austral\EmailBundle\Tests\Bridge\Admin;

use Austral\EmailBundle\Model\TemplateEmail;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * A project that routes SendEmailMessage of symfony/mailer to a transport of Messenger: the content of an email with
 * secret variables is never written in the queue.
 */
final class QueuedMailerTest extends AdminWebTestCase
{
  protected const string ENVIRONMENT = 'queue';

  public function testAnEmailWithSecretVariablesIsSentAtOnce(): void
  {
    $this->template();
    $queue = static::getContainer()->get('messenger.transport.async');
    self::assertInstanceOf(InMemoryTransport::class, $queue);

    $this->sent(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])->secretVars(['name' => 's3cret']));

    self::assertSame([], $queue->getSent());
    self::assertEmailCount(1);
    self::assertQueuedEmailCount(0);

    static::getContainer()->get('austral.email.sender')->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    self::assertCount(1, $queue->getSent(), 'The other emails: as the project configures it.');
  }
}
