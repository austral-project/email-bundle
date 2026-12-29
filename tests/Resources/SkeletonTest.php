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

namespace Austral\EmailBundle\Tests\Resources;

use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The skeleton of the entities copied by the recipe (src/Skeleton/Entity): the entities of the tests, the same
 * tables and columns as in 3.1.
 */
final class SkeletonTest extends TestCase
{
  private const string SKELETON = __DIR__.'/../../src/Skeleton/Entity';

  private const string FIXTURES = __DIR__.'/../Fixtures/Entity';

  /**
   * @return iterable<string, array{string}>
   */
  public static function entities(): iterable
  {
    yield 'EmailTemplate' => ['EmailTemplate'];
    yield 'EmailTemplateTranslate' => ['EmailTemplateTranslate'];
    yield 'EmailHistory' => ['EmailHistory'];
  }

  /**
   * Same attributes (table, repository) and same code as the fixtures, which the tests check on a real database.
   */
  #[DataProvider('entities')]
  public function testTheSkeletonIsTheEntityOfTheTests(string $entity): void
  {
    $skeleton = (string) file_get_contents(self::SKELETON."/{$entity}.php");
    $fixture = (string) file_get_contents(self::FIXTURES."/{$entity}.php");

    self::assertStringContainsString('namespace App\Entity\Austral\EmailBundle;', $skeleton);
    self::assertStringContainsString("class {$entity} extends Base{$entity}", $skeleton);
    self::assertSame($this->attributes($fixture), $this->attributes($skeleton));
    self::assertSame($this->body($fixture), $this->body($skeleton));
  }

  public function testTheTablesAndTheirColumns(): void
  {
    $kit = new EmailKit();
    $connection = $kit->doctrine->getConnection();

    self::assertSame(['created', 'id', 'is_enabled', 'keyname', 'layout', 'name', 'type', 'updated', 'vars'], $this->columns($connection, 'austral_email_template'));
    self::assertSame(['contentEmail', 'created', 'email_from', 'email_reply_to', 'emails_to', 'emails_to_cc', 'emails_to_cci', 'entitled_email', 'has_template', 'id', 'is_referent', 'language', 'master_id', 'template_path', 'updated'], $this->columns($connection, 'austral_email_template_translate'));
    self::assertSame(['anonymise', 'contentEmail', 'created', 'email_from', 'email_reply_to', 'email_template_keyname', 'emails_to', 'emails_to_cc', 'emails_to_cci', 'entitled_email', 'id', 'logs', 'object_classname', 'object_id', 'status', 'updated', 'vars'], $this->columns($connection, 'austral_email_history'));

    $foreignKeys = $connection->fetchAllAssociative("PRAGMA foreign_key_list('austral_email_template_translate')");
    self::assertCount(1, $foreignKeys);
    self::assertSame('austral_email_template', $foreignKeys[0]['table']);
    self::assertSame('master_id', $foreignKeys[0]['from']);
  }

  /**
   * The columns of a table of the SQLite database of the tests, sorted.
   *
   * @return list<string>
   */
  private function columns(Connection $connection, string $table): array
  {
    $columns = array_map(static fn (array $column): string => (string) $column['name'], $connection->fetchAllAssociative("PRAGMA table_info('{$table}')"));
    sort($columns);

    return $columns;
  }

  /**
   * @return list<string>
   */
  private function attributes(string $source): array
  {
    preg_match_all('/^#\[ORM\\\\.+$/m', $source, $matches);

    return $matches[0];
  }

  /**
   * The class, its attributes and its code, the docblock before them left out.
   */
  private function body(string $source): string
  {
    return (string) preg_replace('/\A.*?\*\/\n(?=#\[)/s', '', substr($source, (int) strpos($source, "\n/**\n", 20)));
  }
}
