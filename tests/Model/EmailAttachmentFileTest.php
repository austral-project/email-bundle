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

namespace Austral\EmailBundle\Tests\Model;

use Austral\EmailBundle\Model\EmailAttachmentFile;
use PHPUnit\Framework\TestCase;

/**
 * EmailAttachmentFile: a file attached to an email, carried in the message of an asynchronous email.
 */
final class EmailAttachmentFileTest extends TestCase
{
  private const string ATTACHMENT = __DIR__.'/../Fixtures/attachment.txt';

  public function testTheNameAndTheTypeComeFromTheFile(): void
  {
    $file = new EmailAttachmentFile(self::ATTACHMENT);

    self::assertSame(self::ATTACHMENT, $file->getPath());
    self::assertSame('attachment.txt', $file->getName());
    self::assertSame('text/plain', $file->getMimeType());
  }

  public function testTheNameAndTheTypeGiven(): void
  {
    $file = new EmailAttachmentFile(self::ATTACHMENT, 'terms.txt', 'text/x-terms');

    self::assertSame('terms.txt', $file->getName());
    self::assertSame('text/x-terms', $file->getMimeType());
  }

  public function testAMissingFileHasNoType(): void
  {
    self::assertNull(new EmailAttachmentFile('/srv/missing/report.pdf')->getMimeType());
  }

  public function testTheArrayOfTheMessage(): void
  {
    $file = new EmailAttachmentFile(self::ATTACHMENT, 'terms.txt');

    self::assertSame(['path' => self::ATTACHMENT, 'name' => 'terms.txt', 'mimeType' => 'text/plain'], $file->toArray());
    self::assertEquals($file, EmailAttachmentFile::fromArray($file->toArray()));
    self::assertSame('report.pdf', EmailAttachmentFile::fromArray(['path' => '/srv/report.pdf', 'name' => 12, 'mimeType' => []])->getName(), 'Values that are not texts are left out.');
  }

  public function testAnAttachmentNeedsAPath(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    EmailAttachmentFile::fromArray(['name' => 'terms.txt']);
  }
}
