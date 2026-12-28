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

namespace Austral\EmailBundle\Vars;

/**
 * Austral Email Vars Provider Interface.
 *
 * Variables given to every email, as austral_email.defaults.vars, but read when the email is sent (the current domain
 * with domain-bundle: %domain.email_from%, %domain.contact_email%...): an asynchronous email keeps the values of the
 * request that sent it. The variables given to the email win. Tagged austral_email.vars_provider (automatic for the
 * classes of the application implementing this interface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface EmailVarsProviderInterface
{
  /**
   * Tag of the providers.
   */
  public const string TAG = 'austral_email.vars_provider';

  /**
   * vars
   *
   * @return array<string, mixed> Value by name of variable (letters, digits, "_", "." and "-")
   */
  public function vars(): array;
}
