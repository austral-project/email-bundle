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
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

/**
 * Austral Email Delivery.
 *
 * Renders an email from its template and sends it with the mailer, now: called by EmailSender (synchronous email)
 * and by EmailSenderMessageHandler (email of the worker). The result is written in the log of the history: "send",
 * or "error" with the message of the exception (the values of the secret variables masked, and its addresses when
 * the history is anonymized). Without state.
 *
 * An email with secret variables is given to the transport of the mailer, not to the mailer: the mailer would write
 * its content in a queue when the project routes SendEmailMessage of symfony/mailer to a transport of Messenger. The
 * transport dispatches the events of the mailer (MessageEvent, SentMessageEvent, FailedMessageEvent).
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
   * @param TransportInterface|null   $transport     mailer.transports: sends the emails with secret variables, that
   *                                                 are not sent without it
   */
  public function __construct(
    private readonly MailerInterface $mailer,
    private readonly EmailRenderer $renderer,
    private readonly EmailHistoryEntityManager $histories,
    private readonly EntityManagerInterface $entityManager,
    private readonly bool $anonymize = true,
    private readonly ?LoggerInterface $logger = null,
    private readonly ?TransportInterface $transport = null,
  ) {
  }

  /**
   * deliver
   * Renders and sends an email. An error (rendering, address, transport) does not stop the caller: it is logged
   * and written in the history. With $retry (worker), a failure of the transport is thrown then, to be tried again.
   *
   * @param EmailJob $job
   * @param bool     $retry throws a failure of the transport that another try can solve (isTemporary())
   *
   * @return bool true when the email is sent
   *
   * @throws TransportException with $retry, when the transport fails: only the message written in the history
   *                            (masked), not the original exception (addresses, exchanges with the server)
   */
  public function deliver(EmailJob $job, bool $retry = false): bool
  {
    $template = $job->template;
    $template->setCurrentLanguage($job->language);
    $status = EmailHistoryInterface::STATUS_SEND;
    $message = null;
    $temporary = false;
    try
    {
      $vars = $job->vars->withVars(EmailRenderer::objectVars($job->object));
      $content = $this->renderer->render($this->renderer->content($template, $vars), $vars, $template->getKeyname());
      $email = $this->createEmail($content, $job->attachments);
      if ([] === $job->vars->secretVars)
      {
        $this->mailer->send($email);
      }
      elseif (null !== $this->transport)
      {
        $this->transport->send($email);
      }
      else
      {
        throw new \LogicException('An email with secret variables needs the transport of the mailer.');
      }
    }
    catch (\Throwable $exception)
    {
      $status = EmailHistoryInterface::STATUS_ERROR;
      $message = EmailRenderer::maskSecrets($exception->getMessage(), $job->vars->secretVars);
      $message = $this->anonymize || $job->history?->getAnonymize() ? EmailRenderer::maskAddresses($message) : $message;
      $temporary = $this->isTemporary($exception);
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

    if ($retry && $temporary)
    {
      throw new TransportException((string) $message);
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
   * isTemporary
   * Another try can send the email: the transport fails (server stopped, connection cut, authentication...). Not the
   * errors of the email itself (template, address, file), nor an email refused by the SMTP server (code 5xx).
   *
   * @param \Throwable $exception
   *
   * @return bool
   */
  private function isTemporary(\Throwable $exception): bool
  {
    return $exception instanceof TransportExceptionInterface
      && !($exception instanceof UnexpectedResponseException && $exception->getCode() >= 500);
  }

  /**
   * createEmail
   *
   * @param EmailContent              $content     the texts rendered
   * @param list<EmailAttachmentFile> $attachments
   *
   * @return Email
   *
   * @throws \RuntimeException when the email has no sender or no recipient, or a file attached cannot be read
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
      if (!is_file($attachment->getPath()) || !is_readable($attachment->getPath()))
      {
        throw new \RuntimeException(\sprintf('The attached file "%s" does not exist or cannot be read.', $attachment->getName()));
      }
      $email->attachFromPath($attachment->getPath(), $attachment->getName(), $attachment->getMimeType());
    }

    return $email;
  }
}
