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

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Model\EmailAddress;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Email History.
 *
 * The addresses and the log are kept as JSON lists (serialized objects in 3.1). The column "anonymise" keeps its
 * name of 3.1, the property is "anonymize".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class EmailHistory extends Entity implements EmailHistoryInterface
{
  use EntityTimestampableTrait;

  /**
   * Keys of the column "vars" that are not variables.
   */
  private const array RESERVED_KEYS = [self::HTML_VARS_KEY, self::SECRET_VARS_KEY, self::HTML_RENDERED_KEY, self::LANGUAGE_KEY, self::LAYOUT_KEY];

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'anonymise', type: Types::BOOLEAN, nullable: true, options: ['default' => false])]
  protected bool $anonymize = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'email_template_keyname', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $emailTemplateKeyname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_classname', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $objectClassname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_id', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $objectId = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'status', type: Types::STRING, length: 255)]
  protected ?string $status = self::STATUS_CREATE;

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
   * @var list<string>|null
   */
  #[ORM\Column(name: 'emails_to_cc', type: Types::JSON, nullable: true)]
  protected ?array $emailsToCc = [];

  /**
   * @var list<string>|null
   */
  #[ORM\Column(name: 'emails_to_cci', type: Types::JSON, nullable: true)]
  protected ?array $emailsToCci = [];

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'email_reply_to', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $emailReplyTo = null;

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
   * The steps of the email (array{date, status, message}); a log of 3.1 (serialized object) is not read.
   *
   * @var list<mixed>|null
   */
  #[ORM\Column(name: 'logs', type: Types::JSON, nullable: true)]
  protected ?array $logs = [];

  /**
   * The variables, by name, and under the reserved keys the HTML variables (HTML_VARS_KEY), the names of the secret
   * variables (SECRET_VARS_KEY), the flag of a final HTML (HTML_RENDERED_KEY) and the language (LANGUAGE_KEY).
   *
   * @var array<array-key, mixed>|null
   */
  #[ORM\Column(name: 'vars', type: Types::JSON, nullable: true)]
  protected ?array $vars = [];

  /**
   * EmailHistory constructor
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
    return (string) $this->emailTemplateKeyname;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailTemplateKeyname(): ?string
  {
    return $this->emailTemplateKeyname;
  }

  /**
   * {@inheritDoc}
   */
  public function setEmailTemplateKeyname(?string $emailTemplateKeyname): static
  {
    $this->emailTemplateKeyname = $emailTemplateKeyname;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectClassname(): ?string
  {
    return $this->objectClassname;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectClassname(?string $objectClassname): static
  {
    $this->objectClassname = $objectClassname;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): ?string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectId(?string $objectId): static
  {
    $this->objectId = $objectId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getStatus(): ?string
  {
    return $this->status;
  }

  /**
   * {@inheritDoc}
   */
  public function setStatus(?string $status): static
  {
    $this->status = $status;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getAnonymize(): bool
  {
    return $this->anonymize;
  }

  /**
   * {@inheritDoc}
   */
  public function setAnonymize(bool $anonymize): static
  {
    $this->anonymize = $anonymize;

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
  public function getLogs(): array
  {
    $logs = [];
    foreach ($this->logs ?? [] as $log)
    {
      // The logs of 3.1 are serialized objects: they are not read
      if (\is_array($log) && \is_string($log['date'] ?? null) && \is_string($log['status'] ?? null))
      {
        $logs[] = [
          'date' => $log['date'],
          'status' => $log['status'],
          'message' => \is_string($log['message'] ?? null) ? $log['message'] : null,
        ];
      }
    }

    return $logs;
  }

  /**
   * {@inheritDoc}
   */
  public function addLog(string $status, ?string $message = null, ?\DateTimeInterface $date = null): static
  {
    $logs = $this->logs ?? [];
    $logs[] = [
      'date' => ($date ?? new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
      'status' => $status,
      'message' => $message,
    ];
    $this->logs = $logs;
    $this->status = $status;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getVars(): array
  {
    $vars = [];
    foreach ($this->vars ?? [] as $name => $value)
    {
      if (!\in_array($name, self::RESERVED_KEYS, true))
      {
        $vars[(string) $name] = $value;
      }
    }

    return $vars;
  }

  /**
   * {@inheritDoc}
   */
  public function setVars(array $vars): static
  {
    $this->vars = array_diff_key($vars, array_flip(self::RESERVED_KEYS)) + $this->reserved();

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getHtmlVars(): array
  {
    $htmlVars = [];
    $values = $this->vars[self::HTML_VARS_KEY] ?? [];
    foreach (\is_array($values) ? $values : [] as $name => $value)
    {
      $htmlVars[(string) $name] = $value;
    }

    return $htmlVars;
  }

  /**
   * {@inheritDoc}
   */
  public function setHtmlVars(array $htmlVars): static
  {
    return $this->setReserved(self::HTML_VARS_KEY, [] !== $htmlVars ? $htmlVars : null);
  }

  /**
   * {@inheritDoc}
   */
  public function getSecretVarNames(): array
  {
    $names = $this->vars[self::SECRET_VARS_KEY] ?? [];

    return array_values(array_filter(\is_array($names) ? $names : [], \is_string(...)));
  }

  /**
   * {@inheritDoc}
   */
  public function setSecretVarNames(array $names): static
  {
    return $this->setReserved(self::SECRET_VARS_KEY, [] !== $names ? $names : null);
  }

  /**
   * {@inheritDoc}
   */
  public function isHtmlRendered(): bool
  {
    return true === ($this->vars[self::HTML_RENDERED_KEY] ?? false);
  }

  /**
   * {@inheritDoc}
   */
  public function setHtmlRendered(bool $htmlRendered): static
  {
    return $this->setReserved(self::HTML_RENDERED_KEY, $htmlRendered ?: null);
  }

  /**
   * {@inheritDoc}
   */
  public function getLayout(): ?string
  {
    $layout = $this->vars[self::LAYOUT_KEY] ?? null;

    return \is_string($layout) && '' !== $layout ? $layout : null;
  }

  /**
   * {@inheritDoc}
   */
  public function setLayout(?string $layout): static
  {
    return $this->setReserved(self::LAYOUT_KEY, $layout);
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguage(): ?string
  {
    $language = $this->vars[self::LANGUAGE_KEY] ?? null;

    return \is_string($language) && '' !== $language ? $language : null;
  }

  /**
   * {@inheritDoc}
   */
  public function setLanguage(?string $language): static
  {
    return $this->setReserved(self::LANGUAGE_KEY, $language);
  }

  /**
   * {@inheritDoc}
   */
  public function getSentCount(): int
  {
    return \count(array_filter($this->getLogs(), static fn (array $log): bool => self::STATUS_SEND === $log['status']));
  }

  /**
   * reserved
   * The values of the reserved keys of the column "vars".
   *
   * @return array<string, mixed>
   */
  private function reserved(): array
  {
    return array_intersect_key($this->vars ?? [], array_flip(self::RESERVED_KEYS));
  }

  /**
   * setReserved
   *
   * @param string $key   one of RESERVED_KEYS
   * @param mixed  $value null removes the key
   *
   * @return $this
   */
  private function setReserved(string $key, mixed $value): static
  {
    $vars = $this->vars ?? [];
    unset($vars[$key]);
    if (null !== $value)
    {
      $vars[$key] = $value;
    }
    $this->vars = $vars;

    return $this;
  }
}
