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

namespace Austral\EmailBundle\Entity;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Email Template.
 *
 * The entity of the application extends it (src/Skeleton/Entity/EmailTemplate.php) and gives the class of its
 * translations (getTranslateClassname()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class EmailTemplate extends Entity implements EmailTemplateInterface
{
  /** @use EntityTranslateMasterTrait<object> */
  use EntityTranslateMasterTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: EmailTemplateTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_enabled', type: Types::BOOLEAN, nullable: true, options: ['default' => false])]
  protected bool $isEnabled = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'type', type: Types::STRING, length: 255)]
  protected ?string $type = self::TYPE_WYSIWYG;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'layout', type: Types::STRING, length: 64, nullable: true)]
  protected ?string $layout = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: Types::STRING, length: 255)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: Types::STRING, length: 255)]
  protected ?string $keyname = null;

  /**
   * @var list<mixed>
   */
  #[ORM\Column(name: 'vars', type: Types::JSON)]
  protected array $vars = [];

  /**
   * EmailTemplate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->name ?? '';
  }

  /**
   * createNewTranslateByLanguage
   * A new translation (class of getTranslateClassname()) in the current language, the referent when it is the
   * first one.
   *
   * @return TranslateChildInterface<object>
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    $translate = new $class();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): ?string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(?string $name): static
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getKeyname(): ?string
  {
    return $this->keyname;
  }

  /**
   * {@inheritDoc}
   */
  public function setKeyname(?string $keyname): static
  {
    $this->keyname = null !== $keyname ? $this->keynameGenerator($keyname) : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsEnabled(): bool
  {
    return $this->isEnabled;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsEnabled(bool $isEnabled): static
  {
    $this->isEnabled = $isEnabled;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLayout(): ?string
  {
    return $this->layout;
  }

  /**
   * {@inheritDoc}
   */
  public function setLayout(?string $layout): static
  {
    $this->layout = '' !== $layout ? $layout : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getType(): ?string
  {
    return $this->type;
  }

  /**
   * {@inheritDoc}
   */
  public function setType(?string $type): static
  {
    $this->type = $type;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getVars(): array
  {
    return array_values(array_filter($this->vars, \is_string(...)));
  }

  /**
   * {@inheritDoc}
   */
  public function setVars(array $vars): static
  {
    $this->vars = array_values(array_unique(array_filter($vars, static fn (string $var): bool => '' !== $var)));

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function addVar(string $var): static
  {
    if ('' !== $var && !\in_array($var, $this->vars, true))
    {
      $this->vars[] = $var;
    }

    return $this;
  }
}
