<?php
/**
 * Copyright © Experius B.V. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Experius\EmailCatcher\Test\Unit\Plugin\Magento\Framework\Mail;

use Experius\EmailCatcher\Model\Emailcatcher;
use Experius\EmailCatcher\Model\EmailcatcherFactory;
use Experius\EmailCatcher\Model\ResourceModel\Emailcatcher as EmailcatcherResource;
use Experius\EmailCatcher\Plugin\Magento\Framework\Mail\TransportInterface as EmailCatcherPlugin;
use Experius\EmailCatcher\Plugin\Magento\Framework\Mail\TransportInterfacePlugin as EmailDisablePlugin;
use Experius\EmailCatcher\Registry\CurrentTemplate;
use Experius\EmailCatcher\Test\Unit\CreateMessageTrait;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Mail\TransportInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\User\Model\ResourceModel\User\Collection as UserCollection;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use PHPUnit\Framework\TestCase;

class TransportPluginsTest extends TestCase
{
    use CreateMessageTrait;

    private function createScopeConfig(array $config): ScopeConfigInterface
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn ($path) => $config[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(fn ($path) => !empty($config[$path]));

        return $scopeConfig;
    }

    private function createEmailcatcher(ScopeConfigInterface $scopeConfig): Emailcatcher
    {
        return $this->getMockBuilder(Emailcatcher::class)
            ->setConstructorArgs([
                $this->createMock(Context::class),
                $this->createMock(Registry::class),
                new CurrentTemplate(),
                $scopeConfig,
                $this->createMock(EmailcatcherResource::class)
            ])
            ->onlyMethods(['save'])
            ->getMock();
    }

    private function createTransport(object $message): TransportInterface
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('getMessage')->willReturn($message);

        return $transport;
    }

    /**
     * @dataProvider blacklistDataProvider
     */
    public function testBlacklist(
        string $createMessage,
        string $blacklist,
        bool $isSent,
        string $subject
    ): void {
        $scopeConfig = $this->createScopeConfig([
            'emailcatcher/general/enabled' => '1',
            'emailcatcher/blacklist/apply_blacklist' => '1',
            'emailcatcher/blacklist/block_email_addresses' => $blacklist
        ]);
        $emailcatcher = $this->createEmailcatcher($scopeConfig);
        $factory = $this->createMock(EmailcatcherFactory::class);
        $factory->method('create')->willReturn($emailcatcher);
        $plugin = new EmailCatcherPlugin($scopeConfig, $factory, new CurrentTemplate(), $emailcatcher);

        $sent = false;
        $plugin->aroundSendMessage(
            $this->createTransport($this->$createMessage(['to@example.com'])),
            function () use (&$sent) {
                $sent = true;
            }
        );

        $this->assertSame($isSent, $sent);
        $this->assertSame('to@example.com', $emailcatcher->getData('recipient'));
        $this->assertSame($subject, $emailcatcher->getData('subject'));
    }

    public static function blacklistDataProvider(): array
    {
        return [
            'Message, listed' => [
                'createPlainMessage',
                'other@example.com,to@example.com',
                false,
                'Prevent Being Sent - Blacklisted Email Address'
            ],
            'Message, not listed' => ['createPlainMessage', 'other@example.com', true, 'Subject'],
            'EmailMessage, not listed' => ['createEmailMessage', 'other@example.com', true, 'Subject']
        ];
    }

    private function sendWithEmailCommunicationDisabled(object $message): bool
    {
        $scopeConfig = $this->createScopeConfig([
            'system/smtp/disable' => '1',
            'emailcatcher/development/enabled' => '1',
            'emailcatcher/development/allow_email_addresses' => 'to@example.com,cc@example.com'
        ]);
        $userCollection = $this->createMock(UserCollection::class);
        $userCollection->method('addFieldToSelect')->willReturnSelf();
        $userCollection->method('getColumnValues')->willReturn(['admin@example.com']);
        $userCollectionFactory = $this->createMock(UserCollectionFactory::class);
        $userCollectionFactory->method('create')->willReturn($userCollection);
        $plugin = new EmailDisablePlugin(
            $scopeConfig,
            $userCollectionFactory,
            $this->createEmailcatcher($scopeConfig)
        );

        $sent = false;
        $plugin->aroundSendMessage($this->createTransport($message), function () use (&$sent) {
            $sent = true;
        });

        return $sent;
    }

    /**
     * @dataProvider disabledEmailCommunicationDataProvider
     */
    public function testDisabledEmailCommunication(string $createMessage, string $bcc, bool $isSent): void
    {
        $message = $this->$createMessage(['to@example.com'], ['cc@example.com'], [$bcc]);

        $this->assertSame($isSent, $this->sendWithEmailCommunicationDisabled($message));
    }

    public static function disabledEmailCommunicationDataProvider(): array
    {
        return [
            'Message, all allowed' => ['createPlainMessage', 'admin@example.com', true],
            'Message, bcc not allowed' => ['createPlainMessage', 'customer@example.com', false],
            'EmailMessage, all allowed' => ['createEmailMessage', 'admin@example.com', true],
            'EmailMessage, bcc not allowed' => ['createEmailMessage', 'customer@example.com', false]
        ];
    }

    public function testDisabledEmailCommunicationBlocksMessageWithUnknownRecipients(): void
    {
        $this->assertFalse($this->sendWithEmailCommunicationDisabled(new \stdClass()));
    }
}
