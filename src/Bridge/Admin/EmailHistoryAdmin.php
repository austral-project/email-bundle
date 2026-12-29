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

namespace Austral\EmailBundle\Bridge\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailDelivery;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Services\EmailSender;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * Austral Email History Admin.
 *
 * Module email/history of admin-bundle: the emails sent, the last first. The history is written by EmailSender
 * only: no creation and no form. Actions of the module (extendActions):
 *   - show: GET, the page of an email (addresses, subject, log, preview);
 *   - preview: GET, the email alone (EmailPreviewResponse), shown in the iframe of the page;
 *   - send-email: POST + CSRF (checked by the admin), sends the email again in its language (EmailSender::resend()),
 *     then back to its page.
 * The addresses of an anonymized email are masked and the variables of its entity are not read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailHistoryAdmin extends Admin
{
  /**
   * Extra action: the page of an email (GET).
   */
  public const string ACTION_SHOW = 'show';

  /**
   * Extra action: the email alone, for the iframe of its page (GET).
   */
  public const string ACTION_PREVIEW = 'preview';

  /**
   * Extra action: sends the email again (POST + CSRF), when EmailSender::canResend() allows it.
   */
  public const string ACTION_SEND = 'send-email';

  /**
   * Page of an email.
   */
  public const string TEMPLATE_SHOW = '@AustralEmail/admin/email-history/email-history.html.twig';

  /**
   * EmailHistoryAdmin constructor
   *
   * @param EmailSender       $sender
   * @param EmailRenderer     $renderer
   * @param EmailDelivery     $delivery
   * @param AdminUrlGenerator $urls
   */
  public function __construct(
    private readonly EmailSender $sender,
    private readonly EmailRenderer $renderer,
    private readonly EmailDelivery $delivery,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy($event->getRootAlias().'.created', 'DESC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $module = $event->getModule();
    $urls = $this->urls;
    $mapper = $event->getMapper();
    $mapper
      ->add(new ValueColumn('emailTemplateKeyname'))
      ->add(new ValueColumn('entitledEmail'))
      ->add(new ChoicesColumn('status', [
        'label' => 'fields.status.entitled',
        'choices' => self::statusChoices(),
      ]))
      ->add(new DateColumn('created', ['label' => 'fields.created.entitled', 'date_format' => 'd/m/Y H:i']));

    // The action show (picto of the configuration) is the link of the row; the preview is shown in the page of an
    // email only; the sending again is a POST confirmed, for the emails that can be sent again
    $mapper->removeRowAction(self::ACTION_PREVIEW);
    if ($module->isGranted(self::ACTION_SHOW))
    {
      $mapper->setRowUrl(static fn (object $history): string => $urls->object($module, self::ACTION_SHOW, $history));
    }
    if ($module->isGranted(self::ACTION_SEND))
    {
      $sender = $this->sender;
      $mapper->addRowAction(new Action(self::ACTION_SEND, [
        'url' => static fn (object $history): string => $urls->object($module, self::ACTION_SEND, $history),
        'picto' => 'austral-picto/refresh',
        'attr' => ['data-method' => 'post', 'data-confirm' => 'confirm.send-email'],
        // Not for an anonymized email nor an email with secret variables (EmailSender::canResend())
        'granted' => static fn (object|array|null $history = null): bool => $history instanceof EmailHistoryInterface && $sender->canResend($history),
      ]), 5);
    }
  }

  /**
   * show
   * Page of an email: its addresses and its subject (masked when it is anonymized), its log and its preview.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function show(PageAdminEvent $event): void
  {
    $history = $this->history($event);
    $module = $event->getModule();
    $content = $this->content($history);

    $event->setTemplate(self::TEMPLATE_SHOW)->addVars([
      'history' => $history,
      'content' => $content,
      'logs' => array_reverse($history->getLogs()),
      // No content: a Twig template of an anonymized history, an email of the admin (its link is never kept)
      'preview_url' => null !== $content->html && $module->isGranted(self::ACTION_PREVIEW) ? $this->urls->object($module, self::ACTION_PREVIEW, $history) : null,
      'send_url' => $module->isGranted(self::ACTION_SEND) && $this->sender->canResend($history) ? $this->urls->object($module, self::ACTION_SEND, $history) : null,
      'resend_blocked' => !$module->isGranted(self::ACTION_SEND) ? null : $this->resendBlocked($history),
      'list_url' => $this->urls->module($module),
    ]);
  }

  /**
   * preview
   * The email alone, rendered with its variables, for the iframe of its page.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws MethodNotAllowedHttpException when the request is not a GET
   */
  public function preview(PageAdminEvent $event): void
  {
    if (!$event->getRequest()->isMethod('GET'))
    {
      throw new MethodNotAllowedHttpException(['GET'], 'The preview of an email is a GET.');
    }
    $event->setResponse(new EmailPreviewResponse($this->content($this->history($event))->html));
  }

  /**
   * sendEmail
   * Sends the email again (POST, CSRF checked by the admin), then goes back to its page, or to the list. An
   * anonymized email or an email with secret variables cannot be sent again (a message instead).
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws MethodNotAllowedHttpException when the request is not a POST
   */
  public function sendEmail(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      throw new MethodNotAllowedHttpException(['POST'], 'An email is sent again with a POST.');
    }
    $history = $this->history($event);
    $module = $event->getModule();
    if (null !== ($blocked = $this->resendBlocked($history)))
    {
      FormPage::flash($request, 'error', $blocked);
    }
    else
    {
      $sent = $this->sender->resend($history);
      FormPage::flash($request, $sent ? 'success' : 'error', $sent ? 'email.flash.sent' : 'email.flash.not_sent');
    }

    $event->setResponse(new RedirectResponse($module->isGranted(self::ACTION_SHOW) ? $this->urls->object($module, self::ACTION_SHOW, $history) : $this->urls->module($module)));
  }

  /**
   * statusChoices
   * The statuses for the ChoicesColumn: value => its translation key and its color (status of a choice of
   * ChoicesColumn: created info, sent success, error error, disabled neutral).
   *
   * @return array<string, array{label: string, status: string}>
   */
  public static function statusChoices(): array
  {
    $colors = [
      EmailHistoryInterface::STATUS_CREATE => 'info',
      EmailHistoryInterface::STATUS_SEND => 'success',
      EmailHistoryInterface::STATUS_ERROR => 'error',
      EmailHistoryInterface::STATUS_DISABLED => 'neutral',
    ];
    $choices = [];
    foreach ($colors as $status => $color)
    {
      $choices[$status] = ['label' => "email.status.{$status}", 'status' => $color];
    }

    return $choices;
  }

  /**
   * content
   * The texts kept by the history, rendered once with its variables, its HTML variables and the variables of its
   * entity (not when it is anonymized: no variable is kept, they are shown as %name%); the secret variables are
   * shown masked; a final HTML (Twig) is not rendered again.
   *
   * @param EmailHistoryInterface $history
   *
   * @return EmailContent
   */
  private function content(EmailHistoryInterface $history): EmailContent
  {
    $vars = new EmailVars();
    if (!$history->getAnonymize())
    {
      $vars = new EmailVars($history->getVars(), $history->getHtmlVars(), array_fill_keys($history->getSecretVarNames(), EmailVars::SECRET_MASK))
        ->withVars(EmailRenderer::objectVars($this->delivery->findObject($history->getObjectClassname(), $history->getObjectId())));
    }

    return $this->renderer->render(new EmailContent(
      $history->getEmailFrom(),
      $history->getEmailsTo(),
      $history->getEmailsToCc(),
      $history->getEmailsToCci(),
      $history->getEmailReplyTo(),
      $history->getEntitledEmail(),
      $history->getContentEmail(),
      $history->isHtmlRendered(),
      $history->getLayout(),
      $history->getLanguage(),
    ), $vars, $history->getEmailTemplateKeyname(), $history->getAnonymize(), true);
  }

  /**
   * resendBlocked
   *
   * @param EmailHistoryInterface $history
   *
   * @return string|null null when the email can be sent again, else the translation key of the reason
   */
  private function resendBlocked(EmailHistoryInterface $history): ?string
  {
    return match (true)
    {
      $history->getAnonymize() => 'email.history.resend_anonymized',
      [] !== $history->getSecretVarNames() => 'email.history.resend_secret',
      null === $history->getEmailTemplateKeyname() => 'email.history.resend_template',
      default => null,
    };
  }

  /**
   * history
   *
   * @param PageAdminEvent $event
   *
   * @return EmailHistoryInterface
   *
   * @throws \LogicException when the module is not a module of the history
   */
  private function history(PageAdminEvent $event): EmailHistoryInterface
  {
    $history = $event->getObject();
    if (!$history instanceof EmailHistoryInterface)
    {
      throw new \LogicException(\sprintf('The module "%s" is not a module of the history of the emails.', $event->getModule()->getPath()));
    }

    return $history;
  }
}
