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
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface;
use Austral\EmailBundle\Event\EmailRenderedEvent;
use Austral\EmailBundle\Model\EmailContent;
use Austral\EmailBundle\Model\EmailVars;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

/**
 * Austral Email Renderer.
 *
 * Builds the texts of an email from its template (content()), then replaces their variables (render()), in one pass:
 * - a variable is written %name% (letters, digits, "_", "." and "-"); the variables of austral_email.defaults.vars
 *   are given to every email;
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
   * An address in a text (the messages of errors of an anonymized history).
   */
  private const string ADDRESS_PATTERN = '/[^\s<>()"\',;:@]+@[^\s<>()"\',;:@]+/u';

  /**
   * EmailRenderer constructor
   *
   * @param Environment              $twig          renders the templates of type "template"
   * @param EventDispatcherInterface $dispatcher    dispatches EmailRenderedEvent
   * @param array<string, mixed>     $defaultVars   austral_email.defaults.vars
   * @param list<string>             $templatePaths austral_email.template_paths: prefixes allowed for the Twig templates
   */
  public function __construct(
    private readonly Environment $twig,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly array $defaultVars = [],
    private readonly array $templatePaths = [],
  ) {
  }

  /**
   * getDefaultVars
   *
   * @return array<string, string>
   */
  public function getDefaultVars(): array
  {
    return EmailVars::toStrings($this->defaultVars);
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
    );
  }

  /**
   * render
   * The texts with their variables replaced (once), then the HTML given to the listeners of EmailRenderedEvent.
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

    $html = $content->htmlRendered ? $content->html : $this->replace($content->html, $text, $preview, $vars->htmlVars);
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
      $this->replace($content->subject, $text, $preview),
      $html,
      true,
    );
  }

  /**
   * detectVars
   * The names of the variables written in the texts of the translations of a template, the default variables
   * left out.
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
        if (null !== $text && preg_match_all(self::VAR_PATTERN, $text, $matches))
        {
          array_push($names, ...$matches[1]);
        }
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

    return preg_replace_callback(self::VAR_PATTERN, static function (array $match) use ($vars, $keepUnknown, $htmlVars): string {
      if (null !== $htmlVars && \array_key_exists($match[1], $htmlVars))
      {
        return $htmlVars[$match[1]];
      }
      if (!\array_key_exists($match[1], $vars))
      {
        return $keepUnknown ? $match[0] : '';
      }

      return null !== $htmlVars ? htmlspecialchars($vars[$match[1]], \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') : $vars[$match[1]];
    }, $text);
  }
}
