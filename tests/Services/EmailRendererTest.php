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

namespace Austral\EmailBundle\Tests\Services;

use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Event\EmailRenderedEvent;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Services\EmailRenderer;
use Austral\EmailBundle\Tests\Fixtures\EmailKit;
use Austral\EmailBundle\Tests\Fixtures\Entity\Contact;
use Austral\EmailBundle\Tests\Fixtures\Entity\EmailTemplate;
use Austral\EmailBundle\Tests\Fixtures\Entity\Note;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * EmailRenderer: the texts of a template, the variables, the escaping, the HTML variables and EmailRenderedEvent.
 */
final class EmailRendererTest extends TestCase
{
  /**
   * @var EmailKit
   */
  private EmailKit $kit;

  protected function setUp(): void
  {
    $this->kit = new EmailKit();
  }

  public function testTheVariablesAreReplacedInEveryText(): void
  {
    $content = $this->kit->renderer->render(new EmailContent(
      '%from%',
      ['%email%', 'fixed@austral.dev'],
      ['%admin_email%'],
      ['%bcc%'],
      '%email%',
      'Order %order.id% for %name%',
      '<p>%name% - %site%</p>',
    ), new EmailVars(['from' => 'shop@austral.dev', 'email' => 'ada@austral.dev', 'bcc' => 'audit@austral.dev', 'name' => 'Ada', 'order.id' => 12]));

    self::assertSame('shop@austral.dev', $content->from);
    self::assertSame(['ada@austral.dev', 'fixed@austral.dev'], $content->to);
    self::assertSame(['admin@austral.dev'], $content->cc, 'The default variables are given to every email.');
    self::assertSame(['audit@austral.dev'], $content->bcc);
    self::assertSame('ada@austral.dev', $content->replyTo);
    self::assertSame('Order 12 for Ada', $content->subject);
    self::assertSame('<p>Ada - Austral</p>', $content->html);
  }

  public function testTheVariablesGivenWinOverTheDefaultOnes(): void
  {
    self::assertSame('Other', $this->kit->renderer->render(new EmailContent(subject: '%site%'), new EmailVars(['site' => 'Other']))->subject);
    self::assertSame(['site' => 'Other', 'admin_email' => 'admin@austral.dev'], $this->kit->renderer->withDefaults(['site' => 'Other']));
    self::assertSame(EmailKit::DEFAULT_VARS, $this->kit->renderer->getDefaultVars());
  }

  public function testAnUnknownVariableIsRemovedFromAnEmailAndKeptInAPreview(): void
  {
    $content = new EmailContent(to: ['%email%'], subject: 'Hello %name%', html: '<p>%name%</p>');

    $email = $this->kit->renderer->render($content);
    $preview = $this->kit->renderer->render($content, preview: true);

    self::assertSame([], $email->to, 'An empty address is left out.');
    self::assertSame('Hello ', $email->subject);
    self::assertSame('<p></p>', $email->html);
    self::assertSame(['%email%'], $preview->to);
    self::assertSame('Hello %name%', $preview->subject);
    self::assertSame('<p>%name%</p>', $preview->html);
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function encodedTexts(): iterable
  {
    yield 'spaces' => ['https://austral.dev/?q=tarte%20aux%20pommes&n=%name%', 'https://austral.dev/?q=tarte%20aux%20pommes&n=Ada'];
    yield 'accents' => ['/caf%C3%A9%20cr%c3%a8me/%E2%82%AC/%F0%9F%98%80%', '/caf%C3%A9%20cr%c3%a8me/%E2%82%AC/%F0%9F%98%80%'];
    yield 'variable after' => ['%20%name%', '%20Ada'];
    yield 'variable before' => ['%name%%20', 'Ada%20'];
    yield 'variable between' => ['%C3%A9%name%%C3%A9', '%C3%A9Ada%C3%A9'];
    yield 'text then variable' => ['%20x%name%', '%20xAda'];
    yield 'variables that start with hexadecimal letters' => ['%date%-%20%date%-%address%-%facture%', '01/02-%2001/02--'];
    yield 'known variable that starts as an encoded character' => ['%3d_model%', 'Cube'];
    yield 'percent' => ['100%25 - 50%', '100%25 - 50%'];
  }

  #[DataProvider('encodedTexts')]
  public function testAnEncodedCharacterIsNotAVariable(string $text, string $expected): void
  {
    $content = $this->kit->renderer->render(new EmailContent(subject: $text, html: $text), new EmailVars(['name' => 'Ada', 'date' => '01/02', '3d_model' => 'Cube']));

    self::assertSame($expected, $content->subject);
    self::assertSame($expected, $content->html);
  }

  public function testTheEncodedCharactersAreNotVariablesOfTheTemplate(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['ContentEmail' => '<a href="/tarte%20aux%20pommes?a=%C3%A9%20%name%">%date%</a>']]);

