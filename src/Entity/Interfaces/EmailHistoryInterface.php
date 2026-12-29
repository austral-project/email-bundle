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

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Email History Interface.
 *
 * An email sent: the texts of its template (with their variables), the variables given, the entity of the email
 * (class and id) and the log of its steps (created, sent, error).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface EmailHistoryInterface extends EntityInterface
{
  /**
   * The email is created, before it is sent or queued.
   */
  public const string STATUS_CREATE = 'create';

  /**
   * The email is sent.
   */
  public const string STATUS_SEND = 'send';

  /**
   * The email cannot be sent (rendering, address, transport...).
   */
  public const string STATUS_ERROR = 'error';

  /**
   * Not sent: the template is disabled.
   */
  public const string STATUS_DISABLED = 'disabled';

  /**
   * Message of the log when the template is disabled.
   */
  public const string MESSAGE_DISABLED = 'Not sent: the email template is disabled.';

  /**
   * Message of the log when the template does not exist (anymore).
   */
  public const string MESSAGE_TEMPLATE_MISSING = 'Not sent: the email template does not exist.';

  /**
   * Key of the HTML variables in the JSON column "vars" (a name of variable never has "@").
   */
  public const string HTML_VARS_KEY = '@html';

  /**
   * Key of the names of the secret variables (their values are never kept) in the JSON column "vars".
   */
  public const string SECRET_VARS_KEY = '@secret';

  /**
   * Key of the flag "the HTML content is final (output of Twig)" in the JSON column "vars".
   */
  public const string HTML_RENDERED_KEY = '@rendered';

  /**
   * Key of the language of the email in the JSON column "vars".
   */
  public const string LANGUAGE_KEY = '@language';

  /**
   * Key of the layout of the email in the JSON column "vars".
   */
  public const string LAYOUT_KEY = '@layout';

  /**
   * getEmailTemplateKeyname
   *
   * @return string|null
   */
  public function getEmailTemplateKeyname(): ?string;

  /**
   * setEmailTemplateKeyname
   *
   * @param string|null $emailTemplateKeyname
   *
   * @return $this
   */
  public function setEmailTemplateKeyname(?string $emailTemplateKeyname): static;

  /**
   * getObjectClassname
   *
   * @return string|null class of the entity of the email
   */
  public function getObjectClassname(): ?string;

  /**
   * setObjectClassname
   *
   * @param string|null $objectClassname
   *
   * @return $this
   */
  public function setObjectClassname(?string $objectClassname): static;

  /**
   * getObjectId
   *
   * @return string|null id of the entity of the email
   */
  public function getObjectId(): ?string;

  /**
   * setObjectId
   *
   * @param string|null $objectId
   *
   * @return $this
   */
  public function setObjectId(?string $objectId): static;

  /**
   * getStatus
   *
   * @return string|null one of the STATUS_ constants, the status of the last step
   */
  public function getStatus(): ?string;

  /**
   * setStatus
   *
   * @param string|null $status
   *
   * @return $this
   */
  public function setStatus(?string $status): static;

  /**
   * getAnonymize
   *
   * @return bool the addresses are masked in the back office
   */
  public function getAnonymize(): bool;

  /**
   * setAnonymize
   *
   * @param bool $anonymize
   *
   * @return $this
   */
  public function setAnonymize(bool $anonymize): static;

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

  /**
   * getEntitledEmail
   *
   * @return string|null subject of the email, with its variables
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
   * @return string|null HTML content of the email, with its variables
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
   * getLogs
   * The steps of the email, the oldest first.
   *
   * @return list<array{date: string, status: string, message: string|null}> date in ISO 8601
   */
  public function getLogs(): array;

  /**
   * addLog
   * Adds a step and sets the status of the email.
   *
   * @param string                  $status  one of the STATUS_ constants
   * @param string|null             $message
   * @param \DateTimeInterface|null $date    now by default
   *
   * @return $this
   */
  public function addLog(string $status, ?string $message = null, ?\DateTimeInterface $date = null): static;

  /**
   * getVars
   *
   * @return array<string, mixed> the variables given when the email was sent, by name
   */
  public function getVars(): array;

  /**
   * setVars
   *
   * @param array<string, mixed> $vars
   *
   * @return $this
   */
  public function setVars(array $vars): static;

  /**
   * getHtmlVars
   *
   * @return array<string, mixed> the HTML variables given when the email was sent (TemplateEmail::htmlVars()), by name
   */
  public function getHtmlVars(): array;

  /**
   * setHtmlVars
   *
   * @param array<string, mixed> $htmlVars
   *
   * @return $this
   */
  public function setHtmlVars(array $htmlVars): static;

  /**
   * getSecretVarNames
   *
   * @return list<string> the names of the secret variables of the email (their values are never kept)
   */
  public function getSecretVarNames(): array;

  /**
   * setSecretVarNames
   *
   * @param list<string> $names
   *
   * @return $this
   */
  public function setSecretVarNames(array $names): static;

  /**
   * isHtmlRendered
   *
   * @return bool the HTML content kept is final (output of Twig): its %name% are not replaced
   */
  public function isHtmlRendered(): bool;

  /**
   * setHtmlRendered
   *
   * @param bool $htmlRendered
   *
   * @return $this
   */
  public function setHtmlRendered(bool $htmlRendered): static;

  /**
   * getLayout
   *
   * @return string|null the layout of the email when it was sent, to show it again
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
   * getLanguage
   *
   * @return string|null the language of the email, null when it is not kept (anonymized, or an old history)
   */
  public function getLanguage(): ?string;

  /**
   * setLanguage
   *
   * @param string|null $language
   *
   * @return $this
   */
  public function setLanguage(?string $language): static;

  /**
   * getSentCount
   *
   * @return int the number of steps STATUS_SEND: more than one when the email was sent again
   */
  public function getSentCount(): int;
}
