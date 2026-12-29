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

namespace Austral\EmailBundle\Tests\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\Mail\SystemEmailFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\DesignBundle\Email\EmailLayouts;
use Austral\EmailBundle\AustralEmailBundle;
use Austral\EmailBundle\Bridge\Admin\EmailDraftAdmin;
use Austral\EmailBundle\Bridge\Admin\EmailHistoryAdmin;
use Austral\EmailBundle\Bridge\Admin\EmailTemplateAdmin;
use Austral\EmailBundle\Bridge\Admin\Listener\ConfigurationCheckListener;
use Austral\EmailBundle\Bridge\Admin\Listener\SystemEmailListener;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailGuard;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailTemplates;
use Austral\EmailBundle\Bridge\Admin\SystemEmailAdmin;
use Austral\EmailBundle\Bridge\Admin\SystemEmailModules;
use Austral\EmailBundle\Bridge\Design\LayoutEmailVars;
use Austral\EmailBundle\DependencyInjection\AustralEmailExtension;
use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Message\EmailSenderMessage;
use Austral\EmailBundle\Message\EmailSenderMessageHandler;
use Austral\EmailBundle\Services\EmailDelivery;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Services\EmailSender;
use Austral\EmailBundle\Tests\Fixtures\DoctrineExtensionStub;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Tests\Fixtures\FakeBus;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;
use Austral\ToolsBundle\Services\ServicesStatusChecker;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container is compiled
 * or the service is created. This test loads the extension, compiles the container and creates every service of the
 * bundle, with and without the bridge of admin-bundle, on the SQLite database of EmailKit.
 */
final class ContainerTest extends TestCase
{
  private const string ADMIN_BUNDLE = 'Austral\\AdminBundle\\AustralAdminBundle';

  /**
   * Services of the application and of the other bundles, set after the compilation.
   */
  private const array EXTERNAL_SERVICES = [
    'doctrine.orm.entity_manager' => EntityManagerInterface::class,
    'event_dispatcher' => EventDispatcherInterface::class,
    'request_stack' => RequestStack::class,
    'twig' => Environment::class,
    'mailer' => MailerInterface::class,
    'mailer.transports' => TransportInterface::class,
    ServicesStatusChecker::class => ServicesStatusChecker::class,
  ];

  /**
   * Services of admin-bundle and design-bundle given to the bridge, by id.
   */
  private const array ADMIN_SERVICES = [
    SystemEmailFactory::class => SystemEmailFactory::class,
    ModuleRegistry::class => ModuleRegistry::class,
    ModuleAccess::class => ModuleAccess::class,
    CsrfGuard::class => CsrfGuard::class,
    EmailLayouts::class => EmailLayouts::class,
    'security.token_storage' => TokenStorage::class,
  ];

  /**
   * Public aliases: the supported way to get a service from the container.
   */
  private const array PUBLIC_ALIASES = [
    'austral.email.sender' => EmailSender::class,
    'austral.entity_manager.email_history' => EmailHistoryEntityManager::class,
    'austral.entity_manager.email_template' => EmailTemplateEntityManager::class,
  ];

