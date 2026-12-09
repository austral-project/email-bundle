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

namespace Austral\EmailBundle\Event;

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Email History Event.
 *
 * Notification dispatched after an email of the history is saved by the bundle: CREATED when the email is
 * created (before it is sent or queued), UPDATED when a step is added to its log (sent, error, not sent).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailHistoryEvent extends Event
{
  public const string CREATED = 'austral.email.history_created';

  public const string UPDATED = 'austral.email.history_updated';

  /**
   * EmailHistoryEvent constructor
   *
   * @param EmailHistoryInterface $history
   */
  public function __construct(private readonly EmailHistoryInterface $history)
  {
  }

  /**
   * getHistory
   *
   * @return EmailHistoryInterface
   */
  public function getHistory(): EmailHistoryInterface
  {
    return $this->history;
  }
}
