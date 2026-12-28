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
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Message\EmailSenderMessage;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Tests\Fixtures\FakeBus;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Mime\Email;

/**
 * EmailSender::send() and resend(): the template, the history, then the email sent now or queued for the worker.
 */
final class EmailSenderTest extends TestCase
{
  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
  }

  public function testAnEmailIsSentNowWithItsTemplate(): void
  {
    $this->kit->template('contact', ['fr' => [
      'EmailsToCc' => ['copy@austral.dev'],
      'EmailsToCci' => ['%admin_email%'],
      'EmailReplyTo' => '%email%',
    ]]);

    $sent = $this->kit->sender()->send(TemplateEmail::create('contact')->language('fr')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));

    self::assertTrue($sent);
    self::assertCount(1, $this->kit->mailer->sent);
    $email = $this->kit->mailer->sent[0];
    self::assertSame('no-reply@austral.dev', $email->getFrom()[0]->getAddress());
    self::assertSame(['ada@austral.dev'], array_map(static fn ($address): string => $address->getAddress(), $email->getTo()));
    self::assertSame('copy@austral.dev', $email->getCc()[0]->getAddress());
    self::assertSame('admin@austral.dev', $email->getBcc()[0]->getAddress(), 'A default variable.');
    self::assertSame('ada@austral.dev', $email->getReplyTo()[0]->getAddress());
    self::assertSame('Hello Ada (fr)', $email->getSubject());
    self::assertSame('<p>Hello Ada, from Austral (fr)</p>', $email->getHtmlBody());
  }

  public function testTheHistoryKeepsTheTextsOfTheTemplateTheVariablesAndTheSteps(): void
  {
    $this->kit->template();
    $contact = new Contact();
    $this->kit->persist($contact);

    $this->kit->sender()->send(TemplateEmail::create('contact')->object($contact)->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])->htmlVars(['table' => '<table></table>']));

    $this->kit->clear();
    $history = $this->kit->history();
    self::assertSame('contact', $history->getEmailTemplateKeyname());
    self::assertSame(Contact::class, $history->getObjectClassname());
    self::assertSame('contact-1', $history->getObjectId());
    self::assertSame(['name' => 'Ada', 'email' => 'ada@austral.dev'], $history->getVars());
    self::assertSame(['table' => '<table></table>'], $history->getHtmlVars());
    self::assertSame('Hello %name% (fr)', $history->getEntitledEmail(), 'The texts of the template: the variables are replaced by the preview.');
    self::assertSame(['%email%'], $history->getEmailsTo());
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_SEND], EmailKit::statuses($history));
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $history->getStatus());
    self::assertFalse($history->getAnonymize());
  }

  public function testTheHistoryIsAnonymizedByTheConfiguration(): void
  {
    $this->kit->template();

    $this->kit->sender(historyAnonymize: true)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));

    self::assertTrue($this->kit->history()->getAnonymize());
  }

  public function testWithoutHistoryTheEmailIsSentAndNothingIsKept(): void
  {
    $this->kit->template();

    self::assertTrue($this->kit->sender(historyEnabled: false)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame([], $this->kit->histories());
  }

  public function testTheLanguageIsTheOneGivenElseTheOneOfTheRequestElseTheDefaultOne(): void
  {
    $this->kit->template('contact', ['fr' => [], 'en' => []]);
    $sender = $this->kit->sender();
    $email = static fn (): TemplateEmail => TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']);

    $sender->send($email()->language('en'));
    $sender->send($email());
    $request = new Request();
    $request->setLocale('en');
    $this->kit->requestStack->push($request);
    $sender->send($email());

    self::assertSame(['Hello Ada (en)', 'Hello Ada (fr)', 'Hello Ada (en)'], array_map(static fn ($sent): ?string => $sent->getSubject(), $this->kit->mailer->sent));
  }

  public function testTheVariablesOfTheEmailAreAddedToTheTemplate(): void
  {
    $this->kit->template();
    $contact = new Contact();
    $this->kit->persist($contact);

    $this->kit->sender()->send(TemplateEmail::create('contact')->object($contact)->vars(['name' => 'Ada', 'site' => 'Other', 'order' => ['id' => 12]])->htmlVars(['table' => '<table></table>']));

    $this->kit->clear();
    $template = $this->kit->templates->retrieveByKeyname('contact');
    self::assertInstanceOf(EmailTemplate::class, $template);
    self::assertSame(['object.name', 'object.email', 'object.company.name', 'name', 'order.id', 'table'], $template->getVars(), 'The default variables ("site") are left out.');
  }

  public function testOnlyTheNamesOfVariablesAreAddedToTheTemplate(): void
  {
    $this->kit->template();

    $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev', 'not a name' => 'x', '%x%' => 'y'])->secretVars(['token' => 'abc']));

    $this->kit->clear();
    self::assertSame(['email', 'token'], $this->kit->templates->retrieveByKeyname('contact')?->getVars());
  }

  public function testASendOfTheBackOfficeAddsNoVariableToTheTemplate(): void
  {
    $this->kit->template();

    $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev', 'typed' => 'x']), ignoreDisabled: true);

    $this->kit->clear();
    self::assertSame([], $this->kit->templates->retrieveByKeyname('contact')?->getVars());
  }

  public function testAnUnknownTemplateIsNotSentWithoutCreateNotExist(): void
  {
    $sent = $this->kit->sender(createNotExist: false)->send(TemplateEmail::create('unknown'));

    self::assertFalse($sent);
    self::assertSame([], $this->kit->mailer->sent);
    self::assertSame([], $this->kit->histories());
    self::assertNull($this->kit->templates->retrieveByKeyname('unknown'));
    self::assertContains('warning', $this->kit->logger->levels());
  }

  public function testAnUnknownTemplateIsCreatedDisabledWithTheDefaultsAndIsNotSent(): void
  {
    $sender = $this->kit->sender(defaults: ['from' => 'no-reply@austral.dev', 'to' => 'admin_email', 'to_cc' => '%copy%', 'to_cci' => null]);

    $sent = $sender->send(TemplateEmail::create('new-order')->language('fr')->vars(['name' => 'Ada']));

    self::assertFalse($sent, 'A created template is read and enabled in the back office first.');
    self::assertSame([], $this->kit->mailer->sent);
    $this->kit->clear();
    $template = $this->kit->templates->retrieveByKeyname('new-order');
    self::assertInstanceOf(EmailTemplate::class, $template);
    self::assertFalse($template->getIsEnabled());
    self::assertSame('new-order', $template->getName());
    self::assertSame(['name'], $template->getVars());
    $template->setCurrentLanguage('fr');
    $translate = $template->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);
    self::assertSame('fr', $translate->getLanguage());
    self::assertTrue($translate->getIsReferent());
    self::assertSame('new-order', $translate->getEntitledEmail());
    self::assertSame('no-reply@austral.dev', $translate->getEmailFrom());
    self::assertSame(['%admin_email%'], $translate->getEmailsTo(), 'The name of a variable becomes %name%.');
    self::assertSame(['%copy%'], $translate->getEmailsToCc());
    self::assertSame([], $translate->getEmailsToCci());

    $history = $this->kit->history();
    self::assertSame(EmailHistoryInterface::STATUS_DISABLED, $history->getStatus());
    self::assertSame(EmailHistoryInterface::MESSAGE_DISABLED, $history->getLogs()[1]['message']);
  }

  public function testAnUnknownTemplateIsNotCreatedWithoutDefaultSender(): void
  {
    $sent = $this->kit->sender()->send(TemplateEmail::create('new-order')->language('fr'));

    self::assertFalse($sent, 'austral_email.defaults.from is null by default.');
    self::assertNull($this->kit->templates->retrieveByKeyname('new-order'));
    self::assertSame([], $this->kit->histories());
    self::assertContains('warning', $this->kit->logger->levels());
  }

  public function testTheKeyIsNormalizedAsTheKeyOfATemplate(): void
  {
    $this->kit->template('contact-form');

    self::assertTrue($this->kit->sender()->send(TemplateEmail::create('Contact Form')->vars(['email' => 'ada@austral.dev'])));
    self::assertSame('contact-form', $this->kit->history()->getEmailTemplateKeyname());
  }

  public function testADisabledTemplateIsNotSent(): void
  {
    $this->kit->template(enabled: false);

    $sent = $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));

    self::assertFalse($sent);
    self::assertSame([], $this->kit->mailer->sent);
    $history = $this->kit->history();
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_DISABLED], EmailKit::statuses($history));
    self::assertSame('Not sent: the email template is disabled.', $history->getLogs()[1]['message']);
  }

  public function testADisabledTemplateIsSentWhenItIsIgnored(): void
  {
    $this->kit->template(enabled: false);

    $sent = $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']), ignoreDisabled: true);

    self::assertTrue($sent);
    self::assertCount(1, $this->kit->mailer->sent);
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $this->kit->history()->getStatus());
  }

  public function testAnAsynchronousEmailIsQueuedWhenAWorkerRuns(): void
  {
    $this->kit->template();
    $contact = new Contact();
    $this->kit->persist($contact);
    $bus = new FakeBus();
    $this->kit->worker(true);
    $file = __DIR__.'/../Fixtures/attachment.txt';

    $sent = $this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->language('en')->object($contact)->vars(['name' => 'Ada'])->htmlVars(['table' => '<table></table>'])->attach($file, 'terms.txt'));

    self::assertTrue($sent);
    self::assertSame([], $this->kit->mailer->sent, 'Sent by the worker.');
    self::assertCount(1, $bus->messages);
    $message = $bus->messages[0];
    self::assertInstanceOf(EmailSenderMessage::class, $message);
    self::assertSame('contact', $message->getEmailTemplateKeyname());
    self::assertSame('en', $message->getLanguage());
    self::assertSame(Contact::class, $message->getObjectClassname());
    self::assertSame('contact-1', $message->getObjectId());
    self::assertSame(['name' => 'Ada'], $message->getVars());
    self::assertSame(['table' => '<table></table>'], $message->getHtmlVars());
    self::assertSame([['path' => $file, 'name' => 'terms.txt', 'mimeType' => 'text/plain']], $message->getAttachments());
    self::assertFalse($message->isIgnoreDisabled());
    $history = $this->kit->history();
    self::assertSame($history->getId(), $message->getEmailHistoryId());
    self::assertSame([EmailHistoryInterface::STATUS_CREATE], EmailKit::statuses($history), 'Saved before the message: the worker reads it.');
  }

  public function testTheVariablesOfTheProvidersAreReadWhenTheEmailIsSent(): void
  {
    $provider = new class implements EmailVarsProviderInterface {
      public string $from = 'site-a@austral.test';

      public function vars(): array
      {
        return ['domain.email_from' => $this->from, 'name' => 'Provided'];
      }
    };
    $this->kit = new EmailKit(varsProviders: [$provider]);
    $this->kit->template('contact', ['fr' => ['EmailFrom' => '%domain.email_from%']]);

    self::assertTrue($this->kit->sender()->send(TemplateEmail::create('contact')->language('fr')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])));
    self::assertSame('site-a@austral.test', $this->kit->mailer->sent[0]->getFrom()[0]->getAddress());
    self::assertSame('Hello Ada (fr)', $this->kit->mailer->sent[0]->getSubject(), 'The variables given to the email win.');
    self::assertArrayHasKey('domain.email_from', $this->kit->renderer->getDefaultVars(), 'Given to every email: not added to the template.');
    self::assertNotContains('domain.email_from', $this->kit->templates->retrieveByKeyname('contact')?->getVars() ?? []);

    $bus = new FakeBus();
    $this->kit->worker(true);
    $this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->language('fr')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $provider->from = 'site-b@austral.test';
    $message = $bus->messages[0];
    self::assertInstanceOf(EmailSenderMessage::class, $message);
    self::assertSame('site-a@austral.test', $message->getVars()['domain.email_from'], 'Asynchronous: the value of the request that sent it.');
  }

  public function testTheMessageOfADisabledTemplateIgnoredSaysIt(): void
  {
    $this->kit->template(enabled: false);
    $bus = new FakeBus();
    $this->kit->worker(true);

    self::assertTrue($this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact'), ignoreDisabled: true));

    $message = $bus->messages[0] ?? null;
    self::assertInstanceOf(EmailSenderMessage::class, $message);
    self::assertTrue($message->isIgnoreDisabled());
  }

  public function testTheArgumentAsyncWinsOverTheConfiguration(): void
  {
    $this->kit->template();
    $bus = new FakeBus();
    $this->kit->worker(true);
    $email = static fn (): TemplateEmail => TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']);

    $this->kit->sender(async: true, bus: $bus)->send($email(), async: false);
    $this->kit->sender(async: false, bus: $bus)->send($email(), async: true);
    $this->kit->sender(async: false, bus: $bus)->send($email());

    self::assertCount(2, $this->kit->mailer->sent);
    self::assertCount(1, $bus->messages);
  }

  public function testAnAsynchronousEmailIsSentNowWhenTheWorkerIsStopped(): void
  {
    $this->kit->template();
    $bus = new FakeBus();
    $this->kit->worker(false);

    self::assertTrue($this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertSame([], $bus->messages);
    self::assertCount(1, $this->kit->mailer->sent);
  }

  public function testAnAsynchronousEmailIsSentNowWithoutStatusOfTheWorker(): void
  {
    $this->kit->template();
    $bus = new FakeBus();

    $sender = $this->kit->sender(async: true, bus: $bus);
    self::assertFalse($sender->isWorkerRunning(), 'The worker never beat.');
    self::assertTrue($sender->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertSame([], $bus->messages);
    self::assertCount(1, $this->kit->mailer->sent);
  }

  public function testAnAsynchronousEmailIsSentNowWhenTheMessageCannotBeDispatched(): void
  {
    $this->kit->template();
    $bus = new FakeBus();
    $bus->fail = true;
    $this->kit->worker(true);

    self::assertTrue($this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertCount(1, $this->kit->mailer->sent);
    self::assertContains('warning', $this->kit->logger->levels());
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $this->kit->history()->getStatus());
  }

  public function testWithoutMessengerTheEmailsAreSentNow(): void
  {
    $this->kit->template();
    $this->kit->worker(true);
    $sender = $this->kit->sender(async: true);

    self::assertFalse($sender->isMessengerEnabled());
    self::assertTrue($sender->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));
    self::assertCount(1, $this->kit->mailer->sent);
    self::assertTrue($this->kit->sender(bus: new FakeBus())->isMessengerEnabled());
  }

  public function testAnErrorOfTheMailerIsWrittenInTheHistory(): void
  {
    $this->kit->template();
    $this->kit->mailer->fail = true;

    self::assertFalse($this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    $history = $this->kit->history();
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertSame('The SMTP server does not answer.', $history->getLogs()[1]['message']);
    self::assertContains('error', $this->kit->logger->levels());
  }

  public function testATemplateThatCannotBeRenderedIsNotSentAndTheErrorIsInTheHistory(): void
  {
    $this->kit->template('contact', ['fr' => ['TemplatePath' => 'emails/missing.html.twig']], type: EmailTemplateInterface::TYPE_TEMPLATE);

    $sent = $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));

    self::assertFalse($sent);
    self::assertSame([], $this->kit->mailer->sent);
    $history = $this->kit->history();
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_ERROR], EmailKit::statuses($history));
    self::assertSame('The Twig template of the email template "contact" is not allowed or does not exist.', $history->getLogs()[1]['message']);
    self::assertSame('', $history->getEmailFrom(), 'Saved without the texts.');
  }

  public function testTheSecretVariablesAreSentButNeverKept(): void
  {
    $this->kit->template('contact', ['fr' => ['EntitledEmail' => 'Code %code%', 'ContentEmail' => '<p>%code% %name%</p>']]);

    self::assertTrue($this->kit->sender()->send(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])->secretVars(['code' => '<123>'])));

    self::assertSame('Code <123>', $this->kit->mailer->sent[0]->getSubject());
    self::assertSame('<p>&lt;123&gt; Ada</p>', $this->kit->mailer->sent[0]->getHtmlBody(), 'Escaped as a variable.');
    $this->kit->clear();
    $history = $this->kit->history();
    self::assertSame(['name' => 'Ada', 'email' => 'ada@austral.dev'], $history->getVars());
    self::assertSame(['code'], $history->getSecretVarNames());
    $raw = (string) $this->kit->doctrine->getConnection()->fetchOne('SELECT vars FROM austral_email_history');
    self::assertStringNotContainsString('123', $raw, 'Never the value of a secret variable.');
    self::assertFalse($this->kit->sender()->canResend($history));
    self::assertFalse($this->kit->sender()->resend($history));
    self::assertCount(1, $this->kit->mailer->sent);
  }

  public function testAnEmailWithSecretVariablesIsNeverQueued(): void
  {
    $this->kit->template();
    $bus = new FakeBus();
    $this->kit->worker(true);

    self::assertTrue($this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])->secretVars(['token' => 'abc'])));

    self::assertSame([], $bus->messages);
    self::assertCount(1, $this->kit->mailer->sent);
  }

  public function testAnAnonymizedHistoryKeepsNoVariableAndCannotBeSentAgain(): void
  {
    $kit = new EmailKit(anonymize: true);
    $kit->template();
    $contact = new Contact();
    $kit->persist($contact);
    $sender = $kit->sender();

    self::assertTrue($sender->send(TemplateEmail::create('contact')->object($contact)->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])->htmlVars(['table' => '<table></table>'])));

    $kit->clear();
    $history = $kit->history();
    self::assertTrue($history->getAnonymize());
    self::assertSame([], $history->getVars());
    self::assertSame([], $history->getHtmlVars());
    self::assertSame('Hello %name% (fr)', $history->getEntitledEmail(), 'The texts of the template with their variables.');
    self::assertSame(['%email%'], $history->getEmailsTo());
    self::assertStringNotContainsString('ada@austral.dev', (string) $kit->doctrine->getConnection()->fetchOne('SELECT vars FROM austral_email_history'));
    self::assertFalse($sender->canResend($history));
    self::assertFalse($sender->resend($history));
    self::assertCount(1, $kit->mailer->sent);
  }

  public function testTheAddressesOfAnErrorOfAnAnonymizedEmailAreMasked(): void
  {
    $kit = new EmailKit(anonymize: true);
    $kit->template();
    $kit->mailer->fail = true;
    $kit->mailer->failure = 'The recipient ada@austral.dev is refused.';

    self::assertFalse($kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertSame('The recipient a**@austral.dev is refused.', $kit->history()->getLogs()[1]['message']);
    foreach ($kit->logger->records as $record)
    {
      self::assertStringNotContainsString('ada@austral.dev', $record['message'].json_encode($record['context']));
      self::assertArrayNotHasKey('exception', $record['context'], 'Never the exception: its trace has the variables.');
    }
  }

  public function testSendNeverThrows(): void
  {
    $this->kit->template();
    $this->kit->doctrine->getConnection()->executeStatement('DROP TABLE austral_email_history');

    self::assertFalse($this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])), 'The history cannot be written.');
    self::assertContains('error', $this->kit->logger->levels());
  }

  public function testAnEmailOfTheHistoryIsSentAgainWithItsVariables(): void
  {
    $this->kit->template('contact', ['fr' => ['ContentEmail' => '<p>%name%</p>%table%']]);
    $contact = new Contact();
    $this->kit->persist($contact);
    $sender = $this->kit->sender();
    $sender->send(TemplateEmail::create('contact')->object($contact)->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])->htmlVars(['table' => '<table></table>']));
    $this->kit->clear();
    $template = $this->kit->templates->retrieveByKeyname('contact');
    self::assertNotNull($template);
    $this->kit->templates->update($template->setIsEnabled(false));

    self::assertTrue($sender->resend($this->kit->history(), 'fr'), 'Even when the template is disabled now.');

    self::assertCount(2, $this->kit->mailer->sent);
    self::assertSame('<p>Ada</p><table></table>', $this->kit->mailer->sent[1]->getHtmlBody());
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_SEND, EmailHistoryInterface::STATUS_SEND], EmailKit::statuses($this->kit->history()), 'The same history.');
  }

  public function testAnEmailOfTheHistoryIsSentAgainInItsLanguage(): void
  {
    $this->kit->template('contact', ['fr' => [], 'en' => []]);
    $sender = $this->kit->sender();
    $sender->send(TemplateEmail::create('contact')->language('en')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->kit->clear();
    self::assertSame('en', $this->kit->history()->getLanguage());

    $sender->resend($this->kit->history());
    $sender->resend($this->kit->history(), 'fr');
    // An old history: no language, the one of the request, else the default one
    $sender->resend($this->kit->history()->setLanguage(null));

    self::assertSame(['Hello Ada (en)', 'Hello Ada (en)', 'Hello Ada (fr)', 'Hello Ada (fr)'], array_map(static fn (Email $email): ?string => $email->getSubject(), $this->kit->mailer->sent));
  }

  public function testAMessageHandledAtOnceByTheBusIsNotSentTwice(): void
  {
    $this->kit->template();
    $this->kit->worker(true);
    $this->kit->mailer->fail = true;
    // EmailSenderMessage not routed: the bus calls the handler in the request
    $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([EmailSenderMessage::class => [$this->kit->handler()]]))]);

    self::assertFalse($this->kit->sender(async: true, bus: $bus)->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev'])));

    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_ERROR], EmailKit::statuses($this->kit->history()), 'One try only.');
  }

  public function testAnEmailOfTheHistoryIsQueuedAgainWithIgnoreDisabled(): void
  {
    $this->kit->template();
    $this->kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    $bus = new FakeBus();
    $this->kit->worker(true);

    self::assertTrue($this->kit->sender(async: true, bus: $bus)->resend($this->kit->history()));

    $message = $bus->messages[0] ?? null;
    self::assertInstanceOf(EmailSenderMessage::class, $message);
    self::assertTrue($message->isIgnoreDisabled());
    self::assertSame($this->kit->history()->getId(), $message->getEmailHistoryId());
    self::assertSame(1, $message->getSentCount());
  }

  public function testAnEmailOfTheHistoryWithoutTemplateIsNotSentAgain(): void
  {
    $template = $this->kit->template();
    $sender = $this->kit->sender();
    $sender->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));
    $this->kit->templates->delete($template);

    self::assertFalse($sender->resend($this->kit->history()));

    $history = $this->kit->history();
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $history->getStatus());
    self::assertSame(EmailHistoryInterface::MESSAGE_TEMPLATE_MISSING, $history->getLogs()[2]['message']);
    self::assertCount(1, $this->kit->mailer->sent);
  }
}
