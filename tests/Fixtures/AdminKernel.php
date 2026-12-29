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

namespace Austral\EmailBundle\Tests\Fixtures;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EmailBundle\AustralEmailBundle;
use Austral\EmailBundle\Event\EmailPreviewVarsEvent;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Tests\Fixtures\Security\Group;
use Austral\EmailBundle\Tests\Fixtures\Security\Role;
use Austral\EmailBundle\Tests\Fixtures\Security\User;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests of the bridge with admin-bundle: the admin on SQLite, with security-bundle
 * for the users, the modules of the emails and the test mailer of Symfony. Two other environments:
 * - "languages": the content of the admin is in French and in English;
 * - "queue": the project routes the emails of the mailer (SendEmailMessage) to a transport of Messenger.
 */
final class AdminKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralHttpBundle();
    yield new AustralEntityFileBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    // The templates of the admin are those of the design system
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
    yield new AustralEmailBundle();
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    return sys_get_temp_dir().'/austral-email-admin-tests/'.$this->environment.'/cache';
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-email-admin-tests/'.$this->environment.'/logs';
  }

  /**
   * getDatabasePath
   *
   * @return string
   */
  public function getDatabasePath(): string
  {
    return \dirname($this->getCacheDir()).'/test.sqlite';
  }

  /**
   * build
   *
   * symfony/form is only a dev dependency here (pulled by admin-bundle) while symfony/twig-bundle is not: TwigBundle
   * then considers the form unavailable and does not define "twig.extension.form", but FrameworkBundle enables the form.
   * The pass loads the form services of TwigBundle before its ExtensionPass (priority 10) needs them.
   *
   * {@inheritDoc}
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      /**
       * {@inheritDoc}
       */
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form'))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        // symfony/http-client is only a dev dependency here: enabled by hand for the RecaptchaValidator of form-bundle
        'http_client' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        // asset() of the layout of the admin: symfony/asset comes with admin-bundle, not enabled by itself here
        'assets' => true,
        // The emails sent are kept by the test mailer (assertEmailCount())
        'mailer' => ['dsn' => 'null://null'],
      ]);
      if ('queue' === $this->environment)
      {
        $container->loadFromExtension('framework', ['messenger' => [
          'transports' => ['async' => 'in-memory://'],
          'routing' => [SendEmailMessage::class => 'async'],
        ]]);
      }
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getDatabasePath()],
        'orm' => self::nativeLazyObjects() + [
          'mappings' => [
            'Email' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\EmailBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
            'Security' => ['type' => 'attribute', 'dir' => __DIR__.'/Security', 'prefix' => 'Austral\EmailBundle\Tests\Fixtures\Security', 'is_bundle' => false],
          ],
        ],
      ]);
      $container->loadFromExtension('austral_email', [
        'async' => false,
        'history' => ['anonymize' => 'mail' === $this->environment],
        'defaults' => ['from' => 'no-reply@austral.dev', 'vars' => ['site' => 'Austral']],
        'entities' => ['template' => EmailTemplate::class, 'template_translate' => EmailTemplateTranslate::class, 'history' => EmailHistory::class],
      ]);
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'form_login' => [
              'login_path' => 'austral_admin_security_login',
              'check_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      // The build of the admin (austral_admin_styles(), austral_admin_scripts()): an entrypoints.json of test
      $container->loadFromExtension('austral_admin', ['build' => __DIR__.'/build/entrypoints.json']
        + ('mail' === $this->environment ? ['mail' => ['from' => 'admin@austral.dev']] : [])
        + ('languages' === $this->environment ? ['languages' => ['content' => ['fr', 'en']]] : []));

      // The example values of the preview of a template, given by the application
      $container->register(PreviewVarsListener::class, PreviewVarsListener::class)
        ->addTag('kernel.event_listener', ['event' => EmailPreviewVarsEvent::NAME]);

      // The critical errors only (a 500, not the expected 403 / 404 / 405) on the output of the tests: the exception
      // behind a 500 is shown with the failure
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
    });
  }

  /**
   * {@inheritDoc}
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
  }

  /**
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  private static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }
}
