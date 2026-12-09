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

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\Model\EmailAddress;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Email Template Translate.
 *
 * The texts of a template in one language. The addresses are kept as JSON lists of strings (serialized objects
 * in 3.1).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class EmailTemplateTranslate extends Entity implements EmailTemplateTranslateInterface
{
  /** @use EntityTranslateChildTrait<object> */
  use EntityTranslateChildTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: EmailTemplateInterface::class, inversedBy: 'translates', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'has_template', type: Types::BOOLEAN, nullable: true)]
  protected bool $hasTemplate = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'template_path', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $templatePath = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'entitled_email', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $entitledEmail = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'contentEmail', type: Types::TEXT, nullable: true)]
  protected ?string $contentEmail = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'email_from', type: Types::STRING, length: 255)]
  protected ?string $emailFrom = null;

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'emails_to', type: Types::JSON)]
  protected array $emailsTo = [];

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'emails_to_cc', type: Types::JSON, nullable: true)]
  protected ?array $emailsToCc = [];

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'emails_to_cci', type: Types::JSON, nullable: true)]
  protected ?array $emailsToCci = [];

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'email_reply_to', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $emailReplyTo = null;

  /**
   * EmailTemplateTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->id;
  }

  /**
   * {@inheritDoc}
   */
  public function getHasTemplate(): bool
  {
    return $this->hasTemplate;
  }

  /**
   * {@inheritDoc}
   */
  public function setHasTemplate(bool $hasTemplate): static
  {
    $this->hasTemplate = $hasTemplate;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTemplatePath(): ?string
  {
    return $this->templatePath;
  }

  /**
   * {@inheritDoc}
   */
  public function setTemplatePath(?string $templatePath): static
  {
    $this->templatePath = $templatePath;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEntitledEmail(): ?string
  {
    return $this->entitledEmail;
  }

  /**
   * {@inheritDoc}
   */
  public function setEntitledEmail(?string $entitledEmail): static
  {
    $this->entitledEmail = $entitledEmail;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContentEmail(): ?string
  {
    return $this->contentEmail;
  }

  /**
   * {@inheritDoc}
   */
  public function setContentEmail(?string $contentEmail): static
  {
    $this->contentEmail = $contentEmail;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailFrom(): ?string
  {
    return $this->emailFrom;
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailFrom(?string $emailFrom): static
  {
    $this->emailFrom = $emailFrom;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailsTo(): array
  {
    return EmailAddress::list($this->emailsTo);
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailsTo(array $emailsTo): static
  {
    $this->emailsTo = EmailAddress::list($emailsTo);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailsToCc(): array
  {
    return EmailAddress::list($this->emailsToCc ?? []);
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailsToCc(array $emailsToCc): static
  {
    $this->emailsToCc = EmailAddress::list($emailsToCc);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailsToCci(): array
  {
    return EmailAddress::list($this->emailsToCci ?? []);
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailsToCci(array $emailsToCci): static
  {
    $this->emailsToCci = EmailAddress::list($emailsToCci);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailReplyTo(): ?string
  {
    return $this->emailReplyTo;
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailReplyTo(?string $emailReplyTo): static
  {
    $this->emailReplyTo = $emailReplyTo;

    return $this;
  }
}
