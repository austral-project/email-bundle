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

use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Services\EmailSender;
use Austral\EmailBundle\Tests\Fixtures\AdminKernel;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Tests\Fixtures\Security\Group;
use Austral\EmailBundle\Tests\Fixtures\Security\Role;
use Austral\EmailBundle\Tests\Fixtures\Security\User;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\ErrorHandler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The test application on an empty database, with root and an editor whose group gives the roles of
 * editorRoles(). The templates are saved by the entity manager of the bundle and the emails sent by its sender, as
 * on a site.
 */
abstract class AdminWebTestCase extends WebTestCase
{
  protected const string TEMPLATES = '/austral-admin/email/template';

  protected const string HISTORY = '/austral-admin/email/history';

  /**
   * Environment of AdminKernel.
   */
  protected const string ENVIRONMENT = 'test';

  /**
   * @var KernelBrowser
   */
  protected KernelBrowser $client;

  /**
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel(static::ENVIRONMENT, false);
  }

  /**
   * @return list<string>
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_EMAIL', 'ROLE_EMAIL_TEMPLATE', 'ROLE_EMAIL_HISTORY'];
  }

  protected function setUp(): void
  {
    $this->client = static::createClient();
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $metadata = $doctrine->getMetadataFactory()->getAllMetadata();
    $schemaTool->dropSchema($metadata);
    $schemaTool->createSchema($metadata);

    $this->user('root', UserInterface::USER_TYPE_ROOT);
    $editor = $this->user('editor', UserInterface::USER_TYPE_ADMIN);
    $group = new Group();
    $group->setName('Editors')->setKeyname('editors');
    foreach (static::editorRoles() as $name)
    {
      $role = new Role();
      $role->setRole($name)->setName($name);
      $doctrine->persist($role);
      $group->addRole($role);
    }
    $doctrine->persist($group);
    $editor->addGroup($group);
    $doctrine->flush();
  }

  protected function doctrine(): EntityManagerInterface
  {
    /* @var EntityManagerInterface */
    return static::getContainer()->get('doctrine.orm.entity_manager');
  }

  /**
   * A template saved by the entity manager of the bundle, in English.
   *
   * @param array<string, mixed> $values the setters of the translation without "set"
   */
  protected function template(string $keyname = 'contact', array $values = [], bool $enabled = true): EmailTemplate
  {
    $templates = static::getContainer()->get('austral.entity_manager.email_template');
    self::assertInstanceOf(EmailTemplateEntityManager::class, $templates);
    $template = $templates->createByLanguage('en');
    self::assertInstanceOf(EmailTemplate::class, $template);
    $translate = $template->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);
    $values += [
      'EmailFrom' => 'no-reply@austral.dev',
      'EmailsTo' => ['%email%'],
      'EntitledEmail' => 'Hello %name%',
      'ContentEmail' => '<p>Hello %name%, from %site%</p>%table%',
    ];
    foreach ($values as $setter => $value)
    {
      $translate->{"set{$setter}"}($value);
    }
    $template->setLayout(null)->setName(ucfirst($keyname))->setKeyname($keyname)->setIsEnabled($enabled)->setVars(['name', 'email']);
    $templates->update($template);
    $this->doctrine()->clear();

    return $template;
  }

  /**
   * An email sent by the sender of the bundle, then its history read with the ORM.
   */
  protected function sent(TemplateEmail $email): EmailHistory
  {
    $sender = static::getContainer()->get('austral.email.sender');
    self::assertInstanceOf(EmailSender::class, $sender);
    $sender->send($email);
    $this->doctrine()->clear();
    $histories = $this->doctrine()->getRepository(EmailHistory::class)->findAll();
    self::assertCount(1, $histories);

    return $histories[0];
  }

  protected function findHistory(string $id): EmailHistory
  {
    $this->doctrine()->clear();
    $history = $this->doctrine()->getRepository(EmailHistory::class)->find($id);
    self::assertInstanceOf(EmailHistory::class, $history);

    return $history;
  }

  protected function user(string $username, string $type): User
  {
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();

    return $user;
  }

  protected function login(string $username): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->client->loginUser($user, 'austral_admin');
  }

  /**
   * CSRF token of the admin, read from a page of the admin.
   */
  protected function csrfToken(string $url = '/austral-admin/'): string
  {
    $crawler = $this->client->request('GET', $url);
    $meta = $crawler->filter('meta[name="austral-admin-csrf-token"]');
    self::assertGreaterThan(0, $meta->count(), "No CSRF token on {$url}.");

    return (string) $meta->first()->attr('content');
  }

  /**
   * The headers of the response of a preview: a sandbox without script, framed by the admin only.
   */
  protected function assertIsAPreview(): void
  {
    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode());
    self::assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
    $policy = (string) $response->headers->get('Content-Security-Policy');
    self::assertStringContainsString("default-src 'none'", $policy);
    self::assertStringContainsString("frame-ancestors 'self'", $policy);
    self::assertStringContainsString('sandbox', $policy);
    self::assertStringNotContainsString('script-src', $policy);
    self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    self::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
  }

  /**
   * FrameworkBundle::boot() registers the ErrorHandler of Symfony as exception handler (without symfony/runtime):
   * it is removed after the test, PHPUnit fails a test that leaves a handler (risky).
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    self::restoreExceptionHandlers();
  }

  private static function restoreExceptionHandlers(): void
  {
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }
}
