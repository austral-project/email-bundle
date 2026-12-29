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

namespace Austral\EmailBundle\EntityManager;

use Austral\Contracts\Entity\EntityInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Repository\EmailTemplateRepository;
use Austral\EntityBundle\EntityManager\EntityManager;
use Doctrine\ORM\EntityManagerInterface as DoctrineEntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Email Template Entity Manager.
 *
 * A template created by this manager has a translation in the current language: the language of the manager, else
 * the language of the current request, else the default language of the application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class EmailTemplateEntityManager extends EntityManager
{
  /**
   * EmailTemplateEntityManager constructor
   *
   * @param DoctrineEntityManagerInterface $doctrineEntityManager
   * @param EventDispatcherInterface       $eventDispatcher
   * @param class-string|null              $class
   * @param RequestStack|null              $requestStack
   * @param string|null                    $defaultLanguage       kernel.default_locale
   * @param string|null                    $defaultLayout         layout of a new template (design-bundle), null: none
   */
  public function __construct(
    DoctrineEntityManagerInterface $doctrineEntityManager,
    EventDispatcherInterface $eventDispatcher,
    ?string $class = null,
    private readonly ?RequestStack $requestStack = null,
    private readonly ?string $defaultLanguage = null,
    private readonly ?string $defaultLayout = null,
  ) {
    parent::__construct($doctrineEntityManager, $eventDispatcher, $class);
  }

  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?EmailTemplateRepository
  {
    return $this->repository instanceof EmailTemplateRepository ? $this->repository : null;
  }

  /**
   * create
   * A new template, with a translation in the current language: the language of the manager, else the language of
   * the current request, else the default language.
   *
   * @param array<string, mixed> $values
   *
   * @return EmailTemplateInterface
   *
   * @throws \LogicException when the class of the manager is not a template
   */
  public function create(array $values = []): EmailTemplateInterface
  {
    return $this->createByLanguage($this->currentLanguage ?? $this->requestStack?->getCurrentRequest()?->getLocale() ?? $this->defaultLanguage, $values);
  }

  /**
   * createByLanguage
   * A new template, with a translation in a language, in the default layout.
   *
   * @param string|null          $language
   * @param array<string, mixed> $values
   *
   * @return EmailTemplateInterface
   *
   * @throws \LogicException when the class of the manager is not a template
   */
  public function createByLanguage(?string $language, array $values = []): EmailTemplateInterface
  {
    $template = parent::create($values);
    if (!$template instanceof EmailTemplateInterface)
    {
      throw new \LogicException(\sprintf('The class "%s" does not implement "%s".', $template::class, EmailTemplateInterface::class));
    }
    $template->setLayout($template->getLayout() ?? $this->defaultLayout);
    $template->setCurrentLanguage($language);
    $template->createNewTranslateByLanguage();

    return $template;
  }

  /**
   * retrieveByKeyname
   *
   * @param string        $keyname
   * @param \Closure|null $closure called with the query builder
   *
   * @return EmailTemplateInterface|null
   */
  public function retrieveByKeyname(string $keyname, ?\Closure $closure = null): ?EmailTemplateInterface
  {
    return $this->getRepository()?->retrieveByKeyname($keyname, $closure);
  }

  /**
   * isKeynameUsed
   *
   * @param string      $keyname  the key, already turned into a key
   * @param string|null $exceptId id of a template left out: the one being edited
   *
   * @return bool
   */
  public function isKeynameUsed(string $keyname, ?string $exceptId = null): bool
  {
    return $this->getRepository()?->isKeynameUsed($keyname, $exceptId) ?? false;
  }

  /**
   * duplicate
   * The copy of a template is disabled and gets a free key (a key is used by one template only): the key of the
   * template followed by "-2", "-3"...
   *
   * @param EntityInterface<object> $sourceObject
   *
   * @return EntityInterface<object>
   */
  public function duplicate(EntityInterface $sourceObject): EntityInterface
  {
    $copy = parent::duplicate($sourceObject);
    if ($copy instanceof EmailTemplateInterface)
    {
      $copy->setKeyname($this->freeKeyname((string) $copy->getKeyname()))->setIsEnabled(false);
    }

    return $copy;
  }

  /**
   * freeKeyname
   *
   * @param string $keyname
   *
   * @return string the key given when no template has it, else the first free one: "key-2", "key-3"...
   */
  private function freeKeyname(string $keyname): string
  {
    $free = $keyname;
    for ($number = 2; '' !== $keyname && $this->isKeynameUsed($free); ++$number)
    {
      $free = substr($keyname, 0, TemplateEmail::KEYNAME_MAX_LENGTH - \strlen("-{$number}"))."-{$number}";
    }

    return $free;
  }
}
