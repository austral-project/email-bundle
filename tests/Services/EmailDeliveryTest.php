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

namespace Austral\EmailBundle\Tests\Services;

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Model\EmailAttachmentFile;
use Austral\EmailBundle\Model\EmailJob;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailDelivery;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\Note;
use Austral\EmailBundle\Tests\Fixtures\FakeBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Mime\Part\DataPart;

/**
 * EmailDelivery: an email rendered and sent with the mailer, its result in the log of the history.
 */
final class EmailDeliveryTest extends TestCase
{
  private const string ATTACHMENT = __DIR__.'/../Fixtures/attachment.txt';

  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
  }

  public function testTheEmailIsRenderedAndSent(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailsToCc' => ['%copy%'], 'EmailsToCci' => ['bcc@austral.dev'], 'EmailReplyTo' => 'reply@austral.dev']]);

    self::assertTrue($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['name' => 'Ada', 'email' => 'ada@austral.dev', 'copy' => 'copy@austral.dev']))));

    $email = $this->kit->mailer->sent[0] ?? null;
    self::assertNotNull($email);
    self::assertSame('no-reply@austral.dev', $email->getFrom()[0]->getAddress());
    self::assertSame('ada@austral.dev', $email->getTo()[0]->getAddress());
    self::assertSame('copy@austral.dev', $email->getCc()[0]->getAddress());
    self::assertSame('bcc@austral.dev', $email->getBcc()[0]->getAddress());
    self::assertSame('reply@austral.dev', $email->getReplyTo()[0]->getAddress());
    self::assertSame('Hello Ada (fr)', $email->getSubject());
    self::assertSame('<p>Hello Ada, from Austral (fr)</p>', $email->getHtmlBody());
  }

  public function testTheVariablesOfTheEntityAreGivenAndTheVariablesOfTheEmailWin(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailsTo' => ['%object.email%'], 'EntitledEmail' => '%object.name% / %object.company.name%', 'ContentEmail' => '<p>%object.name%</p>']]);

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', new Contact(), new EmailVars(['object.company.name' => 'Other'])));

    $email = $this->kit->mailer->sent[0] ?? null;
    self::assertNotNull($email);
    self::assertSame('ada@austral.dev', $email->getTo()[0]->getAddress());
    self::assertSame('Ada <Lovelace> / Other', $email->getSubject());
    self::assertSame('<p>Ada &lt;Lovelace&gt;</p>', $email->getHtmlBody());
  }

  public function testTheHtmlVariablesAreInTheContent(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['ContentEmail' => '<p>%name%</p>%table%']]);

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev', 'name' => '<i>Ada</i>'], ['table' => '<table></table>'])));

    self::assertSame('<p>&lt;i&gt;Ada&lt;/i&gt;</p><table></table>', $this->kit->mailer->sent[0]->getHtmlBody());
  }

  public function testTheFilesAreAttached(): void
  {
    $template = $this->kit->template();

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), attachments: [
      new EmailAttachmentFile(self::ATTACHMENT, 'terms.txt'),
    ]));

    $attachments = $this->kit->mailer->sent[0]->getAttachments();
    self::assertCount(1, $attachments);
    self::assertInstanceOf(DataPart::class, $attachments[0]);
    self::assertSame('terms.txt', $attachments[0]->getFilename());
    self::assertSame('text/plain', $attachments[0]->getContentType());
    self::assertSame("Terms of the tests.\n", $attachments[0]->getBody());
  }

  public function testAnEmailWhoseFileCannotBeReadIsNotSent(): void
  {
    $template = $this->kit->template();
    foreach (['missing.pdf', ''] as $file)
    {
      $history = new EmailHistory();
      $history->setEmailFrom('no-reply@austral.dev');

      self::assertFalse($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), attachments: [
        new EmailAttachmentFile(self::ATTACHMENT),
        new EmailAttachmentFile(__DIR__.'/'.$file, 'quote.pdf'),
      ], history: $history), true), 'A final error: not thrown to the worker.');

      self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
      self::assertSame('The attached file "quote.pdf" does not exist or cannot be read.', $history->getLogs()[0]['message']);
    }
    self::assertSame([], $this->kit->mailer->sent);
    self::assertSame('The attached file "quote.pdf" does not exist or cannot be read.', $this->kit->logger->records[0]['context']['message'] ?? null);
  }

  public function testAnEmailWithSecretVariablesIsNotGivenToTheQueueOfTheMailer(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EntitledEmail' => 'Code %code%']]);
    $bus = new FakeBus();
    $events = [];
    $dispatcher = new EventDispatcher();
    $dispatcher->addListener(MessageEvent::class, static function (MessageEvent $event) use (&$events): void {
      $message = $event->getMessage();
      $events[] = [$event->isQueued(), $message instanceof Email ? $message->getSubject() : null];
    });
    $transport = new NullTransport($dispatcher);
    // The mailer of a project that routes SendEmailMessage to a transport of Messenger
    $delivery = new EmailDelivery(new Mailer($transport, $bus), $this->kit->renderer, $this->kit->histories, $this->kit->doctrine, transport: $transport);

    self::assertTrue($delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'], secretVars: ['code' => 's3cret']))));
    self::assertSame([], $bus->messages, 'Never in a queue.');
    self::assertSame([[false, 'Code s3cret']], $events, 'Sent by the transport, with the events of the mailer.');

    self::assertTrue($delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']))));
    self::assertCount(1, $bus->messages, 'The other emails: as the project configures it.');

    $withoutTransport = new EmailDelivery(new Mailer($transport, $bus), $this->kit->renderer, $this->kit->histories, $this->kit->doctrine);
    self::assertFalse($withoutTransport->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'], secretVars: ['code' => 's3cret']))));
    self::assertCount(1, $bus->messages, 'Not sent rather than queued.');
  }

  public function testTheSecretValuesAreMaskedInTheMessageOfAnError(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailsTo' => ['%code%']]]);
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev');

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(secretVars: ['code' => 's3cret', 'empty' => '']), history: $history));

    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertStringContainsString('•••', (string) $history->getLogs()[0]['message']);
    self::assertStringNotContainsString('s3cret', (string) json_encode([$history->getLogs(), $this->kit->logger->records]));
  }

  public function testAFailureOfTheTransportIsThrownToTheWorkerWithTheMessageOfTheHistory(): void
  {
    $template = $this->kit->template();
    $this->kit->mailer->fail = true;
    $this->kit->mailer->failure = 'The server refuses ada@austral.dev for now.';
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev')->setAnonymize(true);
    $job = new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history);

    try
    {
      $this->kit->delivery->deliver($job, true);
      self::fail('The failure is not thrown.');
    }
    catch (TransportException $exception)
    {
      self::assertSame('The server refuses a**@austral.dev for now.', $exception->getMessage());
      self::assertNull($exception->getPrevious(), 'The original exception has the addresses.');
    }
    self::assertSame([EmailHistoryInterface::STATUS_ERROR], EmailKit::statuses($history));
  }

  #[DataProvider('finalErrors')]
  public function testAFinalErrorIsNotThrownToTheWorker(\Throwable $exception): void
  {
    $template = $this->kit->template();
    $this->kit->mailer->fail = true;
    $this->kit->mailer->exception = $exception;

    self::assertFalse($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'])), true));
  }

  /**
   * @return iterable<string, array{\Throwable}>
   */
  public static function finalErrors(): iterable
  {
    yield 'refused by the server' => [new UnexpectedResponseException('Expected response code "250" but got code "550".', 550)];
    yield 'address' => [new RfcComplianceException('Not an address.')];
    yield 'listener' => [new \LogicException('A listener of the project fails.')];
  }

  public function testATemporaryRefusalOfTheServerIsThrownToTheWorker(): void
  {
    $template = $this->kit->template();
    $this->kit->mailer->fail = true;
    $this->kit->mailer->exception = new UnexpectedResponseException('Expected response code "250" but got code "451".', 451);

    $this->expectException(TransportException::class);

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'])), true);
  }

  public function testTheResultIsWrittenInTheHistory(): void
  {
    $template = $this->kit->template();
    $history = new EmailHistory();
    $history->setEmailTemplateKeyname('contact')->setEmailFrom('no-reply@austral.dev');

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history));

    $this->kit->clear();
    self::assertSame([EmailHistoryInterface::STATUS_SEND], EmailKit::statuses($this->kit->history()));
  }

  public function testAnEmailWithoutRecipientIsAnError(): void
  {
    $template = $this->kit->template();
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev');

    self::assertFalse($this->kit->delivery->deliver(new EmailJob($template, 'fr', history: $history)));

    self::assertSame([], $this->kit->mailer->sent);
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertSame('The email has no recipient.', $history->getLogs()[0]['message']);
    self::assertSame(['error'], $this->kit->logger->levels());
  }

  public function testAnEmailWithoutSenderIsAnError(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailFrom' => '%from%']]);
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev');

    self::assertFalse($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history)));

    self::assertSame('The email has no sender.', $history->getLogs()[0]['message']);
  }

  public function testAnErrorOfTheMailerIsWrittenInTheHistoryAndLogged(): void
  {
    $template = $this->kit->template();
    $this->kit->mailer->fail = true;
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev');

    self::assertFalse($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history)));

    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertSame('The SMTP server does not answer.', $history->getLogs()[0]['message']);
    self::assertSame('contact', $this->kit->logger->records[0]['context']['keyname'] ?? null);
    self::assertSame(TransportException::class, $this->kit->logger->records[0]['context']['class'] ?? null);
  }

  public function testTheAddressesOfAnErrorAreMaskedWhenTheHistoryIsAnonymized(): void
  {
    $template = $this->kit->template();
    $this->kit->mailer->fail = true;
    $this->kit->mailer->failure = 'The recipient ada@austral.dev is refused.';
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev')->setAnonymize(true);

    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history));
    $this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'])));

    self::assertSame('The recipient a**@austral.dev is refused.', $history->getLogs()[0]['message']);
    self::assertSame('The recipient ada@austral.dev is refused.', $this->kit->logger->records[1]['context']['message'] ?? null, 'Not anonymized: the configuration of the kit.');
    $anonymized = new EmailKit(anonymize: true);
    $anonymizedTemplate = $anonymized->template();
    $anonymized->mailer->fail = true;
    $anonymized->mailer->failure = 'The recipient ada@austral.dev is refused.';
    $anonymized->delivery->deliver(new EmailJob($anonymizedTemplate, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev'])));
    self::assertSame('The recipient a**@austral.dev is refused.', $anonymized->logger->records[0]['context']['message'] ?? null, 'austral_email.history.anonymize.');
  }

  public function testAnErrorOfTheHistoryDoesNotFailTheEmail(): void
  {
    $template = $this->kit->template();
    $history = new EmailHistory();
    $history->setEmailFrom('no-reply@austral.dev');
    $this->kit->doctrine->getConnection()->executeStatement('DROP TABLE austral_email_history');

    self::assertTrue($this->kit->delivery->deliver(new EmailJob($template, 'fr', vars: new EmailVars(['email' => 'ada@austral.dev']), history: $history)));
    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame(['error'], $this->kit->logger->levels());
  }

  public function testTheEntityOfAnEmailIsReadFromItsClassAndItsId(): void
  {
    $this->kit->persist(new Contact());
    $this->kit->persist(new Note());
    $this->kit->clear();

    self::assertInstanceOf(Contact::class, $this->kit->delivery->findObject(Contact::class, 'contact-1'));
    self::assertInstanceOf(Note::class, $this->kit->delivery->findObject(Note::class, 'note-1'));
    self::assertNull($this->kit->delivery->findObject(Contact::class, 'deleted'));
    self::assertNull($this->kit->delivery->findObject(Contact::class, ''));
    self::assertNull($this->kit->delivery->findObject(Contact::class, null));
    self::assertNull($this->kit->delivery->findObject(null, 'contact-1'));
    self::assertNull($this->kit->delivery->findObject('App\Entity\Removed', 'contact-1'));
    self::assertNull($this->kit->delivery->findObject(\ArrayObject::class, 'contact-1'), 'Not an entity.');
  }
}