    self::assertSame(['name', 'date', 'email'], $this->kit->renderer->detectVars($template));
  }

  public function testTheSecretValuesOfATextAreMasked(): void
  {
    self::assertSame('a ••• b ••• c ••• d •••', EmailRenderer::maskSecrets('a x<y> b x&lt;y&gt; c x%3Cy%3E d x<y>z', ['short' => 'x<y>', 'long' => 'x<y>z', 'empty' => ' ']));
    self::assertSame('kept', EmailRenderer::maskSecrets('kept', []));
  }

  public function testTheVariablesAreEscapedInTheHtmlOnly(): void
  {
    $content = $this->kit->renderer->render(
      new EmailContent(from: '%from%', subject: 'Message of %name%', html: '<p title="%name%">%name%</p>'),
      new EmailVars(['name' => '<script>alert("x")</script> & \'co\'', 'from' => 'Ada <ada@austral.dev>']),
    );

    self::assertSame('<p title="&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &apos;co&apos;">&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &apos;co&apos;</p>', $content->html);
    self::assertSame('Message of <script>alert("x")</script> & \'co\'', $content->subject, 'The subject is a text, not HTML.');
    self::assertSame('Ada <ada@austral.dev>', $content->from);
  }

  public function testTheHtmlVariablesAreNotEscapedAndAreReplacedInTheHtmlOnly(): void
  {
    $content = $this->kit->renderer->render(
      new EmailContent(to: ['%table%'], subject: 'Order %table%', html: '<div>%table%</div><p>%name%</p>'),
      new EmailVars(['name' => 'Ada', 'table' => '<b>escaped</b>'], ['table' => '<table><tr><td>1</td></tr></table>']),
    );

    self::assertSame('<div><table><tr><td>1</td></tr></table></div><p>Ada</p>', $content->html, 'An HTML variable wins over a variable of the same name in the HTML.');
    self::assertSame('Order <b>escaped</b>', $content->subject, 'Never an HTML variable in the subject.');
    self::assertSame(['<b>escaped</b>'], $content->to, 'Nor in the addresses.');

    $withoutVar = $this->kit->renderer->render(new EmailContent(subject: 'Order %table%'), new EmailVars(htmlVars: ['table' => '<table></table>']));
    self::assertSame('Order ', $withoutVar->subject);
  }

  /**
   * @return iterable<string, array{mixed, string}>
   */
  public static function values(): iterable
  {
    yield 'string' => ['Ada', 'Ada'];
    yield 'int' => [12, '12'];
    yield 'float' => [1.5, '1.5'];
    yield 'true' => [true, '1'];
    yield 'false' => [false, ''];
    yield 'null' => [null, ''];
    yield 'list' => [['a', 'b', 3], 'a, b, 3'];
    yield 'date' => [new \DateTimeImmutable('2026-12-08 10:30:00'), '2026-12-08 10:30'];
    yield 'stringable' => [new class implements \Stringable {
      public function __toString(): string
      {
        return 'text';
      }
    }, 'text'];
    yield 'object' => [new \stdClass(), ''];
  }

  #[DataProvider('values')]
  public function testTheValuesAsText(mixed $value, string $text): void
  {
    self::assertSame("[{$text}]", $this->kit->renderer->render(new EmailContent(subject: '[%value%]'), new EmailVars(['value' => $value]))->subject);
    self::assertSame($text, EmailVars::stringValue($value));
  }

  public function testTheSecretVariablesAreTextVariablesNotGivenToTheListeners(): void
  {
    $events = [];
    $this->kit->dispatcher->addListener(EmailRenderedEvent::NAME, static function (EmailRenderedEvent $event) use (&$events): void {
      $events[] = $event;
    });

    $content = $this->kit->renderer->render(new EmailContent(subject: 'Code %code%', html: '<p>%code%</p>'), new EmailVars(['name' => 'Ada'], [], ['code' => '<1>']));

    self::assertSame('Code <1>', $content->subject);
    self::assertSame('<p>&lt;1&gt;</p>', $content->html);
    self::assertArrayNotHasKey('code', $events[0]->getVars());
  }

  public function testAddressesAreMaskedWhenAnonymized(): void
  {
    $content = $this->kit->renderer->render(
      new EmailContent('%from%', ['%email%', 'b@austral.dev'], ['copy@austral.dev'], [], 'reply@austral.dev', 'Hello %email%', '<p>%email%</p>'),
      new EmailVars(['from' => 'shop@austral.dev', 'email' => 'ada@austral.dev']),
      anonymize: true,
    );

    self::assertSame('s***@austral.dev', $content->from);
    self::assertSame(['a**@austral.dev', 'b@austral.dev'], $content->to);
    self::assertSame(['c***@austral.dev'], $content->cc);
    self::assertSame('r****@austral.dev', $content->replyTo);
    self::assertSame('Hello ada@austral.dev', $content->subject, 'Only the addresses.');
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function addresses(): iterable
  {
    yield 'address' => ['matthieu@austral.dev', 'm*******@austral.dev'];
    yield 'two letters' => ['ab@austral.dev', 'a*@austral.dev'];
    yield 'one letter' => ['a@austral.dev', 'a@austral.dev'];
    yield 'variable' => ['%email%', '%email%'];
    yield 'at sign in the name' => ['"a@b"@austral.dev', '"****@austral.dev'];
  }

  #[DataProvider('addresses')]
  public function testAnonymizeAddress(string $address, string $masked): void
  {
    self::assertSame($masked, EmailRenderer::anonymizeAddress($address));
  }

  public function testTheAddressesOfATextAreMasked(): void
  {
    self::assertSame('Expected response code 250 from <a**@austral.dev>, b*@austral.dev refused (x@austral.dev).', EmailRenderer::maskAddresses('Expected response code 250 from <ada@austral.dev>, bo@austral.dev refused (x@austral.dev).'));
    self::assertSame('No address.', EmailRenderer::maskAddresses('No address.'));
  }

  public function testTheNamesOfVariables(): void
  {
    self::assertTrue(EmailRenderer::isVarName('order.lines-1_total'));
    self::assertFalse(EmailRenderer::isVarName('not a name'));
    self::assertFalse(EmailRenderer::isVarName('%name%'));
    self::assertFalse(EmailRenderer::isVarName(''));
  }

  /**
   * @return iterable<string, array{string|null, string|null}>
   */
  public static function templatePaths(): iterable
  {
    yield 'allowed' => ['emails/order.html.twig', null];
    yield 'empty' => ['', 'email.template_path.empty'];
    yield 'null' => [null, 'email.template_path.empty'];
    yield 'too long' => ['emails/'.str_repeat('a', 250).'.html.twig', 'email.template_path.length'];
    yield 'extension' => ['emails/order.txt', 'email.template_path.extension'];
    yield 'other folder' => ['admin/order.html.twig', 'email.template_path.prefix'];
    yield 'parent folder' => ['emails/../admin/order.html.twig', 'email.template_path.prefix'];
    yield 'missing' => ['emails/missing.html.twig', 'email.template_path.not_found'];
  }

  #[DataProvider('templatePaths')]
  public function testTheTwigTemplatesAllowed(?string $path, ?string $error): void
  {
    $this->kit->twigTemplates->setTemplate('emails/order.html.twig', '<p></p>');
    $this->kit->twigTemplates->setTemplate('admin/order.html.twig', '<p></p>');
    $this->kit->twigTemplates->setTemplate('emails/../admin/order.html.twig', '<p></p>');

    self::assertSame($error, $this->kit->renderer->templatePathError($path));
    self::assertSame(EmailKit::TEMPLATE_PATHS, $this->kit->renderer->getTemplatePaths());
  }

  public function testTheVariablesOfAnEntityComeFromEmailVarsInterfaceOnly(): void
  {
    self::assertSame(['object.name' => 'Ada <Lovelace>', 'object.email' => 'ada@austral.dev', 'object.company.name' => 'Austral'], EmailRenderer::objectVars(new Contact()));
    self::assertSame([], EmailRenderer::objectVars(new Note()), 'No public property of an entity without EmailVarsInterface.');
    self::assertSame([], EmailRenderer::objectVars(null));
  }

  public function testTheContentOfATemplateWrittenInTheBackOffice(): void
  {
    $template = $this->kit->template('contact', ['fr' => ['EmailsToCc' => ['cc@austral.dev'], 'EmailsToCci' => ['bcc@austral.dev'], 'EmailReplyTo' => 'reply@austral.dev'], 'en' => []]);
    $template->setCurrentLanguage('fr');

    $content = $this->kit->renderer->content($template);

    self::assertSame('no-reply@austral.dev', $content->from);
    self::assertSame(['%email%'], $content->to);
    self::assertSame(['cc@austral.dev'], $content->cc);
    self::assertSame(['bcc@austral.dev'], $content->bcc);
    self::assertSame('reply@austral.dev', $content->replyTo);
    self::assertSame('Hello %name% (fr)', $content->subject);
    self::assertSame('<p>Hello %name%, from %site% (fr)</p>', $content->html, 'The variables are replaced by render().');
    $template->setCurrentLanguage('en');
    self::assertSame('Hello %name% (en)', $this->kit->renderer->content($template)->subject);
  }

  public function testTheContentOfATwigTemplate(): void
  {
    $this->kit->twigTemplates->setTemplate('emails/order.html.twig', '<h1>{{ vars.name }} - {{ vars.site }}</h1>{{ html_vars.table|raw }}<p>%name%</p>');
    $template = $this->kit->template('order', ['fr' => ['TemplatePath' => 'emails/order.html.twig', 'ContentEmail' => '<p>not used</p>']], type: EmailTemplateInterface::TYPE_TEMPLATE);
    $template->setCurrentLanguage('fr');
    $vars = ['name' => '<b>Ada</b>'];
    $htmlVars = ['table' => '<table></table>'];

    $vars = new EmailVars($vars, $htmlVars);

    $content = $this->kit->renderer->content($template, $vars);
    self::assertSame('<h1>&lt;b&gt;Ada&lt;/b&gt; - Austral</h1><table></table><p>%name%</p>', $content->html, 'Escaped by Twig; the default variables are given.');
    self::assertTrue($content->htmlRendered);

    $rendered = $this->kit->renderer->render($content, $vars, 'order');
    self::assertSame('<h1>&lt;b&gt;Ada&lt;/b&gt; - Austral</h1><table></table><p>%name%</p>', $rendered->html, 'The output of Twig is final: its %x% are not variables.');
    self::assertNull($this->kit->renderer->content($template)->html, 'Without variables: the texts only.');
  }

  public function testATwigTemplateThatIsNotAllowedIsNotRendered(): void
  {
    $this->kit->twigTemplates->setTemplate('admin/secret.html.twig', '<p>secret</p>');
    $template = $this->kit->template('order', ['fr' => ['TemplatePath' => 'admin/secret.html.twig']], type: EmailTemplateInterface::TYPE_TEMPLATE);
    $template->setCurrentLanguage('fr');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The Twig template of the email template "order" is not allowed or does not exist.');
    $this->kit->renderer->content($template, new EmailVars());
  }

  public function testATemplateWithoutTranslationCannotBeRendered(): void
  {
    $template = new EmailTemplate();
    $template->setKeyname('empty');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The email template "empty" has no translation.');
    $this->kit->renderer->content($template);
  }

  public function testTheVariablesWrittenInTheTranslationsAreDetected(): void
  {
    $template = $this->kit->template('contact', [
      'fr' => ['EmailFrom' => '%from%', 'EmailsTo' => ['%email%', 'a@austral.dev'], 'EmailsToCc' => ['%copy%'], 'EmailsToCci' => ['%admin_email%'], 'EmailReplyTo' => '%reply-to%', 'EntitledEmail' => 'Order %order.id%', 'ContentEmail' => '<p>%name% %site% %name% 100% %not a var%</p>'],
      'en' => ['ContentEmail' => '<p>%name% %first_name%</p>'],
    ]);

    self::assertSame(['from', 'reply-to', 'order.id', 'name', 'email', 'copy', 'first_name'], $this->kit->renderer->detectVars($template), 'Once each, the default variables left out.');
  }

  public function testTheRenderedHtmlIsGivenToTheListeners(): void
  {
    $events = [];
    $this->kit->dispatcher->addListener(EmailRenderedEvent::NAME, static function (EmailRenderedEvent $event) use (&$events): void {
      $events[] = $event;
      $event->setHtml(str_replace('href="/', 'href="https://austral.dev/', $event->getHtml()));
    });

    $content = $this->kit->renderer->render(new EmailContent(subject: '%name%', html: '<a href="/page">%name%</a>'), new EmailVars(['name' => 'Ada']), 'contact', preview: true);
    $this->kit->renderer->render(new EmailContent(subject: 'No HTML'));

    self::assertSame('<a href="https://austral.dev/page">Ada</a>', $content->html);
    self::assertCount(1, $events, 'Not dispatched without HTML.');
    self::assertSame('contact', $events[0]->getKeyname());
    self::assertSame(['site' => 'Austral', 'admin_email' => 'admin@austral.dev', 'name' => 'Ada'], $events[0]->getVars());
    self::assertTrue($events[0]->isPreview());
  }
}
