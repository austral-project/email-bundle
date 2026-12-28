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

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\EntityManager\EmailHistoryEntityManager;
use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Message\EmailSenderMessageHandler;
use Austral\EmailBundle\Services\EmailDelivery;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Services\EmailSender;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;
use Austral\ToolsBundle\Services\ServicesStatusChecker;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The services of the bundle on a SQLite database (the entities of Fixtures/Entity), built as the container of the
 * bundle builds them: a fake mailer, the Twig templates of the tests in an ArrayLoader and the state of the worker
 * of Messenger kept by the real ServicesStatusChecker of tools-bundle in an ArrayAdapter.
 */
final class EmailKit
{
  /**
   * Variables of austral_email.defaults.vars of the tests.
   */
  public const array DEFAULT_VARS = ['site' => 'Austral', 'admin_email' => 'admin@austral.dev'];

  /**
   * Prefixes of austral_email.template_paths of the tests.
   */
  public const array TEMPLATE_PATHS = ['emails/'];

  /**
   * @var string
   */
  public readonly string $path;

  /**
   * @var string
   */
  public readonly string $projectDir;

  /**
   * @var EntityManagerInterface
   */
  public readonly EntityManagerInterface $doctrine;

  /**
   * @var EventDispatcher
   */
  public readonly EventDispatcher $dispatcher;

  /**
   * @var RequestStack
   */
  public readonly RequestStack $requestStack;

  /**
   * @var FakeMailer
   */
  public readonly FakeMailer $mailer;

  /**
   * @var FakeTransport
   */
  public readonly FakeTransport $transport;

  /**
   * @var ArrayLoader
   */
  public readonly ArrayLoader $twigTemplates;

  /**
   * @var Environment
   */
  public readonly Environment $twig;

  /**
   * @var EmailTemplateEntityManager
   */
  public readonly EmailTemplateEntityManager $templates;

  /**
   * @var EmailHistoryEntityManager
   */
  public readonly EmailHistoryEntityManager $histories;

  /**
   * @var EmailRenderer
   */
  public readonly EmailRenderer $renderer;

  /**
   * @var MemoryLogger
   */
  public readonly MemoryLogger $logger;

  /**
   * @var EmailDelivery
   */
  public readonly EmailDelivery $delivery;

  /**
   * @var ServicesStatusChecker
   */
  public readonly ServicesStatusChecker $statusChecker;

