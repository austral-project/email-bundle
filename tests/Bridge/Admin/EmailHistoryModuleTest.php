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

use Austral\EmailBundle\Bridge\Admin\EmailHistoryAdmin;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Model\TemplateEmail;

/**
 * The module email/history of the bridge, as root: the list, the page of an email, its preview and the sending
 * again.
 */
final class EmailHistoryModuleTest extends AdminWebTestCase
{
  public function testTheListOfTheEmails(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY);

    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('contact', $list);
    self::assertStringContainsString('Sent', $list);
    self::assertSame(0, $crawler->filter('a[href$="/new"]')->count(), 'No creation.');
    self::assertSame(0, $crawler->filter('a[href$="/edit"]')->count(), 'No form.');
    self::assertGreaterThan(0, $crawler->filter('a[href$="/'.$history->getId().'/show"]')->count());
  }

  public function testTheStatusesOfTheListHaveTheirColor(): void
  {
    self::assertSame([
      EmailHistoryInterface::STATUS_CREATE => ['label' => 'email.status.create', 'status' => 'info'],
      EmailHistoryInterface::STATUS_SEND => ['label' => 'email.status.send', 'status' => 'success'],
      EmailHistoryInterface::STATUS_ERROR => ['label' => 'email.status.error', 'status' => 'error'],
      EmailHistoryInterface::STATUS_DISABLED => ['label' => 'email.status.disabled', 'status' => 'neutral'],
    ], EmailHistoryAdmin::statusChoices());
  }

  public function testThePageOfAnEmail(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/show');

    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Hello Ada', $crawler->filter('.austral-email-history')->text());
    $details = $crawler->filter('.austral-email-history-aside')->text();
    self::assertStringContainsString('ada@austral.dev', $details);
    self::assertStringContainsString('no-reply@austral.dev', $details);
    self::assertSame(2, $crawler->filter('.austral-email-history-logs dt')->count(), 'Created, then sent.');
    self::assertCount(1, $crawler->filter('iframe[src$="/'.$history->getId().'/preview"]'));
    $resend = $crawler->filter('form[method="post"][action$="/'.$history->getId().'/send-email"]');
    self::assertCount(1, $resend);
    self::assertCount(1, $resend->filter('input[name="_token"]'));
  }

  public function testTheAddressesOfAnAnonymizedEmailAreMasked(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->doctrine()->getConnection()->update('austral_email_history', ['anonymise' => 1], ['id' => $history->getId()]);
    $this->doctrine()->clear();
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/show');

    self::assertResponseIsSuccessful();
    $details = $crawler->filter('.austral-email-history-aside')->text();
    // An anonymized history shows the addresses of the template, with their %variables%, never the values
    self::assertStringContainsString('%email%', $details);
    self::assertStringNotContainsString('ada@austral.dev', $details);
    self::assertStringContainsString('The addresses are masked', $details);
  }

  public function testAnAnonymizedEmailCannotBeSentAgain(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->doctrine()->getConnection()->update('austral_email_history', ['anonymise' => 1], ['id' => $history->getId()]);
    $this->doctrine()->clear();
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY);
    self::assertResponseIsSuccessful();
    self::assertSame(0, $crawler->filter('[action$="/'.$history->getId().'/send-email"], [href$="/'.$history->getId().'/send-email"], [data-confirm-url$="/'.$history->getId().'/send-email"]')->count(), 'No sending again in the list.');

    $this->client->request('POST', self::HISTORY.'/'.$history->getId().'/send-email', ['_token' => $this->csrfToken(self::HISTORY)]);
    self::assertResponseRedirects(self::HISTORY.'/'.$history->getId().'/show');
    self::assertEmailCount(0);
    self::assertCount(2, $this->findHistory($history->getId())->getLogs());
  }

  public function testAnEmailWithSecretVariablesCannotBeSentAgain(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev'])->secretVars(['code' => '1234']));
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/show');
    self::assertResponseIsSuccessful();
    self::assertSame(0, $crawler->filter('form[action$="/send-email"]')->count());
    self::assertStringContainsString('The email had secret variables, never kept: it cannot be sent again.', $crawler->text());

    $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/preview');
    self::assertStringNotContainsString('1234', (string) $this->client->getResponse()->getContent());
  }

  public function testThePreviewIsTheEmailRenderedWithItsVariables(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => '<b>Ada</b>', 'email' => 'ada@austral.dev'])->htmlVars(['table' => '<table class="order"></table>']));
    $this->login('root');

    $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/preview');

    $this->assertIsAPreview();
    self::assertSame('<p>Hello &lt;b&gt;Ada&lt;/b&gt;, from Austral</p><table class="order"></table>', $this->client->getResponse()->getContent());
  }

  public function testAnEmailIsSentAgainWithAPostAndTheToken(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->login('root');
    $url = self::HISTORY.'/'.$history->getId().'/send-email';

    $this->client->request('POST', $url, ['_token' => $this->csrfToken(self::HISTORY)]);

    self::assertResponseRedirects(self::HISTORY.'/'.$history->getId().'/show');
    self::assertEmailCount(1);
    self::assertSame([EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_SEND, EmailHistoryInterface::STATUS_SEND], array_column($this->findHistory($history->getId())->getLogs(), 'status'));
  }

  public function testSendingAgainNeedsAPostAndTheToken(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->login('root');
    $url = self::HISTORY.'/'.$history->getId().'/send-email';

    $this->client->request('GET', $url);
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', $url, ['_token' => 'wrong']);
    self::assertResponseStatusCodeSame(403);

    self::assertCount(2, $this->findHistory($history->getId())->getLogs(), 'Not sent again.');
  }
}
