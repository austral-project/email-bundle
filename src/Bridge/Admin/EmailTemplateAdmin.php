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
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Page\FormAction;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Event\EmailPreviewVarsEvent;
use Austral\EmailBundle\Model\EmailAddress;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Services\EmailSender;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ToolsBundle\AustralTools;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Email Template Admin.
 *
 * Module email/template of admin-bundle: the templates of emails, their form (texts by language, addresses,
 * content written in the back office or Twig template) and two actions (extendActions):
 *   - preview: GET, the email alone (EmailPreviewResponse), shown in an iframe; the example values of its variables
 *     come from the listeners of EmailPreviewVarsEvent;
 *   - send-email: GET, the page of the test (the variables of the template, the preview); POST + CSRF (checked by
 *     the admin), sends the email now with the variables given, even when the template is disabled.
 * Both are in the language of the query parameter "language" (LANGUAGE_PARAMETER), given by the form of a template.
 * A template without key gets its name as key when it is saved; a key already used by another template is refused.
 * The variables written in its texts are added to its variables.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailTemplateAdmin extends Admin
{
  /**
   * Extra action: the email alone, for the iframes (GET).
   */
  public const string ACTION_PREVIEW = 'preview';

  /**
   * Extra action: the page of the test (GET), the sending of the test (POST + CSRF).
   */
  public const string ACTION_SEND = 'send-email';

  /**
   * Query parameter of the language of the preview and of the test: a language of the content.
   */
  public const string LANGUAGE_PARAMETER = 'language';

  /**
   * Page of the test.
   */
  public const string TEMPLATE_SEND = '@AustralEmail/admin/email-send/email-send.html.twig';

  /**
   * Variables of the template, in the column on the right of its form.
   */
  public const string TEMPLATE_VARS = '@AustralEmail/admin/email-vars/email-vars.html.twig';

  /**
   * Iframe of the preview.
   */
  public const string TEMPLATE_PREVIEW = '@AustralEmail/admin/email-preview/email-preview.html.twig';

  /**
   * The CSS properties allowed by tag in the content written in the back office: colors, alignment, size and
   * weight of the font, margins and indents (tagStyles of the WysiwygField of form-bundle).
   */
  public const array TAG_STYLES = [
    'p|div|li|h1|h2|h3|h4|h5|h6' => 'color|background-color|text-align|font-size|font-weight|margin|margin-left|margin-right|margin-top|margin-bottom|padding-left|text-indent',
    'span' => 'color|background-color|font-size|font-weight',
  ];

  /**
   * EmailTemplateAdmin constructor
   *
   * @param EmailSender                $sender
   * @param EmailRenderer              $renderer
   * @param EmailTemplateEntityManager $templates  the keys already used
   * @param AdminUrlGenerator          $urls
   * @param EventDispatcherInterface   $dispatcher dispatches EmailPreviewVarsEvent
   * @param TranslatorInterface        $translator the message of a preview that cannot be rendered
   * @param list<string>               $languages  austral_admin.languages.content
   */
  public function __construct(
    private readonly EmailSender $sender,
    private readonly EmailRenderer $renderer,
    private readonly EmailTemplateEntityManager $templates,
    private readonly AdminUrlGenerator $urls,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly TranslatorInterface $translator,
    private readonly array $languages = [],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::FORM_SAVE_BEFORE => 'formSaveBefore'];
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('keyname'))
      ->add(new SwitchColumn('isEnabled', $event->toggle('isEnabled')))
      ->add(new ValueColumn('emailsTo', [
        'label' => 'fields.emailsTo.entitled',
        'getter' => fn (EmailTemplateInterface $template): string => implode(', ', $this->translate($template)?->getEmailsTo() ?? []),
      ]))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $template = $event->getObject();
    $template = $template instanceof EmailTemplateInterface ? $template : null;
    $this->addRightFieldset($event->getMapper(), $template);
    $this->addGeneralFieldset($event->getMapper(), $template);
    $this->addEmailsFieldset($event->getMapper());
    $this->addContentFieldset($event->getMapper(), $template);
    if (null === $template || $event->isCreate())
    {
      return;
    }
    $module = $event->getModule();
    $parameters = null !== $template->getLanguageCurrent() ? [self::LANGUAGE_PARAMETER => $template->getLanguageCurrent()] : [];
    // The buttons of the headband, in the language of the form
    foreach ($event->getMapper()->getActions() as $action)
    {
      if (\in_array($action->getName(), [self::ACTION_PREVIEW, self::ACTION_SEND], true))
      {
        $event->getMapper()->addAction(new FormAction($action->getName(), ['url' => $this->urls->object($module, $action->getName(), $template, $parameters)] + $action->getOptions()), -1);
      }
    }
    // The preview of the template saved, in an iframe (action "preview")
    if ($module->isGranted(self::ACTION_PREVIEW))
    {
      $event->getMapper()->addFieldset('preview', 'email.preview.title')
        ->add(TemplateField::create('preview', self::TEMPLATE_PREVIEW, [], [
          'preview_url' => $this->urls->object($module, self::ACTION_PREVIEW, $template, $parameters),
        ]));
    }
  }

  /**
   * preview
   * The email alone, for the iframe of the form and of the page of the test: the default variables and the example
   * values of the listeners of EmailPreviewVarsEvent replaced, the other variables shown as %name%.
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
    $template = $this->template($event);
    $template->setCurrentLanguage($this->language($event, $template));
    $previewVars = $this->dispatcher->dispatch(new EmailPreviewVarsEvent($template), EmailPreviewVarsEvent::NAME);
    $vars = new EmailVars($previewVars->getVars(), $previewVars->getHtmlVars());
    try
    {
      $html = $this->renderer->render($this->renderer->content($template, $vars), $vars, $template->getKeyname(), preview: true)->html;
    }
    catch (\Throwable $exception)
    {
      // A template that cannot be rendered (Twig template missing...): a translated message and the class of the
      // error, never its message (paths of the server)
      $html = '<p>'.htmlspecialchars($this->translator->trans('email.preview.error', [], 'austral'), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8').'</p>'
        .'<pre>'.htmlspecialchars(new \ReflectionClass($exception)->getShortName(), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8').'</pre>';
    }
    $event->setResponse(new EmailPreviewResponse($html));
  }

  /**
   * sendEmail
   * GET: the page of the test, a field by variable of the template and by default variable (filled with its
   * value). POST (CSRF checked by the admin): sends the email now, even when the template is disabled, with the
   * variables given (only the known names), then back to the page of the test.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function sendEmail(PageAdminEvent $event): void
  {
    $template = $this->template($event);
    $module = $event->getModule();
    $request = $event->getRequest();
    $language = $this->language($event, $template);
    // The links of the page stay in the language asked
    $parameters = $request->query->has(self::LANGUAGE_PARAMETER) ? [self::LANGUAGE_PARAMETER => $language] : [];
    $template->setCurrentLanguage($language);

    if ($request->isMethod('POST'))
    {
      $sent = '' !== (string) $template->getKeyname() && $this->sender->send(
        TemplateEmail::create((string) $template->getKeyname())->language($language)->vars($this->postedVars($request, $template)),
        async: false,
        ignoreDisabled: true,
      );
      FormPage::flash($request, $sent ? 'success' : 'error', $sent ? 'email.flash.sent' : 'email.flash.not_sent');
      $event->setResponse(new RedirectResponse($this->urls->object($module, self::ACTION_SEND, $template, $parameters)));

      return;
    }

    $defaultVars = $this->renderer->getDefaultVars();
    $event->setTemplate(self::TEMPLATE_SEND)->addVars([
      // Not "template": a variable of the layout, of http-bundle
      'email_template' => $template,
      'vars' => array_values(array_filter($template->getVars(), static fn (string $name): bool => !\array_key_exists($name, $defaultVars))),
      'default_vars' => $defaultVars,
      'send_url' => $this->urls->object($module, self::ACTION_SEND, $template, $parameters),
      'preview_url' => $module->isGranted(self::ACTION_PREVIEW) ? $this->urls->object($module, self::ACTION_PREVIEW, $template, $parameters) : null,
      'edit_url' => $module->isGranted('edit') ? $this->urls->object([] !== $parameters && \in_array($language, $this->languages, true) ? $module->withLanguage($language) : $module, 'edit', $template) : null,
      'list_url' => $this->urls->module($module),
    ]);
  }

  /**
   * formSaveBefore
   * A template without key gets its name as key; the variables written in its texts are added to its variables.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function formSaveBefore(FormAdminEvent $event): void
  {
    $template = $event->getObject();
    if (!$template instanceof EmailTemplateInterface)
    {
      return;
    }
    if (!$template->getKeyname())
    {
      $template->setKeyname($template->getName());
    }
    foreach ($this->renderer->detectVars($template) as $name)
    {
      $template->addVar($name);
    }
  }

  /**
   * addRightFieldset
   * The column on the right: enabled, the variables of the template.
   *
   * @param FormMapper                  $mapper
   * @param EmailTemplateInterface|null $template
   *
   * @return void
   */
  private function addRightFieldset(FormMapper $mapper, ?EmailTemplateInterface $template): void
  {
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SwitcherField::create('isEnabled', [
        'choices.status.no' => ['value' => false, 'colors' => [
          'backgroundHighlight' => 'var(--color-2-10)',
          'colorChecked' => 'var(--color-2-md)',
          'colorHover' => 'var(--color-2-md)',
        ]],
        'choices.status.yes' => ['value' => true, 'colors' => [
          'backgroundHighlight' => 'var(--others-info-succes-lg)',
          'colorChecked' => 'var(--others-info-succes-sg)',
          'colorHover' => 'var(--others-info-succes-sg)',
        ]],
      ]))
      ->add(TemplateField::create('vars', self::TEMPLATE_VARS, [], [
        'default_vars' => $this->renderer->getDefaultVars(),
        'template_vars' => $template?->getVars() ?? [],
      ]));
  }

  /**
   * addGeneralFieldset
   * The name and the key. A key is used by one template only: the key checked is the one that is saved, made from the
   * text typed, else from the name (formSaveBefore()).
   *
   * @param FormMapper                  $mapper
   * @param EmailTemplateInterface|null $template
   *
   * @return void
   */
  private function addGeneralFieldset(FormMapper $mapper, ?EmailTemplateInterface $template): void
  {
    $templates = $this->templates;
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['required' => true]))
      ->add(TextField::create('keyname', [
        'auto_constraints' => false,
        'form_options' => ['empty_data' => ''],
        'constraints' => [
          new Callback(static function (mixed $value, ExecutionContextInterface $context) use ($templates, $template): void {
            // The form is mapped before the validation: the template has the key and the name typed
            $keyname = $template?->getKeyname() ?: AustralTools::generatorKey((string) $template?->getName());
            if ('' !== $keyname && $templates->isKeynameUsed($keyname, $template?->getId()))
            {
              $context->buildViolation('email.keyname.used')->setParameter('{{ keyname }}', $keyname)->addViolation();
            }
          }),
        ],
      ]));
  }

  /**
   * addEmailsFieldset
   * The sender, the lists of recipients, the address of reply.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addEmailsFieldset(FormMapper $mapper): void
  {
    $emails = $mapper->addFieldset('emails', 'fieldset.emails')
      ->add(TextField::create('emailFrom', ['required' => true]));
    foreach (['emailsTo', 'emailsToCc', 'emailsToCci'] as $name)
    {
      $emails->addGroup($name, "fields.{$name}.entitled")
        ->add($this->addressesField($name))
        ->end();
    }
    $emails->add(TextField::create('emailReplyTo'));
  }

  /**
   * addContentFieldset
   * The type of content, the subject, the content written in the back office or the Twig template (checked by
   * EmailRenderer::templatePathError()).
   *
   * @param FormMapper                  $mapper
   * @param EmailTemplateInterface|null $template
   *
   * @return void
   */
  private function addContentFieldset(FormMapper $mapper, ?EmailTemplateInterface $template): void
  {
    $renderer = $this->renderer;
    $mapper->addFieldset('content', 'fieldset.content')
      ->add(SelectField::create('type', [
        'choices.email.type.'.EmailTemplateInterface::TYPE_WYSIWYG => EmailTemplateInterface::TYPE_WYSIWYG,
        'choices.email.type.'.EmailTemplateInterface::TYPE_TEMPLATE => EmailTemplateInterface::TYPE_TEMPLATE,
      ], [
        'required' => true,
        'attr' => [
          'data-view-by-choices' => json_encode([
            EmailTemplateInterface::TYPE_WYSIWYG => 'element-view-'.EmailTemplateInterface::TYPE_WYSIWYG,
            EmailTemplateInterface::TYPE_TEMPLATE => 'element-view-'.EmailTemplateInterface::TYPE_TEMPLATE,
          ], \JSON_THROW_ON_ERROR),
        ],
      ]))
      ->add(TextField::create('entitledEmail', ['required' => true]))
      ->add(WysiwygField::create('contentEmail', [
        'container_class' => 'view-element-by-choices element-view-'.EmailTemplateInterface::TYPE_WYSIWYG,
        // No variables of the other bundles (website...): they are not replaced in an email
        'wysiwyg_options' => ['tagStyles' => self::TAG_STYLES, 'variables' => false],
      ]))
      ->add(TextField::create('templatePath', [
        'container_class' => 'view-element-by-choices element-view-'.EmailTemplateInterface::TYPE_TEMPLATE,
        'helper' => 'email.template_path.helper',
        'constraints' => [
          new Length(max: EmailRenderer::TEMPLATE_PATH_MAX_LENGTH),
          new Callback(static function (mixed $path, ExecutionContextInterface $context) use ($renderer, $template): void {
            // Checked when the template is of type "template" (the form is mapped before the validation) or a path
            // is given
            $isTemplate = EmailTemplateInterface::TYPE_TEMPLATE === $template?->getType();
            if (($isTemplate || (\is_string($path) && '' !== $path)) && null !== ($error = $renderer->templatePathError(\is_string($path) ? $path : null)))
            {
              $context->buildViolation($error)->setParameter('{{ prefixes }}', implode(', ', $renderer->getTemplatePaths()))->addViolation();
            }
          }),
        ],
      ]));
  }

  /**
   * addressesField
   * A list of addresses of the current translation: an entry by address (a text, an address or a variable).
   *
   * @param string $name emailsTo, emailsToCc or emailsToCci
   *
   * @return CollectionEmbedField
   */
  private function addressesField(string $name): CollectionEmbedField
  {
    $entry = new FormMapper("{$name}Address", EmailAddress::class);
    $entry->add(TextField::create('email', [
      'label' => 'fields.email.entitled',
      'required' => true,
      'constraints' => [new NotBlank(), new Length(max: 255)],
    ]));

    return CollectionEmbedField::create($name, [
      'button' => 'button.new.emailAddress',
      'entry' => ['mapper' => $entry],
      'prototype' => ['data' => new EmailAddress()],
      'allow' => ['child' => false, 'add' => true, 'delete' => true],
      'getter' => fn (EmailTemplateInterface $template): array => EmailAddress::fromList($this->addresses($this->translate($template), $name)),
      'setter' => function (EmailTemplateInterface $template, mixed $addresses) use ($name): void {
        $this->setAddresses($this->translate($template), $name, EmailAddress::list(is_iterable($addresses) ? $addresses : []));
      },
    ]);
  }

  /**
   * addresses
   *
   * @param EmailTemplateTranslateInterface|null $translate
   * @param string                               $name      emailsTo, emailsToCc or emailsToCci
   *
   * @return list<string>
   */
  private function addresses(?EmailTemplateTranslateInterface $translate, string $name): array
  {
    return match ($name)
    {
      'emailsToCc' => $translate?->getEmailsToCc() ?? [],
      'emailsToCci' => $translate?->getEmailsToCci() ?? [],
      default => $translate?->getEmailsTo() ?? [],
    };
  }

  /**
   * setAddresses
   *
   * @param EmailTemplateTranslateInterface|null $translate
   * @param string                               $name      emailsTo, emailsToCc or emailsToCci
   * @param list<string>                         $addresses
   *
   * @return void
   */
  private function setAddresses(?EmailTemplateTranslateInterface $translate, string $name, array $addresses): void
  {
    match ($name)
    {
      'emailsToCc' => $translate?->setEmailsToCc($addresses),
      'emailsToCci' => $translate?->setEmailsToCci($addresses),
      default => $translate?->setEmailsTo($addresses),
    };
  }

  /**
   * translate
   * The current translation of a template.
   *
   * @param EmailTemplateInterface $template
   *
   * @return EmailTemplateTranslateInterface|null
   */
  private function translate(EmailTemplateInterface $template): ?EmailTemplateTranslateInterface
  {
    $translate = $template->getTranslateCurrent();

    return $translate instanceof EmailTemplateTranslateInterface ? $translate : null;
  }

  /**
   * postedVars
   * The variables of the form of the test: "vars[name]", only the variables of the template and the default
   * variables, the values that are not texts left out.
   *
   * @param Request                $request
   * @param EmailTemplateInterface $template
   *
   * @return array<string, string>
   */
  private function postedVars(Request $request, EmailTemplateInterface $template): array
  {
    $known = array_flip(array_merge($template->getVars(), array_keys($this->renderer->getDefaultVars())));
    $vars = [];
    foreach ($request->request->all('vars') as $name => $value)
    {
      if (\is_string($value) && isset($known[(string) $name]))
      {
        $vars[(string) $name] = $value;
      }
    }

    return $vars;
  }

  /**
   * language
   * The language of the query parameter LANGUAGE_PARAMETER: a language of the content of the admin or of a
   * translation of the template. Without it, the language of the request.
   *
   * @param PageAdminEvent         $event
   * @param EmailTemplateInterface $template
   *
   * @return string
   *
   * @throws NotFoundHttpException when the language is not allowed
   */
  private function language(PageAdminEvent $event, EmailTemplateInterface $template): string
  {
    $language = $event->getRequest()->query->all()[self::LANGUAGE_PARAMETER] ?? null;
    if (null === $language)
    {
      return $event->getRequest()->getLocale();
    }
    if (!\is_string($language) || !\in_array($language, [...$this->languages, ...$template->getLanguages()], true))
    {
      throw new NotFoundHttpException('The language of the email is not a language of the content.');
    }

    return $language;
  }

  /**
   * template
   *
   * @param PageAdminEvent $event
   *
   * @return EmailTemplateInterface
   *
   * @throws \LogicException when the module is not a module of the templates
   */
  private function template(PageAdminEvent $event): EmailTemplateInterface
  {
    $template = $event->getObject();
    if (!$template instanceof EmailTemplateInterface)
    {
      throw new \LogicException(\sprintf('The module "%s" is not a module of the email templates.', $event->getModule()->getPath()));
    }

    return $template;
  }
}
