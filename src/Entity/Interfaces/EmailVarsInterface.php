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

namespace Austral\EmailBundle\Entity\Interfaces;

/**
 * Austral Email Vars Interface.
 *
 * An entity given to an email (TemplateEmail::object()) brings variables only through this interface: the values
 * of getEmailVars() are the variables "object.*" of the email (a nested array is flattened with dots). Without it,
 * the entity brings no variable.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface EmailVarsInterface
{
  /**
   * getEmailVars
   * The values given to the emails of the entity, by name.
   *
   * @return array<array-key, mixed>
   */
  public function getEmailVars(): array;
}
