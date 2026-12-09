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

use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Austral Email Template Translate Repository.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityRepository<EmailTemplateTranslateInterface>
 */
class EmailTemplateTranslateRepository extends EntityRepository
{
}
