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

namespace Austral\EmailBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\SystemEmailEvent;
use Austral\AdminBundle\Mail\SystemEmailContent;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailGuard;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailTemplates;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailRenderer;
use Psr\Log\LoggerInterface;

/**
 * Austral System Email Listener.
 *
 * The emails of the admin (SystemMailer of admin-bundle): their customized content, when their template exists, is enabled,
 * has the language of the user and is right (SystemEmailGuard), else the original one; and their line in the history,
 * without content: a link or a code that logs in is never kept. Whatever fails here is logged: the user must receive his
 * email.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SystemEmailListener
{
  /**
   * SystemEmailListener constructor
   *
   * @param SystemEmailTemplates      $systemTemplates
   * @param SystemEmailGuard          $guard
   * @param EmailRenderer             $renderer
   * @param EmailHistoryEntityManager $histories
   * @param string                    $defaultLanguage  kernel.default_locale, for a user without language
   * @param bool                      $historyEnabled   austral_email.history.enabled
   * @param bool                      $historyAnonymize austral_email.history.anonymize: the addresses are masked
   * @param LoggerInterface|null      $logger
   */
  public function __construct(
    private readonly SystemEmailTemplates $systemTemplates,
    private readonly SystemEmailGuard $guard,
    private readonly EmailRenderer $renderer,
    private readonly EmailHistoryEntityManager $histories,
    private readonly string $defaultLanguage,
    private readonly bool $historyEnabled = true,
    private readonly bool $historyAnonymize = true,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * onRender
   *
   * @param SystemEmailEvent $event
   *
   * @return void
   */
  public function onRender(SystemEmailEvent $event): void
  {
    $email = $event->getEmail();
    try
    {
      $template = $this->systemTemplates->find($email->type);
      if (null === $template || !$template->getIsEnabled() || EmailTemplateInterface::TYPE_TEMPLATE === $template->getType())
      {
        return;
      }
      $language = $email->locale ?? $this->defaultLanguage;
      $translate = $template->getTranslateByLanguage($language);
      if (!$translate instanceof EmailTemplateTranslateInterface || '' === trim((string) $translate->getContentEmail()) || '' === trim((string) $translate->getEntitledEmail()))
      {
        return;
      }
      if (null !== $error = $this->guard->error($email->type, $translate->getEntitledEmail(), $translate->getContentEmail()))
      {
        $this->logger?->error('The customized email "{type}" is not right ({error}): its original content is sent.', ['type' => $email->type->value, 'error' => $error]);

        return;
      }
      $template->setCurrentLanguage($language);
      $secrets = array_intersect_key($email->vars, [(string) $email->type->secretVar() => true]);
      $vars = new EmailVars(array_diff_key($email->vars, $secrets), [], $secrets);
      $content = $this->renderer->render($this->renderer->content($template, $vars), $vars, $template->getKeyname());
      $event->setContent(new SystemEmailContent((string) $content->subject, (string) $content->html, true));
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The customized email "{type}" cannot be rendered ({class}): its original content is sent.', ['type' => $email->type->value, 'class' => $exception::class]);
    }
  }

  /**
   * onSent
   *
   * @param SystemEmailEvent $event
   *
   * @return void
   */
  public function onSent(SystemEmailEvent $event): void
  {
    $this->log($event, EmailHistoryInterface::STATUS_SEND);
  }

  /**
   * onFailed
   *
   * @param SystemEmailEvent $event
   *
   * @return void
   */
  public function onFailed(SystemEmailEvent $event): void
  {
    $this->log($event, EmailHistoryInterface::STATUS_ERROR);
  }

  /**
   * log
   * The email in the history: sender, recipient (masked when the history is anonymized), subject, status. Marked as
   * anonymized: it cannot be sent again.
   *
   * @param SystemEmailEvent $event
   * @param string           $status
   *
   * @return void
   */
  private function log(SystemEmailEvent $event, string $status): void
  {
    if (!$this->historyEnabled)
    {
      return;
    }
    $email = $event->getEmail();
    try
    {
      $secrets = array_intersect_key($email->vars, [(string) $email->type->secretVar() => true]);
      $message = $event->getException()?->getMessage();
      if (null !== $message)
      {
        $message = EmailRenderer::maskSecrets($message, $secrets);
        $message = $this->historyAnonymize ? EmailRenderer::maskAddresses($message) : $message;
      }
      $address = $email->user->getEmail();
      $history = $this->histories->create();
      $history->setEmailTemplateKeyname(SystemEmailTemplates::KEYNAME_PREFIX.$email->type->value)
        ->setAnonymize(true)
        ->setEmailFrom($event->getFrom())
        ->setEmailsTo([$this->historyAnonymize ? EmailRenderer::anonymizeAddress($address) : $address])
        ->setEntitledEmail(EmailRenderer::maskSecrets((string) $event->getContent()?->subject, $secrets))
        ->addLog($status, $message);
      $this->histories->save($history, true);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The history of the email "{type}" cannot be saved ({class}).', ['type' => $email->type->value, 'class' => $exception::class]);
    }
  }
}
