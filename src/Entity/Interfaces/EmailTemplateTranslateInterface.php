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

use Austral\Contracts\Translate\TranslateChildInterface;

/**
 * Austral Email Template Translate Interface.
 *
 * The texts of a template in one language: subject, content (or path of a Twig template) and addresses. Each text
 * can hold variables, written %name%. The addresses are lists of strings.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends TranslateChildInterface<object>
 */
interface EmailTemplateTranslateInterface extends TranslateChildInterface
{
  /**
   * getHasTemplate
   *
   * @return bool
   */
  public function getHasTemplate(): bool;

  /**
   * setHasTemplate
   *
   * @param bool $hasTemplate
   *
   * @return $this
   */
  public function setHasTemplate(bool $hasTemplate): static;

  /**
   * getTemplatePath
   *
   * @return string|null Twig template of the content (type "template")
   */
  public function getTemplatePath(): ?string;

  /**
   * setTemplatePath
   *
   * @param string|null $templatePath
   *
   * @return $this
   */
  public function setTemplatePath(?string $templatePath): static;

  /**
   * getEntitledEmail
   *
   * @return string|null subject of the email
   */
  public function getEntitledEmail(): ?string;

  /**
   * setEntitledEmail
   *
   * @param string|null $entitledEmail
   *
   * @return $this
   */
  public function setEntitledEmail(?string $entitledEmail): static;

  /**
   * getContentEmail
   *
   * @return string|null HTML content of the email (type "wysiwyg")
   */
  public function getContentEmail(): ?string;

  /**
   * setContentEmail
   *
   * @param string|null $contentEmail
   *
   * @return $this
   */
  public function setContentEmail(?string $contentEmail): static;

  /**
   * getEmailFrom
   *
   * @return string|null
   */
  public function getEmailFrom(): ?string;

  /**
   * setEmailFrom
   *
   * @param string|null $emailFrom
   *
   * @return $this
   */
  public function setEmailFrom(?string $emailFrom): static;

  /**
   * getEmailsTo
   *
   * @return list<string>
   */
  public function getEmailsTo(): array;

  /**
   * setEmailsTo
   *
   * @param array<array-key, mixed> $emailsTo the addresses; the values that are not a string or are empty are left out
   *
   * @return $this
   */
  public function setEmailsTo(array $emailsTo): static;

  /**
   * getEmailsToCc
   *
   * @return list<string>
   */
  public function getEmailsToCc(): array;

  /**
   * setEmailsToCc
   *
   * @param array<array-key, mixed> $emailsToCc the addresses; the values that are not a string or are empty are left out
   *
   * @return $this
   */
  public function setEmailsToCc(array $emailsToCc): static;

  /**
   * getEmailsToCci
   *
   * @return list<string>
   */
  public function getEmailsToCci(): array;

  /**
   * setEmailsToCci
   *
   * @param array<array-key, mixed> $emailsToCci the addresses; the values that are not a string or are empty are left out
   *
   * @return $this
   */
  public function setEmailsToCci(array $emailsToCci): static;

  /**
   * getEmailReplyTo
   *
   * @return string|null
   */
  public function getEmailReplyTo(): ?string;

  /**
   * setEmailReplyTo
   *
   * @param string|null $emailReplyTo
   *
   * @return $this
   */
  public function setEmailReplyTo(?string $emailReplyTo): static;
}
