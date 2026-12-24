<?php
/**
 * Copyright © Experius B.V. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Experius\EmailCatcher\Model;

use Laminas\Mail\Message as LaminasMessage;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Experius\EmailCatcher\Registry\CurrentTemplate;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;

class Emailcatcher extends AbstractModel
{
    public const CONFIG_PATH_EMAIL_CATCHER_ENABLED = 'emailcatcher/general/enabled';
    public const CONFIG_PATH_DEVELOPMENT_EMAIL_CATCHER_ADMIN_ALLOWED_ENABLED = 'emailcatcher/development/enabled';
    public const CONFIG_PATH_WHITELIST_APPLY_WHITELIST = 'emailcatcher/whitelist/apply_whitelist';
    public const CONFIG_PATH_BLACKLIST_APPLY_BlACKLIST = 'emailcatcher/blacklist/apply_blacklist';
    public const CONFIG_PATH_TEMPLATE_WHITELIST = 'emailcatcher/whitelist/email_templates';
    public const CONFIG_PATH_DEVELOPMENT_EMAIL_CATCHER_ALLOWED_ADDRESSES = 'emailcatcher/development/allow_email_addresses';

    /**
     * @var string
     */
    protected $_eventPrefix = 'experius_email_catcher';

    /**
     * @var string
     */
    protected $_eventObject = 'email';

    /**
     * @param Context $context
     * @param Registry $registry
     * @param CurrentTemplate $currentTemplate
     * @param ScopeConfigInterface $scopeConfig
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     * @throws LocalizedException
     */
    public function __construct(
        Context $context,
        Registry $registry,
        protected CurrentTemplate $currentTemplate,
        protected ScopeConfigInterface $scopeConfig,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $resource, $resourceCollection, $data);
    }

    /**
     * @inheritDoc
     */
    protected function _construct()
    {
        $this->_init(ResourceModel\Emailcatcher::class);
    }

    /**
     * Save message
     *
     * @param $message
     * @throws \Exception
     */
    public function saveMessage($message)
    {
        $bodyObject = $message->getBody();

        if (!method_exists($bodyObject, 'getRawContent') && method_exists($message, 'getRawMessage')) {
            $body = $message->getRawMessage();
            $body = quoted_printable_decode($body);
            $recipient = implode(',', $this->getMessageAddresses($message, 'To'));
            $cc = implode(',', $this->getMessageAddresses($message, 'Cc')) ?: null;
            $bcc = implode(',', $this->getMessageAddresses($message, 'Bcc')) ?: null;
            $sender = implode(',', $this->getMessageAddresses($message, 'From'));
        } elseif (method_exists($bodyObject, 'getRawContent')) {
            $body = $bodyObject->getRawContent();
            $recipient = implode(',', $message->getRecipients());
            $cc = implode(',', $message->getCc());
            $bcc = implode(',', $message->getBcc());
            $sender = $message->getFrom();
        } else {
            $body = 'could not retrieve body';
            $recipient = 'could not retrieve recipients';
            $sender = 'could not retrieve from address';
        }

        $templateIdentifier = $this->currentTemplate->get();
        $subject = $this->imapUtf8($message->getSubject());
        $this->setBody($body);
        $this->setSubject($subject);
        $this->setRecipient($recipient);
        $this->setSender($sender);
        $this->setCreatedAt(date('c'));
        $this->setTemplateIdentifier($templateIdentifier);
        $this->setCc($cc);
        $this->setBcc($bcc);
        $this->save();
    }

    /**
     * Get email addresses from address object
     *
     * @param $addresses
     * @param bool $asString
     * @return array|string
     */
    public function getEmailAddressesFromObject($addresses, $asString = true)
    {
        $emailAddresses = [];
        foreach ($addresses as $address) {
            $emailAddresses[] = $address->getEmail();
        }

        if ($asString) {
            return implode(',', $emailAddresses);
        }

        return $emailAddresses;
    }

    /**
     * Get the email addresses a message has in its From, To, Cc or Bcc header
     *
     * Magento\Framework\Mail\EmailMessage has getters for these, but the Magento\Framework\Mail\Message it extends
     * only has setters. Up to Magento 2.4.7 those messages can be sent as well, core then reads the addresses from
     * the raw message.
     *
     * @param $message
     * @param string $header
     * @return string[]
     */
    public function getMessageAddresses($message, string $header): array
    {
        $getter = 'get' . $header;
        $addresses = null;
        if (method_exists($message, $getter)) {
            $addresses = $message->$getter();
        } elseif (method_exists($message, 'getRawMessage') && class_exists(LaminasMessage::class)) {
            $addresses = LaminasMessage::fromString($message->getRawMessage())->$getter();
        }

        return $this->getEmailAddressesFromObject($addresses ?? [], false);
    }

    /**
     * @param string $string
     * @return string $string
     * @todo imap_utf8 replacement
     */
    public function imapUtf8($string)
    {
        return (function_exists('imap_utf8') && is_string($string)) ? imap_utf8($string) : $string;
    }

    /**
     * @return bool
     */
    public function blackListEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_BLACKLIST_APPLY_BlACKLIST,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * @return bool
     */
    public function whitelistEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_WHITELIST_APPLY_WHITELIST,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * @return mixed
     */
    public function getWhitelistedTemplates(): mixed
    {
        return $this->scopeConfig->getValue(
            self::CONFIG_PATH_TEMPLATE_WHITELIST,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * @return bool
     */
    public function emailCatcherEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_EMAIL_CATCHER_ENABLED,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * @return bool
     */
    public function developmentAdminAllowedEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_DEVELOPMENT_EMAIL_CATCHER_ADMIN_ALLOWED_ENABLED,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * @return array|mixed
     */
    public function getDevelopmentAdminAllowedEmailAddresses(): mixed
    {
        return $this->scopeConfig->getValue(
            self::CONFIG_PATH_DEVELOPMENT_EMAIL_CATCHER_ALLOWED_ADDRESSES,
            ScopeInterface::SCOPE_STORE) ?: [];
    }

}
