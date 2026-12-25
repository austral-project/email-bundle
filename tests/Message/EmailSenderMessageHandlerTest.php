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

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Message\EmailSenderMessage;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use Austral\EmailBundle\Tests\Fixtures\FakeBus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * EmailSenderMessageHandler: the email queued by EmailSender, sent by the worker.
 */
final class EmailSenderMessageHandlerTest extends TestCase
{
  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  /**
   * @var FakeBus
   */
  private FakeBus $bus;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
    $this->bus = new FakeBus();
    $this->kit->worker(true);
  }

  public function testTheWorkerSendsTheEmailQueued(): void
  {
    $this->kit->template('contact', ['fr' => ['EmailsTo' => ['%object.email%'], 'ContentEmail' => '<p>%object.name% %name%</p>%table%'], 'en' => ['EmailsTo' => ['%object.email%']]]);
    $contact = new Contact();
    $this->kit->persist($contact);

    $this->queue(TemplateEmail::create('contact')->language('en')->object($contact)->vars(['name' => 'Ada'])->htmlVars(['table' => '<table></table>'])->attach(__DIR__.'/../Fixtures/attachment.txt'));
    $this->kit->clear();
    ($this->kit->handler())($this->message());

    $email = $this->kit->mailer->sent[0] ?? null;
    self::assertNotNull($email);
    self::assertSame('Hello Ada (en)', $email->getSubject(), 'In the language of the message.');
    self::assertSame('ada@austral.dev', $email->getTo()[0]->getAddress(), 'The entity is read again.');
    self::assertSame('attachment.txt', $email->getAttachments()[0]->getFilename());
    $this->kit->clear();
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_SEND], EmailKit::statuses($this->kit->history()));
  }

  public function testTheHtmlVariablesOfTheMessageAreInTheContent(): void
  {
    $this->kit->template('contact', ['fr' => ['ContentEmail' => '<p>%name%</p>%table%']]);

    $this->queue(TemplateEmail::create('contact')->vars(['name' => '<i>Ada</i>', 'email' => 'ada@austral.dev'])->htmlVars(['table' => '<table></table>']));
    ($this->kit->handler())($this->message());

    self::assertSame('<p>&lt;i&gt;Ada&lt;/i&gt;</p><table></table>', $this->kit->mailer->sent[0]->getHtmlBody());
  }

  public function testATemplateDisabledSinceTheEmailWasQueuedIsNotSent(): void
  {
    $template = $this->kit->template();
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    $this->kit->templates->update($template->setIsEnabled(false));
    $this->kit->clear();

    ($this->kit->handler())($this->message());

    self::assertSame([], $this->kit->mailer->sent);
    $this->kit->clear();
    $history = $this->kit->history();
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_DISABLED], EmailKit::statuses($history));
    self::assertSame(EmailHistoryInterface::MESSAGE_DISABLED, $history->getLogs()[1]['message']);
  }

  public function testADisabledTemplateIsSentWhenTheMessageIgnoresIt(): void
  {
    $this->kit->template(enabled: false);
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']), ignoreDisabled: true);
    $this->kit->clear();

    ($this->kit->handler())($this->message());

    self::assertCount(1, $this->kit->mailer->sent);
    $this->kit->clear();
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $this->kit->history()->getStatus());
  }

  public function testADeletedTemplateIsAnErrorOfTheHistory(): void
  {
    $template = $this->kit->template();
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    $this->kit->templates->delete($template);
    $this->kit->clear();

    ($this->kit->handler())($this->message());

    self::assertSame([], $this->kit->mailer->sent);
    $this->kit->clear();
    $history = $this->kit->history();
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertSame(EmailHistoryInterface::MESSAGE_TEMPLATE_MISSING, $history->getLogs()[1]['message']);
  }

  public function testAFailureOfTheTransportIsTriedAgainAndTheHistoryKeepsEachTry(): void
  {
    $this->kit->template();
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    $this->kit->mailer->fail = true;

    try
    {
      ($this->kit->handler())($this->message());
      self::fail('Messenger does not see the failure.');
    }
    catch (TransportException $exception)
    {
      self::assertSame('The SMTP server does not answer.', $exception->getMessage());
    }
    $this->kit->clear();
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $this->kit->history()->getStatus());

    $this->kit->mailer->fail = false;
    ($this->kit->handler())($this->message());

    $this->kit->clear();
    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $this->kit->history()->getStatus());
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_ERROR, EmailHistoryInterface::STATUS_SEND], EmailKit::statuses($this->kit->history()));
  }

  public function testAMessageReceivedAgainIsNotSentTwice(): void
  {
    $this->kit->template();
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));

    ($this->kit->handler())($this->message());
    $this->kit->clear();
    ($this->kit->handler())($this->message());

    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame(1, $this->kit->history()->getSentCount());

    // Sent again from the history: another message, sent once too
    $this->bus->messages = [];
    self::assertTrue($this->kit->sender(async: true, bus: $this->bus)->resend($this->kit->history()));
    ($this->kit->handler())($this->message());
    $this->kit->clear();
    ($this->kit->handler())($this->message());
    self::assertCount(2, $this->kit->mailer->sent);
  }

  public function testAnAttachedFileThatCannotBeReadIsAFinalError(): void
  {
    $this->kit->template();
    $this->queue(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])->attach('/missing.pdf'));

    ($this->kit->handler())($this->message());
    ($this->kit->handler())(new EmailSenderMessage('contact', 'fr', vars: ['email' => 'ada@austral.dev'], attachments: [['path' => '', 'name' => '', 'mimeType' => null]]));

    self::assertSame([], $this->kit->mailer->sent);
    $this->kit->clear();
    self::assertSame('The attached file "missing.pdf" does not exist or cannot be read.', $this->kit->history()->getLogs()[1]['message']);
  }

  public function testAMessageWithoutHistoryIsSent(): void
  {
    $this->kit->template();

    ($this->kit->handler())(new EmailSenderMessage('contact', 'fr', vars: ['name' => 'Ada', 'email' => 'ada@austral.dev']));
    ($this->kit->handler())(new EmailSenderMessage('unknown', 'fr'));

    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame([], $this->kit->histories());
    self::assertSame('The queued email "{keyname}" is lost: {reason}', $this->kit->logger->records[0]['message'] ?? null, 'A lost email without history is logged.');
    self::assertSame(EmailHistoryInterface::MESSAGE_TEMPLATE_MISSING, $this->kit->logger->records[0]['context']['reason'] ?? null);
  }

  public function testAMessageWithADeletedEntityIsSentWithoutItsVariables(): void
  {
    $this->kit->template('contact', ['fr' => ['EmailsTo' => ['ada@austral.dev'], 'EntitledEmail' => '[%object.name%]']]);

    ($this->kit->handler())(new EmailSenderMessage('contact', 'fr', Contact::class, 'deleted'));

    self::assertSame('[]', $this->kit->mailer->sent[0]->getSubject());
  }

  /**
   * queue
   * The email queued by EmailSender (asynchronous, a worker runs).
   *
   * @param TemplateEmail $email
   * @param bool          $ignoreDisabled
   *
   * @return void
   */
  private function queue(TemplateEmail $email, bool $ignoreDisabled = false): void
  {
    self::assertTrue($this->kit->sender(async: true, bus: $this->bus)->send($email, ignoreDisabled: $ignoreDisabled));
    self::assertSame([], $this->kit->mailer->sent);
  }

  /**
   * message
   * The message queued, through serialize() as a transport of Messenger keeps it.
   *
   * @return EmailSenderMessage
   */
  private function message(): EmailSenderMessage
  {
    self::assertCount(1, $this->bus->messages);
    $message = unserialize(serialize($this->bus->messages[0]));
    self::assertInstanceOf(EmailSenderMessage::class, $message);

    return $message;
  }
}
