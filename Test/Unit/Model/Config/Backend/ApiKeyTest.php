<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Config\Backend;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Config\Backend\ApiKey;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ApiKeyTest extends TestCase
{
    private Client&MockObject $client;
    private ManagerInterface&MockObject $messages;

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $this->messages = $this->createMock(ManagerInterface::class);
    }

    private function model(string $value): ApiKey
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnCallback(static fn ($v) => 'encrypted:' . $v);
        $model = new ApiKey(
            $this->createMock(Context::class),
            $this->createMock(Registry::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(TypeListInterface::class),
            $encryptor,
            $this->client,
            $this->messages
        );
        $model->setValue($value);

        return $model;
    }

    public function testAWorkingKeyIsTrimmedAndEncrypted(): void
    {
        $this->client->expects($this->once())->method('validateKey')->with('abc');
        $model = $this->model(" abc\n");
        $model->beforeSave();

        $this->assertSame('encrypted:abc', $model->getValue());
        $this->assertTrue($model->isSaveAllowed());
    }

    public function testARejectedKeyIsNotSaved(): void
    {
        $this->client->method('validateKey')->willThrowException(new ApiException(__('Unknown key.'), 401));
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unknown key.');
        $this->model('abc')->beforeSave();
    }

    public function testAnOutageDoesNotStopSaving(): void
    {
        $this->client->method('validateKey')->willThrowException(new ApiException(__('down')));
        $this->messages->expects($this->once())->method('addWarningMessage');
        $model = $this->model('abc');
        $model->beforeSave();

        $this->assertSame('encrypted:abc', $model->getValue());
    }

    #[DataProvider('unchanged')]
    public function testDoesNotCheckMaskedOrEmptyKeys(string $value, bool $saved): void
    {
        $this->client->expects($this->never())->method('validateKey');
        $model = $this->model($value);
        $model->beforeSave();

        $this->assertSame($saved, $model->isSaveAllowed());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function unchanged(): array
    {
        return ['masked' => ['******', false], 'cleared' => ['', true]];
    }
}
