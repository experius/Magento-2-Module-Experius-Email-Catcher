![Email Catcher](docs/images/banner.svg)

# experius/module-emailcatcher

Magento 2 module **`Experius_EmailCatcher`** intercepts outgoing mail, stores copies in the database, and exposes them in the admin. It supports preview, resend, forward, retention cleanup, and rules that limit which messages are delivered—especially alongside Magento’s **Disable Email Communications** setting.

## Business value / commercial overview

### Problem and audience

Magento shops send a steady stream of transactional email (orders, account, newsletters triggered by the platform, and so on). On staging and local environments, sending that mail to real customers is risky; in production, debugging “what was sent?” often means digging through logs or mail servers. This module addresses that gap for **developers** and **Magento admin users** who need to **see, test, and control outbound email** without changing how the storefront looks to shoppers.

It is relevant to **B2C and B2B** Magento projects where teams run non-production environments, tune email templates, or must keep global “do not send” switches on while still allowing selected mail through.

### Key benefits (from shipped behavior)

- **Capture a copy of outgoing mail** in the database whenever the catcher is enabled, so teams can audit content and layout after the fact.
- **Preview HTML in the admin** in a popup window, which supports template and styling checks without relying on an inbox.
- **Resend or forward** a stored message from the admin grid (same stored body/subject, not a full Magento template re-render).
- **Safer non-production workflows** by pairing with Magento **Disable Email Communications** while optionally still delivering mail to **admin users** or **explicitly allowed addresses**.
- **Selective sending** via template whitelist (only chosen Magento email templates are delivered) or address blacklist (listed *To* addresses are blocked from delivery but still logged).
- **Automatic retention**: old records are removed on a schedule (and manually) based on configurable age.

### Example scenarios

| Scenario | How the module helps (per code paths) |
|----------|----------------------------------------|
| Staging shop with customer emails turned off globally | Enable catcher + Magento `system/smtp/disable`; use **Enable Admin Users Receive Email** so staff inboxes still get mail when all recipients are admins or **Allow Email Addresses**. |
| QA wants to verify order confirmation layout | Trigger the email on staging; open **System → Tools → Email Catcher**, use **View** on the row. |
| Developer must not email real customers except password reset | Enable **Use whitelist** and select only the password-reset (or other) templates; other templates are logged but not sent. |
| Block mail to a known test address on shared staging | Enable **Use Blacklist** and add the address; sends to that primary *To* address are logged with subject `Prevent Being Sent - Blacklisted Email Address` and not delivered. |
| Ops needs to resend a caught message | Use **Resend** on the grid row (or **Forward** with a different address). |
| Database growth from logged mail | Set **Days you want to save the emails**; cron at 03:00 or **Run Cleanup** in the grid removes older rows. |

### Who interacts where

| Role | Storefront | Admin | CLI |
|------|------------|-------|-----|
| **Customer / guest** | No module UI. They receive—or do not receive—email only as a result of Magento sends and this module’s whitelist/blacklist/SMTP-disable bypass rules. | — | — |
| **Admin user** | — | **Stores → Configuration → Advanced → Email Catcher**; **System → Tools → Email Catcher** (grid, preview, resend, forward, cleanup). Admin emails are used when deciding SMTP-disable bypass. | — |
| **Developer / agency** | — | Same as admin; typically enables the module on lower environments and configures whitelist/blacklist. | No commands shipped; uses standard `bin/magento` install/enable only. |

There is **no `view/frontend`** area, layout, or theme integration in this package—the logic runs at Magento’s mail transport layer, independent of Luma, Hyvä, or other storefront themes.

### Related Experius packages

| Package | Relationship |
|---------|----------------|
| `experius/module-smtpallowadminemails` | **Must not** be installed together: `composer.json` declares a **conflict** with `experius/module-smtpallowadminemails`. Choose one approach for admin email when communications are disabled. |

No other Experius module dependencies are declared in `composer.json`.

### Limitations (what this module does **not** do)

