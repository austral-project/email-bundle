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
use Austral\EmailBundle\Tests\Fixtures\Security\Group;
use Austral\EmailBundle\Tests\Fixtures\Security\Role;

/**
 * The actions of the modules as an editor who sees the lists without the roles of the actions.
 */
final class RightsTest extends AdminWebTestCase
{
  public function testThePreviewAndTheTestOfATemplateNeedTheirRoles(): void
  {
    $template = $this->template();
    $this->login('editor');
    $token = $this->csrfToken(self::TEMPLATES);

    $crawler = $this->client->request('GET', self::TEMPLATES);
    self::assertResponseIsSuccessful();
    self::assertSame(0, $crawler->filter('a[href$="/preview"], a[href$="/send-email"]')->count(), 'No action without its role.');

    $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/preview');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/send-email');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', self::TEMPLATES.'/'.$template->getId().'/send-email', ['_token' => $token, 'vars' => ['email' => 'ada@austral.dev']]);
    self::assertResponseStatusCodeSame(403);
    self::assertEmailCount(0);
  }

  public function testTheActionsOfTheHistoryNeedTheirRoles(): void
  {
    $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->login('editor');
    $token = $this->csrfToken(self::HISTORY);

    foreach (['show', 'preview'] as $action)
    {
      $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/'.$action);
      self::assertResponseStatusCodeSame(403, $action);
    }
    $this->client->request('POST', self::HISTORY.'/'.$history->getId().'/send-email', ['_token' => $token]);
    self::assertResponseStatusCodeSame(403);
    self::assertEmailCount(0);
  }

  public function testTheRolesOfTheActionsGiveThem(): void
  {
    $template = $this->template();
    $history = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']));
    $this->grant('ROLE_EMAIL_TEMPLATE_PREVIEW', 'ROLE_EMAIL_HISTORY_SHOW', 'ROLE_EMAIL_HISTORY_PREVIEW');
    $this->login('editor');

    $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/preview');
    self::assertResponseIsSuccessful();
    $crawler = $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/show');
    self::assertResponseIsSuccessful();
    self::assertSame(0, $crawler->filter('form[action$="/send-email"]')->count(), 'No sending again without ROLE_EMAIL_HISTORY_SEND_EMAIL.');
    self::assertStringStartsWith(self::HISTORY, (string) $crawler->filter('header.headband a.headband-back')->attr('href'), 'Back button of the headband: the list.');
    $this->client->request('GET', self::HISTORY.'/'.$history->getId().'/preview');
    $this->assertIsAPreview();
  }

  /**
   * grant
   * Roles added to the group of the editor.
   *
   * @param string ...$names
   *
   * @return void
   */
  private function grant(string ...$names): void
  {
    $group = $this->doctrine()->getRepository(Group::class)->findOneBy(['keyname' => 'editors']);
    self::assertNotNull($group);
    foreach ($names as $name)
    {
      $role = new Role();
      $role->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->flush();
    $this->doctrine()->clear();
  }
}
