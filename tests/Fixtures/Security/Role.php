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

namespace Austral\EmailBundle\Tests\Fixtures\Security;

use Austral\SecurityBundle\Entity\Role as BaseRole;
use Austral\SecurityBundle\Repository\RoleRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The entity Role of security-bundle in the application of the functional tests.
 */
#[ORM\Table(name: 'austral_security_role')]
#[ORM\Entity(repositoryClass: RoleRepository::class)]
class Role extends BaseRole
{
}
