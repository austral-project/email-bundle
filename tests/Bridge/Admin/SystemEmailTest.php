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

use Austral\AdminBundle\Mail\SystemEmailType;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailTemplates;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Tests\Fixtures\Security\User;
use Austral\SecurityBundle\Event\LoginLinkRequestedEvent;
use Austral\SecurityBundle\Event\SecurityEvents;
use Symfony\Component\Mime\Email;

/**
 * The emails of the admin: original, customized, tested, kept in the history without their link.
 */
final class SystemEmailTest extends AdminWebTestCase
{
  protected const string ENVIRONMENT = 'mail';

  private const string SYSTEM = '/austral-admin/email/system';

  private const string DRAFT = '/austral-admin/email/draft';

  private const string URL = 'https://www.austral.test/login/check?user=root&hash=secret';

  protected static function editorRoles(): array
  {
    return [...parent::editorRoles(), 'ROLE_EMAIL_TEMPLATE_EDIT', 'ROLE_EMAIL_TEMPLATE_CREATE', 'ROLE_EMAIL_TEMPLATE_DELETE'];
  }

  /**
   * testAnEmailIsCustomizedThenRestored
   *
   * @return void
   */
  public function testAnEmailIsCustomizedThenRestored(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', self::SYSTEM);
    self::assertResponseIsSuccessful();
    self::assertCount(\count(SystemEmailType::cases()), $crawler->filter('.austral-email-system-card'));

    $this->client->submit($crawler->filter('form[action*="/customize?type=login-link"]')->form());
    $template = $this->systemTemplate();
    self::assertResponseRedirects(self::TEMPLATES.'/'.$template->getId().'/edit');
    self::assertTrue($template->getIsEnabled());
    self::assertSame('framed', $template->getLayout());

    $crawler = $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('href="%url%"', (string) $crawler->filter('[name$="[contentEmail]"]')->text(null, false));
    self::assertCount(0, $crawler->filter('[name$="[emailFrom]"], [name$="[keyname]"], [name$="[type]"]'), 'The addresses, the key and the type are not editable.');
    self::assertCount(0, $crawler->filter('form[action$="/delete"], form[action$="/duplicate"]'));

    $this->client->submit($crawler->filter('form[action*="/restore?type=login-link"]')->form());
    self::assertResponseRedirects(self::SYSTEM);
    self::assertCount(0, $this->doctrine()->getRepository(EmailTemplate::class)->findAll());
  }

  /**
   * testTheCustomizedContentIsSent
   *
   * @return void
   */
  public function testEachButtonHasItsOwnId(): void
  {
    $this->login('root');
    $ids = $this->client->request('GET', self::SYSTEM)->filter('main form button')->each(static fn ($button): string => (string) $button->attr('id'));

    self::assertGreaterThan(1, \count($ids));
    self::assertSame(array_values(array_unique($ids)), $ids);
  }

  public function testTheCustomizedContentIsSent(): void
  {
    self::assertStringContainsString('This button logs you in', $this->sendLink()->getHtmlBody());

    $this->customize('Mine', '<p>My text for %name%</p><p><a href="%url%" data-button="">Go</a></p>');
    $email = $this->sendLink();
    self::assertSame('Mine', $email->getSubject());
    self::assertStringContainsString('My text for root', (string) $email->getHtmlBody());
    self::assertStringContainsString('href="'.htmlspecialchars(self::URL).'"', (string) $email->getHtmlBody());
    self::assertStringContainsString('images/email/logo.png', (string) $email->getHtmlBody());
    self::assertSame('admin@austral.dev', $email->getFrom()[0]->getAddress());
    self::assertSame('root@austral.dev', $email->getTo()[0]->getAddress());
  }

  /**
   * testTheOriginalContentIsSentWhenTheCustomizedOneCannotBe
   *
   * @return void
   */
  public function testTheOriginalContentIsSentWhenTheCustomizedOneCannotBe(): void
  {
    foreach ([['Mine', '<p>No link</p>', true], ['Mine', '<a href="%url%">Go</a><img src="https://www.example.com/%url%">', true], ['', '<a href="%url%">Go</a>', true], ['Mine', '<a href="%url%">Go</a>', false]] as [$subject, $html, $isEnabled])
    {
      $this->customize($subject, $html, $isEnabled);
      self::assertSame('Your login link', $this->sendLink()->getSubject(), $html);
    }
  }

