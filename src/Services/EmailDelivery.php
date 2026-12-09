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

namespace Austral\EmailBundle\Services;

use Austral\Contracts\Entity\EntityInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\Model\EmailAttachmentFile;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailJob;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Austral Email Delivery.
 *
 * Renders an email from its template and sends it with the mailer, now: called by EmailSender (synchronous email)
 * and by EmailSenderMessageHandler (email of the worker). The result is written in the log of the history: "send",
 * or "error" with the message of the exception (its addresses masked when the history is anonymized). Without state.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailDelivery
{
  /**
   * EmailDelivery constructor
   *
   * @param MailerInterface           $mailer
   * @param EmailRenderer             $renderer
   * @param EmailHistoryEntityManager $histories
   * @param EntityManagerInterface    $entityManager reads the entity of an email
   * @param bool                      $anonymize     austral_email.history.anonymize: the addresses of the messages of
   *                                                 the errors are masked (history and logger)
   * @param LoggerInterface|null      $logger
   */
  public function __construct(
    private readonly MailerInterface $mailer,
    private readonly EmailRenderer $renderer,
    private readonly EmailHistoryEntityManager $histories,
    private readonly EntityManagerInterface $entityManager,
    private readonly bool $anonymize = true,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * deliver
   * Renders and sends an email. An error (rendering, address, transport) does not stop the caller: it is logged
   * and written in the history.
   *
   * @param EmailJob $job
   *
   * @return bool true when the email is sent
   */
  public function deliver(EmailJob $job): bool
  {
    $template = $job->template;
    $template->setCurrentLanguage($job->language);
    $status = EmailHistoryInterface::STATUS_SEND;
    $message = null;
    try
    {
      $vars = $job->vars->withVars(EmailRenderer::objectVars($job->object));
      $content = $this->renderer->render($this->renderer->content($template, $vars), $vars, $template->getKeyname());
      $this->mailer->send($this->createEmail($content, $job->attachments));
    }
    catch (\Throwable $exception)
    {
      $status = EmailHistoryInterface::STATUS_ERROR;
      $message = $this->anonymize || $job->history?->getAnonymize() ? EmailRenderer::maskAddresses($exception->getMessage()) : $exception->getMessage();
      $this->logger?->error('The email "{keyname}" is not sent ({class}): {message}', [
        'keyname' => $template->getKeyname(),
        'class' => $exception::class,
        'message' => $message,
      ]);
    }
    if (null !== $job->history)
    {
      try
      {
        $this->histories->log($job->history, $status, $message);
      }
      catch (\Throwable $exception)
      {
        $this->logger?->error('The history of the email "{keyname}" cannot be saved ({class}).', [
          'keyname' => $template->getKeyname(),
          'class' => $exception::class,
        ]);
      }
    }

    return EmailHistoryInterface::STATUS_SEND === $status;
  }

  /**
   * findObject
   * The entity of an email, from its class and its id (history, message of the worker).
   *
   * @param string|null $class
   * @param string|null $id
   *
   * @return EntityInterface<object>|null null when it does not exist (anymore) or is not an Austral entity
   */
  public function findObject(?string $class, ?string $id): ?EntityInterface
  {
    if (null === $class || null === $id || '' === $id || !class_exists($class))
    {
      return null;
    }
    try
    {
      $object = $this->entityManager->find($class, $id);
    }
    catch (\Throwable)
    {
      return null;
    }

    return $object instanceof EntityInterface ? $object : null;
  }

  /**
   * createEmail
   *
   * @param EmailContent              $content     the texts rendered
   * @param list<EmailAttachmentFile> $attachments the files that cannot be read are left out
   *
   * @return Email
   *
   * @throws \RuntimeException when the email has no sender or no recipient
   */
  private function createEmail(EmailContent $content, array $attachments): Email
  {
    if (null === $content->from || '' === trim($content->from))
    {
      throw new \RuntimeException('The email has no sender.');
    }
    if ([] === $content->to)
    {
      throw new \RuntimeException('The email has no recipient.');
    }
    $email = new Email()
      ->from($content->from)
      ->to(...$content->to)
      ->subject($content->subject ?? '')
      ->html($content->html ?? '');
    if ([] !== $content->cc)
    {
      $email->cc(...$content->cc);
    }
    if ([] !== $content->bcc)
    {
      $email->bcc(...$content->bcc);
    }
    if (null !== $content->replyTo && '' !== trim($content->replyTo))
    {
      $email->replyTo($content->replyTo);
    }
    foreach ($attachments as $attachment)
    {
      if (is_file($attachment->getPath()) && is_readable($attachment->getPath()))
      {
        $email->attachFromPath($attachment->getPath(), $attachment->getName(), $attachment->getMimeType());
      }
    }

    return $email;
  }
}
