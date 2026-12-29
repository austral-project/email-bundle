# Upgrade from 3.1 to 4.0

## Requirements

- PHP 8.4 minimum
- Symfony 7.4, with symfony/mailer
- Doctrine ORM 3
- symfony/messenger, only to send the emails with a worker (optional)
- austral/admin-bundle 4.0, only for the modules of the back office (optional)

## Update the dependencies

```diff
- "austral/email-bundle": "^3.1"
+ "austral/email-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time. symfony/proxy-manager-bridge and symfony/notifier are no longer required by the bundle: remove them if the project does not use them itself.

## Breaking changes

### Structure of the bundle and routes

The bundle follows the structure recommended by Symfony: `src/`, `config/`, `templates/` and `translations/` at the root of the package (the `Resources/` folder is removed). The bundle has no route anymore: remove its import.

```diff
- # config/routes/austral_email.yaml
- austral_email:
-   resource: '@AustralEmailBundle/Resources/config/routes.yaml'
```

The routes `email_iframe_view`, `email_iframe_view_not_anonymize` (`/view/{type}/{id}/{objectId}`) and `email_check_async_command` (`/check/async-command`) are removed: the preview is an action of the back office (see [Administration](#administration)), the state of the worker is on the configuration page of the admin.

The XML namespace of the configuration is `https://austral.dev/schema/dic/austral_email` (`https://austral.app/...` in 3.1).

### Layout of the templates

The templates have a new nullable column `layout` (`austral_email_template`): create the migration (`doctrine:migrations:diff`). The existing templates have no layout and are sent as before: choose one in their form, and remove from their content the logo and the footer that the layout gives.

### Sending an email: `EmailSender::send(TemplateEmail)`

`EmailSenderEvent` (`austral.event.email_sender.send`) and its subscriber are removed, and `EmailSender` has no state anymore (`setLanguage()`, `initEmailTemplateByKeymane()`, `setObject()`, `addVars()`, `addAttachementFiles()`, `execute()`, `send()` of 3.1 are removed). Build one `TemplateEmail` by email and give it to `EmailSender::send()` (inject `Austral\EmailBundle\Services\EmailSender`, or the public alias `austral.email.sender`):

```diff
- use Austral\EmailBundle\Event\EmailSenderEvent;
- use Austral\EmailBundle\Model\EmailAttachementFile;
-
- $event = new EmailSenderEvent('contact', $request->getLocale(), $contact, ['name' => $name], [new EmailAttachementFile($path)]);
- $this->dispatcher->dispatch($event, EmailSenderEvent::EVENT_AUSTRAL_EMAIL_SENDER_SEND);
+ use Austral\EmailBundle\Model\TemplateEmail;
+
+ $this->emailSender->send(
+   TemplateEmail::create('contact')->object($contact)->vars(['name' => $name])->attach($path),
+ );
```

```diff
- $container->get('austral.email_sender')->setLanguage('fr')->initEmailTemplateByKeymane('contact')
-   ->setObject($contact)->addVars(['name' => $name])->execute();
+ $container->get('austral.email.sender')->send(
+   TemplateEmail::create('contact')->language('fr')->object($contact)->vars(['name' => $name]),
+ );
```

| 3.1 | 4.0 |
|-----|-----|
| `new EmailSenderEvent($keyname, ...)` | `TemplateEmail::create($keyname)` (`InvalidArgumentException` for an empty key or a key longer than 255 characters) |
| argument `$language` (required) | `->language($language)`, optional: the language of the current request, else `kernel.default_locale` |
| argument `$object` | `->object($entity)` |
| argument `$vars` | `->vars($vars)`; see also `->htmlVars()` and `->secretVars()` below |
| argument `$attachementFiles` (`EmailAttachementFile[]`) | `->attach($path, $name, $mimeType)` or `->attach(new EmailAttachmentFile(...))`, once by file |
| argument `$async` (`"default"`, `true`, `false`) | `send($email, async: null)`: `null` = `austral_email.async` |

`send()` returns `true` when the email is sent or queued and `false` otherwise (template missing or disabled, error): it never throws, the error is logged and written in the history. There is no replacement by `sed`: search the calls with `grep -rnE 'EmailSenderEvent|austral\.email_sender|initEmailTemplateByKeymane' src/`.

### Disabled templates are no longer sent

