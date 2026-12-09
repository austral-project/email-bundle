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

namespace Austral\EmailBundle\Tests\Fixtures\Entity;

use Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface;
use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An entity of an application that gives the variables "object.*" of its emails (EmailVarsInterface).
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'test_contact')]
#[ORM\Entity]
class Contact extends Entity implements EmailVarsInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(name: 'name', type: Types::STRING, length: 255)]
  public string $name;

  /**
   * @var string
   */
  #[ORM\Column(name: 'email', type: Types::STRING, length: 255)]
  public string $email;

  /**
   * Contact constructor
   *
   * @param string $id
   * @param string $name
   * @param string $email
   */
  public function __construct(string $id = 'contact-1', string $name = 'Ada <Lovelace>', string $email = 'ada@austral.dev')
  {
    parent::__construct();
    $this->id = $id;
    $this->name = $name;
    $this->email = $email;
  }

  /**
   * {@inheritDoc}
   */
  public function getEmailVars(): array
  {
    return ['name' => $this->name, 'email' => $this->email, 'company' => ['name' => 'Austral']];
  }
}
