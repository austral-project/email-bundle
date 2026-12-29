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

namespace Austral\EmailBundle\Model;

/**
 * Austral Email Content.
 *
 * The texts of an email: built from a template (the variables still written %name%), or rendered by EmailRenderer
 * (the variables replaced). The HTML of a template of type "template" is rendered by Twig (htmlRendered): its
 * variables are never replaced a second time.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class EmailContent
{
  /**
   * EmailContent constructor
   *
   * @param string|null  $from
   * @param list<string> $to
   * @param list<string> $cc
   * @param list<string> $bcc
   * @param string|null  $replyTo
   * @param string|null  $subject
   * @param string|null  $html
   * @param bool         $htmlRendered the HTML is final (output of Twig): its %name% are left as they are
   * @param string|null  $layout       name of the layout put around the HTML when it is rendered (EmailRenderer::render())
   * @param string|null  $language     language of the layout
   */
  public function __construct(
    public ?string $from = null,
    public array $to = [],
    public array $cc = [],
    public array $bcc = [],
    public ?string $replyTo = null,
    public ?string $subject = null,
    public ?string $html = null,
    public bool $htmlRendered = false,
    public ?string $layout = null,
    public ?string $language = null,
  ) {
  }
}
