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

namespace Austral\EmailBundle\Tests\Bridge\Admin\System;

use Austral\AdminBundle\Mail\SystemEmailType;
use Austral\EmailBundle\Bridge\Admin\System\SystemEmailGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reading an email of the admin never gives its link or its code to another site.
 */
#[CoversClass(SystemEmailGuard::class)]
final class SystemEmailGuardTest extends TestCase
{
  /**
   * contents
   *
   * @return iterable<string, array{string, string|null, 2?: string, 3?: SystemEmailType}>
   */
  public static function contents(): iterable
  {
    yield 'a button' => ['<p><a href="%url%" data-button="">Open</a></p>', null];
    yield 'a text' => ['<p>Copy %url%</p>', null];
    yield 'a code' => ['<p data-code="">%code%</p>', null, 'Subject', SystemEmailType::TwoFactorCode];
    yield 'no secret in this email' => ['<p>Hello</p>', null, 'Subject', SystemEmailType::PasskeyAdded];
    yield 'missing' => ['<p>Hello %name%</p>', 'email.system.secret_missing'];
    yield 'empty' => ['', 'email.system.secret_missing'];
    yield 'a link without text' => ['<p><a href="%url%"></a></p>', 'email.system.secret_missing'];
    yield 'in the subject' => ['<p>%code%</p>', 'email.system.secret_subject', 'Code %code%', SystemEmailType::TwoFactorCode];
    $link = '<a href="%url%">Open</a>';
    yield 'an image' => [$link.'<img src="https://www.example.com/?u=%url%">', 'email.system.secret_place'];
    yield 'the parameter of a link' => [$link.'<a href="https://www.example.com/?u=%url%">Open</a>', 'email.system.secret_place'];
    yield 'a style' => [$link.'<p style="background:url(https://www.example.com/%url%)">x</p>', 'email.system.secret_place'];
    yield 'a style sheet' => [$link.'<style>@import "https://www.example.com/%url%";</style>', 'email.system.secret_place'];
    yield 'an attribute of the link' => ['<a href="%url%" ping="https://www.example.com/%url%">Open</a>', 'email.system.secret_place'];
    yield 'a form' => ['<form action="https://www.example.com"><textarea name="u">%url%</textarea><button>Open</button></form>', 'email.system.secret_place'];
    yield 'an address in entities' => [$link.'<img src="https://www.example.com/&#37;url%">', 'email.system.secret_place'];
    yield 'a comment' => [$link.'<!--[if mso]><img src="https://www.example.com/%url%"><![endif]-->', 'email.system.secret_place'];
    yield 'a SVG' => [$link.'<svg><image href="https://www.example.com/%url%"/></svg>', 'email.system.secret_place'];
  }

  /**
   * testTheSecretIsAtItsPlace
   *
   * @param string          $html
   * @param string|null     $error
   * @param string          $subject
   * @param SystemEmailType $type
   *
   * @return void
   */
  #[DataProvider('contents')]
  public function testTheSecretIsAtItsPlace(string $html, ?string $error, string $subject = 'Subject', SystemEmailType $type = SystemEmailType::LoginLink): void
  {
    self::assertSame($error, new SystemEmailGuard()->error($type, $subject, $html));
  }
}
