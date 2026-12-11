# experius/module-emailcatcher

Magento 2 module **`Experius_EmailCatcher`** that intercepts outgoing mail, persists copies in the database, and exposes them in the admin UI. Use it to inspect and test transactional email (preview in a popup), resend or forward caught messages, and control which messages are actually delivered via whitelist, blacklist, and development settings—especially when **Disable Email Communications** is enabled.

## Requirements

| Requirement | Source |
|-------------|--------|
| **PHP** `^8` | `composer.json` |
| **Magento modules** (load order): `Magento_Backend`, `Magento_Email`, `Magento_Sales` | `etc/module.xml` |
| **Composer conflict** | Do not install alongside `experius/module-smtpallowadminemails` (`composer.json` `conflict`) |

`composer.json` does not declare a Magento platform package version; use a Magento release compatible with your project and this module’s major version (see [Changelog](#changelog)).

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

## Configuration

**Admin path:** Stores → Settings → Configuration → **Advanced** → **Email Catcher**  
**Config section ID:** `emailcatcher` (default, website, and store scope)

ACL for system configuration references `Experius_EmailCatcher::config_experius_emailcatcher` (`etc/adminhtml/system.xml`). The grid uses `Experius_EmailCatcher::emailcatcher` (`etc/acl.xml`).

### General (`emailcatcher/general`)

| Label | Config path | Type | Default |
|-------|-------------|------|---------|
| Enable email catcher | `emailcatcher/general/enabled` | Yes/No | `1` |
| Days you want to save the emails | `emailcatcher/general/days_to_clean` | number (≥ 0) | `30` |

Shown only when **Enable email catcher** is Yes: **Days you want to save the emails**.

### Whitelist (`emailcatcher/whitelist`)

| Label | Config path | Type | Default |
|-------|-------------|------|---------|
| Use whitelist | `emailcatcher/whitelist/apply_whitelist` | Yes/No | `0` |
| Email Template Whitelist | `emailcatcher/whitelist/email_templates` | multiselect | *(empty)* |

Comment on **Use whitelist:** if enabled, only templates in the whitelist are sent; all others are stopped. If disabled, all emails are sent (after logging).

Comment on **Email Template Whitelist:** whitelist templates that may be sent; leave blank to stop all emails from being sent when the whitelist is in use.

**Email Template Whitelist** is shown only when **Use whitelist** is Yes. Options come from `Experius\EmailCatcher\Model\Config\Source\EmailTemplates`.

### Blacklist (`emailcatcher/blacklist`)

| Label | Config path | Type | Default |
|-------|-------------|------|---------|
| Use Blacklist | `emailcatcher/blacklist/apply_blacklist` | Yes/No | `0` |
| Block Email Addresses | `emailcatcher/blacklist/block_email_addresses` | textarea | *(empty)* |

Comment on **Use Blacklist:** if enabled, listed addresses do not receive emails.

**Block Email Addresses** is shown only when **Use Blacklist** is Yes. Values are comma-separated in code.

### Development (`emailcatcher/development`)

| Label | Config path | Type | Default |
|-------|-------------|------|---------|
| Enable Admin Users Receive Email | `emailcatcher/development/enabled` | Yes/No | `1` |
| Allow Email Addresses | `emailcatcher/development/allow_email_addresses` | textarea | *(not set in `config.xml`)* |

Comment on **Enable Admin Users Receive Email:** when enabled, admin users (and optionally allowed addresses) can still receive mail while **Disable Email Communications** is on.

**Allow Email Addresses** visibility in `system.xml` depends on **Use Blacklist** (`emailcatcher/blacklist/apply_blacklist`); store as comma-separated addresses. Combined with all Magento admin user emails when checking delivery under disabled SMTP.

### Related Magento core setting

To stop outbound mail in development (typical pairing with this module):

- **Stores → Settings → Configuration → Advanced → System → Mail Sending Settings**
- **Disable Email Communications:** `system/smtp/disable`

![Email Catcher settings](Docs/Screenshots/email-catcher-settings.png)

## Features and usage

### Email interception

When **Enable email catcher** is Yes, plugins on `Magento\Framework\Mail\TransportInterface` and `Magento\Framework\Mail\Template\TransportBuilder` log each message to `experius_emailcatcher` and apply whitelist/blacklist rules before calling the original send:

- **Blacklist:** if the primary *To* address is listed, the message is stored (subject set to `Prevent Being Sent - Blacklisted Email Address`) and not sent.
- **Whitelist off:** message is logged, then sent normally.
- **Whitelist on:** message is logged; it is sent only if the current template identifier (tracked via `TransportBuilder`) is in the whitelist. Otherwise sending is skipped.

### Admin delivery when SMTP is disabled

`TransportInterfacePlugin` replaces Magento’s `EmailDisable` plugin (same name, sort order `3`). If `system/smtp/disable` is enabled and **Enable Admin Users Receive Email** is Yes, mail still sends when every *To*, *CC*, and *BCC* address is either a Magento admin user email or listed in **Allow Email Addresses**.

### Sales transactional emails

Plugin on `Magento\Sales\Model\Order\Email\Container\IdentityInterface` (`afterIsEnabled`) disables Magento’s `applyStoreEmailConfigToSalesEmail` plugin and applies store-level logic so sales emails respect `system/smtp/disable` when the email catcher itself is disabled.

### Admin grid

**System → Tools → Email Catcher** (`experius_emailcatcher/emailcatcher/index`)

Columns include ID, Subject, From, To, CC, BCC, Created At, and row actions:

| Action | Behavior |
|--------|----------|
| **View** | Popup preview of stored HTML/body (`experius_emailcatcher/preview/index`) |
| **Resend** | Sends the stored message to the original recipient (`experius_emailcatcher/emailcatcher/send`) |
| **Forward** | Form to send the stored message to another address (`experius_emailcatcher/emailcatcher/forward` → POST to `send` with `email` parameter) |

Toolbar button **Run Cleanup** runs the same deletion logic as the cron job (`experius_emailcatcher/emailcatcher/cleanup`).

![Email Catcher grid](Docs/Screenshots/emailcatcher-grid.png)  
![Grid actions and preview](Docs/Screenshots/email-catcher-grid-options.png)  
![Email preview](Docs/Screenshots/email-catcher-preview.png)  
![System → Tools → Email Catcher](Docs/Screenshots/system-tools-emailcatcher.png)

## Technical reference

### Cron

| Job name | Schedule | Class::method |
|----------|----------|----------------|
| `experius_emailcatcher_clean` | `0 3 * * *` (daily 03:00) | `Experius\EmailCatcher\Cron\Clean::execute` |

Deletes rows in `experius_emailcatcher` where `created_at` is older than **Days you want to save the emails** (`emailcatcher/general/days_to_clean`). If the config value is negative, the cron uses `30` days (`Cron\Clean::DEFAULT_DAYS_TO_CLEAN`).

### Plugins (`etc/di.xml`)

| Target | Plugin class | Purpose |
|--------|--------------|---------|
| `Magento\Framework\Mail\TransportInterface` | `Experius\EmailCatcher\Plugin\Magento\Framework\Mail\TransportInterface` | Log, blacklist, whitelist around `sendMessage` |
| `Magento\Framework\Mail\TransportInterface` | `Experius\EmailCatcher\Plugin\Magento\Framework\Mail\TransportInterfacePlugin` | Admin/allowed-address bypass when SMTP disabled |
| `Magento\Framework\Mail\Template\TransportBuilder` | `Experius\EmailCatcher\Plugin\Magento\Framework\Mail\Template\TransportBuilder` | Store current template identifier |
| `Magento\Sales\Model\Order\Email\Container\IdentityInterface` | `Experius\EmailCatcher\Plugin\Magento\Sales\Model\Order\Email\Container\IdentityInterface` | `afterIsEnabled` for sales email + SMTP disable |

Magento’s `applyStoreEmailConfigToSalesEmail` plugin on `IdentityInterface` is explicitly **disabled** in favor of the module plugin.

### Database

Table **`experius_emailcatcher`** (`etc/db_schema.xml`):

| Column | Description |
|--------|-------------|
| `emailcatcher_id` | Primary key |
| `recipient`, `sender`, `subject`, `body` | Message metadata and content |
| `template_identifier` | Magento email template ID when available |
| `created_at` | Storage timestamp |
| `store_id` | Store ID |
| `to`, `from`, `cc`, `bcc` | Additional address fields |

### CLI commands

None shipped with this module.

### Events / observers

No `events.xml`; the model uses event prefix `experius_email_catcher` only.

### Preferences

None in `etc/di.xml`.

### Web API

No `webapi.xml`.

### Admin routes

Front name: `experius_emailcatcher` (`etc/adminhtml/routes.xml`).

## Uninstall

```bash
php bin/magento module:disable Experius_EmailCatcher
composer remove experius/module-emailcatcher
php bin/magento setup:upgrade
php bin/magento cache:flush
```

Removing the module does not automatically drop `experius_emailcatcher`; clean up the table manually if required.

## Changelog

Release history is in [CHANGELOG.md](CHANGELOG.md).

## License

OSL-3.0 (see `LICENSE.txt` and `composer.json`).