- No customer-facing pages, blocks, or checkout changes.
- No REST/GraphQL **Web API** (`webapi.xml` is absent).
- No dedicated **CLI** commands beyond normal Magento module lifecycle.
- No shipped **i18n** CSV files; strings use Magento’s `__()` / `translate` attributes only.
- Does not replace an SMTP provider or inbound mailbox; it only intercepts **outbound** `TransportInterface::sendMessage` flows Magento already uses.
- **Blacklist** applies to the **first** *To* address only (`getTo()[0]` in the transport plugin).
- **Whitelist** depends on the template identifier captured from `TransportBuilder::setTemplateIdentifier`; messages without that context may not match the whitelist as expected.
- **Resend/forward** rebuilds mail from stored **body/subject/sender/recipient** fields (`Model\Mail`), not from live template variables.
- Grid data provider **strips `body`** from listing collection items (`Grid\Collection::addItem`) for performance; full body is loaded only for preview/send.
- `experius_emailcatcher.store_id` exists in schema but **`saveMessage()` does not set `store_id`** on new records.
- Constants `URL_PATH_DELETE` and `URL_PATH_DETAILS` exist on the grid actions column class but **no matching admin controllers** are present; grid actions implemented in code are **View**, **Resend**, and **Forward** only.

---

## Requirements

| Requirement | Source |
|-------------|--------|
| **PHP** `^8` | `composer.json` |
| **Magento modules** (load order): `Magento_Backend`, `Magento_Email`, `Magento_Sales` | `etc/module.xml` |
| **Composer conflict** | Do not install alongside `experius/module-smtpallowadminemails` |

`composer.json` does not declare a `magento/product-community-edition` (or similar) version constraint. Match the module’s major release to your Magento version using project requirements and [CHANGELOG.md](CHANGELOG.md) release notes (for example, recent entries refer to Magento 2.4.8 compatibility work).

**Hyvä / Luma:** not referenced in this repository. Behavior is theme-agnostic because it plugins core mail classes, not storefront layout.

## Installation

On production, add `--keep-generated` to `setup:upgrade` where appropriate.

### Composer (recommended)

```bash
composer require experius/module-emailcatcher
php bin/magento module:enable Experius_EmailCatcher
php bin/magento setup:upgrade
php bin/magento cache:flush
```

### Copy into `app/code`

1. Place the module in `app/code/Experius/EmailCatcher`.
2. Run:

```bash
php bin/magento module:enable Experius_EmailCatcher
php bin/magento setup:upgrade
php bin/magento cache:flush
```

**Module name (registration):** `Experius_EmailCatcher` (`registration.php`).

## Configuration

**Admin path:** Stores → Settings → Configuration → **Advanced** → **Email Catcher**  
**Section ID:** `emailcatcher`  
**Tab:** `advanced`  
**Scopes:** default, website, and store (`showInDefault`, `showInWebsite`, `showInStore` on section and groups)  
**ACL resource (declared on section):** `Experius_EmailCatcher::config_experius_emailcatcher` — referenced in `etc/adminhtml/system.xml` but **not** defined in `etc/acl.xml`; ensure admin roles can access configuration (may require a custom ACL merge in your project).

### General (`emailcatcher/general`)

| Label | Config path | Type | Default | Visibility |
|-------|-------------|------|---------|------------|
| Enable email catcher | `emailcatcher/general/enabled` | Yes/No (`Magento\Config\Model\Config\Source\Yesno`) | `1` | Always |
| Days you want to save the emails | `emailcatcher/general/days_to_clean` | text, validated `validate-number validate-not-negative-number` | `30` | When **Enable email catcher** = Yes |

### Whitelist (`emailcatcher/whitelist`)

| Label | Config path | Type | Default | Visibility |
|-------|-------------|------|---------|------------|
| Use whitelist | `emailcatcher/whitelist/apply_whitelist` | Yes/No (`canRestore="1"`) | `0` | Always |
| Email Template Whitelist | `emailcatcher/whitelist/email_templates` | multiselect (`Experius\EmailCatcher\Model\Config\Source\EmailTemplates`) | *(empty)* | When **Use whitelist** = Yes |

**Comments (from `system.xml`):**

- **Use whitelist:** If applied, whitelisted templates are sent and all others are stopped. If disabled, all emails are sent (after logging).
- **Email Template Whitelist:** Whitelist templates that may be sent; leave blank to stop all emails when the whitelist is active.

**Email template options:** Magento file-based templates from `Magento\Email\Model\Template\Config::getAvailableTemplates()` (label includes group name) plus DB custom templates from `Template\Collection` (label suffixed with `(Custom)`), sorted by label.

### Blacklist (`emailcatcher/blacklist`)

