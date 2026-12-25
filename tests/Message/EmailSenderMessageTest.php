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

namespace Austral\EmailBundle\Tests\Message;

use Austral\EmailBundle\Message\EmailSenderMessage;
use Austral\EmailBundle\Model\EmailContent;
use PHPUnit\Framework\TestCase;

/**
 * The values of an email: EmailSenderMessage (Messenger) and EmailContent (texts).
 */
final class EmailSenderMessageTest extends TestCase
{
  public function testTheMessageHasOnlyScalarValuesAndArrays(): void
  {
    $message = new EmailSenderMessage('contact', 'fr', 'App\Entity\Contact', '12', ['name' => 'Ada'], [['path' => '/srv/a.txt', 'name' => 'a.txt', 'mimeType' => null]], 'history-1', ['table' => '<table></table>'], true);

    self::assertSame('contact', $message->getEmailTemplateKeyname());
    self::assertSame('fr', $message->getLanguage());
    self::assertSame('App\Entity\Contact', $message->getObjectClassname());
    self::assertSame('12', $message->getObjectId());
    self::assertSame(['name' => 'Ada'], $message->getVars());
    self::assertSame([['path' => '/srv/a.txt', 'name' => 'a.txt', 'mimeType' => null]], $message->getAttachments());
    self::assertSame('history-1', $message->getEmailHistoryId());
    self::assertSame(['table' => '<table></table>'], $message->getHtmlVars());
    self::assertTrue($message->isIgnoreDisabled());
    self::assertEquals($message, unserialize(serialize($message)));
  }

  public function testTheDefaultsOfTheMessage(): void
  {
    $message = new EmailSenderMessage('contact', 'fr');

    self::assertNull($message->getObjectClassname());
    self::assertNull($message->getObjectId());
    self::assertSame([], $message->getVars());
    self::assertSame([], $message->getAttachments());
    self::assertNull($message->getEmailHistoryId());
    self::assertSame([], $message->getHtmlVars());
    self::assertFalse($message->isIgnoreDisabled());
    self::assertSame(0, $message->getSentCount());
  }

  public function testTheContentOfAnEmail(): void
  {
    $content = new EmailContent();

    self::assertNull($content->from);
    self::assertSame([], $content->to);
    self::assertSame([], $content->cc);
    self::assertSame([], $content->bcc);
    self::assertNull($content->replyTo);
    self::assertNull($content->subject);
    self::assertNull($content->html);
  }
}
