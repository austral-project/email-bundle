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

use Austral\Contracts\Entity\EntityInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;

/**
 * Austral Email Job.
 *
 * An email ready to be sent or queued (EmailSender, EmailSenderMessageHandler, EmailDelivery): its template found,
 * its language, its entity, its variables, its files and its history.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class EmailJob
{
  /**
   * EmailJob constructor
   *
   * @param EmailTemplateInterface       $template
   * @param string                       $language
   * @param EntityInterface<object>|null $object         entity of the email
   * @param EmailVars                    $vars
   * @param list<EmailAttachmentFile>    $attachments
   * @param EmailHistoryInterface|null   $history
   * @param bool                         $ignoreDisabled sent even when the template is disabled (back office)
   */
  public function __construct(
    public EmailTemplateInterface $template,
    public string $language,
    public ?EntityInterface $object = null,
    public EmailVars $vars = new EmailVars(),
    public array $attachments = [],
    public ?EmailHistoryInterface $history = null,
    public bool $ignoreDisabled = false,
  ) {
  }
}