The flag `is_enabled` of a template (switch of the list in the back office) was not read in 3.1: every template was sent. In 4.0, the email of a disabled template is not sent (`send()` returns `false`, the history gets a line `disabled`), and the worker checks it again before sending a queued email. The test of the back office and the sending again of an email of the history still send a disabled template.

> **Warning:** the column `is_enabled` is `false` by default and the templates created by `create_not_exist` in 3.1 were never enabled: after the upgrade, they are no longer sent, and no error is raised. Enable the templates in the back office, or enable all of them to keep the behavior of 3.1:

```sql
UPDATE austral_email_template SET is_enabled = 1;
```

### Templates created when they do not exist (`create_not_exist`)

A template unknown when an email is sent is now created **disabled** (to be read and enabled in the back office), so the first email is not sent. It is created only when `austral_email.defaults.from` is set; otherwise nothing is created, a warning is logged and `send()` returns `false`.

The key of a template is normalized when it is searched (`AustralTools::generatorKey()`), as when it is saved: `TemplateEmail::create('Contact Form')` finds the template saved with the key of `Contact Form`.

A key is used by one template only: the form of the back office refuses a key already used, and the copy of a template is disabled, with a free key. The templates already saved are not changed. With two templates of the same key, no email of this key is sent: find them with this query, then change a key in the back office.

```sql
SELECT keyname, COUNT(*) FROM austral_email_template GROUP BY keyname HAVING COUNT(*) > 1;
```

The bundle adds no unique constraint: once there is no duplicate, a project can add one to its entity (`#[ORM\UniqueConstraint(fields: ['keyname'])]`), except when it keeps a key by site.

### Variables

#### Escaped in the HTML: `htmlVars()`

The variables `%name%` are replaced in the subject, the addresses and the HTML content. In 4.0 their values are **escaped** in the HTML content (`<`, `>`, `&`, quotes). HTML built by the code (a table, a list of links) goes to `htmlVars()`: never escaped, replaced in the HTML content only.

```diff
  $sender->send(TemplateEmail::create('order')
-   ->vars(['customer' => $name, 'lines' => $linesHtml]));
+   ->vars(['customer' => $name])
+   ->htmlVars(['lines' => $linesHtml]));
```

> **Warning:** HTML given in `vars()` is shown as text in the email (`&lt;table&gt;...`), with no error. Never give a value of a visitor in `htmlVars()`.

The values are turned into strings when they are given: scalars, `Stringable`, dates (`Y-m-d H:i`), lists joined with `, `; a nested array is flattened with dots (`['user' => ['name' => 'A']]` gives `%user.name%`); any other value (an object that is not `Stringable`...) gives an empty string.

#### Replaced once: Twig templates

The variables are replaced in one pass. The HTML of a template of type `template` is the output of its Twig template and is final: its `%name%` are no longer replaced (in 3.1 they were replaced after the rendering of Twig). Print the variables with Twig, where `vars` are the text variables (with the variables of the entity and the default variables) and `html_vars` the HTML variables:

```diff
  {# templates/email/contact.html.twig #}
- <p>Hello %name%,</p>
- <p>Your order %object.reference%</p>
+ <p>Hello {{ vars.name }},</p>
+ <p>Your order {{ vars['object.reference'] }}</p>
+ {{ html_vars.lines|raw }}
```

An encoded character of a URL (`%20`, `%C3%A9`) is not a variable: a link such as `/apple%20pie%20recipe` can be written in a template. A name of variable that starts as an encoded character (`%20th_edition%`) is replaced when its value is given, but it is not found in the texts by the back office: choose another name.

> **Warning:** a `%name%` left in a Twig template is sent as it is, with no error.

The Twig template of a template must now end with `.html.twig`, start with one of the prefixes of `austral_email.template_paths` (default `['email/']`) and have no `..`. A template whose path is not allowed is not sent (status `error`). Add the folders of your templates:

```yaml
# config/packages/austral_email.yaml
austral_email:
  template_paths: [ 'email/', 'emails/' ]
```

#### Variables of the entity: `EmailVarsInterface`

The variables `object.*` of the entity of an email come only from `getEmailVars()` of `Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface`. In 3.1 a method `getEmailVars()` was enough, and without it all the properties of the entity were used (`(array) $object`).

```diff
- class Contact extends Entity
+ use Austral\EmailBundle\Entity\Interfaces\EmailVarsInterface;
+
+ class Contact extends Entity implements EmailVarsInterface
  {
    public function getEmailVars(): array
    {
      return ['name' => $this->name, 'email' => $this->email];
    }
  }
```