  /**
   * EmailKit constructor
   *
   * @param bool                             $anonymize     austral_email.history.anonymize
   * @param array<string, mixed>             $defaultVars   austral_email.defaults.vars
   * @param list<EmailVarsProviderInterface> $varsProviders services tagged austral_email.vars_provider
   */
  public function __construct(public readonly bool $anonymize = false, array $defaultVars = self::DEFAULT_VARS, array $varsProviders = [])
  {
    $path = tempnam(sys_get_temp_dir(), 'austral_email_');
    if (false === $path)
    {
      throw new \RuntimeException('No temporary file.');
    }
    $this->path = $path;
    $this->projectDir = $path.'.project';

    $config = new Configuration();
    $config->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/Entity']));
    $config->enableNativeLazyObjects(true);
    $resolver = new ResolveTargetEntityListener();
    $resolver->addResolveTargetEntity(EmailTemplateInterface::class, EmailTemplate::class, []);
    $resolver->addResolveTargetEntity(EmailTemplateTranslateInterface::class, EmailTemplateTranslate::class, []);
    $resolver->addResolveTargetEntity(EmailHistoryInterface::class, EmailHistory::class, []);
    $eventManager = new EventManager();
    $eventManager->addEventListener([Events::loadClassMetadata, Events::onClassMetadataNotFound], $resolver);
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->path], $config);
    $this->doctrine = new EntityManager($connection, $config, $eventManager);
    new SchemaTool($this->doctrine)->createSchema($this->doctrine->getMetadataFactory()->getAllMetadata());

    $this->dispatcher = new EventDispatcher();
    $this->requestStack = new RequestStack();
    $this->mailer = new FakeMailer();
    $this->transport = new FakeTransport($this->mailer);
    $this->logger = new MemoryLogger();
    $this->twigTemplates = new ArrayLoader();
    $this->twig = new Environment($this->twigTemplates, ['strict_variables' => true]);
    $this->templates = new EmailTemplateEntityManager($this->doctrine, $this->dispatcher, EmailTemplate::class, $this->requestStack, 'fr');
    $this->histories = new EmailHistoryEntityManager($this->doctrine, $this->dispatcher, EmailHistory::class);
    $this->renderer = new EmailRenderer($this->twig, $this->dispatcher, $defaultVars, self::TEMPLATE_PATHS, $varsProviders);
    $this->delivery = new EmailDelivery($this->mailer, $this->renderer, $this->histories, $this->doctrine, $anonymize, $this->logger, $this->transport);
    $this->statusChecker = new ServicesStatusChecker(new ArrayAdapter());
  }

  /**
   * __destruct
   */
  public function __destruct()
  {
    $this->doctrine->getConnection()->close();
    foreach ([$this->path, $this->projectDir.'/var/services.status'] as $file)
    {
      if (is_file($file))
      {
        unlink($file);
      }
    }
    foreach ([$this->projectDir.'/var', $this->projectDir] as $folder)
    {
      if (is_dir($folder))
      {
        rmdir($folder);
      }
    }
  }

  /**
   * sender
   * The sender of the bundle, the options of the configuration given (the anonymization of the kit by default).
   *
   * @param bool                                                                                   $async
   * @param bool                                                                                   $createNotExist
   * @param bool                                                                                   $historyEnabled
   * @param bool|null                                                                              $historyAnonymize
   * @param array{from?: string|null, to?: string|null, to_cc?: string|null, to_cci?: string|null} $defaults
   * @param MessageBusInterface|null                                                               $bus
   *
   * @return EmailSender
   */
  public function sender(bool $async = false, bool $createNotExist = true, bool $historyEnabled = true, ?bool $historyAnonymize = null, array $defaults = [], ?MessageBusInterface $bus = null): EmailSender
  {
    return new EmailSender($this->templates, $this->histories, $this->delivery, $this->renderer, $this->statusChecker, $this->requestStack, 'fr', $async, $createNotExist, $historyEnabled, $historyAnonymize ?? $this->anonymize, $defaults, $bus, $this->logger);
  }

  /**
   * handler
   *
   * @return EmailSenderMessageHandler
   */
  public function handler(): EmailSenderMessageHandler
  {
    return new EmailSenderMessageHandler($this->templates, $this->histories, $this->delivery, $this->logger);
  }

  /**
   * worker
   * The state of the worker "messenger:consume", as its heartbeat gives it (WorkerHeartbeatListener of tools-bundle).
   *
   * @param bool $running
   *
   * @return void
   */
  public function worker(bool $running): void
  {
    if ($running)
    {
      $this->statusChecker->beat(EmailSender::WORKER_COMMAND);
    }
    else
    {
      $this->statusChecker->stop(EmailSender::WORKER_COMMAND);
    }
  }

  /**
   * template
   * A template saved with a translation by language: the values of a translation are its setters without "set".
   *
   * @param string                              $keyname
   * @param array<string, array<string, mixed>> $translates by language
   * @param bool                                $enabled
   * @param string                              $type
   *
   * @return EmailTemplate
   */
  public function template(string $keyname = 'contact', array $translates = [], bool $enabled = true, string $type = EmailTemplateInterface::TYPE_WYSIWYG): EmailTemplate
  {
    $translates = $translates ?: ['fr' => []];
    $template = null;
    foreach ($translates as $language => $values)
    {
      if (null === $template)
      {
        $template = $this->templates->createByLanguage($language);
      }
      else
      {
        $template->setCurrentLanguage($language);
        $template->createNewTranslateByLanguage();
      }
      $translate = $template->getTranslateCurrent();
      if (!$translate instanceof EmailTemplateTranslate)
      {
        throw new \LogicException('No translation.');
      }
      $values += [
        'EmailFrom' => 'no-reply@austral.dev',
        'EmailsTo' => ['%email%'],
        'EntitledEmail' => "Hello %name% ({$language})",
        'ContentEmail' => "<p>Hello %name%, from %site% ({$language})</p>",
      ];
      foreach ($values as $setter => $value)
      {
        $translate->{"set{$setter}"}($value);
      }
    }
    if (!$template instanceof EmailTemplate)
    {
      throw new \LogicException('No template.');
    }
    $template->setName(ucfirst($keyname))->setKeyname($keyname)->setIsEnabled($enabled)->setType($type);
    $this->templates->update($template);

    return $template;
  }

  /**
   * history
   * The only history of the database, read again.
   *
   * @return EmailHistory
   */
  public function history(): EmailHistory
  {
    $histories = $this->histories();
    if (1 !== \count($histories))
    {
      throw new \LogicException(\sprintf('%d histories, 1 expected.', \count($histories)));
    }

    return $histories[0];
  }

  /**
   * histories
   *
   * @return list<EmailHistory>
   */
  public function histories(): array
  {
    /** @var list<EmailHistory> $histories */
    $histories = $this->doctrine->getRepository(EmailHistory::class)->findAll();

    return $histories;
  }

  /**
   * statuses
   * The statuses of the log of a history.
   *
   * @param EmailHistoryInterface $history
   *
   * @return list<string>
   */
  public static function statuses(EmailHistoryInterface $history): array
  {
    return array_map(static fn (array $log): string => $log['status'], $history->getLogs());
  }

  /**
   * persist
   *
   * @param object $entity
   *
   * @return void
   */
  public function persist(object $entity): void
  {
    $this->doctrine->persist($entity);
    $this->doctrine->flush();
  }

  /**
   * clear
   * The next reads come from the database, not from the identity map.
   *
   * @return void
   */
  public function clear(): void
  {
    $this->doctrine->clear();
  }
}
