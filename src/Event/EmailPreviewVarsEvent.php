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

use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Email Preview Vars Event.
 *
 * Dispatched before the preview of a template in the back office: a listener of the project adds example values
 * of its variables (vars, escaped in the HTML) and of its HTML variables (htmlVars, never escaped: HTML written by
 * the project). The variables without value stay shown as %name%.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailPreviewVarsEvent extends Event
{
  public const string NAME = 'austral.email.preview_vars';

  /**
   * @var array<string, mixed>
   */
  private array $vars = [];

  /**
   * @var array<string, mixed>
   */
  private array $htmlVars = [];

  /**
   * EmailPreviewVarsEvent constructor
   *
   * @param EmailTemplateInterface $template
   */
  public function __construct(private readonly EmailTemplateInterface $template)
  {
  }

  /**
   * getTemplate
   *
   * @return EmailTemplateInterface
   */
  public function getTemplate(): EmailTemplateInterface
  {
    return $this->template;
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
   * addVars
   *
   * @param array<string, mixed> $vars by name, added to the variables already set
   *
   * @return $this
   */
  public function addVars(array $vars): self
  {
    $this->vars = array_replace($this->vars, $vars);

    return $this;
  }

  /**
   * getHtmlVars
   *
   * @return array<string, mixed>
   */
  public function getHtmlVars(): array
  {
    return $this->htmlVars;
  }

  /**
   * addHtmlVars
   *
   * @param array<string, mixed> $htmlVars by name, HTML never escaped, added to the HTML variables already set
   *
   * @return $this
   */
  public function addHtmlVars(array $htmlVars): self
  {
    $this->htmlVars = array_replace($this->htmlVars, $htmlVars);

    return $this;
  }
}
