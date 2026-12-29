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
use Austral\AdminBundle\Mail\SystemEmailFactory;
use Austral\AdminBundle\Mail\SystemEmailType;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Event\EmailPreviewVarsEvent;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailRenderer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Email Draft Admin.
 *
 * Page module email/draft, without menu nor tile: the preview of the texts being written in the form of a template, before
 * they are saved (assets/components/email-form). POST with the CSRF token of the admin: subject, content, layout, keyname,
 * system (type of an email of the admin), language. Nothing is saved nor sent; the answer is an EmailPreviewResponse (a
 * sandbox without script), shown in the iframe of the form. Its role is the one of the module of the templates.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailDraftAdmin extends Admin
{
  public const string MODULE = 'email/draft';

  /**
   * EmailDraftAdmin constructor
   *
   * @param EmailRenderer              $renderer
   * @param EmailTemplateEntityManager $templates
   * @param SystemEmailFactory         $emails
   * @param CsrfGuard                  $csrf
   * @param EventDispatcherInterface   $dispatcher dispatches EmailPreviewVarsEvent
   */
  public function __construct(
    private readonly EmailRenderer $renderer,
    private readonly EmailTemplateEntityManager $templates,
    private readonly SystemEmailFactory $emails,
    private readonly CsrfGuard $csrf,
    private readonly EventDispatcherInterface $dispatcher,
  ) {
  }

  /**
   * index
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws MethodNotAllowedHttpException when the request is not a POST
   */
  public function index(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      throw new MethodNotAllowedHttpException(['POST'], 'The preview of a draft is a POST.');
    }
    $this->csrf->check($request);
    $language = $this->text($request, 'language') ?: $request->getLocale();
    $content = new EmailContent(
      subject: $this->text($request, 'subject'),
      html: $this->text($request, 'content'),
      layout: $this->text($request, 'layout') ?: null,
      language: $language,
    );
    $event->setResponse(new EmailPreviewResponse($this->renderer->render($content, $this->vars($request, $language), $this->text($request, 'keyname') ?: null, preview: true)->html));
  }

  /**
   * vars
   *
   * @param Request $request
   * @param string  $language
   *
   * @return EmailVars example values
   */
  private function vars(Request $request, string $language): EmailVars
  {
    if (null !== $type = SystemEmailType::tryFrom($this->text($request, 'system')))
    {
      return new EmailVars($this->emails->examples($type, $language));
    }
    $template = $this->templates->createByLanguage($language)->setKeyname($this->text($request, 'keyname'));
    $previewVars = $this->dispatcher->dispatch(new EmailPreviewVarsEvent($template), EmailPreviewVarsEvent::NAME);

    return new EmailVars($previewVars->getVars(), $previewVars->getHtmlVars());
  }

  /**
   * text
   *
   * @param Request $request
   * @param string  $name
   *
   * @return string
   */
  private function text(Request $request, string $name): string
  {
    $value = $request->request->all()[$name] ?? '';

    return \is_string($value) ? $value : '';
  }
}