| Label | Config path | Type | Default | Visibility |
|-------|-------------|------|---------|------------|
| Use Blacklist | `emailcatcher/blacklist/apply_blacklist` | Yes/No (`canRestore="1"`) | `0` | Always |
| Block Email Addresses | `emailcatcher/blacklist/block_email_addresses` | textarea | *(empty)* | When **Use Blacklist** = Yes |

**Comment:** If applied, listed addresses do not receive emails.  
**Runtime:** comma-separated list (`explode(',', …)` in `TransportInterface` plugin).

### Development (`emailcatcher/development`)

| Label | Config path | Type | Default | Visibility |
|-------|-------------|------|---------|------------|
| Enable Admin Users Receive Email | `emailcatcher/development/enabled` | Yes/No | `1` | Always |
| Allow Email Addresses | `emailcatcher/development/allow_email_addresses` | textarea | *(not in `config.xml`)* | When **Use Blacklist** = Yes (`depends` on `emailcatcher/blacklist/apply_blacklist` in `system.xml`) |

**Comment on Enable Admin Users Receive Email:** Admin users can still receive email when **Disable Email Communications** is enabled, or enable delivery to single addresses when combined with **Allow Email Addresses**.

**Runtime:** comma-separated allowed addresses merged with all emails from `Magento\User\Model\ResourceModel\User\Collection` when evaluating SMTP disable bypass.

### Related Magento core setting

| Admin path | Config path | Purpose |
|------------|-------------|---------|
| Stores → Settings → Configuration → Advanced → System → Mail Sending Settings → **Disable Email Communications** | `system/smtp/disable` | When enabled, `TransportInterfacePlugin` restricts sending unless admin-user bypass applies |

![Email Catcher settings](Docs/Screenshots/email-catcher-settings.png)

## Features and usage

### Email interception flow

When `emailcatcher/general/enabled` is Yes:

1. `Plugin\Magento\Framework\Mail\Template\TransportBuilder::afterSetTemplateIdentifier` stores the template ID in `Registry\CurrentTemplate`.
2. `Plugin\Magento\Framework\Mail\TransportInterface::aroundSendMessage`:
   - If catcher disabled → normal send.
   - If blacklist on and primary *To* in list → save with altered subject, **do not** call `$proceed()`.
   - Else **save** message via `Model\Emailcatcher::saveMessage`.
   - If whitelist **off** → `$proceed()` (send).
   - If whitelist **on** → send only if `CurrentTemplate` is in configured template list; otherwise skip `$proceed()`.

### SMTP disabled + admin bypass

`Plugin\Magento\Framework\Mail\TransportInterfacePlugin` registers as plugin name `EmailDisable` (sort order `3`), overriding Magento’s plugin of the same name. When `system/smtp/disable` is set, sending proceeds only if `emailcatcher/development/enabled` is Yes **and** every *To*, *CC*, and *BCC* address is in the union of admin user emails and **Allow Email Addresses**.

### Sales transactional `isEnabled`

`Plugin\Magento\Sales\Model\Order\Email\Container\IdentityInterface::afterIsEnabled` runs when Magento’s `applyStoreEmailConfigToSalesEmail` plugin is **disabled** in `di.xml`. If email catcher is disabled for the store, sales email containers honor `system/smtp/disable`; if catcher is enabled, the original `$result` is kept.

### Admin: Email Catcher grid

**Menu:** System → Tools → **Email Catcher** (`etc/adminhtml/menu.xml`, parent `Magento_Backend::system_tools`)  
**Route:** `experius_emailcatcher/emailcatcher/index`  
**Page title:** “Experius Email Catcher”  
**ACL:** `Experius_EmailCatcher::emailcatcher`

| Column | Filters / notes |
|--------|-----------------|
| ID (`emailcatcher_id`) | text, default sort desc |
| Subject, From, To, CC, BCC | text |
| Created At | date range, `Magento\Ui\Component\Listing\Columns\Date` |

| Action | URL | Behavior |
|--------|-----|----------|
| **View** | `experius_emailcatcher/preview/index?emailcatcher_id=` | Popup (`Experius_EmailCatcher/js/grid/columns/actions`, 800×700); raw HTML body |
| **Resend** | `experius_emailcatcher/emailcatcher/send` | Confirmation; resends to original recipient |
| **Forward** | `experius_emailcatcher/emailcatcher/forward` | Form with email field; POST to `send` with `email` |
| **Run Cleanup** (toolbar) | `experius_emailcatcher/emailcatcher/cleanup` | Deletes rows older than configured days |

