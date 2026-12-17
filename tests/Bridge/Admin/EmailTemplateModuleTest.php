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

use Austral\EmailBundle\Entity\Interfaces\EmailHistoryInterface;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailHistory;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;

/**
 * The module email/template of the bridge, as root: the list, the form, the preview and the test of a template.
 */
final class EmailTemplateModuleTest extends AdminWebTestCase
{
  public function testTheModulesAreInTheAdmin(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/email');

    self::assertResponseIsSuccessful();
    self::assertSame([self::TEMPLATES, self::HISTORY], $crawler->filter('main a[href^="/austral-admin/email/"]')->each(static fn ($link): string => (string) $link->attr('href')));
  }

  public function testTheListOfTheTemplates(): void
  {
    $template = $this->template();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES);

    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('Contact', $list);
    self::assertStringContainsString('%email%', $list);
    self::assertGreaterThan(0, $crawler->filter('a[href$="/'.$template->getId().'/send-email"]')->count(), 'The page of the test.');
    self::assertGreaterThan(0, $crawler->filter('a[href$="/'.$template->getId().'/preview"]')->count(), 'The preview.');
  }

  public function testTheFormOfATemplate(): void
  {
    $template = $this->template();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/edit');

    self::assertResponseIsSuccessful();
    self::assertGreaterThan(0, $crawler->filter('[name$="[contentEmail]"]')->count());
    self::assertGreaterThan(0, $crawler->filter('[name$="[emailFrom]"]')->count());
    $iframe = $crawler->filter('iframe[src$="/'.$template->getId().'/preview"]');
    self::assertCount(1, $iframe, 'The preview in a sandboxed iframe.');
    self::assertSame('', $iframe->attr('sandbox'));
  }

  public function testThePreviewIsTheEmailAloneWithTheExampleValues(): void
  {
    $template = $this->template('contact', ['ContentEmail' => '<p>%name% - %site% - %city%</p>%table%']);
    $this->login('root');

    $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/preview');

    $this->assertIsAPreview();
    self::assertSame('<p>Ada &lt;example&gt; - Austral - %city%</p><table class="example"></table>', $this->client->getResponse()->getContent(), 'The example values of EmailPreviewVarsEvent escaped, the HTML ones not, the unknown variables shown.');
  }

  public function testThePreviewOfATemplateThatCannotBeRenderedShowsTheError(): void
  {
    $template = $this->template('contact', ['TemplatePath' => 'emails/<missing>.html.twig']);
    $this->doctrine()->getConnection()->update('austral_email_template', ['type' => 'template'], ['id' => $template->getId()]);
    $this->login('root');

    $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/preview');

    $this->assertIsAPreview();
    self::assertSame('<p>The email cannot be rendered, check its Twig template.</p><pre>RuntimeException</pre>', $this->client->getResponse()->getContent(), 'A translated message and the class of the error, never its message.');
  }

  public function testThePreviewIsAGet(): void
  {
    $template = $this->template();
    $this->login('root');

    $this->client->request('POST', self::TEMPLATES.'/'.$template->getId().'/preview', ['_token' => $this->csrfToken(self::TEMPLATES)]);

    self::assertResponseStatusCodeSame(405);
  }

  public function testThePageOfTheTest(): void
  {
    $template = $this->template();
    $this->login('root');

    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/send-email');

    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[method="post"][action$="/'.$template->getId().'/send-email"]');
    self::assertCount(1, $form);
    self::assertCount(1, $form->filter('input[name="_token"]'));
    self::assertSame(['%name%', '%email%', '%site%'], $form->filter('label')->each(static fn ($label): string => trim($label->text())));
    self::assertSame(['vars[name]', 'vars[email]', 'vars[site]'], $form->filter('input[name^="vars["]')->each(static fn ($input): string => (string) $input->attr('name')));
    self::assertSame('Austral', $form->filter('input[type="text"]')->last()->attr('value'), 'A default variable, filled with its value.');
    self::assertCount(1, $crawler->filter('iframe[src$="/'.$template->getId().'/preview"]'));
  }

  public function testTheFormOfTheTestSendsTheVariablesTyped(): void
  {
    $template = $this->template();
    $this->login('root');
    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/send-email');
    $form = $crawler->filter('form[action$="/'.$template->getId().'/send-email"]')->form();
    $fields = $crawler->filter('form[action$="/'.$template->getId().'/send-email"] input[type="text"]')->each(static fn ($input): string => (string) $input->attr('name'));
    self::assertCount(3, $fields, 'name, email, then the default variable site.');
    $form[$fields[0]] = 'Ada';
    $form[$fields[1]] = 'ada@austral.dev';

    $this->client->submit($form);

    self::assertResponseRedirects();
    self::assertEmailCount(1);
    $email = self::getMailerMessage();
    self::assertNotNull($email);
    self::assertEmailHeaderSame($email, 'Subject', 'Hello Ada');
  }

  public function testTheTestSendsTheEmailEvenWhenTheTemplateIsDisabled(): void
  {
    $template = $this->template(enabled: false);
    $this->login('root');
    $url = self::TEMPLATES.'/'.$template->getId().'/send-email';

    $this->client->request('POST', $url, ['_token' => $this->csrfToken($url), 'vars' => ['name' => 'Ada', 'email' => 'ada@austral.dev', 'bad' => ['x'], 'unknown' => 'x', 'site' => 'Test']]);

    self::assertResponseRedirects($url);
    self::assertEmailCount(1);
    $email = self::getMailerMessage();
    self::assertNotNull($email);
    self::assertEmailHeaderSame($email, 'To', 'ada@austral.dev');
    self::assertEmailHeaderSame($email, 'Subject', 'Hello Ada');
    self::assertEmailHtmlBodyContains($email, 'from Test');
    $histories = $this->doctrine()->getRepository(EmailHistory::class)->findAll();
    self::assertCount(1, $histories);
    self::assertSame(EmailHistoryInterface::STATUS_SEND, $histories[0]->getStatus());
    self::assertSame(['name' => 'Ada', 'email' => 'ada@austral.dev', 'site' => 'Test'], $histories[0]->getVars(), 'Only the variables known by the template and the default ones.');
    $this->doctrine()->clear();
    self::assertSame(['name', 'email'], $this->doctrine()->getRepository(EmailTemplate::class)->find($template->getId())?->getVars(), 'A test adds no variable to the template.');
  }

  public function testTheTestNeedsTheToken(): void
  {
    $template = $this->template();
    $this->login('root');

    $this->client->request('POST', self::TEMPLATES.'/'.$template->getId().'/send-email', ['_token' => 'wrong', 'vars' => ['email' => 'ada@austral.dev']]);

    self::assertResponseStatusCodeSame(403);
    self::assertEmailCount(0);
  }

  public function testTheVariablesWrittenInATemplateAreAddedWhenItIsSaved(): void
  {
    $template = $this->template();
    $this->login('root');
    $crawler = $this->client->request('GET', self::TEMPLATES.'/'.$template->getId().'/edit');
    $form = $crawler->filter('form[method="post"]')->reduce(static fn ($node): bool => $node->filter('[name$="[contentEmail]"]')->count() > 0)->form();
    $content = array_values(array_filter(array_keys($form->all()), static fn (string $name): bool => str_ends_with($name, '[contentEmail]')))[0];
    $form[$content] = '<p>%name% %order.id%</p>';

    $this->client->submit($form);

    self::assertResponseRedirects();
    $this->doctrine()->clear();
    $saved = $this->doctrine()->getRepository(EmailTemplate::class)->find($template->getId());
    self::assertInstanceOf(EmailTemplate::class, $saved);
    self::assertSame(['name', 'email', 'order.id'], $saved->getVars());
  }

  public function testTheConfigurationChecks(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/status-configuration');

    self::assertResponseIsSuccessful();
    $page = $crawler->text();
    self::assertStringContainsString('Emails', $page);
    self::assertStringContainsString('Asynchronous sending', $page);
    self::assertStringNotContainsString('Worker of Messenger', $page, 'Not asynchronous here.');
    self::assertStringContainsString('Creation of the unknown templates', $page);
    self::assertStringContainsString('History of the emails', $page);
    self::assertStringContainsString('Anonymization of the history', $page);
    self::assertStringContainsString('Default sender', $page);
    self::assertStringContainsString('no-reply@austral.dev', $page);
  }
}
