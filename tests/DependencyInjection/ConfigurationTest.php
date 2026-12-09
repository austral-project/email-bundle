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

namespace Austral\EmailBundle\Tests\DependencyInjection;

use Austral\EmailBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * The configuration "austral_email".
 */
final class ConfigurationTest extends TestCase
{
  public function testTheDefaultValues(): void
  {
    self::assertSame([
      'async' => true,
      'create_not_exist' => true,
      'history' => [
        'enabled' => true,
        'anonymize' => true,
      ],
      'defaults' => [
        'from' => null,
        'to' => null,
        'to_cc' => null,
        'to_cci' => null,
        'vars' => [],
      ],
      'template_paths' => ['email/'],
      'entities' => [
        'template' => 'App\Entity\Austral\EmailBundle\EmailTemplate',
        'template_translate' => 'App\Entity\Austral\EmailBundle\EmailTemplateTranslate',
        'history' => 'App\Entity\Austral\EmailBundle\EmailHistory',
      ],
    ], $this->process([]));
  }

  public function testTheValuesOfTheApplication(): void
  {
    $config = $this->process([
      'async' => false,
      'create_not_exist' => false,
      'history' => ['enabled' => false, 'anonymize' => false],
      'defaults' => [
        'from' => 'no-reply@austral.dev',
        'to' => 'admin_email',
        'vars' => ['admin_email' => 'admin@austral.dev', 'site-name' => 'Austral', 'Year' => 2026],
      ],
      'template_paths' => ['email/', 'mails/'],
      'entities' => ['history' => 'App\Entity\EmailHistory'],
    ]);

    self::assertFalse($config['async']);
    self::assertFalse($config['create_not_exist']);
    self::assertSame(['enabled' => false, 'anonymize' => false], $config['history']);
    self::assertSame('no-reply@austral.dev', $config['defaults']['from']);
    self::assertSame('admin_email', $config['defaults']['to']);
    self::assertNull($config['defaults']['to_cc']);
    self::assertSame(['admin_email' => 'admin@austral.dev', 'site-name' => 'Austral', 'Year' => 2026], $config['defaults']['vars'], 'The names of the variables are kept as written.');
    self::assertSame(['email/', 'mails/'], $config['template_paths']);
    self::assertSame('App\Entity\EmailHistory', $config['entities']['history']);
    self::assertSame('App\Entity\Austral\EmailBundle\EmailTemplate', $config['entities']['template']);
  }

  public function testNoAddressOfAProjectByDefault(): void
  {
    self::assertStringNotContainsString('your-domain', (string) json_encode($this->process([])));
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidConfigurations(): iterable
  {
    yield 'async not a boolean' => [['async' => 'yes']];
    yield 'a variable that is not a scalar' => [['defaults' => ['vars' => ['list' => ['a']]]]];
    yield 'an empty class' => [['entities' => ['template' => '']]];
    yield 'an empty prefix of Twig template' => [['template_paths' => ['']]];
    yield 'the async_command of 3.1' => [['async_command' => 'messenger:consume']];
  }

  /**
   * @param array<string, mixed> $config
   */
  #[DataProvider('invalidConfigurations')]
  public function testAnInvalidConfigurationIsRefused(array $config): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->process($config);
  }

  /**
   * @param array<string, mixed> $config
   *
   * @return array<string, mixed>
   */
  private function process(array $config): array
  {
    return new Processor()->processConfiguration(new Configuration(), [$config]);
  }
}
