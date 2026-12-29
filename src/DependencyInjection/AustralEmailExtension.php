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

namespace Austral\EmailBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\DesignBundle\Email\EmailLayouts;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Email Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralEmailExtension extends Extension implements PrependExtensionInterface
{
  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // The modules of the admin and the interfaces of the associations are added before the configuration of the
    // application.
    // Bridge: the modules of the emails in admin-bundle, when it is enabled.
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
    }
    if (!$container->hasExtension('doctrine'))
    {
      return;
    }
    $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig($this->getAlias()));
    $container->prependExtensionConfig('doctrine', [
      'orm' => [
        'resolve_target_entities' => [
          EmailTemplateInterface::class => $config['entities']['template'],
          EmailTemplateTranslateInterface::class => $config['entities']['template_translate'],
          EmailHistoryInterface::class => $config['entities']['history'],
        ],
      ],
    ]);
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $container->setParameter('austral.entity.email_template.class', $config['entities']['template']);
    $container->setParameter('austral.entity.email_template_translate.class', $config['entities']['template_translate']);
    $container->setParameter('austral.entity.email_history.class', $config['entities']['history']);
    $container->setParameter('austral_email.async', $config['async']);
    $container->setParameter('austral_email.create_not_exist', $config['create_not_exist']);
    $container->setParameter('austral_email.history.enabled', $config['history']['enabled']);
    $container->setParameter('austral_email.history.anonymize', $config['history']['anonymize']);
    $container->setParameter('austral_email.defaults', [
      'from' => $config['defaults']['from'],
      'to' => $config['defaults']['to'],
      'to_cc' => $config['defaults']['to_cc'],
      'to_cci' => $config['defaults']['to_cci'],
    ]);
    $container->setParameter('austral_email.defaults.vars', $config['defaults']['vars']);
    $container->setParameter('austral_email.template_paths', $config['template_paths']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    // The variables of every email given by the application, read when the email is sent
    $container->registerForAutoconfiguration(EmailVarsProviderInterface::class)->addTag(EmailVarsProviderInterface::TAG);
    if ($this->isBundleEnabled($container, 'AustralDesignBundle'))
    {
      $loader->load('bridge/design.yaml');
      $container->getDefinition(EmailRenderer::class)->setArgument('$layouts', new Reference(EmailLayouts::class));
      $container->getDefinition(EmailTemplateEntityManager::class)->setArgument('$defaultLayout', '%austral_design.email.default_layout%');
    }
    if ($this->isBundleEnabled($container, 'AustralAdminBundle'))
    {
      $loader->load('bridge/admin.yaml');
    }
  }

  /**
   * isBundleEnabled
   *
   * @param ContainerBuilder $container
   * @param string           $name      name of the bundle in kernel.bundles
   *
   * @return bool
   */
  private function isBundleEnabled(ContainerBuilder $container, string $name): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && isset($bundles[$name]);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_email';
  }
}
