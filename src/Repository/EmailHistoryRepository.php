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

namespace Austral\EmailBundle\Repository;

use Austral\Contracts\Entity\EntityInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Austral Email History Repository.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityRepository<EmailHistoryInterface>
 */
class EmailHistoryRepository extends EntityRepository
{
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
    $history = $this->createQueryBuilder('root')
      ->andWhere('root.emailTemplateKeyname = :emailTemplateKeyname')
      ->andWhere('root.objectClassname = :objectClassname')
      ->andWhere('root.objectId = :objectId')
      ->setParameter('emailTemplateKeyname', $emailTemplate->getKeyname())
      ->setParameter('objectClassname', $object->getEntityName())
      ->setParameter('objectId', $object->getId())
      ->orderBy('root.created', 'DESC')
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();

    return $history instanceof EmailHistoryInterface ? $history : null;
  }
}
