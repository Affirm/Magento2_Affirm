<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Gateway\Helper\Util;
use Astound\Affirm\Helper\FinancingProgram;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\Region;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Math\Random;
use Magento\Framework\Module\ResourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use PHPUnit\Framework\TestCase;

class AffirmCheckoutManagerExpressTest extends TestCase
{
    private const METADATA = ['platform_type' => 'Magento 2', 'mode' => 'modal'];

    private function applyExpressPayload(bool $express, bool $active, float $subtotal = 0.0): array
    {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn($active);

        $manager = new AffirmCheckoutManager(
            $this->createMock(Session::class),
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class)
        );

        $method = new \ReflectionMethod($manager, 'applyExpressPayload');
        return $method->invokeArgs($manager, [
            'response' => ['currency' => 'USD', 'metadata' => self::METADATA],
            'express' => $express,
            'baseSubtotalWithDiscount' => $subtotal,
            'util' => new Util(new Random()),
        ]);
    }

    public function testExpressAddsFlagAndSubtotalAndKeepsExistingMetadata(): void
    {
        $response = $this->applyExpressPayload(true, true, 123.45);

        $this->assertTrue($response['express_checkout']);
        $this->assertSame(12345, $response['metadata']['subtotal']);
        $this->assertSame('Magento 2', $response['metadata']['platform_type']);
        $this->assertSame('modal', $response['metadata']['mode']);
        $this->assertSame('USD', $response['currency']);
    }

    public function testStandardFlowLeavesResponseUntouchedWhenExpressNotRequested(): void
    {
        $response = $this->applyExpressPayload(false, true, 50.0);

        $this->assertSame(['currency' => 'USD', 'metadata' => self::METADATA], $response);
    }

    public function testExpressRequestedButConfigInactiveLeavesResponseUntouched(): void
    {
        $response = $this->applyExpressPayload(true, false, 50.0);

        $this->assertSame(['currency' => 'USD', 'metadata' => self::METADATA], $response);
    }
}
