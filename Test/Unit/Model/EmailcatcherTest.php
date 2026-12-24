<?php
/**
 * Copyright © Experius B.V. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Experius\EmailCatcher\Test\Unit\Model;

use Experius\EmailCatcher\Model\Emailcatcher;
use Experius\EmailCatcher\Model\ResourceModel\Emailcatcher as EmailcatcherResource;
use Experius\EmailCatcher\Registry\CurrentTemplate;
use Experius\EmailCatcher\Test\Unit\CreateMessageTrait;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;

class EmailcatcherTest extends TestCase
{
    use CreateMessageTrait;

    private function createEmailcatcher(): Emailcatcher
    {
        return $this->getMockBuilder(Emailcatcher::class)
            ->setConstructorArgs([
                $this->createMock(Context::class),
                $this->createMock(Registry::class),
                new CurrentTemplate(),
                $this->createMock(ScopeConfigInterface::class),
                $this->createMock(EmailcatcherResource::class)
            ])
            ->onlyMethods(['save'])
            ->getMock();
    }

    /**
     * @dataProvider messageTypeDataProvider
     */
    public function testSaveMessageStoresAddresses(string $createMessage): void
    {
        $message = $this->$createMessage(
            ['one@example.com', 'two@example.com'],
            ['cc@example.com'],
            ['bcc@example.com']
        );
        $emailcatcher = $this->createEmailcatcher();
        $emailcatcher->expects($this->once())->method('save');
        $emailcatcher->saveMessage($message);

        $this->assertSame('one@example.com,two@example.com', $emailcatcher->getData('recipient'));
        $this->assertSame('shop@example.com', $emailcatcher->getData('sender'));
        $this->assertSame('cc@example.com', $emailcatcher->getData('cc'));
        $this->assertSame('bcc@example.com', $emailcatcher->getData('bcc'));
        $this->assertSame('Subject', $emailcatcher->getData('subject'));
        $this->assertStringContainsString('<p>Body</p>', $emailcatcher->getData('body'));
    }

    /**
     * @dataProvider messageTypeDataProvider
     */
    public function testSaveMessageStoresNullWithoutCcAndBcc(string $createMessage): void
    {
        $emailcatcher = $this->createEmailcatcher();
        $emailcatcher->saveMessage($this->$createMessage(['one@example.com']));

        $this->assertSame('one@example.com', $emailcatcher->getData('recipient'));
        $this->assertNull($emailcatcher->getData('cc'));
        $this->assertNull($emailcatcher->getData('bcc'));
    }

    public static function messageTypeDataProvider(): array
    {
        return [
            'Message' => ['createPlainMessage'],
            'EmailMessage' => ['createEmailMessage']
        ];
    }

    public function testGetMessageAddressesIsEmptyForUnknownMessageType(): void
    {
        $this->assertSame([], $this->createEmailcatcher()->getMessageAddresses(new \stdClass(), 'To'));
    }
}
