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
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Mail\SystemEmail;
use Austral\AdminBundle\Mail\SystemEmailFactory;
use Austral\AdminBundle\Mail\SystemEmailType;
use Austral\AdminBundle\Mail\SystemMailer;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailTemplates;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral System Email Admin.
 *
 * Page module email/system: the emails the admin sends by itself (SystemEmailType), original or customized, and their
 * actions, the email being the query parameter "type":
 *   - preview: GET, the email alone with example values (EmailPreviewResponse);
 *   - customize: POST, creates its template with the original content, then opens its form;
 *   - restore: POST, goes back to the original content;
 *   - test: POST, sends it to the current user with example values (needs austral_admin.mail.from).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SystemEmailAdmin extends Admin
{
  /**
   * Module of the emails of the admin.
   */
  public const string MODULE = 'email/system';

  /**
   * Module of the templates.
   */
  public const string TEMPLATES_MODULE = 'email/template';

  public const string ACTION_PREVIEW = 'preview';
  public const string ACTION_CUSTOMIZE = 'customize';
  public const string ACTION_RESTORE = 'restore';
  public const string ACTION_TEST = 'test';

  /**
   * Page of the module.
   */
  public const string TEMPLATE_INDEX = '@AustralEmail/admin/email-system/email-system.html.twig';

  /**
   * SystemEmailAdmin constructor
   *
   * @param SystemEmailTemplates  $systemTemplates
   * @param SystemEmailFactory    $emails
   * @param EmailRenderer         $renderer
   * @param SystemEmailModules    $modules
   * @param AdminUrlGenerator     $urls
   * @param CsrfGuard             $csrf
   * @param TokenStorageInterface $tokenStorage
   * @param SystemMailer|null     $mailer          null without austral_admin.mail.from: these emails are not sent
   */
  public function __construct(
    private readonly SystemEmailTemplates $systemTemplates,
    private readonly SystemEmailFactory $emails,
    private readonly EmailRenderer $renderer,
    private readonly SystemEmailModules $modules,
    private readonly AdminUrlGenerator $urls,
    private readonly CsrfGuard $csrf,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly ?SystemMailer $mailer = null,
  ) {
  }

  /**
   * index
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function index(PageAdminEvent $event): void
  {
    $module = $event->getModule();
    $url = fn (string $action, SystemEmailType $type): ?string => $module->isGranted($action) ? $this->urls->module($module, $action, ['type' => $type->value]) : null;
    $emails = [];
    foreach (SystemEmailType::cases() as $type)
    {
      $template = $this->systemTemplates->find($type);
      $emails[] = [
        'type' => $type,
        'name' => $this->emails->subject($type),
        'state' => null === $template ? 'original' : ($template->getIsEnabled() ? 'customized' : 'disabled'),
        'preview_url' => $url(self::ACTION_PREVIEW, $type),
        'edit_url' => null !== $template ? $this->modules->editUrl($template) : null,
        'customize_url' => null === $template && $this->modules->canEdit() ? $url(self::ACTION_CUSTOMIZE, $type) : null,
        'restore_url' => null !== $template ? $url(self::ACTION_RESTORE, $type) : null,
        'test_url' => null !== $this->mailer ? $url(self::ACTION_TEST, $type) : null,
      ];
    }
    $event->setTemplate(self::TEMPLATE_INDEX)->addVars(['emails' => $emails, 'mail_enabled' => null !== $this->mailer]);
  }

  /**
   * preview
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function preview(PageAdminEvent $event): void
  {
    $type = $this->type($event);
    $locale = $event->getRequest()->getLocale();
    $template = $this->systemTemplates->find($type);
    if (null !== $template && $template->getIsEnabled() && null !== $template->getTranslateByLanguage($locale))
    {
      $template->setCurrentLanguage($locale);
      $email = $this->renderer->content($template);
    }
    $content = $this->emails->content($type, $this->emails->placeholders($type), $locale);
    $email ??= new EmailContent(subject: $content->subject, html: $content->html, layout: $this->systemTemplates->getLayout(), language: $locale);
    $event->setResponse(new EmailPreviewResponse($this->renderer->render($email, new EmailVars($this->emails->examples($type, $locale)), preview: true)->html));
  }

  /**
   * customize
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function customize(PageAdminEvent $event): void
  {
    $this->checkPost($event);
    $url = $this->modules->editUrl($this->systemTemplates->customize($this->type($event)));
    $event->setResponse(new RedirectResponse($url ?? $this->urls->module($event->getModule()), Response::HTTP_SEE_OTHER));
  }

  /**
   * restore
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function restore(PageAdminEvent $event): void
  {
    $this->checkPost($event);
    $this->systemTemplates->restore($this->type($event));
    FormPage::flash($event->getRequest(), 'success', 'email.system.flash.restored');
    $event->setResponse(new RedirectResponse($this->urls->module($event->getModule()), Response::HTTP_SEE_OTHER));
  }

  /**
   * test
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function test(PageAdminEvent $event): void
  {
    $this->checkPost($event);
    $type = $this->type($event);
    $user = $this->tokenStorage->getToken()?->getUser();
    $isSent = false;
    if (null !== $this->mailer && $user instanceof UserInterface)
    {
      try
      {
        $this->mailer->send(new SystemEmail($type, $user, $this->emails->examples($type, $user->getLanguage()), $user->getLanguage()));
        $isSent = true;
      }
      catch (\Throwable)
      {
        // Written in the history (SystemEmailListener)
      }
    }
    FormPage::flash($event->getRequest(), $isSent ? 'success' : 'error', $isSent ? 'email.system.flash.sent' : 'email.flash.not_sent');
    $event->setResponse(new RedirectResponse($this->urls->module($event->getModule()), Response::HTTP_SEE_OTHER));
  }

  /**
   * checkPost
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws MethodNotAllowedHttpException when the request is not a POST
   */
  private function checkPost(PageAdminEvent $event): void
  {
    if (!$event->getRequest()->isMethod('POST'))
    {
      throw new MethodNotAllowedHttpException(['POST'], 'This action is a POST.');
    }
    $this->csrf->check($event->getRequest());
  }

  /**
   * type
   *
   * @param PageAdminEvent $event
   *
   * @return SystemEmailType
   *
   * @throws NotFoundHttpException when the email does not exist
   */
  private function type(PageAdminEvent $event): SystemEmailType
  {
    $type = $event->getRequest()->query->all()['type'] ?? null;

    return \is_string($type) && null !== ($email = SystemEmailType::tryFrom($type)) ? $email : throw new NotFoundHttpException('The email of the admin does not exist.');
  }
}
