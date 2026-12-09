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

use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An entity of an application without EmailVarsInterface: its properties are never variables of an email.
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'test_note')]
#[ORM\Entity]
class Note extends Entity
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
  #[ORM\Column(name: 'secret', type: Types::STRING, length: 255)]
  public string $secret = 'not-for-the-email';

  /**
   * Note constructor
   *
   * @param string $id
   */
  public function __construct(string $id = 'note-1')
  {
    parent::__construct();
    $this->id = $id;
  }
}
