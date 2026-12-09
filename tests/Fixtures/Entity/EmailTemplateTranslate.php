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

use Austral\EmailBundle\Entity\EmailTemplateTranslate as BaseEmailTemplateTranslate;
use Austral\EmailBundle\Repository\EmailTemplateTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Entity of the tests: the skeleton of the bundle (src/Skeleton/Entity) in the namespace of the tests, checked
 * by SkeletonTest.
 */
#[ORM\Table(name: 'austral_email_template_translate')]
#[ORM\Entity(repositoryClass: EmailTemplateTranslateRepository::class)]
class EmailTemplateTranslate extends BaseEmailTemplateTranslate
{
}