  /**
   * The entities of the tests.
   */
  private const array ENTITIES = ['entities' => ['template' => EmailTemplate::class, 'template_translate' => EmailTemplateTranslate::class, 'history' => EmailHistory::class]];

  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
  }

  /**
   * @return iterable<string, array{class-string, bool}>
   */
  public static function serviceIds(): iterable
  {
    foreach ([false, true] as $withAdmin)
    {
      foreach (self::bundleServices($withAdmin) as $class)
      {
        yield ($withAdmin ? 'with admin: ' : '').$class => [$class, $withAdmin];
      }
    }
  }

  /**
   * @param class-string $class
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class, bool $withAdmin): void
  {
    self::assertInstanceOf($class, $this->compiledContainer(withAdmin: $withAdmin)->get($class));
  }

  public function testTheBundleDefinesNoOtherService(): void
  {
    foreach ([false, true] as $withAdmin)
    {
      $ids = [];
      foreach (self::loadExtension(withAdmin: $withAdmin)->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\EmailBundle\\'))
        {
          $ids[] = $id;
        }
      }
      sort($ids);
      $expected = self::bundleServices($withAdmin);
      sort($expected);

      self::assertSame($expected, $ids);
    }
  }

  public function testOnlyTheDocumentedAliasesArePublic(): void
  {
    $container = self::loadExtension(withAdmin: true);

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\EmailBundle\\'))
      {
        self::assertFalse($definition->isPublic(), \sprintf('The service "%s" must be private.', $id));
      }
    }
    $aliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with((string) $alias, 'Austral\\EmailBundle\\'))
      {
        self::assertTrue($alias->isPublic(), \sprintf('The alias "%s" must be public.', $id));
        $aliases[$id] = (string) $alias;
      }
    }
    ksort($aliases);

    self::assertSame(self::PUBLIC_ALIASES, $aliases);
  }

  public function testThePublicAliasesCanBeFetched(): void
  {
    $container = $this->compiledContainer(publicServices: false);

    foreach (self::PUBLIC_ALIASES as $alias => $class)
    {
      self::assertInstanceOf($class, $container->get($alias));
    }
  }

  public function testTheEntityManagersUseTheClassesOfTheApplication(): void
  {
    $container = $this->compiledContainer();

    $templates = $container->get(EmailTemplateEntityManager::class);
    $histories = $container->get(EmailHistoryEntityManager::class);
    self::assertInstanceOf(EmailTemplateEntityManager::class, $templates);
    self::assertInstanceOf(EmailHistoryEntityManager::class, $histories);
    self::assertSame(EmailTemplate::class, $templates->getClass());
    self::assertSame(EmailHistory::class, $histories->getClass());
    self::assertInstanceOf(EmailTemplate::class, $templates->create());
  }

  public function testTheAnonymizationIsGivenToTheServicesThatWriteTheHistory(): void
  {
    $container = self::loadExtension();

    self::assertSame('%austral_email.history.anonymize%', $container->getDefinition(EmailDelivery::class)->getArgument('$anonymize'));
    self::assertSame('%austral_email.history.anonymize%', $container->getDefinition(EmailSender::class)->getArgument('$historyAnonymize'));
    self::assertSame('%austral_email.template_paths%', $container->getDefinition(EmailRenderer::class)->getArgument('$templatePaths'));
    self::assertSame('translator', (string) self::loadExtension(withAdmin: true)->getDefinition(EmailTemplateAdmin::class)->getArgument('$translator'));
  }

  public function testTheHandlerOfTheWorker(): void
  {
    $definition = self::loadExtension()->getDefinition(EmailSenderMessageHandler::class);

    self::assertSame([['handles' => EmailSenderMessage::class]], $definition->getTag('messenger.message_handler'));
  }

  public function testTheBundleAddsNoCompilerPass(): void
  {
    $container = self::loadExtension();
    $passes = array_map(static fn (object $pass): string => $pass::class, $container->getCompilerPassConfig()->getPasses());

    self::assertSame([], array_values(array_filter($passes, static fn (string $class): bool => str_starts_with($class, 'Austral\\EmailBundle\\'))), 'The routing of Messenger is done by the recipe, resolve_target_entities by prepend().');
  }

  public function testTheBusAndTheLoggerAreOptional(): void
  {
    $definition = self::loadExtension()->getDefinition(EmailSender::class);
    self::assertSame('messenger.default_bus', (string) $definition->getArgument('$bus'));
    self::assertSame('logger', (string) $definition->getArgument('$logger'));

    $withoutBus = $this->compiledContainer()->get(EmailSender::class);
    self::assertInstanceOf(EmailSender::class, $withoutBus);
    self::assertFalse($withoutBus->isMessengerEnabled());

    $withBus = $this->compiledContainer(withBus: true)->get(EmailSender::class);
    self::assertInstanceOf(EmailSender::class, $withBus);
    self::assertTrue($withBus->isMessengerEnabled());
  }

  public function testTheParameters(): void
  {
    $container = self::loadExtension([[
      'async' => false,
      'create_not_exist' => false,
      'history' => ['enabled' => false, 'anonymize' => false],
      'defaults' => ['from' => 'no-reply@austral.dev', 'to' => 'admin_email', 'vars' => ['admin_email' => 'admin@austral.dev']],
    ]]);

    self::assertSame(EmailTemplate::class, $container->getParameter('austral.entity.email_template.class'));
    self::assertSame(EmailTemplateTranslate::class, $container->getParameter('austral.entity.email_template_translate.class'));
    self::assertSame(EmailHistory::class, $container->getParameter('austral.entity.email_history.class'));
    self::assertFalse($container->getParameter('austral_email.async'));
    self::assertFalse($container->getParameter('austral_email.create_not_exist'));
    self::assertFalse($container->getParameter('austral_email.history.enabled'));
    self::assertFalse($container->getParameter('austral_email.history.anonymize'));
    self::assertSame(['from' => 'no-reply@austral.dev', 'to' => 'admin_email', 'to_cc' => null, 'to_cci' => null], $container->getParameter('austral_email.defaults'));
    self::assertSame(['admin_email' => 'admin@austral.dev'], $container->getParameter('austral_email.defaults.vars'));
    self::assertSame(['email/'], $container->getParameter('austral_email.template_paths'));
    self::assertFalse($container->hasParameter('austral_email.async_command'), 'Removed in 4.0.');
  }

  public function testTheAdminBridgeIsLoadedOnlyWithAdminBundle(): void
  {
    $withoutAdmin = self::loadExtension();
    $withAdmin = self::loadExtension(withAdmin: true);

    foreach ([EmailTemplateAdmin::class, EmailHistoryAdmin::class] as $class)
    {
      self::assertFalse($withoutAdmin->hasDefinition($class));
      self::assertSame([[]], $withAdmin->getDefinition($class)->getTag('austral.admin'), $class);
    }
    self::assertFalse($withoutAdmin->hasDefinition(ConfigurationCheckListener::class));
    self::assertSame([['event' => 'austral.admin.configuration_check']], $withAdmin->getDefinition(ConfigurationCheckListener::class)->getTag('kernel.event_listener'));
  }

  public function testTheLayoutsAreGivenOnlyWithDesignBundle(): void
  {
    $without = self::loadExtension();
    self::assertFalse($without->hasDefinition(LayoutEmailVars::class));

    $with = self::loadExtension(withDesign: true);
    self::assertSame([['priority' => 100]], $with->getDefinition(LayoutEmailVars::class)->getTag(EmailVarsProviderInterface::TAG));
    self::assertSame(EmailLayouts::class, (string) $with->getDefinition(EmailRenderer::class)->getArgument('$layouts'));
    self::assertSame('%austral_design.email.default_layout%', $with->getDefinition(EmailTemplateEntityManager::class)->getArgument('$defaultLayout'));
  }

  public function testTheModulesAreAddedToTheAdmin(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new AustralAdminExtension());
    new AustralEmailExtension()->prepend($container);

    $email = $container->getExtensionConfig('austral_admin')[0]['modules']['email'] ?? null;
    self::assertIsArray($email);
    self::assertSame('email', $email['route']);
    $template = $email['children']['template'];
    self::assertSame('template', $template['route']);
    self::assertSame(EmailTemplateAdmin::class, $template['class']);
    self::assertSame('austral.entity_manager.email_template', $template['entity_manager']);
    self::assertSame([
      'preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'is_internal' => false, 'target' => '_blank'],
      'send-email' => ['method' => 'sendEmail', 'picto' => 'austral-picto/send'],
    ], $template['extendActions'], 'The long form: the picto of the buttons; the preview opens the email alone in a new tab.');
    $history = $email['children']['history'];
    self::assertSame('history', $history['route']);
    self::assertSame(EmailHistoryAdmin::class, $history['class']);
    self::assertSame('austral.entity_manager.email_history', $history['entity_manager']);
    self::assertSame([
      'show' => ['method' => 'show', 'picto' => 'austral-picto/eye'],
      'preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'is_internal' => false, 'target' => '_blank'],
      'send-email' => ['method' => 'sendEmail', 'picto' => 'austral-picto/refresh'],
    ], $history['extendActions']);
    self::assertSame(['create', 'edit', 'duplicate', 'toggle', 'sort'], $history['disabledActions'], 'The history is written by EmailSender only.');
  }

  public function testTheInterfacesOfTheAssociationsAreResolvedToTheEntitiesOfTheApplication(): void
  {
    $container = new ContainerBuilder();
    new AustralEmailExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('doctrine'), 'Without DoctrineBundle: nothing.');

    $container->registerExtension(new DoctrineExtensionStub());
    new AustralEmailExtension()->prepend($container);
    self::assertSame([[
      'orm' => ['resolve_target_entities' => [
        EmailTemplateInterface::class => 'App\Entity\Austral\EmailBundle\EmailTemplate',
        EmailTemplateTranslateInterface::class => 'App\Entity\Austral\EmailBundle\EmailTemplateTranslate',
        EmailHistoryInterface::class => 'App\Entity\Austral\EmailBundle\EmailHistory',
      ]],
    ]], $container->getExtensionConfig('doctrine'));

    $configured = new ContainerBuilder();
    $configured->registerExtension(new DoctrineExtensionStub());
    $configured->registerExtension($extension = new AustralEmailExtension());
    $configured->loadFromExtension('austral_email', self::ENTITIES);
    $extension->prepend($configured);
    self::assertSame(
      [EmailTemplateInterface::class => EmailTemplate::class, EmailTemplateTranslateInterface::class => EmailTemplateTranslate::class, EmailHistoryInterface::class => EmailHistory::class],
      $configured->getExtensionConfig('doctrine')[0]['orm']['resolve_target_entities'],
    );
  }

  public function testTheXmlNamespace(): void
  {
    self::assertSame('https://austral.dev/schema/dic/austral_email', new AustralEmailExtension()->getNamespace());
  }

  public function testTheBundleHasTheModernStructure(): void
  {
    $bundle = new AustralEmailBundle();

    self::assertSame(realpath(__DIR__.'/../..'), realpath($bundle->getPath()));
    self::assertInstanceOf(AustralEmailExtension::class, $bundle->getContainerExtension());
    foreach (['config/services.yaml', 'config/bridge/admin.yaml', 'translations/austral.en.yaml', 'translations/austral.fr.yaml', 'src/Bridge/Admin/austral_admin.yaml'] as $file)
    {
      self::assertFileExists(__DIR__.'/../../'.$file);
    }
    foreach (['email-draft', 'email-history', 'email-layout', 'email-preview', 'email-recipient', 'email-send', 'email-system', 'email-vars'] as $component)
    {
      self::assertFileExists(__DIR__."/../../templates/admin/{$component}/{$component}.html.twig");
    }
  }

  /**
   * @return list<string>
   */
  private static function bundleServices(bool $withAdmin): array
  {
    $services = [
      EmailTemplateEntityManager::class,
      EmailHistoryEntityManager::class,
      EmailRenderer::class,
      EmailDelivery::class,
      EmailSender::class,
      EmailSenderMessageHandler::class,
    ];
    if ($withAdmin)
    {
      $services[] = EmailTemplateAdmin::class;
      $services[] = EmailHistoryAdmin::class;
      $services[] = ConfigurationCheckListener::class;
      $services[] = SystemEmailGuard::class;
      $services[] = SystemEmailTemplates::class;
      $services[] = SystemEmailModules::class;
      $services[] = SystemEmailAdmin::class;
      $services[] = EmailDraftAdmin::class;
      $services[] = SystemEmailListener::class;
    }

    return $services;
  }

  /**
   * The services that the bundle needs from the application are added as minimal definitions.
   *
   * @param list<array<string, mixed>> $configs
   */
  private static function loadExtension(array $configs = [], bool $withAdmin = false, bool $withBus = false, bool $withDesign = false): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', ($withAdmin ? ['AustralAdminBundle' => self::ADMIN_BUNDLE] : []) + ($withDesign ? ['AustralDesignBundle' => AustralDesignBundle::class] : []));
    $container->setParameter('kernel.default_locale', 'fr');
    foreach (self::EXTERNAL_SERVICES as $id => $class)
    {
      $container->setDefinition($id, new Definition($class)->setSynthetic(true)->setPublic(true));
    }
    $container->setDefinition('logger', new Definition(LoggerInterface::class)->setSynthetic(true)->setPublic(true));
    if ($withBus)
    {
      $container->setDefinition('messenger.default_bus', new Definition(MessageBusInterface::class)->setSynthetic(true)->setPublic(true));
    }
    if ($withAdmin)
    {
      $container->setParameter('austral_admin.languages.content', ['fr', 'en']);
      $container->setDefinition('austral.admin.url_generator', new Definition(AdminUrlGenerator::class)->setSynthetic(true)->setPublic(true));
      $container->setDefinition('translator', new Definition(TranslatorInterface::class)->setSynthetic(true)->setPublic(true));
      $container->setParameter('austral_design.email.default_layout', 'framed');
      $container->setParameter('austral_admin.mail.layout', null);
      foreach (self::ADMIN_SERVICES as $id => $class)
      {
        $container->setDefinition($id, new Definition($class)->setSynthetic(true)->setPublic(true));
      }
    }

    new AustralEmailBundle()->build($container);
    $configs[] = self::ENTITIES;
    new AustralEmailExtension()->load($configs, $container);

    return $container;
  }

  /**
   * @param list<array<string, mixed>> $configs
   */
  private function compiledContainer(array $configs = [], bool $withAdmin = false, bool $publicServices = true, bool $withBus = false): ContainerBuilder
  {
    $container = self::loadExtension($configs, $withAdmin, $withBus);
    if ($publicServices)
    {
      foreach ($container->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\EmailBundle\\'))
        {
          $definition->setPublic(true);
        }
      }
    }
    $container->compile();
    $container->set('doctrine.orm.entity_manager', $this->kit->doctrine);
    $container->set('event_dispatcher', $this->kit->dispatcher);
    $container->set('request_stack', $this->kit->requestStack);
    $container->set('twig', $this->kit->twig);
    $container->set('mailer', $this->kit->mailer);
    $container->set('mailer.transports', $this->kit->transport);
    $container->set(ServicesStatusChecker::class, $this->kit->statusChecker);
    $container->set('logger', $this->kit->logger);
    if ($withBus)
    {
      $container->set('messenger.default_bus', new FakeBus());
    }
    if ($withAdmin)
    {
      $container->set('austral.admin.url_generator', new AdminUrlGenerator($this->createStub(UrlGeneratorInterface::class)));
      $container->set('translator', new IdentityTranslator());
      foreach (self::ADMIN_SERVICES as $id => $class)
      {
        $container->set($id, new \ReflectionClass($class)->newInstanceWithoutConstructor());
      }
    }

    return $container;
  }
}
