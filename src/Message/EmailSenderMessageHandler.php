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

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Model\EmailAttachmentFile;
use Austral\EmailBundle\Model\EmailJob;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailDelivery;
use Psr\Log\LoggerInterface;

/**
 * Austral Email Sender Message Handler.
 *
 * Sends an email of the worker: the template, the entity and the history are read again, then EmailDelivery sends
 * it and writes its log. A template deleted or disabled since the email was queued stops it (a line in the history,
 * the logger when there is no history), unless the email ignores a disabled template (test of the back office,
 * resending). Service tagged messenger.message_handler.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailSenderMessageHandler
{
  /**
   * EmailSenderMessageHandler constructor
   *
   * @param EmailTemplateEntityManager $templates
   * @param EmailHistoryEntityManager  $histories
   * @param EmailDelivery              $delivery
   * @param LoggerInterface|null       $logger
   */
  public function __construct(
    private readonly EmailTemplateEntityManager $templates,
    private readonly EmailHistoryEntityManager $histories,
    private readonly EmailDelivery $delivery,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * __invoke
   *
   * @param EmailSenderMessage $message
   *
   * @return void
   */
  public function __invoke(EmailSenderMessage $message): void
  {
    $history = null !== $message->getEmailHistoryId() ? $this->histories->retrieveHistoryById($message->getEmailHistoryId()) : null;
    $template = $this->templates->retrieveByKeyname($message->getEmailTemplateKeyname());
    if (null === $template)
    {
      $this->stop($message, $history, EmailHistoryInterface::STATUS_ERROR, EmailHistoryInterface::MESSAGE_TEMPLATE_MISSING);

      return;
    }
    if (!$template->getIsEnabled() && !$message->isIgnoreDisabled())
    {
      $this->stop($message, $history, EmailHistoryInterface::STATUS_DISABLED, EmailHistoryInterface::MESSAGE_DISABLED);

      return;
    }

    $attachments = [];
    foreach ($message->getAttachments() as $attachment)
    {
      $attachments[] = EmailAttachmentFile::fromArray($attachment);
    }
    $this->delivery->deliver(new EmailJob(
      $template,
      $message->getLanguage(),
      $this->delivery->findObject($message->getObjectClassname(), $message->getObjectId()),
      new EmailVars($message->getVars(), $message->getHtmlVars()),
      $attachments,
      $history,
      $message->isIgnoreDisabled(),
    ));
  }

  /**
   * stop
   * The email is not sent: the reason is written in the history, else in the logger.
   *
   * @param EmailSenderMessage         $message
   * @param EmailHistoryInterface|null $history
   * @param string                     $status  one of the EmailHistoryInterface::STATUS_ constants
   * @param string                     $reason  one of the EmailHistoryInterface::MESSAGE_ constants
   *
   * @return void
   */
  private function stop(EmailSenderMessage $message, ?EmailHistoryInterface $history, string $status, string $reason): void
  {
    if (null !== $history)
    {
      $this->histories->log($history, $status, $reason);

      return;
    }
    $this->logger?->warning('The queued email "{keyname}" is lost: {reason}', [
      'keyname' => $message->getEmailTemplateKeyname(),
      'reason' => $reason,
    ]);
  }
}
