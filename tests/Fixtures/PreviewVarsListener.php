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

use Austral\EmailBundle\Event\EmailPreviewVarsEvent;

/**
 * A listener of the application that gives example values to the preview of a template.
 */
final class PreviewVarsListener
{
  /**
   * __invoke
   *
   * @param EmailPreviewVarsEvent $event
   *
   * @return void
   */
  public function __invoke(EmailPreviewVarsEvent $event): void
  {
    $event->addVars(['name' => 'Ada <example>'])->addHtmlVars(['table' => '<table class="example"></table>']);
  }
}
