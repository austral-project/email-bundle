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
   * @param \Closure|null $closure called with the query builder (bound to the repository)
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
      $closure->call($this, $queryBuilder);
    }
    $template = $queryBuilder->getQuery()->getOneOrNullResult();

    return $template instanceof EmailTemplateInterface ? $template : null;
  }
}
