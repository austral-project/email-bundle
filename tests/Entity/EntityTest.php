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

namespace Austral\EmailBundle\Tests\Entity;

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;
use PHPUnit\Framework\TestCase;

/**
 * The entities of the bundle on SQLite: the addresses, the log and the variables in JSON, the translations.
 */
final class EntityTest extends TestCase
{
  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
  }

  public function testTheAddressesOfATranslationAreJsonLists(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailsTo' => [' a@austral.dev ', '', '%email%'], 'EmailsToCc' => ['c@austral.dev'], 'EmailsToCci' => []]]);
    $translate = $template->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);

    $row = $this->kit->doctrine->getConnection()->fetchAssociative('SELECT emails_to, emails_to_cc, emails_to_cci FROM austral_email_template_translate WHERE id = ?', [$translate->getId()]);

    self::assertSame(['emails_to' => '["a@austral.dev","%email%"]', 'emails_to_cc' => '["c@austral.dev"]', 'emails_to_cci' => '[]'], $row);
    $this->kit->clear();
    $read = $this->kit->templates->retrieveByKeyname('contact');
    self::assertNotNull($read);
    $read->setCurrentLanguage('fr');
    $readTranslate = $read->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $readTranslate);
    self::assertSame(['a@austral.dev', '%email%'], $readTranslate->getEmailsTo());
  }

  public function testTheTranslationsOfATemplate(): void
  {
    $this->kit->template('contact', ['fr' => ['EntitledEmail' => 'Bonjour'], 'en' => ['EntitledEmail' => 'Hello']]);
    $this->kit->clear();

    $template = $this->kit->templates->retrieveByKeyname('contact');
    self::assertInstanceOf(EmailTemplate::class, $template);
    self::assertCount(2, $template->getTranslates());
    $template->setCurrentLanguage('en');
    self::assertSame('Hello', $this->translate($template)->getEntitledEmail());
    $template->setCurrentLanguage('fr');
    self::assertSame('Bonjour', $this->translate($template)->getEntitledEmail());
    self::assertTrue($this->translate($template)->getIsReferent());
    $template->setCurrentLanguage('de');
    self::assertSame('Bonjour', $this->translate($template)->getEntitledEmail(), 'A copy of the referent translation.');
    self::assertSame('de', $this->translate($template)->getLanguage());
  }

  public function testTheValuesOfATemplate(): void
  {
    $template = new EmailTemplate();

    self::assertFalse($template->getIsEnabled(), 'Disabled by default.');
    self::assertSame(EmailTemplateInterface::TYPE_WYSIWYG, $template->getType());
    self::assertSame('', (string) $template);
    self::assertSame('contact', $template->setName('Contact')->setKeyname('contact')->getKeyname());
    self::assertSame('Contact', (string) $template);
    self::assertNull($template->setKeyname(null)->getKeyname());
    self::assertSame(['name', 'email'], $template->setVars(['name', '', 'email', 'name'])->getVars());
    self::assertSame(['name', 'email', 'order.id'], $template->addVar('order.id')->addVar('name')->addVar('')->getVars());
    $saved = $this->kit->template();
    $this->kit->doctrine->getConnection()->update('austral_email_template', ['vars' => '["name",12,null,"email"]'], ['id' => $saved->getId()]);
    $this->kit->clear();
    self::assertSame(['name', 'email'], $this->kit->doctrine->find(EmailTemplate::class, $saved->getId())?->getVars(), 'Only the names.');
    self::assertNotSame(new EmailTemplate()->getId(), $template->getId(), 'A UUID by template.');
  }

  public function testTheValuesOfATranslation(): void
  {
    $translate = new EmailTemplateTranslate();

    self::assertFalse($translate->getHasTemplate());
    self::assertTrue($translate->setHasTemplate(true)->getHasTemplate());
    self::assertSame('emails/a.html.twig', $translate->setTemplatePath('emails/a.html.twig')->getTemplatePath());
    self::assertSame([], $translate->getEmailsToCc());
    self::assertSame($translate->getId(), (string) $translate);
  }

  public function testTheLogOfAHistoryIsAJsonList(): void
  {
    $history = $this->history();
    $history->addLog(EmailHistoryInterface::STATUS_CREATE, null, new \DateTimeImmutable('2026-12-08 10:00:00+01:00'));
    $history->addLog(EmailHistoryInterface::STATUS_ERROR, 'The SMTP server does not answer.', new \DateTimeImmutable('2026-12-08 10:00:05+01:00'));
    $this->kit->histories->save($history);

    self::assertSame(
      '[{"date":"2026-12-08T10:00:00+01:00","status":"create","message":null},{"date":"2026-12-08T10:00:05+01:00","status":"error","message":"The SMTP server does not answer."}]',
      $this->column('logs'),
    );
    $this->kit->clear();
    $read = $this->kit->history();
    self::assertSame(EmailHistoryInterface::STATUS_ERROR, $read->getStatus(), 'The status of the last step.');
    self::assertSame([
      ['date' => '2026-12-08T10:00:00+01:00', 'status' => 'create', 'message' => null],
      ['date' => '2026-12-08T10:00:05+01:00', 'status' => 'error', 'message' => 'The SMTP server does not answer.'],
    ], $read->getLogs());
  }

  public function testTheStepsOfTheLogThatCannotBeReadAreLeftOut(): void
  {
    $history = $this->history();
    $this->kit->histories->save($history);
    $this->kit->doctrine->getConnection()->update('austral_email_history', ['logs' => '[{"date":"2026-12-08","status":"send","message":12},"O:8:\"stdClass\":0:{}",{"status":"error"}]'], ['id' => $history->getId()]);
    $this->kit->clear();

    self::assertSame([['date' => '2026-12-08', 'status' => 'send', 'message' => null]], $this->kit->history()->getLogs());
  }

  public function testTheAddressesOfAHistoryAreJsonLists(): void
  {
    $history = $this->history();
    $history->setEmailsTo(['a@austral.dev', ''])->setEmailsToCc(['c@austral.dev'])->setEmailsToCci([]);
    $this->kit->histories->save($history);

    self::assertSame('["a@austral.dev"]', $this->column('emails_to'));
    self::assertSame('["c@austral.dev"]', $this->column('emails_to_cc'));
    self::assertSame('[]', $this->column('emails_to_cci'));
  }

  public function testTheHtmlVariablesAreKeptUnderTheKeyHtmlOfTheVariables(): void
  {
    $history = $this->history();
    $history->setVars(['name' => 'Ada'])->setHtmlVars(['table' => '<table></table>']);
    $this->kit->histories->save($history);

    self::assertSame(['name' => 'Ada', '@html' => ['table' => '<table></table>']], json_decode((string) $this->column('vars'), true));
    $this->kit->clear();
    $read = $this->kit->history();
    self::assertSame(['name' => 'Ada'], $read->getVars());
    self::assertSame(['table' => '<table></table>'], $read->getHtmlVars());

    $read->setVars(['city' => 'Nantes', EmailHistoryInterface::HTML_VARS_KEY => ['table' => 'replaced'], EmailHistoryInterface::SECRET_VARS_KEY => ['x'], EmailHistoryInterface::HTML_RENDERED_KEY => true]);
    self::assertSame(['city' => 'Nantes'], $read->getVars());
    self::assertSame(['table' => '<table></table>'], $read->getHtmlVars(), 'The HTML variables are set by setHtmlVars() only.');
    self::assertSame([], $read->getSecretVarNames());
    self::assertFalse($read->isHtmlRendered());
    $read->setHtmlVars([]);
    $this->kit->histories->save($read);
    self::assertSame(['city' => 'Nantes'], json_decode((string) $this->column('vars'), true), 'No key "@html" without HTML variables.');
  }

  public function testTheNamesOfTheSecretVariablesAndTheFinalHtmlAreKeptUnderReservedKeys(): void
  {
    $history = $this->history();
    $history->setVars(['name' => 'Ada'])->setSecretVarNames(['token', 'code'])->setHtmlRendered(true);
    $this->kit->histories->save($history);

    self::assertSame(['name' => 'Ada', '@secret' => ['token', 'code'], '@rendered' => true], json_decode((string) $this->column('vars'), true));
    $this->kit->clear();
    $read = $this->kit->history();
    self::assertSame(['name' => 'Ada'], $read->getVars());
    self::assertSame(['token', 'code'], $read->getSecretVarNames());
    self::assertTrue($read->isHtmlRendered());
    $read->setSecretVarNames([])->setHtmlRendered(false);
    self::assertSame(['name' => 'Ada'], $read->getVars());
    self::assertSame([], $read->getSecretVarNames());
    self::assertFalse($read->isHtmlRendered());
  }

  public function testTheValuesOfAHistory(): void
  {
    $history = new EmailHistory();

    self::assertSame(EmailHistoryInterface::STATUS_CREATE, $history->getStatus());
    self::assertFalse($history->getAnonymize());
    self::assertSame([], $history->getLogs());
    self::assertSame([], $history->getVars());
    self::assertSame([], $history->getHtmlVars());
    self::assertSame('contact', (string) $history->setEmailTemplateKeyname('contact'));
    self::assertSame('error', $history->setStatus('error')->getStatus());
    self::assertSame('<p>A</p>', $history->setContentEmail('<p>A</p>')->getContentEmail());
  }

  public function testTheLastHistoryOfATemplateAndAnEntity(): void
  {
    $template = $this->kit->template();
    $contact = new Contact();
    $this->kit->persist($contact);
    foreach (['2026-12-01', '2026-12-08', '2026-12-05'] as $date)
    {
      $history = $this->history();
      $history->setObjectClassname(Contact::class)->setObjectId('contact-1')->setEntitledEmail($date)->setCreated(new \DateTime($date));
      $this->kit->histories->save($history);
    }
    $other = $this->history()->setObjectClassname(Contact::class)->setObjectId('contact-2')->setCreated(new \DateTime('2026-12-10'));
    $this->kit->histories->save($other);

    $last = $this->kit->histories->retrieveByEmailTemplateAndObject($template, $contact);

    self::assertNotNull($last);
    self::assertSame('2026-12-08', $last->getEntitledEmail());
    self::assertSame($other, $this->kit->histories->retrieveHistoryById($other->getId()));
    self::assertNull($this->kit->histories->retrieveHistoryById('unknown'));
  }

  /**
   * history
   *
   * @return EmailHistory
   */
  private function history(): EmailHistory
  {
    $history = $this->kit->histories->create();
    self::assertInstanceOf(EmailHistory::class, $history);
    $history->setEmailTemplateKeyname('contact')->setEmailFrom('no-reply@austral.dev');

    return $history;
  }

  /**
   * column
   * A column of the only history, as it is in the database.
   *
   * @param string $name
   *
   * @return mixed
   */
  private function column(string $name): mixed
  {
    return $this->kit->doctrine->getConnection()->fetchOne("SELECT {$name} FROM austral_email_history");
  }

  /**
   * translate
   *
   * @param EmailTemplate $template
   *
   * @return EmailTemplateTranslate
   */
  private function translate(EmailTemplate $template): EmailTemplateTranslate
  {
    $translate = $template->getTranslateCurrent();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);

    return $translate;
  }
}
