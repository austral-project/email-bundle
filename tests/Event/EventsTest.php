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

namespace Austral\EmailBundle\Tests\Event;

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Event\EmailHistoryEvent;
use Austral\EmailBundle\Event\EmailPreviewVarsEvent;
use Austral\EmailBundle\Event\EmailRenderedEvent;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use PHPUnit\Framework\TestCase;

/**
 * The events of the bundle: their names and what their listeners receive.
 */
final class EventsTest extends TestCase
{
  public function testTheNames(): void
  {
    self::assertSame('austral.email.history_created', EmailHistoryEvent::CREATED);
    self::assertSame('austral.email.history_updated', EmailHistoryEvent::UPDATED);
    self::assertSame('austral.email.preview_vars', EmailPreviewVarsEvent::NAME);
    self::assertSame('austral.email.rendered', EmailRenderedEvent::NAME);
  }

  public function testTheHistoryIsNotifiedWhenItIsCreatedThenAtEachStep(): void
  {
    $kit = new EmailKit();
    $kit->template();
    $events = [];
    foreach ([EmailHistoryEvent::CREATED, EmailHistoryEvent::UPDATED] as $name)
    {
      $kit->dispatcher->addListener($name, static function (EmailHistoryEvent $event, string $eventName) use (&$events, $kit): void {
        $saved = $kit->doctrine->getConnection()->fetchOne('SELECT status FROM austral_email_history WHERE id = ?', [$event->getHistory()->getId()]);
        $events[] = [$eventName, $event->getHistory()->getStatus(), $saved];
      });
    }

    $kit->sender()->send(TemplateEmail::create('contact')->vars(['email' => 'ada@austral.dev']));

    self::assertSame([
      [EmailHistoryEvent::CREATED, EmailHistoryInterface::STATUS_CREATE, EmailHistoryInterface::STATUS_CREATE],
      [EmailHistoryEvent::UPDATED, EmailHistoryInterface::STATUS_SEND, EmailHistoryInterface::STATUS_SEND],
    ], $events, 'Dispatched after the writing.');
  }

  public function testTheExampleValuesOfAPreview(): void
  {
    $template = new EmailTemplate();
    $event = new EmailPreviewVarsEvent($template);

    $event->addVars(['name' => 'Ada', 'city' => 'Nantes'])->addVars(['name' => 'Grace']);
    $event->addHtmlVars(['table' => '<table></table>'])->addHtmlVars(['list' => '<ul></ul>']);

    self::assertSame($template, $event->getTemplate());
    self::assertSame(['name' => 'Grace', 'city' => 'Nantes'], $event->getVars());
    self::assertSame(['table' => '<table></table>', 'list' => '<ul></ul>'], $event->getHtmlVars());
  }

  public function testTheRenderedHtmlCanBeChanged(): void
  {
    $event = new EmailRenderedEvent('<p>A</p>');

    self::assertNull($event->getKeyname());
    self::assertSame([], $event->getVars());
    self::assertFalse($event->isPreview());
    self::assertSame('<p>B</p>', $event->setHtml('<p>B</p>')->getHtml());
  }
}
