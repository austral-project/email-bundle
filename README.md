# Austral Email

[![Version](https://img.shields.io/packagist/v/austral/email-bundle?label=version)](https://packagist.org/packages/austral/email-bundle)
[![CI](https://github.com/austral-project/email-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/email-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/email-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/email-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/email-bundle)](LICENSE)

The templates of the emails of the site, written in the back office by language, sent with Symfony Mailer at once or by a Messenger worker, and the history of the emails sent.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4, with symfony/mailer (a `MAILER_DSN`)
- Doctrine ORM 3
- Optional: symfony/messenger, to send the emails with a worker; [austral/admin-bundle](https://github.com/austral-project/admin-bundle), for the modules of the back office; [austral/design-bundle](https://github.com/austral-project/design-bundle), for the layouts of the emails

## Installation

```bash
composer require austral/email-bundle
```

If you do not use Symfony Flex, register the bundle and those it needs in `config/bundles.php`:

```php
return [
    // ...
    Austral\ToolsBundle\AustralToolsBundle::class => ['all' => true],
    Austral\EntityBundle\AustralEntityBundle::class => ['all' => true],
    Austral\EntityTranslateBundle\AustralEntityTranslateBundle::class => ['all' => true],
    Austral\EmailBundle\AustralEmailBundle::class => ['all' => true],
];
```

Without the recipe, copy the three entities of the application (`App\Entity\Austral\EmailBundle\`, tables `austral_email_template`, `austral_email_template_translate` and `austral_email_history`), and write `config/packages/austral_email.yaml` (see [Configuration](#configuration)):

```bash
mkdir -p src/Entity/Austral/EmailBundle
cp vendor/austral/email-bundle/src/Skeleton/Entity/*.php src/Entity/Austral/EmailBundle/
```

Then update the database schema:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## Configuration

All the keys are optional:

```yaml
# config/packages/austral_email.yaml
austral_email:
  async: true                  # sends with Messenger when a worker runs, at once otherwise
  create_not_exist: true       # an unknown template is created (disabled) when an email is sent; needs defaults.from
  history:
    enabled: true              # every email is kept in the history (status, date, log)
    anonymize: true            # no variables nor rendered content kept, addresses masked
  defaults:                    # sender and recipients of a created template:
    from: email_from           # an address, or the name of a variable of "vars" (written %email_from%)
    to: email_to
    to_cc: ~
    to_cci: ~
    vars:                      # variables given to every email
      email_from: no-reply@example.com
      email_to: contact@example.com
  template_paths: [ 'email/' ] # prefixes allowed for the Twig template of a template (".html.twig")
  entities:
    template: App\Entity\Austral\EmailBundle\EmailTemplate
    template_translate: App\Entity\Austral\EmailBundle\EmailTemplateTranslate
    history: App\Entity\Austral\EmailBundle\EmailHistory
```

There is no default address: without `defaults.from`, an unknown template is not created and its email is not sent (a warning is logged).

Variables that depend on the request (the current site...) are given by a service implementing
`Austral\EmailBundle\Vars\EmailVarsProviderInterface` (tag `austral_email.vars_provider`, automatic): its `vars()` are
added to `defaults.vars` and read when the email is sent, so an asynchronous email keeps the values of the request that
sent it. The variables given to the email win. With [austral/domain-bundle](https://github.com/austral-project/domain-bundle),
the variables of the current site are given this way (`%domain.email_from%`, `%domain.contact_email%`...): with
`defaults.from: domain.email_from`, a created template is sent by the address of the site.

```php
final class ShopVars implements EmailVarsProviderInterface
{
  public function vars(): array
  {
    return ['shop.name' => $this->shops->current()->getName()];
  }
}
```

## Usage

### Send an email

A template is found by its key (normalized as the keys of the back office). Build one `TemplateEmail` by email and give it to `EmailSender` (inject `Austral\EmailBundle\Services\EmailSender`, or the public service `austral.email.sender`):

```php
use Austral\EmailBundle\Model\TemplateEmail;
use Austral\EmailBundle\Services\EmailSender;

public function __construct(private readonly EmailSender $emailSender) {}

$sent = $this->emailSender->send(
  TemplateEmail::create('contact')
    ->language('fr')                       // optional: the language of the current request, else kernel.default_locale
    ->object($contact)                     // optional: the entity of the email
    ->vars(['name' => $name, 'message' => $message])
    ->attach($pathOfTheFile, 'quote.pdf'), // optional, once by file
);
```

`send()` returns `true` when the email is sent or queued, `false` otherwise: the template does not exist (and is not created), it is disabled, or the email cannot be sent. It never throws: the error is logged and written in the history.

A disabled template is not sent: the history gets a line `disabled`. A template created by `create_not_exist` is created disabled, with the key as subject and the addresses of `defaults`: write it and enable it in the back office.

### Templates and variables

The key of a template is used by one template only: the form of the back office refuses a key already used, and the copy of a template gets a free key (`contact-2`) and is disabled. The database has no unique constraint: with two templates of the same key (created by the code, or before this check), no email of this key is sent, and an error is logged.

A template has, by language, a sender, recipients, copies, blind copies, a reply-to address, a subject and an HTML content. Its content is written in the back office (type `wysiwyg`) or is a Twig template of the project (type `template`). A variable is written `%name%` (letters, digits, `_`, `.` and `-`) in the subject, the addresses and the content; the variables of `defaults.vars` are given to every email. An unknown variable is removed (kept as `%name%` in a preview). An encoded character of a URL (`%20`, `%C3%A9`, in UTF-8) is not a variable: `https://example.com/?q=apple%20pie%20recipe&name=%name%` has only the variable `name`.

The variables are replaced once. The values given to `vars()` are text: escaped in the HTML content. The values are turned into strings when they are given: scalars, `Stringable`, dates (`Y-m-d H:i`), lists joined with `, `; a nested array is flattened with dots (`['user' => ['name' => 'A']]` gives `%user.name%`).

The Twig template of a template of type `template` ends with `.html.twig`, starts with one of `template_paths` and has no `..`. It receives `vars` (text variables, escaped by Twig) and `html_vars` (HTML variables). Its output is final: its `%name%` are not replaced.

```twig
{# templates/email/order.html.twig #}
<p>Hello {{ vars.name }},</p>
<p>Your order {{ vars['object.reference'] }}</p>
{{ html_vars.lines|raw }}
```

The email has an HTML part only.

> **Warning:** never put a variable that comes from a visitor in an attribute of URL (`href`, `src`) or in a `style` attribute of a template: escaping keeps it from closing the attribute, not from giving a `javascript:` URL, another site or CSS. Use these variables in the text only, and build the URLs in the code.

### Layouts

With [austral/design-bundle](https://github.com/austral-project/design-bundle), the content written in the back office is put in a layout: the logo and the name of the site (those of the current domain with domain-bundle), a frame, a footer. The layouts are those of `austral_design.email.layouts` (`framed`, `centered`, `letter` and yours, see its README), chosen by template (`EmailTemplateInterface::getLayout()`); a new template has the default one, `null` is no layout. A Twig template (type `template`) is the whole email: it has no layout.

The subject is the title of the email in `framed` and `centered`. The logo and the name are read when the email is sent (variables `layout.*`): an email of the worker keeps those of the site that sent it.

### HTML variables

HTML built by the code itself (a table of the lines of an order, a list of links) goes to `htmlVars()`: never escaped, replaced in the HTML content only (not in the subject nor in the addresses). Never give a value of a visitor here, and escape the values you put in this HTML.

```php
$this->emailSender->send(TemplateEmail::create('order')
  ->vars(['name' => $customer->getName()])
  ->htmlVars(['lines' => $this->twig->render('email/_order-lines.html.twig', ['order' => $order])]));
```

### Secret variables

A password, a token or a link of reset goes to `secretVars()`: text variables as `vars()`, never kept. The history keeps only their names (shown `•••` in its preview), and the email is always sent at once, never queued in Messenger, even when the project routes `Symfony\Component\Mailer\Messenger\SendEmailMessage` to a transport: it is given to the transport of the mailer (`mailer.transports`), with the events of the mailer. A decorator of the service `mailer` is not called for these emails. Their values are masked in the messages of errors (history, logger). Such an email cannot be sent again from the history.

```php
$this->emailSender->send(TemplateEmail::create('password-reset')
  ->object($user)
  ->secretVars(['reset_url' => $resetUrl]));
```

### Variables of an entity

The entity given to `object()` brings variables `%object.*%` only when it implements `EmailVarsInterface`:

```php
use Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface;

class Contact extends Entity implements EmailVarsInterface
{
  public function getEmailVars(): array
  {
    return ['name' => $this->name, 'email' => $this->email]; // %object.name%, %object.email%
  }
}
```

The class and the id of the entity are kept by the history and the message of the worker: the entity is read again to send the email again.

### Attached files

`attach()` takes a path, or an `EmailAttachmentFile`. A file that does not exist or cannot be read when the email is sent is an error: the email is not sent, `send()` returns `false` (`true` when the email was queued) and the history and the logger have the name of the file. With a worker, the file must be readable by the worker until the email is sent.

### Asynchronous sending

An email is queued in Messenger (`Austral\EmailBundle\Message\EmailSenderMessage`) when:

- it is asynchronous: argument `async` of `send()` (`true`, `false`, `null` = `austral_email.async`);
- symfony/messenger is installed (the bus `messenger.default_bus`);
- a worker `messenger:consume` runs, as seen by its heartbeat (`ServicesStatusChecker` of tools-bundle, written by the worker in the pool `austral_tools.status.cache_pool`: a pool shared by the web server and the worker when they run in separate containers);
- it has no secret variable.

Otherwise it is sent at once, and also when the message cannot be dispatched. Route the message to a transport of the project:

```yaml
# config/packages/messenger.yaml
framework:
  messenger:
    transports:
      async: '%env(MESSENGER_TRANSPORT_DSN)%'
    routing:
      'Austral\EmailBundle\Message\EmailSenderMessage': async
```

```bash
php bin/console messenger:consume async
```

Without routing, the message is handled at once by the bus, in the request. The worker reads the template again: a template deleted or disabled since the email was queued is not sent (a line `error` or `disabled` in the history). If the project also routes `Symfony\Component\Mailer\Messenger\SendEmailMessage` to a transport, the mailer queues the emails too (except those with secret variables): the status `send` of the history means that the email was given to the mailer, and its failures are not in the history.

When the transport of the mailer fails (server stopped, connection cut, authentication, code 4xx), the error is written in the history, then Messenger tries the message again, as the `retry_strategy` of its transport says, and sends it to the `failure_transport` at the end. Each try adds a line to the history; its status is the one of the last try. The other errors are final, not tried again: template missing or disabled, address not valid, attached file missing, email refused by the SMTP server (code 5xx).

A message received again (worker stopped before Messenger removes the message) is not sent a second time when the history says that its email is sent. This needs `history.enabled`. If the connection is cut after the server accepted the email but before its answer, nobody can know it: this email can be sent twice.

### History

With `history.enabled`, each email is saved before it is sent or queued, with its template, its entity (class and id), its addresses, its subject, its content and its log: `create`, then `send`, `error` (with the message of the error) or `disabled`.

With `history.anonymize` (the default), the history keeps neither the variables nor the rendered content: the texts of the template with their `%variables%` (no content for a Twig template). The addresses are masked in the back office (`j***@example.com`) and in the messages of errors, in the history and in the logger. An anonymized email cannot be sent again.

An email that is not anonymized keeps its language: `EmailSender::resend($history)` sends it again in this language, or in the one given (`resend($history, 'fr')`). An older history without language is sent again in the language of the current request.

### Events

| Event | Class | When |
|-------|-------|------|
| `austral.email.history_created` | `EmailHistoryEvent::CREATED` | an email of the history is saved, before it is sent or queued (`getHistory()`) |
| `austral.email.history_updated` | `EmailHistoryEvent::UPDATED` | a step is added to its log (`getHistory()`) |
| `austral.email.rendered` | `EmailRenderedEvent::NAME` | the HTML of an email is rendered, for an email sent and for a preview: change it with `setHtml()` (`getKeyname()`, `getVars()`, `isPreview()`) |
| `austral.email.preview_vars` | `EmailPreviewVarsEvent::NAME` | before the preview of a template in the back office: give example values with `addVars()` and `addHtmlVars()` (`getTemplate()`) |

The links of the emails are not changed by the bundle: a listener of `austral.email.rendered` can make them absolute.

```php
use Austral\EmailBundle\Event\EmailPreviewVarsEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(EmailPreviewVarsEvent::NAME)]
public function previewVars(EmailPreviewVarsEvent $event): void
{
  if ('contact' === $event->getTemplate()->getKeyname())
  {
    $event->addVars(['name' => 'Jane Doe', 'message' => 'Hello']);
  }
}
```

## Administration

With [austral/admin-bundle](https://github.com/austral-project/admin-bundle), the module **Email** (`email`) is added to the back office (`src/Bridge/Admin/`), nothing to configure:

- **Email** (`email/template`): the templates, enabled or not, their form by language (addresses, subject, content written with the editor or path of a Twig template) with the variables found in their texts, and the actions:
  - `preview` (GET): the email alone, in an iframe of the form or in a new tab, with the example values of `austral.email.preview_vars`, in the language of the form;
  - `send-email`: the page of the test (GET), a field by variable of the template, and the sending of the test (POST with the CSRF token of the admin), at once, even for a disabled template, in the language of the form it was opened from;
  The form shows the texts being written in their layout, before they are saved (page module `email/draft`, without menu, with the role of the templates);
- **System emails** (`email/system`): the emails the admin sends by itself (password reset, login link, two-factor code, changes of the two-factor authentication and of the passkeys), see [System emails](#system-emails);
- **History** (`email/history`): the emails sent, the last first (template, entity, status, date), and the actions:
  - `show` (GET): the page of an email, its addresses, its subject, its log and its preview;
  - `preview` (GET): the email alone, in the iframe of its page;
  - `send-email` (POST with the CSRF token of the admin): sends the email again, in its language, with the template as it is now, its variables and its entity, but not its files; not for an anonymized email nor for an email with secret variables;
  - delete an email, delete all; no creation and no form;
- the language of the preview and of the test of a template is the query parameter `language`: a language of `austral_admin.languages.content` or of a translation of the template, 404 otherwise; without it (list of the templates), the language of the interface;
- the actions have their picto in the rows of the list and in the headband of the form of a template (`extendActions` in the long form of admin-bundle, in `src/Bridge/Admin/austral_admin.yaml`); the preview of a template opens in a new tab;
- the checks of the configuration page: asynchronous sending, state of the worker, creation of the templates, history, anonymization, default sender.

The preview is served alone, with a Content Security Policy `sandbox` without script, framed by the admin only and never cached.

| Action | Role |
|---|---|
| module | `ROLE_EMAIL` |
| templates: list, create, edit, delete… | `ROLE_EMAIL_TEMPLATE`, `ROLE_EMAIL_TEMPLATE_EDIT`… |
| preview of a template | `ROLE_EMAIL_TEMPLATE_PREVIEW` |
| page of the test and sending of a test | `ROLE_EMAIL_TEMPLATE_SEND_EMAIL` |
| system emails | `ROLE_EMAIL_SYSTEM`, `ROLE_EMAIL_SYSTEM_PREVIEW` |
| customize a system email, see and edit its template | `ROLE_EMAIL_SYSTEM_CUSTOMIZE` (with `ROLE_EMAIL_TEMPLATE_EDIT`) |
| go back to its original content | `ROLE_EMAIL_SYSTEM_RESTORE` |
| send it to oneself | `ROLE_EMAIL_SYSTEM_TEST` |
| history: list, delete… | `ROLE_EMAIL_HISTORY`… |
| page of an email | `ROLE_EMAIL_HISTORY_SHOW` |
| preview of an email | `ROLE_EMAIL_HISTORY_PREVIEW` |
| send an email again | `ROLE_EMAIL_HISTORY_SEND_EMAIL` |

`php bin/console austral:admin:roles` creates these roles. The pages are the templates `@AustralEmail/admin/email-send/email-send.html.twig`, `email-history/email-history.html.twig`, `email-preview/email-preview.html.twig` and `email-vars/email-vars.html.twig`, to override in `templates/bundles/AustralEmailBundle/admin/`. The modules are changed or disabled in the configuration of admin-bundle:

```yaml
austral_admin:
  modules:
    email:
      children:
        history: { enabled: false }
```

### System emails

The emails of the admin are sent with their original content, by `austral_admin.mail.from`. "Customize" creates a template with this content, whose key is `system-<type>` (`system-login-link`), edited as any other one, without its addresses; "Back to the original" deletes it. The keys starting with `system-` are refused for the other templates.

- The original content is sent when the template is disabled, has no translation in the language of the user, cannot be rendered or is refused by the check below: a template never prevents a user from logging in.
- The link (`%url%`) or the code (`%code%`) must be in the content, as a visible text or as the whole address of a link or a button. Anywhere else (an image, the parameter of another address, a form, the subject), it is refused when the form is saved and before each sending: reading the email would give the account to another site.
- Whoever customizes these emails writes to every user of the admin: give `ROLE_EMAIL_SYSTEM_CUSTOMIZE` to administrators only.
- Each one has its line in the history (sender, recipient, subject, status), never its content. With `history.anonymize`, the address is masked.

The scripts and the styles of the form are in `encore.mjs`, detected by admin-bundle: build the administration again (`npm run build`).

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
