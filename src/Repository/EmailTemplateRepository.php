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

use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Austral Email Template Repository.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityRepository<EmailTemplateInterface>
 */
class EmailTemplateRepository extends EntityRepository
{
  /**
   * retrieveByKeyname
   * The template of a key, with its translations.
   *
   * @param string        $keyname
   * @param \Closure|null $closure called with the query builder
   *
   * @return EmailTemplateInterface|null
   */
  public function retrieveByKeyname(string $keyname, ?\Closure $closure = null): ?EmailTemplateInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.keyname = :keyname')
      ->setParameter('keyname', $keyname);
    $queryBuilder = $this->queryBuilderExtends('retrieve-by-key', $queryBuilder);
    if (null !== $closure)
    {
      $closure($queryBuilder);
    }
    $template = $queryBuilder->getQuery()->getOneOrNullResult();

    return $template instanceof EmailTemplateInterface ? $template : null;
  }

  /**
   * isKeynameUsed
   * A template has this key, in the same query as retrieveByKeyname() (queryBuilderExtends()).
   *
   * @param string      $keyname
   * @param string|null $exceptId id of a template left out: the one being edited
   *
   * @return bool
   */
  public function isKeynameUsed(string $keyname, ?string $exceptId = null): bool
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->where('root.keyname = :keyname')
      ->setParameter('keyname', $keyname);
    $queryBuilder = $this->queryBuilderExtends('retrieve-by-key', $queryBuilder);
    if (null !== $exceptId)
    {
      $queryBuilder->andWhere('root.id != :exceptId')->setParameter('exceptId', $exceptId);
    }

    return [] !== $queryBuilder->select('root.id')->setMaxResults(1)->getQuery()->getScalarResult();
  }
}