> **Warning:** an entity that has `getEmailVars()` without implementing `EmailVarsInterface`, or that relied on its properties, gives no variable `object.*` anymore, and no error is raised: the variables are removed from the email.

#### Secret variables (new)

`TemplateEmail::secretVars()` gives text variables that are never kept (a password, a token...): only their names are kept by the history, and the email is always sent at once, never queued, even when `SendEmailMessage` of symfony/mailer is routed to a transport of Messenger (it is given to `mailer.transports`: a decorator of `mailer` is not called). An email with secret variables cannot be sent again from the history.

### Asynchronous sending with Messenger

The bundle no longer configures Messenger: the prepend of `framework.messenger` (transports `async` and `failed`, `failure_transport`, bus `command_bus` with the middleware `router_context`), `MessengerPass`, the parameter `austral.resolve.messenger.routing.email_sender` and the option `async_command` are removed. Configure the transport and route the message in the Messenger configuration of the project:

```yaml
# config/packages/messenger.yaml
framework:
  messenger:
    transports:
      async: '%env(MESSENGER_TRANSPORT_DSN)%'
    routing:
      'Austral\EmailBundle\Message\EmailSenderMessage': async
```

> **Warning:** a project that used the transports `async` or `failed`, or the bus `command_bus`, defined by the bundle in 3.1 must define them itself. Without routing, `EmailSenderMessage` is handled at once by the bus, in the request.

An email is queued when it is asynchronous (`async` of `send()`, else `austral_email.async`), symfony/messenger is installed (`messenger.default_bus`), a worker `messenger:consume` runs and the email has no secret variable. Otherwise, or when the message cannot be dispatched, it is sent at once. The worker is seen through its heartbeat (tools-bundle, pool `austral_tools.status.cache_pool`): share this pool between the web server and the worker, otherwise every email is sent at once.

```diff
  # config/packages/austral_email.yaml
  austral_email:
-   async_command: false
```

The message `EmailSenderMessage` changes (key, language, class and id of the entity, variables, attachments as arrays, id of the history, HTML variables, `ignoreDisabled`): the messages of 3.1 still in the queue cannot be read. Empty the queue (run the worker of 3.1 until it is empty) before the upgrade. The files of the attachments must be readable by the worker; a file that does not exist or cannot be read is an error: the email is not sent (status `error`).

When the transport of the mailer fails, the message is tried again by Messenger: configure `retry_strategy` and `failure_transport`. Each try adds a line `error` to the history and dispatches `austral.email.history_updated`: a listener that warns about the errors is called for each one. The other errors (template, address, file, email refused with a code 5xx) are final.

```yaml
# config/packages/messenger.yaml
framework:
  messenger:
    failure_transport: failed
    transports:
      async:
        dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
        retry_strategy: { max_retries: 5, delay: 60000, multiplier: 3 }
      failed: 'doctrine://default?queue_name=failed'
```

### Addresses and logs stored as JSON (data of 3.1)

The addresses of the templates and of the history (`emails_to`, `emails_to_cc`, `emails_to_cci`) are JSON lists of strings, and the log of the history (`logs`) a JSON list of `{date, status, message}`. In 3.1 they were JSON objects of serialized PHP objects (`EmailAddress`, `EmailLog`): 4.0 never calls `unserialize()`. The tables and the columns do not change.

> **Warning:** without the queries below, the addresses of 3.1 are read as strings like `O:38:"Austral\EmailBundle\Model\EmailAddress"...`: the emails of these templates fail (status `error`) and the back office shows these strings. The logs of 3.1 are ignored.

Run these queries after the upgrade of the code (MySQL 8). They extract the address of each serialized `EmailAddress` (an address or a variable `%name%`) into a JSON list, and only change the values that are still JSON objects, so they can be run twice. Back up the tables first.

