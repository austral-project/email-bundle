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

namespace Austral\EmailBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\EmailBundle\Services\EmailSender;

/**
 * Austral Configuration Check Listener (austral.admin.configuration_check).
 *
 * The checks of email-bundle on the configuration page of the admin: asynchronous sending and the state of the
 * worker of Messenger, creation of the unknown templates, history and its anonymization, default sender.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigurationCheckListener
{
  public const string CATEGORY = 'email';

  /**
   * ConfigurationCheckListener constructor
   *
   * @param EmailSender                                                                            $sender
   * @param bool                                                                                   $async            austral_email.async
   * @param bool                                                                                   $createNotExist   austral_email.create_not_exist
   * @param bool                                                                                   $historyEnabled   austral_email.history.enabled
   * @param bool                                                                                   $historyAnonymize austral_email.history.anonymize
   * @param array{from?: string|null, to?: string|null, to_cc?: string|null, to_cci?: string|null} $defaults         austral_email.defaults
   */
  public function __construct(
    private readonly EmailSender $sender,
    private readonly bool $async,
    private readonly bool $createNotExist,
    private readonly bool $historyEnabled,
    private readonly bool $historyAnonymize,
    private readonly array $defaults = [],
  ) {
  }

  /**
   * __invoke
   *
   * @param ConfigurationCheckEvent $event
   *
   * @return void
   */
  public function __invoke(ConfigurationCheckEvent $event): void
  {
    $event->add(ConfigurationCheck::check(self::CATEGORY, 'email_async', $this->async, 'email.configuration.async.entitled', 'email.configuration.async.description', ConfigurationCheck::STATUS_INFO));
    if ($this->async)
    {
      if (!$this->sender->isMessengerEnabled())
      {
        $event->add(new ConfigurationCheck(self::CATEGORY, 'email_worker', ConfigurationCheck::STATUS_WARNING, 'email.configuration.worker.entitled', 'email.configuration.worker.no_messenger'));
      }
      else
      {
        $event->add(ConfigurationCheck::check(self::CATEGORY, 'email_worker', $this->sender->isWorkerRunning(), 'email.configuration.worker.entitled', 'email.configuration.worker.description'));
      }
    }
    $event->add(ConfigurationCheck::check(self::CATEGORY, 'email_create_not_exist', $this->createNotExist, 'email.configuration.create_not_exist.entitled', 'email.configuration.create_not_exist.description', ConfigurationCheck::STATUS_INFO));
    $event->add(ConfigurationCheck::check(self::CATEGORY, 'email_history', $this->historyEnabled, 'email.configuration.history.entitled', 'email.configuration.history.description', ConfigurationCheck::STATUS_INFO));
    if ($this->historyEnabled)
    {
      $event->add(ConfigurationCheck::check(self::CATEGORY, 'email_history_anonymize', $this->historyAnonymize, 'email.configuration.anonymize.entitled', 'email.configuration.anonymize.description', ConfigurationCheck::STATUS_INFO));
    }
    $from = $this->defaults['from'] ?? null;
    $hasFrom = \is_string($from) && '' !== $from;
    $event->add(new ConfigurationCheck(
      self::CATEGORY,
      'email_from',
      $hasFrom ? ConfigurationCheck::STATUS_SUCCESS : ConfigurationCheck::STATUS_WARNING,
      'email.configuration.from.entitled',
      'email.configuration.from.description',
      $hasFrom ? $from : null,
    ));
  }
}
