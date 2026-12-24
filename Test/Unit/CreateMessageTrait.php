<?php
/**
 * Copyright © Experius B.V. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Experius\EmailCatcher\Test\Unit;

use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessage;
use Magento\Framework\Mail\Message;
use Magento\Framework\Mail\MimeMessage;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePart;
use Psr\Log\LoggerInterface;

trait CreateMessageTrait
{
    /**
     * Message without getters for its addresses, can be sent up to Magento 2.4.7
     */
    private function createPlainMessage(array $to, array $cc = [], array $bcc = []): Message
    {
        if (!class_exists(\Laminas\Mail\Message::class)) {
            $this->markTestSkipped('Magento 2.4.8 and up can not send a plain Message.');
        }

        $message = new Message();
        $message->setBodyHtml('<p>Body</p>');
        $message->setSubject('Subject');
        $message->setFromAddress('shop@example.com', 'Shop, "Main" Störe');
        array_map([$message, 'addTo'], $to);
        array_map([$message, 'addCc'], $cc);
        array_map([$message, 'addBcc'], $bcc);

        return $message;
    }

    private function createEmailMessage(array $to, array $cc = [], array $bcc = []): EmailMessage
    {
        $addressFactory = $this->createMock(AddressFactory::class);
        $addressFactory->method('create')->willReturnCallback(
            fn (array $data) => new Address($data['email'], $data['name'])
        );
        $convert = fn (array $emails) => array_map(fn ($email) => new Address($email, 'Name'), $emails);

        return new EmailMessage(
            new MimeMessage([new MimePart('<p>Body</p>')]),
            $convert($to),
            $this->createMock(MimeMessageInterfaceFactory::class),
            $addressFactory,
            $convert(['shop@example.com']),
            $convert($cc),
            $convert($bcc),
            null,
            null,
            'Subject',
            'utf-8',
            $this->createMock(LoggerInterface::class)
        );
    }
}