```sql
UPDATE austral_email_template_translate t SET t.emails_to = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to) = 'OBJECT';
UPDATE austral_email_template_translate t SET t.emails_to_cc = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to_cc, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to_cc) = 'OBJECT';
UPDATE austral_email_template_translate t SET t.emails_to_cci = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to_cci, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to_cci) = 'OBJECT';

UPDATE austral_email_history t SET t.emails_to = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to) = 'OBJECT';
UPDATE austral_email_history t SET t.emails_to_cc = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to_cc, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to_cc) = 'OBJECT';
UPDATE austral_email_history t SET t.emails_to_cci = (
    SELECT COALESCE(JSON_ARRAYAGG(REGEXP_REPLACE(j.v, '^.*email";s:[0-9]+:"(.*)";[}]$', '$1')), JSON_ARRAY())
    FROM JSON_TABLE(t.emails_to_cci, '$.*' COLUMNS (v LONGTEXT PATH '$')) AS j
  ) WHERE JSON_TYPE(t.emails_to_cci) = 'OBJECT';

-- The logs of 3.1 (serialized EmailLog) are not converted: emptied. The status of each email is kept.
UPDATE austral_email_history SET logs = JSON_ARRAY() WHERE JSON_TYPE(logs) = 'OBJECT';
```

With MariaDB (10.6 or higher), write the reference of `REGEXP_REPLACE` `'\\1'` instead of `'$1'`. These queries were checked on MySQL 8.4 and MariaDB 11.8. On another database, or if you prefer not to convert, enter the addresses of the templates again in the back office, and empty the history (action "delete all" of the module, or `DELETE FROM austral_email_history;`).

`EmailAddress` is now a simple object of the form of the back office (`getEmail()`, `setEmail()`, `list()`, `fromList()`), without id; `Model\EmailLog` is removed. The getters of the entities return `list<string>` for the addresses and `list<array{date: string, status: string, message: string|null}>` for the logs.

### History and anonymization

With `history.anonymize: true` (the default), the history keeps neither the variables nor the rendered content of an email: only the texts of the template with their `%variables%` (no content for a Twig template). The addresses are masked in the back office and in the messages of errors (history and logger). The class and the id of the entity are kept. An anonymized email cannot be sent again. In 3.1, only the display was masked.

The rows written by 3.1 with `anonymise = 1` still have their variables. To make them anonymous like the rows of 4.0:

```sql
UPDATE austral_email_history SET vars = NULL WHERE anonymise = 1;
```

An email that is not anonymized keeps its language in the reserved key `@language` of the column `vars` (no migration): `EmailSender::resend($history)` uses it. The rows without language (3.1) are sent again in the language of the current request.

