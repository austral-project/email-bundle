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

namespace Austral\EmailBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Email Rendered Event.
 *
 * Dispatched by EmailRenderer when the HTML content of an email is rendered (its variables replaced), for an email
 * sent and for a preview of the back office: a listener changes the HTML, e.g. to turn the links into absolute URLs.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailRenderedEvent extends Event
{
  public const string NAME = 'austral.email.rendered';

  /**
   * EmailRenderedEvent constructor
   *
   * @param string               $html
   * @param string|null          $keyname key of the template
   * @param array<string, mixed> $vars    variables of the email, by name
   * @param bool                 $preview a preview of the back office, not an email sent
   */
  public function __construct(
    private string $html,
    private readonly ?string $keyname = null,
    private readonly array $vars = [],
    private readonly bool $preview = false,
  ) {
  }

  /**
   * getHtml
   *
   * @return string
   */
  public function getHtml(): string
  {
    return $this->html;
  }

  /**
   * setHtml
   *
   * @param string $html
   *
   * @return $this
   */
  public function setHtml(string $html): self
  {
    $this->html = $html;

    return $this;
  }

  /**
   * getKeyname
   *
   * @return string|null
   */
  public function getKeyname(): ?string
  {
    return $this->keyname;
  }

  /**
   * getVars
   *
   * @return array<string, mixed>
   */
  public function getVars(): array
  {
    return $this->vars;
  }

  /**
   * isPreview
   *
   * @return bool
   */
  public function isPreview(): bool
  {
    return $this->preview;
  }
}