![Email Catcher grid](Docs/Screenshots/emailcatcher-grid.png)  
![Grid actions and preview](Docs/Screenshots/email-catcher-grid-options.png)  
![Email preview](Docs/Screenshots/email-catcher-preview.png)  
![System → Tools → Email Catcher](Docs/Screenshots/system-tools-emailcatcher.png)

### Forward screen

- **Controller:** `Controller\Adminhtml\EmailCatcher\Forward`
- **Blocks:** `Block\Adminhtml\Forward\Edit` (save button label **Send**), `Block\Adminhtml\Forward\Edit\Form`
- **Form:** required email, hidden `selected` / `emailcatcher_id`, POST to `*/*/send`

---

## Technical reference

### Package layout (high level)

| Area | Contents |
|------|----------|
| `Plugin/` | Mail transport, transport builder, sales identity |
| `Model/` | `Emailcatcher`, `Mail`, config source `EmailTemplates`, resource models |
| `Controller/Adminhtml/` | Grid index, send, forward, cleanup, preview |
| `Cron/` | `Clean` |
| `Ui/Component/` | Grid actions column |
| `view/adminhtml/` | Layout, UI component, custom grid actions JS |
| `etc/` | `module.xml`, `config.xml`, `adminhtml/system.xml`, `di.xml`, `acl.xml`, `menu.xml`, `routes.xml`, `crontab.xml`, `db_schema.xml` |

### ACL resources (`etc/acl.xml`)

| Resource ID | Title | Parent |
|-------------|-------|--------|
| `Experius_EmailCatcher::emailcatcher` | Email Catcher | `Magento_Backend::tools` |

### Admin routes (`etc/adminhtml/routes.xml`)

| Router | Front name | Module |
|--------|------------|--------|
| `admin` | `experius_emailcatcher` | `Experius_EmailCatcher` (before `Magento_Backend`) |

### Controllers

| Class | Path | Purpose |
|-------|------|---------|
| `Controller\Adminhtml\EmailCatcher\Index` | `/emailcatcher/index` | UI grid page |
| `Controller\Adminhtml\EmailCatcher\Send` | `/emailcatcher/send` | Resend/forward send via `Model\Mail` |
| `Controller\Adminhtml\EmailCatcher\Forward` | `/emailcatcher/forward` | Forward form |
| `Controller\Adminhtml\EmailCatcher\Cleanup` | `/emailcatcher/cleanup` | Manual retention cleanup |
| `Controller\Adminhtml\Preview\Index` | `/preview/index` | Raw body for preview window |

No `ADMIN_RESOURCE` constants in controllers; standard backend `Action` authorization applies.

### View / adminhtml

| File | Role |
|------|------|
| `view/adminhtml/layout/experius_emailcatcher_emailcatcher_index.xml` | Layout handle `experius_emailcatcher_emailcatcher_index`; loads UI component `experius_emailcatcher_index` |
| `view/adminhtml/ui_component/experius_emailcatcher_index.xml` | Grid definition, data source `experius_emailcatcher_grid_data_source` → `Experius\EmailCatcher\Model\ResourceModel\Emailcatcher\Grid\Collection` (`etc/di.xml`) |
| `view/adminhtml/web/js/grid/columns/actions.js` | Extends `Magento_Ui/js/grid/columns/actions`; `_popup` opens preview in new window |

**Frontend (`view/frontend`):** not present.

### Dependency injection (`etc/di.xml`)

| Type | Plugin / config | Sort order | Notes |
|------|-----------------|------------|-------|
| `Magento\Framework\Mail\TransportInterface` | `…\TransportInterface` (`EmailCatcher`) | `0` | Log / whitelist / blacklist |
| `Magento\Framework\Mail\TransportInterface` | `Magento\Email\Model\Plugin\WindowsSmtpConfig` | `2` | Reordered |
| `Magento\Framework\Mail\TransportInterface` | `…\TransportInterfacePlugin` (`EmailDisable`) | `3` | Replaces Magento `EmailDisable` |
| `Magento\Framework\Mail\Template\TransportBuilder` | `…\TransportBuilder` | `10` | `afterSetTemplateIdentifier` |
| `Magento\Sales\Model\Order\Email\Container\IdentityInterface` | `applyStoreEmailConfigToSalesEmail` | — | **disabled** |
| `Magento\Sales\Model\Order\Email\Container\IdentityInterface` | `…\IdentityInterface` | `20` | `afterIsEnabled` |
| `Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory` | collection map | — | `experius_emailcatcher_grid_data_source` → Grid `Collection` |

