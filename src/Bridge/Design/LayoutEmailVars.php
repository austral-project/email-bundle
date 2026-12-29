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

namespace Austral\EmailBundle\Bridge\Design;

use Austral\DesignBundle\Email\EmailBrands;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;

/**
 * Austral Layout Email Vars (bridge of design-bundle).
 *
 * The brand of the layouts as variables of the email, read when it is sent: an email of the worker keeps the logo of the site
 * that sent it, and the history shows it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LayoutEmailVars implements EmailVarsProviderInterface
{
  /**
   * LayoutEmailVars constructor
   *
   * @param EmailBrands $brands
   */
  public function __construct(private readonly EmailBrands $brands)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function vars(): array
  {
    $brand = $this->brands->current();

    return [
      EmailRenderer::LAYOUT_VARS_PREFIX.'name' => $brand->name,
      EmailRenderer::LAYOUT_VARS_PREFIX.'logo' => $brand->logo,
      EmailRenderer::LAYOUT_VARS_PREFIX.'logo_alt' => $brand->logoAlt,
      EmailRenderer::LAYOUT_VARS_PREFIX.'url' => $brand->url,
    ];
  }
}
