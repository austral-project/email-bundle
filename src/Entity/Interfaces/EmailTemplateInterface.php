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

use Austral\Contracts\Translate\TranslateMasterInterface;

/**
 * Austral Email Template Interface.
 *
 * A template of email, found by its key when an email is sent. Its content, its subject and its addresses are in
 * its translations (EmailTemplateTranslateInterface), one by language.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends TranslateMasterInterface<object>
 */
interface EmailTemplateInterface extends TranslateMasterInterface
{
  /**
   * The content is a Twig template of the application (templatePath of the translation).
   */
  public const string TYPE_TEMPLATE = 'template';

  /**
   * The content is written in the back office (contentEmail of the translation).
   */
  public const string TYPE_WYSIWYG = 'wysiwyg';

  /**
   * getName
   *
   * @return string|null
   */
  public function getName(): ?string;

  /**
   * setName
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): static;

  /**
   * getKeyname
   *
   * @return string|null
   */
  public function getKeyname(): ?string;

  /**
   * setKeyname
   * The value is turned into a key.
   *
   * @param string|null $keyname
   *
   * @return $this
   */
  public function setKeyname(?string $keyname): static;

  /**
   * getIsEnabled
   *
   * @return bool
   */
  public function getIsEnabled(): bool;

  /**
   * setIsEnabled
   *
   * @param bool $isEnabled
   *
   * @return $this
   */
  public function setIsEnabled(bool $isEnabled): static;

  /**
   * getLayout
   *
   * @return string|null name of the layout around the content written in the back office (austral_design.email.layouts of
   *                     design-bundle); null: no layout
   */
  public function getLayout(): ?string;

  /**
   * setLayout
   *
   * @param string|null $layout
   *
   * @return $this
   */
  public function setLayout(?string $layout): static;

  /**
   * getType
   *
   * @return string|null one of the TYPE_ constants
   */
  public function getType(): ?string;

  /**
   * setType
   *
   * @param string|null $type one of the TYPE_ constants
   *
   * @return $this
   */
  public function setType(?string $type): static;

  /**
   * getVars
   * Names of the variables known by the template (given when it is sent or found in its texts).
   *
   * @return list<string>
   */
  public function getVars(): array;

  /**
   * setVars
   *
   * @param list<string> $vars
   *
   * @return $this
   */
  public function setVars(array $vars): static;

  /**
   * addVar
   * Adds the name of a variable, once.
   *
   * @param string $var
   *
   * @return $this
   */
  public function addVar(string $var): static;
}
