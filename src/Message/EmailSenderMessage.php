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

namespace Austral\EmailBundle\Message;

/**
 * Austral Email Sender Message.
 *
 * An email sent by a worker (Messenger): only scalar values and arrays, the entities are read again by
 * EmailSenderMessageHandler. The variables are strings; the secret variables are never in a message (an email with
 * secret variables is sent at once). Routed by the application (the recipe routes it to the transport "async").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class EmailSenderMessage
{
  /**
   * EmailSenderMessage constructor
   *
   * @param string                                                         $emailTemplateKeyname
   * @param string                                                         $language
   * @param string|null                                                    $objectClassname      class of the entity of the email
   * @param string|null                                                    $objectId             id of the entity of the email
   * @param array<string, string>                                          $vars
   * @param list<array{path: string, name: string, mimeType: string|null}> $attachments          see EmailAttachmentFile::toArray()
   * @param string|null                                                    $emailHistoryId
   * @param array<string, string>                                          $htmlVars             HTML variables, never escaped
   * @param bool                                                           $ignoreDisabled       sent even if the template is disabled (test of the back office, resending)
   * @param int                                                            $sentCount            times the email of the history was already sent when it is queued (EmailHistoryInterface::getSentCount())
   */
  public function __construct(
    private string $emailTemplateKeyname,
    private string $language,
    private ?string $objectClassname = null,
    private ?string $objectId = null,
    private array $vars = [],
    private array $attachments = [],
    private ?string $emailHistoryId = null,
    private array $htmlVars = [],
    private bool $ignoreDisabled = false,
    private int $sentCount = 0,
  ) {
  }

  /**
   * getEmailTemplateKeyname
   *
   * @return string
   */
  public function getEmailTemplateKeyname(): string
  {
    return $this->emailTemplateKeyname;
  }

  /**
   * getLanguage
   *
   * @return string
   */
  public function getLanguage(): string
  {
    return $this->language;
  }

  /**
   * getObjectClassname
   *
   * @return string|null
   */
  public function getObjectClassname(): ?string
  {
    return $this->objectClassname;
  }

  /**
   * getObjectId
   *
   * @return string|null
   */
  public function getObjectId(): ?string
  {
    return $this->objectId;
  }

  /**
   * getVars
   *
   * @return array<string, string>
   */
  public function getVars(): array
  {
    return $this->vars;
  }

  /**
   * getAttachments
   *
   * @return list<array{path: string, name: string, mimeType: string|null}>
   */
  public function getAttachments(): array
  {
    return $this->attachments;
  }

  /**
   * getEmailHistoryId
   *
   * @return string|null
   */
  public function getEmailHistoryId(): ?string
  {
    return $this->emailHistoryId;
  }

  /**
   * getHtmlVars
   *
   * @return array<string, string>
   */
  public function getHtmlVars(): array
  {
    return $this->htmlVars;
  }

  /**
   * isIgnoreDisabled
   *
   * @return bool
   */
  public function isIgnoreDisabled(): bool
  {
    return $this->ignoreDisabled;
  }

  /**
   * getSentCount
   *
   * @return int
   */
  public function getSentCount(): int
  {
    return $this->sentCount;
  }
}
