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
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * TemplateEmail: the email given to EmailSender::send().
 */
final class TemplateEmailTest extends TestCase
{
  private const string ATTACHMENT = __DIR__.'/../Fixtures/attachment.txt';

  public function testAnEmailWithItsKeyOnly(): void
  {
    $email = TemplateEmail::create('contact');

    self::assertSame('contact', $email->getKeyname());
    self::assertNull($email->getLanguage(), 'The language of the request.');
    self::assertNull($email->getObject());
    self::assertSame([], $email->getVars());
    self::assertSame([], $email->getHtmlVars());
    self::assertSame([], $email->getSecretVars());
    self::assertSame([], $email->getAttachments());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function invalidKeys(): iterable
  {
    yield 'empty' => [''];
    yield 'blank' => ['  '];
    yield 'too long' => [str_repeat('a', TemplateEmail::KEYNAME_MAX_LENGTH + 1)];
  }

  #[DataProvider('invalidKeys')]
  public function testAnInvalidKeyIsRefused(string $keyname): void
  {
    $this->expectException(\InvalidArgumentException::class);
    TemplateEmail::create($keyname);
  }

  public function testTheFluentApi(): void
  {
    $contact = new Contact();
    $file = new EmailAttachmentFile(self::ATTACHMENT);

    $email = TemplateEmail::create('contact')
      ->language('en')
      ->object($contact)
      ->vars(['name' => 'Ada'])
      ->vars(['id' => 12, 'lines' => ['total' => 30]], 'order.')
      ->htmlVars(['table' => '<table></table>'])
      ->htmlVars(['list' => '<ul></ul>'], 'order.')
      ->secretVars(['token' => 'abc'])
      ->attach(self::ATTACHMENT, 'terms.txt', 'text/x-terms')
      ->attach($file);

    self::assertSame('en', $email->getLanguage());
    self::assertSame($contact, $email->getObject());
    self::assertSame(['name' => 'Ada', 'order.id' => '12', 'order.lines.total' => '30'], $email->getVars(), 'Flattened with dots, the prefix before, as strings.');
    self::assertSame(['table' => '<table></table>', 'order.list' => '<ul></ul>'], $email->getHtmlVars());
    self::assertSame(['token' => 'abc'], $email->getSecretVars());
    $vars = $email->getEmailVars();
    self::assertSame($email->getVars(), $vars->vars);
    self::assertSame($email->getHtmlVars(), $vars->htmlVars);
    self::assertSame($email->getSecretVars(), $vars->secretVars);
    self::assertCount(2, $email->getAttachments());
    self::assertSame(['path' => self::ATTACHMENT, 'name' => 'terms.txt', 'mimeType' => 'text/x-terms'], $email->getAttachments()[0]->toArray());
    self::assertSame($file, $email->getAttachments()[1]);
  }

  public function testTheVariablesAddedLaterWin(): void
  {
    $email = TemplateEmail::create('contact')->vars(['name' => 'Ada', 'city' => 'Nantes'])->vars(['name' => 'Grace']);

    self::assertSame(['name' => 'Grace', 'city' => 'Nantes'], $email->getVars());
  }

  public function testAListIsJoined(): void
  {
    self::assertSame(['tags' => 'a, b'], TemplateEmail::create('contact')->vars(['tags' => ['a', 'b']])->getVars());
  }

  /**
   * A date or a Stringable is a value of a variable (EmailRenderer writes it as a text), not an array to flatten.
   */
  public function testADateAndAStringableAreValuesOfVariables(): void
  {
    $date = new \DateTimeImmutable('2026-12-08 10:30:00');
    $text = new class implements \Stringable {
      public function __toString(): string
      {
        return 'text';
      }
    };

    $vars = TemplateEmail::create('contact')->vars(['date' => $date, 'text' => $text])->getVars();

    self::assertSame(['date' => '2026-12-08 10:30', 'text' => 'text'], $vars);
  }
}