The history is saved by `EmailHistoryEntityManager::save()` / `log()` before the email is sent or queued, then a notification is dispatched (see [Events](#events)): a listener can no longer change the history before it is saved.

### Events

| 3.1 | 4.0 |
|-----|-----|
| `EmailSenderEvent` (`austral.event.email_sender.send`) | removed: `EmailSender::send(TemplateEmail)` |
| `EmailHistoryEvent::EVENT_AUSTRAL_EMAIL_HISTORY_CREATE` (`austral.event.email_history.create`) | `EmailHistoryEvent::CREATED` (`austral.email.history_created`), dispatched after the save |
| `EmailHistoryEvent::EVENT_AUSTRAL_EMAIL_HISTORY_UPDATE` (`austral.event.email_history.update`) | `EmailHistoryEvent::UPDATED` (`austral.email.history_updated`), dispatched after the save |
| `EmailHistoryEvent::getEmailTemplate()`, `getObject()`, `getContentEmail()`, `setEmailHistory()` | `getHistory()` only |
| `EmailTemplateViewEvent` (`austral.email_template_view.init_vars`, `austral.email_template_view.reload_vars`), `setVars()` | `EmailPreviewVarsEvent::NAME` (`austral.email.preview_vars`), `getTemplate()`, `addVars()`, `addHtmlVars()` |
| | new: `EmailRenderedEvent::NAME` (`austral.email.rendered`), the HTML of an email rendered, `getHtml()` / `setHtml()` |

```diff
- public static function getSubscribedEvents(): array
- {
-   return [EmailTemplateViewEvent::EVENT_AUSTRAL_EMAIL_TEMPLATE_VIEW_INIT_VARS => 'initVars'];
- }
- public function initVars(EmailTemplateViewEvent $event): void
- {
-   $event->setVars(array_merge($event->getVars(), ['name' => 'John']));
- }
+ public static function getSubscribedEvents(): array
+ {
+   return [EmailPreviewVarsEvent::NAME => 'previewVars'];
+ }
+ public function previewVars(EmailPreviewVarsEvent $event): void
+ {
+   $event->addVars(['name' => 'John']);
+ }
```

> **Warning:** a listener of an event name of 3.1 is no longer called, and no error is raised.

### Links of the emails (website-bundle)

In 3.1 the links of the HTML of an email were made absolute by website-bundle (`austral.website.config_replace_dom`). email-bundle no longer knows website-bundle: it dispatches `austral.email.rendered`, that website-bundle 4.0 is to listen to.

> **Warning:** until a listener of `austral.email.rendered` does it, the relative links and images of the templates stay relative in the emails, with no error. Write absolute URLs in the templates, or add a listener:

```php
#[AsEventListener(EmailRenderedEvent::NAME)]
public function onRendered(EmailRenderedEvent $event): void
{
  $event->setHtml(str_replace('href="/', 'href="https://www.example.com/', $event->getHtml()));
}
```

### Classes moved, renamed or removed

| 3.1 | 4.0 |
|-----|-----|
| `Admin\EmailTemplateAdmin`, `Admin\EmailHistoryAdmin` | `Bridge\Admin\EmailTemplateAdmin`, `Bridge\Admin\EmailHistoryAdmin` (final) |
| `Listener\ConfigurationCheckerListener` | `Bridge\Admin\Listener\ConfigurationCheckListener` |
| `Services\EmailTransform` | `Services\EmailRenderer` (final, without state) |
| `Services\EmailSender` | `Services\EmailSender` (final, without state, new API) |
| `Model\EmailAttachementFile` | `Model\EmailAttachmentFile` (final, immutable: no setters) |
| `Event\EmailTemplateViewEvent` | `Event\EmailPreviewVarsEvent` |
| `Event\EmailSenderEvent` | removed |
| `EventSubscriber\EmailSenderSubscriber`, `EmailHistorySubscriber`, `EmailTemplateViewSubscriber` | removed |
| `Controller\EmailController` | removed (actions `preview` of the admin) |
| `Configuration\EmailConfiguration` | removed: parameters `austral_email.*` |
| `Form\Type\EmailAddressFormType` | removed |
| `Model\EmailLog` | removed (logs as arrays) |
| `DependencyInjection\Compiler\DoctrineResolveTargetEntityPass`, `MessengerPass` | removed |

```bash
grep -rlE 'retreiveBy|EmailAttachementFile|Anonymise\(|EmailBundle\\Admin\\' src/ templates/ config/ | xargs sed -i -E \
  -e 's/retreiveByKeyname/retrieveByKeyname/g' \
  -e 's/retreiveByEmailTemplateIdAndObject/retrieveByEmailTemplateAndObject/g' \
  -e 's/EmailAttachementFile/EmailAttachmentFile/g' \
  -e 's/([gs]et)Anonymise\(/\1Anonymize(/g' \
  -e 's/Austral\\EmailBundle\\Admin\\/Austral\\EmailBundle\\Bridge\\Admin\\/g'
```

> **Warning:** check the result with `git diff`. The Admin classes are final: an Admin of the project that extended them must be written again. `EmailPreviewVarsEvent` has a new API (see [Events](#events)): there is no replacement by `sed`.

### Entities

The entities are mapped with attributes (Doctrine ORM 3) instead of annotations. The tables and the columns do not change. Replace the entities of the application with the skeletons `src/Skeleton/Entity/EmailTemplate.php`, `EmailTemplateTranslate.php` and `EmailHistory.php` (`createNewTranslateByLanguage()` is no longer overridden: `getTranslateClassname()` gives the class of the translations; `@ORM\HasLifecycleCallbacks` is removed):

```diff
- /**
-  * @ORM\Table(name="austral_email_template")
-  * @ORM\Entity(repositoryClass="Austral\EmailBundle\Repository\EmailTemplateRepository")
-  * @ORM\HasLifecycleCallbacks
-  */
+ #[ORM\Table(name: 'austral_email_template')]
+ #[ORM\Entity(repositoryClass: EmailTemplateRepository::class)]
  class EmailTemplate extends BaseEmailTemplate
  {
-   public function createNewTranslateByLanguage(): EmailTemplateTranslateInterface
-   {
-     ...
-   }
+   public function getTranslateClassname(): string
+   {
+     return EmailTemplateTranslate::class;
+   }
  }
```

Then run `php bin/console doctrine:migrations:diff` and read the migration before running it: the tables and the columns are those of 3.1.

- The setters return `static`; `$id` is typed `string` (a UUID set by the constructor).
- `EmailHistoryInterface::getAnonymise()` / `setAnonymise()` are renamed `getAnonymize()` / `setAnonymize()` (column `anonymise` unchanged).
- Removed: `getEmailsToString()`, `getEmailsToCcString()`, `getEmailsToCciString()`, `updateEmailsTo()`, `updateEmailsToCc()`, `updateEmailsToCci()`, `setLogs()` (use `addLog($status, $message)`), `EmailTemplate::addVars()` (use `addVar()`).
- `setEmailsTo()`, `setEmailsToCc()`, `setEmailsToCci()` take a list of strings or of `EmailAddress`.
- `EmailHistoryInterface::STATUS_CREATE`, `STATUS_SEND`, `STATUS_ERROR`, `STATUS_DISABLED`; `EmailTemplateInterface::TYPE_TEMPLATE`, `TYPE_WYSIWYG`.
- `retreiveByKeyname()` of `EmailTemplateRepository` and `EmailTemplateEntityManager` is renamed `retrieveByKeyname(string $keyname, ?\Closure $closure = null)`; `retreiveByEmailTemplateIdAndObject()` of `EmailHistoryRepository` and `EmailHistoryEntityManager` is renamed `retrieveByEmailTemplateAndObject()`.

> **Warning:** if one of your repositories or entity managers **overrides** `retreiveByKeyname()` or `retreiveByEmailTemplateIdAndObject()`, your override is no longer called after the upgrade, and no error is raised. Rename it.

### Services

The services are defined explicitly (no autowiring, no autoconfiguration). Their ids are the class names, private: inject them through the constructor of your services. Only the public aliases can be fetched from the container.

| 3.1 | 4.0 |
|-----|-----|
| `austral.email_sender` | `austral.email.sender` (public alias of `Services\EmailSender`) |
| `austral.entity_manager.email_template`, `austral.entity_manager.email_history` | unchanged (public aliases) |
| `austral.email_transform` | removed: `Services\EmailRenderer` (private) |
| `austral.email.config` | removed: parameters `austral_email.*` |
| `austral.email_sender.message_handler` | removed: `Message\EmailSenderMessageHandler` (private, tag `messenger.message_handler`) |
| `austral.email_sender.event_subscriber`, `austral.email_history.event_subscriber`, `austral.email_template_view.event_subscriber` | removed |
| `austral.email.emailAddress_form_type` | removed |
| `austral.email.configuration_checker.listener` | removed: `Bridge\Admin\Listener\ConfigurationCheckListener` (private) |
| class aliases (`Austral\EmailBundle\Services\EmailSender`...) | the ids of the kept classes are their names, private |

### Configuration and parameters

The configuration has its defaults in its tree: `async`, `create_not_exist`, `history.enabled` and `history.anonymize` are `true` by default, `defaults.*` are empty. The option `async_command` is removed: remove it, or the configuration is refused.

> **Warning:** 3.1 added default values to the configuration (`defaults.from: email_from`, `defaults.to: email_to`, `defaults.vars.email_from: noreply@your-domain.com`, `defaults.vars.email_to: contact@your-domain.com`). 4.0 has none: without `defaults.from`, no template is created by `create_not_exist`, and no error is raised (a warning is logged). Write your values:

```yaml
# config/packages/austral_email.yaml
austral_email:
  defaults:
    from: email_from            # an address, or the name of a variable of "vars"
    to: email_to
    vars:
      email_from: no-reply@example.com
      email_to: contact@example.com
```

#### Classes of the entities: `entities`

The parameters `austral.entity.email_template.class`, `austral.entity.email_template_translate.class` and `austral.entity.email_history.class` are now set by the bundle from the configuration `entities`, and `resolve_target_entities` is added to DoctrineBundle by `prepend()`:

```diff
- # config/services.yaml
- parameters:
-   austral.entity.email_history.class: App\Entity\Email\EmailHistory
+ # config/packages/austral_email.yaml
+ austral_email:
+   entities:
+     template: App\Entity\Email\EmailTemplate                     # default: App\Entity\Austral\EmailBundle\EmailTemplate
+     template_translate: App\Entity\Email\EmailTemplateTranslate  # default: App\Entity\Austral\EmailBundle\EmailTemplateTranslate
+     history: App\Entity\Email\EmailHistory                       # default: App\Entity\Austral\EmailBundle\EmailHistory
```

> **Warning:** a class given in the parameters of 3.1 is no longer used to resolve the interfaces of the bundle, and no error is raised. Move it to `austral_email.entities`.

#### Parameters removed

| 3.1 | 4.0 |
|-----|-----|
| `austral_email_config` (the whole configuration) | `austral_email.async`, `austral_email.create_not_exist`, `austral_email.history.enabled`, `austral_email.history.anonymize`, `austral_email.defaults`, `austral_email.defaults.vars`, `austral_email.template_paths` |
| `austral.resolve_target_entities.email` | removed: `prepend()` of the extension, from `austral_email.entities` |
| `austral.resolve.messenger.routing.email_sender` | removed: routing of the project |
| `austral.admin.class.email_template.class`, `austral.admin.class.email_history.class` | `austral_admin.modules.email.children.template.class`, `...history.class` |
| `austral.admin.modules.email_bundle.email.enabled`, `.email.template.enabled`, `.email.history.enabled` | `austral_admin.modules.email.enabled`, `...children.template.enabled`, `...children.history.enabled` |
| `austral_admin.modules.email_bundle` | modules added by `prepend()` |

### Administration

The modules are added to admin-bundle by `prepend()` (`src/Bridge/Admin/austral_admin.yaml`) when admin-bundle is enabled. The module `email` and its children `template` (`email/template`) and `history` (`email/history`) keep the routes and the names of 3.1, so their roles (`ROLE_EMAIL`, `ROLE_EMAIL_TEMPLATE`, `ROLE_EMAIL_TEMPLATE_EDIT`...). Change or disable them in the configuration of admin-bundle:

```diff
- # config/services.yaml
- parameters:
-   austral.admin.modules.email_bundle.email.history.enabled: false
+ # config/packages/austral_admin.yaml
+ austral_admin:
+   modules:
+     email:
+       children:
+         history: { enabled: false }
```

> **Warning:** the parameters of 3.1 are no longer read, and no error is raised: a module disabled or an Admin class changed by a parameter comes back to the default of the bundle.

- New actions and roles: `preview` (`ROLE_EMAIL_TEMPLATE_PREVIEW`, `ROLE_EMAIL_HISTORY_PREVIEW`), `send-email` (`ROLE_EMAIL_TEMPLATE_SEND_EMAIL`: page of the test and sending; `ROLE_EMAIL_HISTORY_SEND_EMAIL`: sending again), `show` of the history (`ROLE_EMAIL_HISTORY_SHOW`). Run `php bin/console austral:admin:roles`, then give these roles to the groups.
- The history has a page `show` instead of the form `edit`: `ROLE_EMAIL_HISTORY_EDIT` is no longer used. Its actions `create`, `edit`, `duplicate`, `toggle` and `sort` are disabled.
- The test of a template and the sending again of an email are POST requests with the CSRF token of the admin: a GET on `send-email` of a template opens the page of the test, a GET on `send-email` of the history is refused (405).
- The preview and the test of a template are in the language of the form (query parameter `language`).
- The pictos use the names of design-bundle 4.0 (`austral-picto/mail`, `austral-picto/historic`...).
- The extra actions are declared with the long form of `extendActions` of admin-bundle 4.0, with their picto (`preview`: `austral-picto/eye`, in a new tab; `send-email`: `austral-picto/send` for a template, `austral-picto/refresh` for the history; `show`: `austral-picto/eye`): they have it in the rows of the list and in the headband of the form of a template. The row actions of a template are in the order of the configuration: edit, preview, send-email, duplicate, delete.

The templates of the admin are `@AustralEmail/admin/email-vars/email-vars.html.twig`, `email-preview/email-preview.html.twig`, `email-history/email-history.html.twig` and `email-send/email-send.html.twig`. The components of 3.1 (`Resources/views/Admin/Components/*.html.twig`) are removed.

> **Warning:** an override of a template of 3.1 in `templates/bundles/AustralEmailBundle/Admin/Components/` is no longer used, and no error is raised. Write it again from the new template, in `templates/bundles/AustralEmailBundle/admin/<component>/<component>.html.twig`.

### Content written in the back office

The content of a template of type `wysiwyg` is edited with the `WysiwygField` of form-bundle 4.0. Its option `tagStyles` allows these inline styles, in addition to the defaults of the editor: `color`, `background-color`, `text-align`, `font-size`, `font-weight`, the margins, `padding-left` and `text-indent` on `p`, `div`, `li` and the titles, and `color`, `background-color`, `font-size`, `font-weight` on `span` (`EmailTemplateAdmin::TAG_STYLES`).
