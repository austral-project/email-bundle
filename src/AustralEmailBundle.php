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

namespace Austral\EmailBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Email Bundle.
 *
 * Templates of emails edited in the back office (translated), sent by EmailSender, synchronously or with Messenger,
 * and the history of the emails sent. Its resources follow the structure recommended by Symfony, at the root of the
 * package: config/, templates/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralEmailBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/, templates/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