**Preferences:** none.

### Cron (`etc/crontab.xml`)

| Job name | Group | Schedule | Class::method |
|----------|-------|----------|----------------|
| `experius_emailcatcher_clean` | `default` | `0 3 * * *` | `Experius\EmailCatcher\Cron\Clean::execute` |

### Events and observers

No `etc/events.xml` or `etc/adminhtml/events.xml`.  
`Model\Emailcatcher` defines `$_eventPrefix = 'experius_email_catcher'` and `$_eventObject = 'email'` for potential custom observers, but this module registers none.

### CLI

No `etc/console` or command classes.

### Web API

No `etc/webapi.xml` or `etc/webapi_rest.xml`.

### Database (`etc/db_schema.xml`)

**Table:** `experius_emailcatcher` (InnoDB, resource `default`)

| Column | Type | Nullable | Notes |
|--------|------|----------|-------|
| `emailcatcher_id` | int unsigned, identity | no | PK |
| `recipient` | text | yes | To (legacy field used in grid/plugins) |
| `sender` | text | yes | From |
| `subject` | text | yes | |
| `body` | mediumtext | yes | Full message content |
| `template_identifier` | text | yes | From `CurrentTemplate` |
| `created_at` | datetime | yes | Set in `saveMessage` via `date('c')` |
| `store_id` | int | yes | Not written in `saveMessage` |
| `to` | text | yes | |
| `from` | text | yes | |
| `cc` | text | yes | Comma-separated when present |
| `bcc` | text | yes | Comma-separated when present |

Schema whitelist: `etc/db_schema_whitelist.json` (may lag `db_schema.xml`; declaration file is authoritative).

### Domain model

| Class | Role |
|-------|------|
| `Model\Emailcatcher` | Entity, `saveMessage()`, config helpers for enabled/whitelist/blacklist/development |
| `Model\Mail` | Builds `EmailMessage` from stored row and calls `TransportInterfaceFactory::create()->sendMessage()` |
| `Model\ResourceModel\Emailcatcher` | Table `experius_emailcatcher`, PK `emailcatcher_id` |
| `Registry\CurrentTemplate` | Request-scoped template identifier for whitelist |

### Translations

No `i18n/*.csv` in the module. User-visible strings use:

- `__()` in PHP (controllers, blocks, cron log message, models)
- `translate="true"` on UI component and `system.xml` labels
- `translate` on menu title in `menu.xml`

Magento core translation can override these per locale.

### Compatibility notes

| Topic | Determinable from this repo |
|-------|------------------------------|
| **PHP** | `^8` required (`composer.json`) |
| **Magento** | No platform package version in `composer.json`; module sequence requires Backend, Email, Sales. See CHANGELOG for version-specific fixes (e.g. 2.4.8 sales identity / mail structure). |
| **Hyvä / Luma / PWA** | Not applicable to storefront; no theme files. |
| **IMAP** | Optional `imap_utf8()` for subject decoding in `Emailcatcher::imapUtf8` when PHP IMAP extension is available. |

## Uninstall

```bash
php bin/magento module:disable Experius_EmailCatcher
composer remove experius/module-emailcatcher
php bin/magento setup:upgrade
php bin/magento cache:flush
```

The `experius_emailcatcher` table is not dropped by this module’s uninstall flow; remove it manually if required.

## GDPR anonymization (`smile/gdpr-dump`)

This module ships a [Smile GDPR Dump](https://github.com/Smile-SA/gdpr-dump) 5.x profile for its database table (`experius_emailcatcher`). In a consuming Magento 2 project, merge it with the core Magento template in your project-level config (for example `gdpr-dump.yaml` at the Magento root):

```yaml
---
extends:
  - 'magento2'
  - 'vendor/experius/module-emailcatcher/gdpr.yaml'
```

Run `gdpr-dump` against that composed config when you need anonymized database exports for non-production environments.

## Changelog

Release history: [CHANGELOG.md](CHANGELOG.md).

## License

OSL-3.0 (`LICENSE.txt`, `composer.json`).