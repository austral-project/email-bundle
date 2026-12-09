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
use Symfony\Component\DomCrawler\Crawler;

/**
 * Austral Module Actions Test.
 *
 * The extra actions of the modules email/template and email/history, as root: their buttons on the rows of the list
 * and on the page of the form get the picto, the target and is_internal of the configuration of the module
 * (src/Bridge/Admin/austral_admin.yaml, long form of extendActions).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleActionsTest extends AdminWebTestCase
{
  /**
   * testTheActionsOfTheRowsOfTheTemplates
   *
   * @return void
   */
  public function testTheActionsOfTheRowsOfTheTemplates(): void
  {
    $id = $this->template()->getId();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES);
    self::assertResponseIsSuccessful();

    $preview = $crawler->filter('tbody a[href="'.self::TEMPLATES.'/'.$id.'/preview"]');
    self::assertCount(1, $preview);
    self::assertSame('_blank', $preview->attr('target'), 'The preview opens the email alone in a new tab.');
    self::assertNull($preview->attr('data-reload-trigger'), 'Target _blank: never loaded by the ReloadTrigger module.');
    self::assertCount(1, $preview->filter('.picto svg'), 'austral-picto/eye.');

    $send = $crawler->filter('tbody a[href="'.self::TEMPLATES.'/'.$id.'/send-email"]');
    self::assertCount(1, $send);
    self::assertNull($send->attr('target'));
    self::assertNotNull($send->attr('data-reload-trigger'), 'The page of the test: an internal link.');
    self::assertCount(1, $send->filter('.picto svg'), 'austral-picto/send.');

    self::assertSame(['preview', 'send-email'], self::extraActions($crawler->filter('tbody tr')->first(), (string) $id), 'The order of the configuration.');
  }

  /**
   * testTheActionsOfTheFormOfATemplate
   *
   * @return void
   */
  public function testTheActionsOfTheFormOfATemplate(): void
  {
    $id = $this->template()->getId();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$id.'/edit');
    self::assertResponseIsSuccessful();
    $headband = $crawler->filter('header.headband .headband-actions');

    $preview = $headband->filter('a.austral-admin-preview[href="'.self::TEMPLATES.'/'.$id.'/preview"]');
    self::assertCount(1, $preview, 'The extra actions are on the page of the form too.');
    self::assertSame('_blank', $preview->attr('target'));
    self::assertNull($preview->attr('data-reload-trigger'));
    self::assertCount(1, $preview->filter('.picto svg'), 'Its picto (it had none before).');

    $send = $headband->filter('a.austral-admin-send-email[href="'.self::TEMPLATES.'/'.$id.'/send-email"]');
    self::assertCount(1, $send);
    self::assertNull($send->attr('target'));
    self::assertNotNull($send->attr('data-reload-trigger'));
    self::assertCount(1, $send->filter('.picto svg'));

    self::assertSame(['preview', 'send-email'], self::extraActions($headband, (string) $id), 'The order of the configuration, before the actions of the admin.');
  }

  /**
   * testTheActionsOfTheRowsOfTheHistory
   *
   * @return void
   */
  public function testTheActionsOfTheRowsOfTheHistory(): void
  {
    $this->template();
    $id = $this->sent(TemplateEmail::create('contact')->vars(['name' => 'Ada', 'email' => 'ada@austral.dev']))->getId();
    $this->login('root');

    $crawler = $this->client->request('GET', self::HISTORY);
    self::assertResponseIsSuccessful();
    $row = $crawler->filter('tbody');

    $show = $row->filter('a[href="'.self::HISTORY.'/'.$id.'/show"]');
    self::assertGreaterThan(0, $show->count());
    $showAction = $show->reduce(static fn (Crawler $link): bool => $link->filter('.picto svg')->count() > 0);
    self::assertCount(1, $showAction, 'The action show with its picto (austral-picto/eye).');
    self::assertNull($showAction->attr('target'));
    self::assertNotNull($showAction->attr('data-reload-trigger'));

    self::assertCount(0, $row->filter('a[href="'.self::HISTORY.'/'.$id.'/preview"]'), 'The preview is shown in the page of an email only.');
    $send = $row->filter('[href="'.self::HISTORY.'/'.$id.'/send-email"], [data-url="'.self::HISTORY.'/'.$id.'/send-email"], [data-confirm-url="'.self::HISTORY.'/'.$id.'/send-email"]');
    self::assertCount(1, $send, 'Sending again: the action of EmailHistoryAdmin.');
    self::assertCount(1, $send->filter('.picto svg'), 'austral-picto/refresh.');
  }

  /**
   * extraActions
   * The extra actions (preview, send-email) of the links of a node, in their order.
   *
   * @param Crawler $node
   * @param string  $id
   *
   * @return list<string>
   */
  private static function extraActions(Crawler $node, string $id): array
  {
    $actions = [];
    foreach ($node->filter('a[href]')->each(static fn (Crawler $link): string => (string) $link->attr('href')) as $href)
    {
      if (preg_match('#/'.preg_quote($id, '#').'/(preview|send-email)$#', $href, $matches) && !\in_array($matches[1], $actions, true))
      {
        $actions[] = $matches[1];
      }
    }

    return $actions;
  }
}
