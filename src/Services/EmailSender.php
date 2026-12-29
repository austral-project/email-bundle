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
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Message\EmailSenderMessage;
use Austral\EmailBundle\Model\EmailAttachmentFile;
use Austral\EmailBundle\Model\EmailJob;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\ToolsBundle\AustralTools;
use Austral\ToolsBundle\Services\ServicesStatusChecker;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Austral Email Sender.
 *
 * Sends an email with a template (public service austral.email.sender):
 *
 *   $sender->send(TemplateEmail::create('contact')->vars(['name' => $name]));
 *
 * - the template is found by its key, turned into a key as the keys of the templates (AustralTools::generatorKey());
 *   when it does not exist and create_not_exist is true, it is created disabled with the defaults (only when
 *   austral_email.defaults.from is set), to be read and enabled in the back office;
 * - a disabled template is not sent (a line "disabled" in the history), unless $ignoreDisabled (back office);
 * - the email is kept in the history (history.enabled): with history.anonymize, without its variables nor its
 *   rendered content, its errors masked;
 * - it is sent with Messenger (EmailSenderMessage) when it is asynchronous (argument $async, else
 *   austral_email.async), a bus exists, a worker "messenger:consume" runs (ServicesStatusChecker of tools-bundle)
 *   and it has no secret variable; else now, and also when the message cannot be dispatched. A message handled at
 *   once by the bus (not routed) whose email fails is not sent a second time.
 * send() never throws: an error is logged and send() returns false. Without state.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailSender
{
  /**
   * Command of the worker of Messenger, as ServicesStatusChecker knows it.
   */
  public const string WORKER_COMMAND = 'messenger:consume';

  /**
   * EmailSender constructor
   *
   * @param EmailTemplateEntityManager                                                             $templates
   * @param EmailHistoryEntityManager                                                              $histories
   * @param EmailDelivery                                                                          $delivery
   * @param EmailRenderer                                                                          $renderer
   * @param ServicesStatusChecker                                                                  $statusChecker
   * @param RequestStack                                                                           $requestStack
   * @param string                                                                                 $defaultLanguage  kernel.default_locale
   * @param bool                                                                                   $async            austral_email.async
   * @param bool                                                                                   $createNotExist   austral_email.create_not_exist
   * @param bool                                                                                   $historyEnabled   austral_email.history.enabled
   * @param bool                                                                                   $historyAnonymize austral_email.history.anonymize
   * @param array{from?: string|null, to?: string|null, to_cc?: string|null, to_cci?: string|null} $defaults         austral_email.defaults
   * @param MessageBusInterface|null                                                               $bus              null without symfony/messenger
   * @param LoggerInterface|null                                                                   $logger
   */
  public function __construct(
    private readonly EmailTemplateEntityManager $templates,
    private readonly EmailHistoryEntityManager $histories,
    private readonly EmailDelivery $delivery,
    private readonly EmailRenderer $renderer,
    private readonly ServicesStatusChecker $statusChecker,
    private readonly RequestStack $requestStack,
    private readonly string $defaultLanguage,
    private readonly bool $async = true,
    private readonly bool $createNotExist = true,
    private readonly bool $historyEnabled = true,
    private readonly bool $historyAnonymize = true,
    private readonly array $defaults = [],
    private readonly ?MessageBusInterface $bus = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * send
   *
   * @param TemplateEmail $email
   * @param bool|null     $async          null: austral_email.async
   * @param bool          $ignoreDisabled a send of the back office (test): a disabled template is sent too and the
   *                                      variables given are not added to the variables of the template
   *
   * @return bool true when the email is sent or queued; false when its template does not exist, is disabled or the
   *              email cannot be sent (the error is logged, and written in the history when it exists)
   */
  public function send(TemplateEmail $email, ?bool $async = null, bool $ignoreDisabled = false): bool
  {
    $keyname = AustralTools::generatorKey($email->getKeyname());
    try
    {
      $language = $this->language($email->getLanguage());
      $template = $this->template($keyname, $language);
      if (null === $template)
      {
        return false;
      }
      $object = $email->getObject();
      // The variables of the providers are read now: an asynchronous email keeps those of the request that sends it
      $vars = $email->getEmailVars()->withVars($this->renderer->providedVars());
      if (!$ignoreDisabled)
      {
        $this->rememberVars($template, $vars, $object);
      }
      $history = $this->historyEnabled ? $this->createHistory($template, $language, $object, $vars) : null;
      if (!$template->getIsEnabled() && !$ignoreDisabled)
      {
        if (null !== $history)
        {
          $this->histories->log($history, EmailHistoryInterface::STATUS_DISABLED, EmailHistoryInterface::MESSAGE_DISABLED);
        }
        $this->logger?->info('The email template "{keyname}" is disabled: the email is not sent.', ['keyname' => $keyname]);

        return false;
      }

      return $this->dispatch(new EmailJob($template, $language, $object, $vars, $email->getAttachments(), $history, $ignoreDisabled), $async);
    }
    catch (\Throwable $exception)
    {
      $message = EmailRenderer::maskSecrets($exception->getMessage(), $email->getSecretVars());
      $this->logger?->error('The email "{keyname}" is not sent ({class}): {message}', [
        'keyname' => $keyname,
        'class' => $exception::class,
        'message' => $this->historyAnonymize ? EmailRenderer::maskAddresses($message) : $message,
      ]);

      return false;
    }
  }

  /**
   * canResend
   * An email of the history can be sent again when it is not anonymized (its variables are kept) and had no secret
   * variable (their values are never kept).
   *
   * @param EmailHistoryInterface $history
   *
   * @return bool
   */
  public function canResend(EmailHistoryInterface $history): bool
  {
    return !$history->getAnonymize() && [] === $history->getSecretVarNames() && null !== $history->getEmailTemplateKeyname();
  }

  /**
   * resend
   * Sends again an email of the history (canResend()), with its template as it is now (even disabled), its
   * language, its variables, its HTML variables and its entity; the result is added to the log of the same history. The files
   * attached are not kept by the history: they are not sent again.
   *
   * @param EmailHistoryInterface $history
   * @param string|null           $language null: the language of the email, else (not kept: an old history) the
   *                                        language of the current request
   * @param bool|null             $async    null: austral_email.async
   *
   * @return bool true when the email is sent or queued; false when it cannot be sent again
   */
  public function resend(EmailHistoryInterface $history, ?string $language = null, ?bool $async = null): bool
  {
    if (!$this->canResend($history))
    {
      return false;
    }
    try
    {
      $template = $this->templates->retrieveByKeyname((string) $history->getEmailTemplateKeyname());
      if (null === $template)
      {
        $this->histories->log($history, EmailHistoryInterface::STATUS_ERROR, EmailHistoryInterface::MESSAGE_TEMPLATE_MISSING);

        return false;
      }
      $language = $this->language($language ?? $history->getLanguage());
      $template->setCurrentLanguage($language);
      $object = $this->delivery->findObject($history->getObjectClassname(), $history->getObjectId());

      return $this->dispatch(new EmailJob($template, $language, $object, new EmailVars($history->getVars(), $history->getHtmlVars()), [], $history, true), $async);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The email "{keyname}" is not sent again ({class}).', [
        'keyname' => $history->getEmailTemplateKeyname(),
        'class' => $exception::class,
      ]);

      return false;
    }
  }

  /**
   * isMessengerEnabled
   * A Messenger bus is given: the asynchronous emails can be queued.
   *
   * @return bool
   */
  public function isMessengerEnabled(): bool
  {
    return null !== $this->bus;
  }

  /**
   * isWorkerRunning
   * A worker "messenger:consume" runs, as seen by its heartbeat (ServicesStatusChecker of tools-bundle).
   *
   * @return bool
   */
  public function isWorkerRunning(): bool
  {
    try
    {
      return $this->statusChecker->getServiceIsRunByCommand(self::WORKER_COMMAND);
    }
    catch (\Throwable)
    {
      return false;
    }
  }

  /**
   * language
   *
   * @param string|null $language
   *
   * @return string the language given, else the language of the current request, else the default language
   */
  private function language(?string $language): string
  {
    return $language ?? $this->requestStack->getCurrentRequest()?->getLocale() ?? $this->defaultLanguage;
  }

  /**
   * template
   * The template of a key in a language, created when it does not exist and create_not_exist is true.
   *
   * @param string $keyname  the key, already turned into a key
   * @param string $language
   *
   * @return EmailTemplateInterface|null
   */
  private function template(string $keyname, string $language): ?EmailTemplateInterface
  {
    $template = $this->templates->retrieveByKeyname($keyname);
    if (null !== $template)
    {
      $template->setCurrentLanguage($language);

      return $template;
    }
    if (!$this->createNotExist)
    {
      $this->logger?->warning('The email template "{keyname}" does not exist: the email is not sent.', ['keyname' => $keyname]);

      return null;
    }
    if (null === $this->defaultAddress('from'))
    {
      $this->logger?->warning('The email template "{keyname}" does not exist and is not created without "austral_email.defaults.from": the email is not sent.', ['keyname' => $keyname]);

      return null;
    }

    return $this->createTemplate($keyname, $language);
  }

  /**
   * createTemplate
   * A template with the defaults of the configuration, disabled (it is read and enabled in the back office):
   * subject = key, sender and recipients of austral_email.defaults.
   *
   * @param string $keyname
   * @param string $language
   *
   * @return EmailTemplateInterface
   */
  private function createTemplate(string $keyname, string $language): EmailTemplateInterface
  {
    $template = $this->templates->createByLanguage($language);
    $template->setName($keyname)->setKeyname($keyname)->setIsEnabled(false);
    $translate = $template->getTranslateCurrent();
    if ($translate instanceof EmailTemplateTranslateInterface)
    {
      $translate->setEntitledEmail($keyname)
        ->setEmailFrom($this->defaultAddress('from'))
        ->setEmailsTo([$this->defaultAddress('to')])
        ->setEmailsToCc([$this->defaultAddress('to_cc')])
        ->setEmailsToCci([$this->defaultAddress('to_cci')]);
    }
    $this->templates->update($template);

    return $template;
  }

  /**
   * defaultAddress
   *
   * @param string $key from, to, to_cc or to_cci
   *
   * @return string|null an address, or the name of a variable written %name%; null when it is not set
   */
  private function defaultAddress(string $key): ?string
  {
    $value = $this->defaults[$key] ?? null;
    if (!\is_string($value) || '' === trim($value))
    {
      return null;
    }

    return str_contains($value, '@') || str_starts_with($value, '%') ? $value : "%{$value}%";
  }

  /**
   * rememberVars
   * The names of the variables given (except the default ones) and of the variables of the entity are added to
   * the variables known by the template, shown in the back office; only the names that can be written %name%. The
   * template is saved only when its variables change.
   *
   * @param EmailTemplateInterface       $template
   * @param EmailVars                    $vars
   * @param EntityInterface<object>|null $object
   *
   * @return void
   */
  private function rememberVars(EmailTemplateInterface $template, EmailVars $vars, ?EntityInterface $object): void
  {
    $known = $template->getVars();
    $given = array_diff_key(array_merge($vars->vars, $vars->htmlVars, $vars->secretVars), $this->renderer->getDefaultVars());
    foreach (array_merge(array_keys(EmailRenderer::objectVars($object)), array_keys($given)) as $name)
    {
      if (EmailRenderer::isVarName((string) $name))
      {
        $template->addVar((string) $name);
      }
    }
    if ($template->getVars() !== $known)
    {
      $this->templates->update($template);
    }
  }

  /**
   * createHistory
   * The history of the email, saved before the email is sent or queued (the worker reads it), then
   * EmailHistoryEvent::CREATED. Never the values of the secret variables (only their names). Anonymized: no
   * variable, the texts of the template with their %variables% (no content for a Twig template).
   *
   * @param EmailTemplateInterface       $template
   * @param string                       $language kept to send the email again, not when it is anonymized
   * @param EntityInterface<object>|null $object
   * @param EmailVars                    $vars
   *
   * @return EmailHistoryInterface
   */
  private function createHistory(EmailTemplateInterface $template, string $language, ?EntityInterface $object, EmailVars $vars): EmailHistoryInterface
  {
    $history = $this->histories->create();
    $history->setEmailTemplateKeyname($template->getKeyname())
      ->setObjectClassname($object?->getEntityName())
      ->setObjectId($object?->getId())
      ->setAnonymize($this->historyAnonymize)
      ->setEmailFrom('');
    if (!$this->historyAnonymize)
    {
      $history->setVars($vars->vars)
        ->setHtmlVars($vars->htmlVars)
        ->setSecretVarNames(array_keys($vars->secretVars))
        ->setLanguage($language);
    }
    try
    {
      $content = $this->historyAnonymize
        ? $this->renderer->content($template)
        : $this->renderer->content($template, $vars->withMaskedSecrets()->withVars(EmailRenderer::objectVars($object)));
      $history->setEmailFrom($content->from ?? '')
        ->setEmailsTo($content->to)
        ->setEmailsToCc($content->cc)
        ->setEmailsToCci($content->bcc)
        ->setEmailReplyTo($content->replyTo)
        ->setEntitledEmail($content->subject)
        ->setContentEmail($content->html)
        ->setHtmlRendered($content->htmlRendered)
        ->setLayout($content->layout);
      $history->addLog(EmailHistoryInterface::STATUS_CREATE);
    }
    catch (\Throwable $exception)
    {
      // The texts are not kept: the error is written again by the delivery
      $history->addLog(EmailHistoryInterface::STATUS_CREATE, $this->historyAnonymize ? EmailRenderer::maskAddresses($exception->getMessage()) : $exception->getMessage());
    }
    $this->histories->save($history, true);

    return $history;
  }

  /**
   * dispatch
   * Queues the email for the worker when it is asynchronous, a worker runs and it has no secret variable, else
   * sends it now. A message handled at once by the bus is never sent a second time.
   *
   * @param EmailJob  $job
   * @param bool|null $async
   *
   * @return bool
   */
  private function dispatch(EmailJob $job, ?bool $async): bool
  {
    $keyname = $job->template->getKeyname();
    if (($async ?? $this->async) && null !== $this->bus && null !== $keyname && [] === $job->vars->secretVars && $this->isWorkerRunning())
    {
      try
      {
        $this->bus->dispatch(new EmailSenderMessage(
          $keyname,
          $job->language,
          $job->object?->getEntityName(),
          $job->object?->getId(),
          $job->vars->vars,
          array_map(static fn (EmailAttachmentFile $attachment): array => $attachment->toArray(), $job->attachments),
          $job->history?->getId(),
          $job->vars->htmlVars,
          $job->ignoreDisabled,
          $job->history?->getSentCount() ?? 0,
        ));

        return true;
      }
      catch (HandlerFailedException)
      {
        // The message is not routed: the bus handled it at once, its error is already in the history and the logger
        return false;
      }
      catch (\Throwable $exception)
      {
        $this->logger?->warning('The email "{keyname}" cannot be queued, it is sent now ({class}).', [
          'keyname' => $keyname,
          'class' => $exception::class,
        ]);
      }
    }

    return $this->delivery->deliver($job);
  }
}
