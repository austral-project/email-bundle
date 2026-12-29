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

namespace Austral\EmailBundle\Bridge\Admin\System;

use Austral\AdminBundle\Mail\SystemEmailFactory;
use Austral\AdminBundle\Mail\SystemEmailType;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;

/**
 * Austral System Email Templates.
 *
 * The templates that customize the emails of the admin (SystemEmailType): one by type, whose key is "system-<type>". An
 * email without template is sent with its original content; deleting its template goes back to it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SystemEmailTemplates
{
  /**
   * Prefix of the keys, refused for the other templates.
   */
  public const string KEYNAME_PREFIX = 'system-';

  /**
   * SystemEmailTemplates constructor
   *
   * @param EmailTemplateEntityManager $templates
   * @param SystemEmailFactory         $emails
   * @param list<string>               $languages       austral_admin.languages.content
   * @param string                     $defaultLanguage kernel.default_locale
   * @param string                     $defaultLayout   austral_design.email.default_layout
   * @param string|null                $mailLayout      austral_admin.mail.layout
   */
  public function __construct(
    private readonly EmailTemplateEntityManager $templates,
    private readonly SystemEmailFactory $emails,
    private readonly array $languages,
    private readonly string $defaultLanguage,
    private readonly string $defaultLayout,
    private readonly ?string $mailLayout = null,
  ) {
  }

  /**
   * getLayout
   *
   * @return string layout of the original emails
   */
  public function getLayout(): string
  {
    return $this->mailLayout ?? $this->defaultLayout;
  }

  /**
   * typeOf
   *
   * @param EmailTemplateInterface|null $template
   *
   * @return SystemEmailType|null null: not a template of the emails of the admin
   */
  public static function typeOf(?EmailTemplateInterface $template): ?SystemEmailType
  {
    $keyname = (string) $template?->getKeyname();

    return str_starts_with($keyname, self::KEYNAME_PREFIX) ? SystemEmailType::tryFrom(substr($keyname, \strlen(self::KEYNAME_PREFIX))) : null;
  }

  /**
   * find
   *
   * @param SystemEmailType $type
   *
   * @return EmailTemplateInterface|null
   */
  public function find(SystemEmailType $type): ?EmailTemplateInterface
  {
    return $this->templates->retrieveByKeyname(self::KEYNAME_PREFIX.$type->value);
  }

  /**
   * customize
   * The template of a type, created enabled when it does not exist, with the original content in each language.
   *
   * @param SystemEmailType $type
   *
   * @return EmailTemplateInterface
   */
  public function customize(SystemEmailType $type): EmailTemplateInterface
  {
    if (null !== $template = $this->find($type))
    {
      return $template;
    }
    $languages = [] !== $this->languages ? $this->languages : [$this->defaultLanguage];
    $template = $this->templates->createByLanguage($languages[0]);
    $template->setName($this->emails->subject($type))
      ->setKeyname(self::KEYNAME_PREFIX.$type->value)
      ->setLayout($this->getLayout())
      ->setIsEnabled(true)
      ->setVars($type->vars());
    foreach ($languages as $index => $language)
    {
      $template->setCurrentLanguage($language);
      if ($index > 0)
      {
        $template->createNewTranslateByLanguage();
      }
      $translate = $template->getTranslateCurrent();
      if ($translate instanceof EmailTemplateTranslateInterface)
      {
        $content = $this->emails->content($type, $this->emails->placeholders($type), $language);
        // The sender and the recipient are those of the email of the admin: these columns are not read
        $translate->setEmailFrom('')->setEntitledEmail($content->subject)->setContentEmail($content->html);
      }
    }
    $template->setCurrentLanguage($languages[0]);
    $this->templates->update($template);

    return $template;
  }

  /**
   * restore
   * Goes back to the original content: the template is deleted.
   *
   * @param SystemEmailType $type
   *
   * @return void
   */
  public function restore(SystemEmailType $type): void
  {
    if (null !== $template = $this->find($type))
    {
      $this->templates->delete($template);
    }
  }
}
