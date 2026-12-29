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

namespace Austral\EmailBundle\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Austral Translations Test.
 *
 * The names of the actions of the modules in the permissions of a group (security-bundle): "roles.<action>".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  /**
   * testTheActionsOfTheModulesHaveAName
   * "show" is named by security-bundle.
   *
   * @return void
   */
  public function testTheActionsOfTheModulesHaveAName(): void
  {
    $modules = Yaml::parseFile(\dirname(__DIR__).'/src/Bridge/Admin/austral_admin.yaml')['austral_admin']['modules']['email']['children'];
    $actions = array_keys(array_merge(...array_values(array_map(static fn (array $module): array => $module['extendActions'] ?? [], $modules))));
    self::assertContains('preview', $actions);

    foreach (['en', 'fr'] as $language)
    {
      $roles = Yaml::parseFile(\dirname(__DIR__)."/translations/austral.{$language}.yaml")['roles'] ?? [];
      self::assertSame([], array_values(array_diff($actions, array_keys($roles), ['show'])), $language);
    }
  }

  /**
   * testTheNameOfRestoreIsTheOneOfTheTrash
   * "roles.restore" is also a key of trash-bundle: another text would replace the one of the trash in the permissions.
   *
   * @return void
   */
  public function testTheNameOfRestoreIsTheOneOfTheTrash(): void
  {
    foreach (['en' => 'Restore', 'fr' => 'Restaurer'] as $language => $name)
    {
      self::assertSame($name, Yaml::parseFile(\dirname(__DIR__)."/translations/austral.{$language}.yaml")['roles']['restore'], $language);
    }
  }
}
