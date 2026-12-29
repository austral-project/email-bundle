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

namespace Austral\EmailBundle\Services;

use Austral\Contracts\Entity\EntityInterface;
use Austral\DesignBundle\Email\EmailBrand;
use Austral\DesignBundle\Email\EmailLayouts;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface;
use Austral\EmailBundle\Event\EmailRenderedEvent;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Austral\EmailBundle\Vars\EmailVarsProviderInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

/**
 * Austral Email Renderer.
 *
 * Builds the texts of an email from its template (content()), then replaces their variables (render()), in one pass:
 * - a variable is written %name% (letters, digits, "_", "." and "-"); the variables of austral_email.defaults.vars
 *   are given to every email; an encoded character of a URL (%20, %C3%A9) is not a variable;
 * - the text variables (vars, secretVars) are replaced in the subject, the addresses and the HTML content, escaped
 *   there; the HTML variables (htmlVars) in the HTML content only, never escaped;
 * - the HTML of a template of type "template" is the output of its Twig template (variables "vars" and "html_vars"):
 *   it is final, its %name% are never replaced (a value written by a visitor is never read as a variable).
 * The Twig template of a template ends with ".html.twig" and starts with one of austral_email.template_paths.
 * Without state: the variables are given to each call.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailRenderer
{
  /**
   * A variable in a text: %name%.
   */
  public const string VAR_PATTERN = '/%([A-Za-z0-9_][A-Za-z0-9_.\-]*)%/';

  /**
   * An encoded character of a URL at the beginning of a text: %20, %C3%A9 (UTF-8). The letters of a character of
   * several bytes are read only with all its bytes: "%date%" is not one.
   */
  private const string ENCODED_PATTERN = '/^(?:%[0-7][0-9A-F]|%(?:C[2-9A-F]|D[0-9A-F])%[89AB][0-9A-F]|%E[0-9A-F](?:%[89AB][0-9A-F]){2}|%F[0-4](?:%[89AB][0-9A-F]){3})/i';

  /**
   * A name of variable.
   */
  public const string VAR_NAME_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/';

  /**
   * Extension of the Twig template of a template.
   */
  public const string TEMPLATE_EXTENSION = '.html.twig';

  /**
   * Longest path of a Twig template (column template_path).
   */
  public const int TEMPLATE_PATH_MAX_LENGTH = 255;

  /**
   * Prefix of the variables of the layouts, given by Bridge\Design\LayoutEmailVars: the brand of the site, read when the
   * email is sent. Not shown in the back office.
   */
  public const string LAYOUT_VARS_PREFIX = 'layout.';

  /**
   * An address in a text (the messages of errors of an anonymized history).
   */
  private const string ADDRESS_PATTERN = '/[^\s<>()"\',;:@]+@[^\s<>()"\',;:@]+/u';

  /**
   * EmailRenderer constructor
   *
   * @param Environment                          $twig          renders the templates of type "template"
   * @param EventDispatcherInterface             $dispatcher    dispatches EmailRenderedEvent
   * @param array<string, mixed>                 $defaultVars   austral_email.defaults.vars
   * @param list<string>                         $templatePaths austral_email.template_paths: prefixes allowed for the Twig templates
   * @param iterable<EmailVarsProviderInterface> $varsProviders Services tagged "austral_email.vars_provider"
   * @param EmailLayouts|null                    $layouts       null without design-bundle: no layout
   */
  public function __construct(
    private readonly Environment $twig,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly array $defaultVars = [],
    private readonly array $templatePaths = [],
    private readonly iterable $varsProviders = [],
    private readonly ?EmailLayouts $layouts = null,
  ) {
  }

  /**
   * getDefaultVars
   * The variables given to every email: austral_email.defaults.vars, then the variables of the providers.
   *
   * @return array<string, string>
   */
  public function getDefaultVars(): array
  {
    return array_replace(EmailVars::toStrings($this->defaultVars), $this->providedVars());
  }

  /**
   * providedVars
   * The variables of the providers (EmailVarsProviderInterface), read now.
   *
   * @return array<string, string>
   */
  public function providedVars(): array
  {
    $vars = [];
    foreach ($this->varsProviders as $provider)
    {
      $vars = array_replace($vars, EmailVars::toStrings($provider->vars()));
    }

    return $vars;
  }

  /**
   * content
   * The texts of the current translation of a template, the variables not replaced. The HTML of a template of type
   * "template" is its Twig template rendered with the variables (final, htmlRendered); without variables (null) it is
   * not rendered (null).
   *
   * @param EmailTemplateInterface $template
   * @param EmailVars|null         $vars
   *
   * @return EmailContent
   *
   * @throws \RuntimeException when the template has no translation or its Twig template is not allowed
   */
  public function content(EmailTemplateInterface $template, ?EmailVars $vars = null): EmailContent
  {
    $translate = $template->getTranslateCurrent();
    if (!$translate instanceof EmailTemplateTranslateInterface)
    {
      throw new \RuntimeException(\sprintf('The email template "%s" has no translation.', $template->getKeyname()));
    }
    $html = $translate->getContentEmail();
    $htmlRendered = false;
    if (EmailTemplateInterface::TYPE_TEMPLATE === $template->getType())
    {
      $html = null;
      if (null !== $vars)
      {
        $path = (string) $translate->getTemplatePath();
        if (null !== $this->templatePathError($path))
        {
          throw new \RuntimeException(\sprintf('The Twig template of the email template "%s" is not allowed or does not exist.', $template->getKeyname()));
        }
        $html = $this->twig->render($path, [
          'vars' => $this->withDefaults($vars->text()),
          'html_vars' => $vars->htmlVars,
        ]);
        $htmlRendered = true;
      }
    }

    return new EmailContent(
      $translate->getEmailFrom(),
      $translate->getEmailsTo(),
      $translate->getEmailsToCc(),
      $translate->getEmailsToCci(),
      $translate->getEmailReplyTo(),
      $translate->getEntitledEmail(),
      $html,
      $htmlRendered,
      EmailTemplateInterface::TYPE_TEMPLATE !== $template->getType() ? $template->getLayout() : null,
      $template->getLanguageCurrent(),
    );
  }

  /**
   * render
   * The texts with their variables replaced (once), the HTML put in its layout, then given to the listeners of
   * EmailRenderedEvent.
   *
   * @param EmailContent   $content
   * @param EmailVars|null $vars      added to the default variables
   * @param string|null    $keyname   key of the template
   * @param bool           $anonymize the addresses are masked
   * @param bool           $preview   a preview: the unknown variables are kept, as %name%
   *
   * @return EmailContent
   */
  public function render(EmailContent $content, ?EmailVars $vars = null, ?string $keyname = null, bool $anonymize = false, bool $preview = false): EmailContent
  {
    $vars ??= new EmailVars();
    $text = $this->withDefaults($vars->text());
    $address = fn (?string $value): ?string => null !== ($value = $this->replace($value, $text, $preview)) && $anonymize ? self::anonymizeAddress($value) : $value;
    $addresses = static fn (array $values): array => array_values(array_filter(array_map($address, $values), static fn (?string $value): bool => null !== $value && '' !== trim($value)));

    $subject = $this->replace($content->subject, $text, $preview);
    $html = $content->htmlRendered ? $content->html : $this->replace($content->html, $text, $preview, $vars->htmlVars);
    if (null !== $html && null !== $content->layout && null !== $this->layouts)
    {
      $html = $this->layouts->render($content->layout, $html, (string) $subject, $this->brand($text), $content->language);
    }
    if (null !== $html)
    {
      $event = new EmailRenderedEvent($html, $keyname, $this->withDefaults($vars->vars), $preview);
      $this->dispatcher->dispatch($event, EmailRenderedEvent::NAME);
      $html = $event->getHtml();
    }

    return new EmailContent(
      $address($content->from),
      $addresses($content->to),
      $addresses($content->cc),
      $addresses($content->bcc),
      $address($content->replyTo),
      $subject,
      $html,
      true,
    );
  }

  /**
   * getAdminVars
   * The default variables shown in the back office: without those of the layouts.
   *
   * @return array<string, string>
   */
  public function getAdminVars(): array
  {
    return array_filter($this->getDefaultVars(), static fn (string $name): bool => !str_starts_with($name, self::LAYOUT_VARS_PREFIX), \ARRAY_FILTER_USE_KEY);
  }

  /**
   * detectVars
   * The names of the variables written in the texts of the translations of a template, the default variables and
   * the encoded characters of the URLs left out.
   *
   * @param EmailTemplateInterface $template
   *
   * @return list<string>
   */
  public function detectVars(EmailTemplateInterface $template): array
  {
    $names = [];
    foreach ($template->getTranslates() as $translate)
    {
      if (!$translate instanceof EmailTemplateTranslateInterface)
      {
        continue;
      }
      $texts = [
        $translate->getEmailFrom(),
        $translate->getEmailReplyTo(),
        $translate->getEntitledEmail(),
        $translate->getContentEmail(),
        ...$translate->getEmailsTo(),
        ...$translate->getEmailsToCc(),
        ...$translate->getEmailsToCci(),
      ];
      foreach ($texts as $text)
      {
        $this->replaceNames((string) $text, $this->defaultVars, static function (string $name) use (&$names): string {
          $names[] = $name;

          return '';
        });
      }
    }

    return array_values(array_unique(array_filter($names, fn (string $name): bool => !\array_key_exists($name, $this->defaultVars))));
  }

  /**
   * withDefaults
   *
   * @param array<array-key, mixed> $vars
   *
   * @return array<string, string> the default variables, then the variables given, as strings
   */
  public function withDefaults(array $vars): array
  {
    return array_replace($this->getDefaultVars(), EmailVars::toStrings($vars));
  }

  /**
   * templatePathError
   * Checks the Twig template of a template: at most TEMPLATE_PATH_MAX_LENGTH characters, the extension
   * TEMPLATE_EXTENSION, one of the prefixes of austral_email.template_paths, no "..", and it exists.
   *
   * @param string|null $path
   *
   * @return string|null null when the path is allowed, else the translation key of the error (domain validators)
   */
  public function templatePathError(?string $path): ?string
  {
    $path = (string) $path;

    return match (true)
    {
      '' === $path => 'email.template_path.empty',
      \strlen($path) > self::TEMPLATE_PATH_MAX_LENGTH => 'email.template_path.length',
      !str_ends_with($path, self::TEMPLATE_EXTENSION) => 'email.template_path.extension',
      str_contains($path, '..') || !$this->hasAllowedPrefix($path) => 'email.template_path.prefix',
      !$this->twig->getLoader()->exists($path) => 'email.template_path.not_found',
      default => null,
    };
  }

  /**
   * getTemplatePaths
   *
   * @return list<string> the prefixes allowed for the Twig templates (austral_email.template_paths)
   */
  public function getTemplatePaths(): array
  {
    return $this->templatePaths;
  }

  /**
   * objectVars
   * The variables of the entity of an email, named "object.*", as strings: the values of getEmailVars() when the
   * entity implements EmailVarsInterface, none otherwise.
   *
   * @param EntityInterface<object>|null $object
   *
   * @return array<string, string>
   */
  public static function objectVars(?EntityInterface $object): array
  {
    if (!$object instanceof EmailVarsInterface)
    {
      return [];
    }

    return EmailVars::flatten($object->getEmailVars(), 'object.');
  }

  /**
   * isVarName
   *
   * @param string $name
   *
   * @return bool the name can be written %name% in a template
   */
  public static function isVarName(string $name): bool
  {
    return 1 === preg_match(self::VAR_NAME_PATTERN, $name);
  }

  /**
   * anonymizeAddress
   * The name of an address (before the at sign) masked after its first letter; a text that is not an address is
   * kept.
   *
   * @param string $address
   *
   * @return string
   */
  public static function anonymizeAddress(string $address): string
  {
    $position = strrpos($address, '@');
    if (false === $position || $position < 2)
    {
      // Not an address (a variable not replaced) or a name of one letter: kept as it is
      return $address;
    }

    return substr($address, 0, 1).str_repeat('*', $position - 1).substr($address, $position);
  }

  /**
   * maskAddresses
   * The addresses of a text masked (anonymizeAddress()), e.g. the message of an error of an anonymized history.
   *
   * @param string $text
   *
   * @return string
   */
  public static function maskAddresses(string $text): string
  {
    return preg_replace_callback(self::ADDRESS_PATTERN, static fn (array $match): string => self::anonymizeAddress($match[0]), $text) ?? '';
  }

  /**
   * maskSecrets
   * The values of the secret variables of a text replaced by EmailVars::SECRET_MASK, as they are given, trimmed,
   * escaped (HTML) or encoded (URL), e.g. the message of an error.
   *
   * @param string                $text
   * @param array<string, string> $secretVars
   *
   * @return string
   */
  public static function maskSecrets(string $text, array $secretVars): string
  {
    $masks = [];
    foreach ($secretVars as $value)
    {
      foreach ([$value, trim($value), htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'), rawurlencode($value), urlencode($value)] as $written)
      {
        if ('' !== trim($written))
        {
          $masks[$written] = EmailVars::SECRET_MASK;
        }
      }
    }

    return strtr($text, $masks);
  }

  /**
   * brand
   *
   * @param array<string, string> $vars
   *
   * @return EmailBrand
   */
  private function brand(array $vars): EmailBrand
  {
    $value = static fn (string $name): ?string => ($vars[self::LAYOUT_VARS_PREFIX.$name] ?? '') ?: null;

    return new EmailBrand($value('name'), $value('logo'), $value('logo_alt'), $value('url'));
  }

  /**
   * hasAllowedPrefix
   *
   * @param string $path
   *
   * @return bool
   */
  private function hasAllowedPrefix(string $path): bool
  {
    foreach ($this->templatePaths as $prefix)
    {
      if ('' !== $prefix && str_starts_with($path, $prefix))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * replace
   * Replaces the variables of a text, once. An unknown variable is kept in a preview, else removed.
   *
   * @param string|null                $text
   * @param array<string, string>      $vars        text variables
   * @param bool                       $keepUnknown
   * @param array<string, string>|null $htmlVars    null: a text (subject, address); an array: the HTML content, the
   *                                                text variables escaped, the HTML variables not
   *
   * @return string|null
   */
  private function replace(?string $text, array $vars, bool $keepUnknown, ?array $htmlVars = null): ?string
  {
    if (null === $text || '' === $text)
    {
      return $text;
    }

    return $this->replaceNames($text, $vars + ($htmlVars ?? []), static function (string $name) use ($vars, $keepUnknown, $htmlVars): string {
      if (null !== $htmlVars && \array_key_exists($name, $htmlVars))
      {
        return $htmlVars[$name];
      }
      if (!\array_key_exists($name, $vars))
      {
        return $keepUnknown ? "%{$name}%" : '';
      }

      return null !== $htmlVars ? htmlspecialchars($vars[$name], \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') : $vars[$name];
    });
  }

  /**
   * replaceNames
   * Replaces each %name% of a text, once. An encoded character of a URL (ENCODED_PATTERN) is kept, and the text is
   * read again right after it ("%20%name%" has the variable "name"), unless the name is a known variable.
   *
   * @param string                   $text
   * @param array<array-key, mixed>  $known   by name
   * @param \Closure(string): string $replace gives the text written instead of a variable, from its name
   *
   * @return string
   */
  private function replaceNames(string $text, array $known, \Closure $replace): string
  {
    $result = '';
    $offset = 0;
    while (1 === preg_match(self::VAR_PATTERN, $text, $match, \PREG_OFFSET_CAPTURE, $offset))
    {
      [$variable, $position] = $match[0];
      $name = $match[1][0];
      $result .= substr($text, $offset, $position - $offset);
      if (!\array_key_exists($name, $known) && 1 === preg_match(self::ENCODED_PATTERN, substr($text, $position, 12), $encoded))
      {
        $result .= $encoded[0];
        $offset = $position + \strlen($encoded[0]);
        continue;
      }
      $result .= $replace($name);
      $offset = $position + \strlen($variable);
    }

    return $result.substr($text, $offset);
  }
}
