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

namespace Austral\EmailBundle\EntityManager;

use Austral\Contracts\Entity\EntityInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Event\EmailHistoryEvent;
use Austral\EmailBundle\Repository\EmailHistoryRepository;
use Austral\EntityBundle\EntityManager\EntityManager;

/**
 * Austral Email History Entity Manager.
 *
 * The bundle writes the history with save(), which dispatches EmailHistoryEvent after the save.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class EmailHistoryEntityManager extends EntityManager
{
  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?EmailHistoryRepository
  {
    return $this->repository instanceof EmailHistoryRepository ? $this->repository : null;
  }

  /**
   * create
   *
   * @param array<string, mixed> $values
   *
   * @return EmailHistoryInterface
   *
   * @throws \LogicException when the class of the manager is not a history
   */
  public function create(array $values = []): EmailHistoryInterface
  {
    $history = parent::create($values);
    if (!$history instanceof EmailHistoryInterface)
    {
      throw new \LogicException(\sprintf('The class "%s" does not implement "%s".', $history::class, EmailHistoryInterface::class));
    }

    return $history;
  }

  /**
   * save
   * Saves a history, then dispatches EmailHistoryEvent::CREATED or EmailHistoryEvent::UPDATED.
   *
   * @param EmailHistoryInterface $history
   * @param bool                  $created the history is new
   *
   * @return void
   */
  public function save(EmailHistoryInterface $history, bool $created = false): void
  {
    $this->update($history);
    $this->dispatch(new EmailHistoryEvent($history), $created ? EmailHistoryEvent::CREATED : EmailHistoryEvent::UPDATED);
  }

  /**
   * log
   * Adds a step to the log of a history (its status), saves it and dispatches EmailHistoryEvent::UPDATED.
   *
   * @param EmailHistoryInterface $history
   * @param string                $status  one of the EmailHistoryInterface::STATUS_ constants
   * @param string|null           $message one of the EmailHistoryInterface::MESSAGE_ constants, or the message of an
   *                                       error (masked by the caller when the history is anonymized)
   *
   * @return void
   */
  public function log(EmailHistoryInterface $history, string $status, ?string $message = null): void
  {
    $history->addLog($status, $message);
    $this->save($history);
  }

  /**
   * retrieveHistoryById
   * The history of an id, null when it does not exist or is not a history.
   *
   * @param string        $id
   * @param callable|null $closure called with the query builder (bound to the repository)
   *
   * @return EmailHistoryInterface|null
   */
  public function retrieveHistoryById(string $id, ?callable $closure = null): ?EmailHistoryInterface
  {
    $history = $this->retrieveById($id, $closure);

    return $history instanceof EmailHistoryInterface ? $history : null;
  }

  /**
   * retrieveByEmailTemplateAndObject
   * The last email of a template sent for an entity.
   *
   * @param EmailTemplateInterface  $emailTemplate
   * @param EntityInterface<object> $object
   *
   * @return EmailHistoryInterface|null
   */
  public function retrieveByEmailTemplateAndObject(EmailTemplateInterface $emailTemplate, EntityInterface $object): ?EmailHistoryInterface
  {
    return $this->getRepository()?->retrieveByEmailTemplateAndObject($emailTemplate, $object);
  }
}
