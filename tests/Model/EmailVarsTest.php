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

use Austral\EmailBundle\Model\EmailVars;
use PHPUnit\Framework\TestCase;

/**
 * EmailVars: the variables of an email as strings (text, HTML, secret).
 */
final class EmailVarsTest extends TestCase
{
  public function testTheValuesAreStrings(): void
  {
    $vars = new EmailVars(['id' => 12, 'paid' => true, 'tags' => ['a', 'b']], ['table' => '<table></table>'], ['token' => 1234]);

    self::assertSame(['id' => '12', 'paid' => '1', 'tags' => 'a, b'], $vars->vars);
    self::assertSame(['table' => '<table></table>'], $vars->htmlVars);
    self::assertSame(['token' => '1234'], $vars->secretVars);
  }

  public function testTheTextVariablesAreTheVariablesAndTheSecretOnes(): void
  {
    $vars = new EmailVars(['name' => 'Ada', 'token' => 'public'], ['table' => '<table></table>'], ['token' => 'secret']);

    self::assertSame(['name' => 'Ada', 'token' => 'secret'], $vars->text());
  }

  public function testTheSecretVariablesMasked(): void
  {
    $masked = new EmailVars(['name' => 'Ada'], ['table' => '<t>'], ['token' => 'secret'])->withMaskedSecrets();

    self::assertSame(['token' => EmailVars::SECRET_MASK], $masked->secretVars);
    self::assertSame(['name' => 'Ada'], $masked->vars);
    self::assertSame(['table' => '<t>'], $masked->htmlVars);
  }

  public function testTheVariablesAddedDoNotReplaceTheVariablesOfTheEmail(): void
  {
    $vars = new EmailVars(['object.name' => 'Given'])->withVars(['object.name' => 'Entity', 'object.email' => 'ada@austral.dev']);

    self::assertSame(['object.name' => 'Given', 'object.email' => 'ada@austral.dev'], $vars->vars);
  }

  public function testFlatten(): void
  {
    self::assertSame(
      ['order.id' => '12', 'order.lines.total' => '30', 'order.tags' => 'a, b', 'order.empty' => '', 'name' => 'Ada'],
      EmailVars::flatten(['order' => ['id' => 12, 'lines' => ['total' => 30], 'tags' => ['a', 'b'], 'empty' => []], 'name' => 'Ada']),
    );
    self::assertSame(['user.name' => 'Ada'], EmailVars::flatten(['name' => 'Ada'], 'user.'));
  }

  public function testTheValuesAsText(): void
  {
    self::assertSame('2026-12-08 10:30', EmailVars::stringValue(new \DateTimeImmutable('2026-12-08 10:30:59')));
    self::assertSame('', EmailVars::stringValue(new \stdClass()));
    self::assertSame('', EmailVars::stringValue(null));
    self::assertSame('1.5', EmailVars::stringValue(1.5));
    self::assertSame(['0' => 'a', 'x' => '1'], EmailVars::toStrings(['a', 'x' => 1]));
  }
}
