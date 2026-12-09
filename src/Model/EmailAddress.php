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

/**
 * Austral Email Address.
 *
 * An address of a template in the form of the back office (an entry of the collection of the addresses). The
 * entities keep the addresses as lists of strings: list() and fromList() convert them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailAddress
{
  /**
   * EmailAddress constructor
   *
   * @param string|null $email an address, or a variable written %name%
   */
  public function __construct(private ?string $email = null)
  {
  }

  /**
   * __toString
   *
   * @return string
   */
  public function __toString(): string
  {
    return $this->email ?? '';
  }

  /**
   * getEmail
   *
   * @return string|null
   */
  public function getEmail(): ?string
  {
    return $this->email;
  }

  /**
   * setEmail
   *
   * @param string|null $email
   *
   * @return $this
   */
  public function setEmail(?string $email): self
  {
    $this->email = $email;

    return $this;
  }

  /**
   * list
   * The addresses of a list as strings: the EmailAddress and the strings, trimmed, the empty ones left out.
   *
   * @param iterable<mixed> $addresses
   *
   * @return list<string>
   */
  public static function list(iterable $addresses): array
  {
    $list = [];
    foreach ($addresses as $address)
    {
      if ($address instanceof self)
      {
        $address = $address->getEmail();
      }
      if (\is_string($address) && '' !== ($address = trim($address)))
      {
        $list[] = $address;
      }
    }

    return $list;
  }

  /**
   * fromList
   *
   * @param iterable<mixed> $addresses
   *
   * @return list<self>
   */
  public static function fromList(iterable $addresses): array
  {
    return array_map(static fn (string $address): self => new self($address), self::list($addresses));
  }
}
