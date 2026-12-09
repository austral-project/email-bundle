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

namespace Austral\EmailBundle\Tests\Fixtures\Entity;

use Austral\EmailBundle\Entity\EmailHistory as BaseEmailHistory;
use Austral\EmailBundle\Repository\EmailHistoryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Entity of the tests: the skeleton of the bundle (src/Skeleton/Entity) in the namespace of the tests, checked
 * by SkeletonTest.
 */
#[ORM\Table(name: 'austral_email_history')]
#[ORM\Entity(repositoryClass: EmailHistoryRepository::class)]
class EmailHistory extends BaseEmailHistory
{
}
