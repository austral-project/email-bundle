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

namespace Austral\EmailBundle\Bridge\Admin;

use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Email Preview Response.
 *
 * The HTML of an email alone, shown in the iframe of a page of the admin (actions "preview"). Its content is not
 * controlled (written in the back office, variables of the visitors): the response is a sandbox without script
 * (Content-Security-Policy "sandbox", no script source), framed by the admin only, never cached and its type never
 * guessed by the browser. The images of the email are allowed (https and data URLs).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmailPreviewResponse extends Response
{
  /**
   * The headers of a preview.
   */
  public const array HEADERS = [
    'Content-Type' => 'text/html; charset=UTF-8',
    'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; font-src https: data:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'; sandbox",
    'X-Content-Type-Options' => 'nosniff',
    'X-Frame-Options' => 'SAMEORIGIN',
    'Referrer-Policy' => 'no-referrer',
    'Cache-Control' => 'no-store, private',
  ];

  /**
   * EmailPreviewResponse constructor
   *
   * @param string|null $html the HTML of the email
   */
  public function __construct(?string $html)
  {
    parent::__construct($html ?? '', self::HTTP_OK, self::HEADERS);
  }
}
