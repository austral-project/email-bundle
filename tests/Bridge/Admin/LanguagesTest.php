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

namespace Austral\EmailBundle\Tests\Bridge\Admin;

use Austral\EmailBundle\EntityManager\EmailTemplateEntityManager;
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplateTranslate;

/**
 * A template in French and in English, the interface in English: the preview and the test are in the language of the
 * form, an email of the history is sent again in its language.
 */
final class LanguagesTest extends AdminWebTestCase
{
  protected const string ENVIRONMENT = 'languages';

  public function testThePreviewAndTheTestAreInTheLanguageOfTheForm(): void
  {
    $id = $this->translatedTemplate()->getId();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES."/{$id}/edit/fr");
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('"language":"fr"', (string) $crawler->filter('[data-email-form]')->attr('data-email-form'));
    $previewUrl = (string) $crawler->filter('a.austral-admin-preview')->attr('href');
    self::assertSame(self::TEMPLATES."/{$id}/preview?language=fr", $previewUrl);
    $sendUrl = (string) $crawler->filter('a.austral-admin-send-email')->attr('href');

    $this->client->request('GET', $previewUrl);
    self::assertSame('<p>FR</p>', $this->client->getResponse()->getContent());

    $crawler = $this->client->request('GET', $sendUrl);
    self::assertResponseIsSuccessful();
    self::assertSame($previewUrl, $crawler->filter('iframe')->attr('src'));
    self::assertCount(1, $crawler->filter('a[href="'.self::TEMPLATES."/{$id}/edit/fr\"]"));

    $this->client->submit($crawler->filter('form[action*="/send-email"]')->form());
    self::assertResponseRedirects($sendUrl);
    self::assertEmailCount(1);
    $email = self::getMailerMessage();
    self::assertNotNull($email);
    self::assertEmailHeaderSame($email, 'Subject', 'Sujet');
  }

  public function testAnEmailIsSentAgainInItsLanguage(): void
  {
    $this->translatedTemplate();
    $history = $this->sent(TemplateEmail::create('contact')->language('fr'));
    $this->login('root');

    $this->client->request('POST', self::HISTORY.'/'.$history->getId().'/send-email', ['_token' => $this->csrfToken(self::HISTORY)]);

    $email = self::getMailerMessage();
    self::assertNotNull($email);
    self::assertEmailHeaderSame($email, 'Subject', 'Sujet');
  }

  /**
   * translatedTemplate
   *
   * @return EmailTemplate
   */
  private function translatedTemplate(): EmailTemplate
  {
    $this->template('contact', ['EntitledEmail' => 'Subject', 'ContentEmail' => '<p>EN</p>', 'EmailsTo' => ['ada@austral.dev']]);
    $templates = static::getContainer()->get('austral.entity_manager.email_template');
    self::assertInstanceOf(EmailTemplateEntityManager::class, $templates);
    $template = $templates->retrieveByKeyname('contact');
    self::assertInstanceOf(EmailTemplate::class, $template);
    $template->setCurrentLanguage('fr');
    $translate = $template->createNewTranslateByLanguage();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);
    $translate->setEmailFrom('no-reply@austral.dev')->setEmailsTo(['ada@austral.dev'])->setEntitledEmail('Sujet')->setContentEmail('<p>FR</p>');
    $templates->update($template);
    $this->doctrine()->clear();

    return $template;
  }
}
