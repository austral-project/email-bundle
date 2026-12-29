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

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailTemplates;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;

/**
 * Austral System Email Modules.
 *
 * The links and the rights between the module of the emails of the admin and the one of the templates: the template of an
 * email of the admin is edited in the module of the templates, by a user who may customize these emails only
 * (ROLE_EMAIL_SYSTEM_CUSTOMIZE). They hold the links that log in: the right to edit the other emails is not enough.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SystemEmailModules
{
  /**
   * SystemEmailModules constructor
   *
   * @param ModuleRegistry    $registry
   * @param ModuleAccess      $access
   * @param AdminUrlGenerator $urls
   */
  public function __construct(
    private readonly ModuleRegistry $registry,
    private readonly ModuleAccess $access,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * canCustomize
   *
   * @return bool
   */
  public function canCustomize(): bool
  {
    return $this->isGranted(SystemEmailAdmin::MODULE, SystemEmailAdmin::ACTION_CUSTOMIZE);
  }

  /**
   * canEdit
   *
   * @return bool he can customize the emails of the admin, and edit a template
   */
  public function canEdit(): bool
  {
    return $this->canCustomize() && $this->isGranted(SystemEmailAdmin::TEMPLATES_MODULE, ModuleAction::EDIT);
  }

  /**
   * editUrl
   *
   * @param EmailTemplateInterface $template
   *
   * @return string|null null when the user cannot edit it
   */
  public function editUrl(EmailTemplateInterface $template): ?string
  {
    return $this->canEdit() ? $this->urls->definition($this->registry->get(SystemEmailAdmin::TEMPLATES_MODULE), ModuleAction::EDIT, ['id' => $template->getId()]) : null;
  }

  /**
   * systemUrl
   *
   * @param string                      $action
   * @param EmailTemplateInterface|null $template
   *
   * @return string|null URL of an action on the email of a template, null when it is not granted
   */
  public function systemUrl(string $action, ?EmailTemplateInterface $template): ?string
  {
    $type = SystemEmailTemplates::typeOf($template);

    return null !== $type && $this->isGranted(SystemEmailAdmin::MODULE, $action)
      ? $this->urls->definition($this->registry->get(SystemEmailAdmin::MODULE), $action, ['type' => $type->value])
      : null;
  }

  /**
   * draftUrl
   *
   * @return string|null URL of the preview of the texts being written, null when the module is disabled or not granted
   */
  public function draftUrl(): ?string
  {
    return $this->isGranted(EmailDraftAdmin::MODULE, ModuleAction::LIST) ? $this->urls->definition($this->registry->get(EmailDraftAdmin::MODULE)) : null;
  }

  /**
   * isGranted
   *
   * @param string $path
   * @param string $action
   *
   * @return bool
   */
  private function isGranted(string $path, string $action): bool
  {
    return $this->registry->has($path) && $this->access->isGranted($this->registry->get($path), $action);
  }
}
