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

namespace Austral\EmailBundle\Model;

use Austral\ToolsBundle\AustralTools;

/**
 * Austral Email Attachment File.
 *
 * A file attached to an email: its path, its name in the email (the name of the file by default) and its MIME type
 * (guessed from the file by default). toArray() and fromArray() carry it in the message of an asynchronous email.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailAttachmentFile
{
  /**
   * @var string
   */
  private string $name;

  /**
   * @var string|null
   */
  private ?string $mimeType;

  /**
   * EmailAttachmentFile constructor
   *
   * @param string      $path     path of the file, readable by the process that sends the email (the worker too)
   * @param string|null $name     name of the file in the email
   * @param string|null $mimeType
   */
  public function __construct(private readonly string $path, ?string $name = null, ?string $mimeType = null)
  {
    $this->name = $name ?? pathinfo($path, \PATHINFO_BASENAME);
    $this->mimeType = $mimeType ?? (is_file($path) ? AustralTools::mimeType($path) : null);
  }

  /**
   * getPath
   *
   * @return string
   */
  public function getPath(): string
  {
    return $this->path;
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * getMimeType
   *
   * @return string|null
   */
  public function getMimeType(): ?string
  {
    return $this->mimeType;
  }

  /**
   * toArray
   *
   * @return array{path: string, name: string, mimeType: string|null}
   */
  public function toArray(): array
  {
    return [
      'path' => $this->path,
      'name' => $this->name,
      'mimeType' => $this->mimeType,
    ];
  }

  /**
   * fromArray
   *
   * @param array<array-key, mixed> $values the array of toArray()
   *
   * @return self
   *
   * @throws \InvalidArgumentException when the path is missing
   */
  public static function fromArray(array $values): self
  {
    $path = $values['path'] ?? null;
    if (!\is_string($path) || '' === $path)
    {
      throw new \InvalidArgumentException('An attachment of an email needs a path.');
    }

    return new self(
      $path,
      \is_string($values['name'] ?? null) ? $values['name'] : null,
      \is_string($values['mimeType'] ?? null) ? $values['mimeType'] : null,
    );
  }
}
