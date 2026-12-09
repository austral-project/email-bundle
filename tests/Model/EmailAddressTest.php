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

namespace Austral\EmailBundle\Tests\Model;

use Austral\EmailBundle\Model\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * EmailAddress: an address of the form of the back office, and the lists of strings of the entities.
 */
final class EmailAddressTest extends TestCase
{
  public function testAnAddress(): void
  {
    $address = new EmailAddress('ada@austral.dev');

    self::assertSame('ada@austral.dev', $address->getEmail());
    self::assertSame('ada@austral.dev', (string) $address);
    self::assertSame('', (string) $address->setEmail(null));
  }

  public function testAListOfStrings(): void
  {
    self::assertSame(
      ['ada@austral.dev', '%email%', 'grace@austral.dev'],
      EmailAddress::list([new EmailAddress(' ada@austral.dev '), '%email%', '', '  ', null, 12, new EmailAddress(), 'grace@austral.dev']),
    );
    self::assertSame(['a@austral.dev'], EmailAddress::list(new \ArrayIterator(['x' => 'a@austral.dev'])), 'A list, the keys left out.');
  }

  public function testAListOfAddresses(): void
  {
    $addresses = EmailAddress::fromList(['ada@austral.dev', '', '%email%']);

    self::assertCount(2, $addresses);
    self::assertSame('ada@austral.dev', $addresses[0]->getEmail());
    self::assertSame('%email%', $addresses[1]->getEmail());
  }
}