  /**
   * testTheHistoryNeverKeepsTheLink
   *
   * @return void
   */
  public function testTheHistoryNeverKeepsTheLink(): void
  {
    $this->customize('Mine', '<p>%url%</p>');
    $this->sendLink();
    $rows = $this->doctrine()->getConnection()->fetchAllAssociative('SELECT * FROM austral_email_history');

    self::assertCount(1, $rows);
    self::assertStringNotContainsString('hash=secret', json_encode($rows, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    $history = $this->doctrine()->getRepository(EmailHistory::class)->findAll()[0];
    self::assertSame(['r***@austral.dev'], $history->getEmailsTo());
    self::assertSame(['system-login-link', 'send', 'Mine', true], [$history->getEmailTemplateKeyname(), $history->getStatus(), $history->getEntitledEmail(), $history->getAnonymize()]);

    $this->login('root');
    $crawler = $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/show');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('iframe'), 'No content.');
  }

  /**
   * testTheFormRefusesALinkGivenToAnotherSite
   *
   * @return void
   */
  public function testTheFormRefusesALinkGivenToAnotherSite(): void
  {
    $template = $this->customize('Mine', '<a href="%url%">Go</a>');
    $this->login('root');
    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/edit');
    $form = $crawler->filter('form#austral-admin-form')->form();
    $name = (string) $crawler->filter('[name$="[contentEmail]"]')->attr('name');

    $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), $this->nested($name, '<a href="%url%">Go</a><img src="https://www.example.com/%url%">')));
    self::assertStringContainsString('%url% can only be a visible text', (string) $this->client->getResponse()->getContent());
    $translate = $this->systemTemplate()->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);
    self::assertStringNotContainsString('<img', (string) $translate->getContentEmail());
  }

  /**
   * testAnEditorOfTheTemplatesCannotChangeTheSystemEmails
   *
   * @return void
   */
  public function testAnEditorOfTheTemplatesCannotChangeTheSystemEmails(): void
  {
    $system = $this->customize('Mine', '<a href="%url%">Go</a>');
    $other = $this->template();
    $this->login('editor');

    $this->client->request('GET', self::TEMPLATES.'/'.$other->getId().'/edit');
    self::assertResponseIsSuccessful();
    $this->client->request('GET', self::TEMPLATES.'/'.$system->getId().'/edit');
    self::assertResponseStatusCodeSame(404);
    $this->client->request('POST', self::TEMPLATES.'/'.$system->getId().'/delete', ['_token' => $this->csrfToken(self::TEMPLATES)]);
    self::assertResponseStatusCodeSame(404);
    $crawler = $this->client->request('GET', self::TEMPLATES);
    self::assertStringNotContainsString('system-login-link', $crawler->filter('tbody')->text());
    $this->client->request('GET', self::SYSTEM);
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * testTheKeysOfTheSystemEmailsAreReserved
   *
   * @return void
   */
  public function testTheKeysOfTheSystemEmailsAreReserved(): void
  {
    $this->login('editor');
    $crawler = $this->client->request('GET', self::TEMPLATES.'/new');
    $form = $crawler->filter('form#austral-admin-form')->form();
    foreach (['name' => 'System login link', 'entitledEmail' => 'Mine', 'emailFrom' => 'a@austral.dev'] as $field => $value)
    {
      $form[(string) $crawler->filter("[name$=\"[{$field}]\"]")->attr('name')] = $value;
    }
    $this->client->submit($form);

    self::assertStringContainsString('reserved for the system emails', (string) $this->client->getResponse()->getContent());
    self::assertCount(0, $this->doctrine()->getRepository(EmailTemplate::class)->findAll());
  }

  /**
   * testTheTestIsSentToTheCurrentUserWithExampleValues
   *
   * @return void
   */
  public function testTheTestIsSentToTheCurrentUserWithExampleValues(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', self::SYSTEM);
    $this->client->submit($crawler->filter('form[action*="/test?type=two-factor-code"]')->form());

    self::assertResponseRedirects(self::SYSTEM);
    self::assertEmailCount(1);
    $email = self::getMailerMessage();
    self::assertNotNull($email);
    self::assertEmailHeaderSame($email, 'To', 'root@austral.dev');
    self::assertEmailHtmlBodyContains($email, '123456');
  }

  /**
   * testTheActionsAreCheckedAsAnyOther
   *
   * @return void
   */
  public function testTheActionsAreCheckedAsAnyOther(): void
  {
    $this->login('root');
    foreach (['customize', 'restore', 'test'] as $action)
    {
      $this->client->request('GET', self::SYSTEM."/{$action}?type=login-link");
      self::assertResponseStatusCodeSame(405, $action);
      $this->client->request('POST', self::SYSTEM."/{$action}?type=login-link", ['_token' => 'wrong']);
      self::assertResponseStatusCodeSame(403, $action);
    }
    $this->client->request('GET', self::SYSTEM.'/preview?type=unknown');
    self::assertResponseStatusCodeSame(404);
    $this->client->request('GET', self::SYSTEM.'/preview?type=login-link');
    $this->assertIsAPreview();
    self::assertStringContainsString('Hello Jane', (string) $this->client->getResponse()->getContent());
    self::assertEmailCount(0);
  }

  /**
   * testThePreviewOfADraft
   *
   * @return void
   */
  public function testThePreviewOfADraft(): void
  {
    $this->login('editor');
    $draft = ['subject' => 'A <subject>', 'content' => '<p>Text %city%</p>', 'layout' => 'centered', 'language' => 'en'];
    $this->client->request('GET', self::DRAFT);
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', self::DRAFT, $draft);
    self::assertResponseStatusCodeSame(403);

    $token = ['_token' => $this->csrfToken(self::TEMPLATES)];
    $this->client->request('POST', self::DRAFT, $draft + $token);
    $this->assertIsAPreview();
    $html = (string) $this->client->getResponse()->getContent();
    self::assertStringContainsString('Text %city%', $html);
    self::assertStringContainsString('A &lt;subject&gt;', $html);

    $this->client->request('POST', self::DRAFT, ['layout' => ''] + $draft + $token);
    self::assertSame('<p>Text %city%</p>', $this->client->getResponse()->getContent());
    self::assertCount(0, $this->doctrine()->getRepository(EmailTemplate::class)->findAll(), 'Nothing is saved.');
  }

  /**
   * customize
   *
   * @param string $subject
   * @param string $html
   * @param bool   $isEnabled
   *
   * @return EmailTemplate
   */
  private function customize(string $subject, string $html, bool $isEnabled = true): EmailTemplate
  {
    $templates = static::getContainer()->get(SystemEmailTemplates::class);
    self::assertInstanceOf(SystemEmailTemplates::class, $templates);
    $templates->customize(SystemEmailType::LoginLink);
    $connection = $this->doctrine()->getConnection();
    $connection->executeStatement('UPDATE austral_email_template SET is_enabled = ?', [(int) $isEnabled]);
    $connection->executeStatement('UPDATE austral_email_template_translate SET entitled_email = ?, contentEmail = ?', [$subject, $html]);
    $this->doctrine()->clear();

    return $this->systemTemplate();
  }

  /**
   * systemTemplate
   *
   * @return EmailTemplate
   */
  private function systemTemplate(): EmailTemplate
  {
    $this->doctrine()->clear();
    $template = $this->doctrine()->getRepository(EmailTemplate::class)->findOneBy(['keyname' => 'system-login-link']);
    self::assertInstanceOf(EmailTemplate::class, $template);

    return $template;
  }

  /**
   * sendLink
   * The login link of root, as the login page sends it.
   *
   * @return Email the last email sent
   */
  private function sendLink(): Email
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);
    static::getContainer()->get('event_dispatcher')->dispatch(new LoginLinkRequestedEvent($user, self::URL, new \DateTimeImmutable('+1 hour')), SecurityEvents::LOGIN_LINK_REQUESTED);
    $messages = self::getMailerMessages();
    $email = end($messages);
    self::assertInstanceOf(Email::class, $email);

    return $email;
  }

  /**
   * nested
   *
   * @param string $name  a[b][c]
   * @param string $value
   *
   * @return array<string, mixed>
   */
  private function nested(string $name, string $value): array
  {
    parse_str(http_build_query([$name => $value]), $values);

    /* @var array<string, mixed> */
    return $values;
  }
}
