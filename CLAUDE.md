# mod_qlform – notes for Claude

Site module that renders a form from Joomla form XML (entered in the module options, `[` `]` instead of
`<` `>`), validates it and sends mails / stores to a database / uploads files / Joomla messages.
User documentation: `README.md`.

## Structure

- Joomla 4+ module: `services/provider.php`, namespace **`QlformNamespace\Module\Qlform`** (not `Hoochicken\…`!)
  with `\Site` appended for site classes, `src/` → `QlformNamespace\Module\Qlform\Site\…`.
- `src/Dispatcher/Dispatcher.php`: entry; builds the form, handles the POST, picks the layout.
- `src/Helper/FormProcessor.php`: the whole processing flow (form from XML, validation, captcha, mails,
  database, file upload, messages). Most logic and most tests live here.
- `src/Database`, `src/Mail`, `src/Message`, `src/Model`: helpers used by `FormProcessor`.
- `src/Field/*Field.php`, `src/Rule/*Rule.php`: custom form fields / validation rules of the **admin**
  module form (manifest `addfieldprefix` / `addruleprefix`).
- `php/classes/*.php-rename-me-when-using-me`: hook classes for site owners
  (`modQlformValidation`, `modQlformPreprocessData`, `modQlformSomethingElse`,
  `modQlformSomethingCompletelyDifferent`). Renamed to `.php` they are loaded by
  `FormProcessor::loadCustomClasses()`; keep their constructor/method signatures stable.
- `tmpl/default.php` + `default_*.php` sub layouts (Bootstrap 5 markup), `media/css|js`.
- Language files keep the prefixed names `language/<tag>/<tag>.mod_qlform.ini`.

## Tests

PHPUnit 11 against the Joomla libraries of a real Joomla 6 installation (default: the site the module
lives in, `../..`; override with `JOOMLA_ROOT`).

```sh
docker compose run --rm test                        # own php 8.3 container, see docker-compose.yml
vendor/bin/phpunit                                  # inside a PHP container with composer install done
vendor/bin/phpunit --filter FormProcessorTest
```

- `tests/Unit/QlformTestCase.php`: base class, mocks the site application, language (returns keys),
  mailer (collects mails in `$this->sentMails`), form factory and event dispatcher. Use `setRequest()`
  to fake POST data.
- `Package/PackageTest.php`: manifest ↔ files ↔ language keys ↔ media consistency.
- `Package/CodeQualityTest.php`: enforced rules for **all** code in `src/`:
  no legacy API (`JFactory`, `jimport`, …), `_JEXEC` guard in every shipped PHP file, PSR-4 paths,
  explicit visibility and full parameter/return types on every method, no BOMs.
  New code has to follow these rules or the suite fails.
- `failOnWarning`, `failOnRisky`, `beStrictAboutOutputDuringTests` are on: no stray output in tests.

## Conventions

- PHP ≥ 8.3, typed properties/params/returns, `\defined('_JEXEC') or die;` in every PHP file.
- Joomla 6 API only (Factory::getApplication(), container services, no `J*` classes).
- Releases: `joomla-version` skill; `_jupdate/mod_qlform.xml` targets `(5|6)\..*`.
