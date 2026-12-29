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

namespace Austral\EmailBundle\Bridge\Admin\System;

use Austral\AdminBundle\Mail\SystemEmailType;
use Dom\Comment;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Austral System Email Guard.
 *
 * Checks the content of a customized email of the admin that holds a secret (a link or a code that logs in):
 * - the secret is there, else the user cannot log in;
 * - it is only a visible text, or the whole address of a link (href="%url%"): anywhere else (the source of an image, the
 *   parameter of another address, a form), reading the email would give it to another site, and with it the account;
 * - it is not in the subject, shown on locked screens and kept by the history.
 * Checked when the form is saved, and again before each sending (SystemEmailListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SystemEmailGuard
{
  /**
   * Elements refused in an email with a secret: they send or load something, or hide a text.
   */
  private const array FORBIDDEN = ['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'FORM', 'INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'IFRAME', 'OBJECT', 'EMBED', 'LINK', 'META', 'BASE', 'SVG', 'MATH'];

  /**
   * error
   *
   * @param SystemEmailType $type
   * @param string|null     $subject
   * @param string|null     $html
   *
   * @return string|null translation key of the error (domain validators), null when the content is right
   */
  public function error(SystemEmailType $type, ?string $subject, ?string $html): ?string
  {
    if (null === $name = $type->secretVar())
    {
      return null;
    }
    $secret = "%{$name}%";
    if (str_contains((string) $subject, $secret))
    {
      return 'email.system.secret_subject';
    }
    $body = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', \LIBXML_NOERROR, 'UTF-8')->documentElement;
    if (null === $body || !$this->isSafe($body, $secret))
    {
      return 'email.system.secret_place';
    }

    return $this->isShown($body, $secret) ? null : 'email.system.secret_missing';
  }

  /**
   * isSafe
   *
   * @param Node   $node
   * @param string $secret
   *
   * @return bool
   */
  private function isSafe(Node $node, string $secret): bool
  {
    if ($node instanceof Comment && str_contains($node->data, $secret))
    {
      return false;
    }
    if ($node instanceof Element)
    {
      if (\in_array(strtoupper($node->localName), self::FORBIDDEN, true))
      {
        return false;
      }
      foreach ($node->attributes as $attribute)
      {
        $isLink = 'A' === $node->tagName && 'href' === $attribute->name && $secret === trim($attribute->value);
        if (!$isLink && str_contains($attribute->name.$attribute->value, $secret))
        {
          return false;
        }
      }
    }
    foreach ($node->childNodes as $child)
    {
      if (!$this->isSafe($child, $secret))
      {
        return false;
      }
    }

    return true;
  }

  /**
   * isShown
   *
   * @param Node   $node
   * @param string $secret
   *
   * @return bool the secret is a text, or the address of a link that has a text
   */
  private function isShown(Node $node, string $secret): bool
  {
    if ($node instanceof Text)
    {
      return str_contains($node->data, $secret);
    }
    if ($node instanceof Element && 'A' === $node->tagName && $secret === trim((string) $node->getAttribute('href')) && '' !== trim((string) $node->textContent))
    {
      return true;
    }
    foreach ($node->childNodes as $child)
    {
      if ($this->isShown($child, $secret))
      {
        return true;
      }
    }

    return false;
  }
}
