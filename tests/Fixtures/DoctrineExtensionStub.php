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

namespace Austral\EmailBundle\Tests\Fixtures;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * The extension "doctrine" of DoctrineBundle, for the prepend() of the extension of the bundle.
 */
final class DoctrineExtensionStub extends Extension
{
  /**
   * {@inheritDoc}
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getAlias(): string
  {
    return 'doctrine';
  }
}
