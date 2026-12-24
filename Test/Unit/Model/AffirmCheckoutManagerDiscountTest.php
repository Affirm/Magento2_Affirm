<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Helper\FinancingProgram;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\Region;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Module\ResourceInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\TestCase;

/**
 * Affirm's checkout contract requires both discount_amount and discount_display_name on every discount.
 */
class AffirmCheckoutManagerDiscountTest extends TestCase
{
    private function address(array $data = []): Address
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getName', 'getRegionCode', 'getRegionId', 'getCountryId', 'getStreet'])
            ->getMock();
        // These read from services the disabled constructor never sets up
        $address->method('getName')->willReturn(' ');
        $address->method('getRegionCode')->willReturn(null);
        $address->method('getRegionId')->willReturn(null);
        $address->method('getCountryId')->willReturn('US');
        $address->method('getStreet')->willReturn(['']);
        $address->setData($data);
        return $address;
    }

    /**
     * @param float $baseSubtotal
     * @param float $baseSubtotalWithDiscount
     * @param string|null $discountDescription The cart rule description the shipping address carries
     * @return array The decoded init response
     */
    private function initCheckout(float $baseSubtotal, float $baseSubtotalWithDiscount, ?string $discountDescription): array
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['collectTotals', 'reserveOrderId', 'getShippingAddress', 'getBillingAddress', 'getPayment', 'getAllVisibleItems'])
            ->getMock();
        $quote->method('getShippingAddress')->willReturn($this->address(['discount_description' => $discountDescription]));
        $quote->method('getBillingAddress')->willReturn($this->address());
        $quote->method('getAllVisibleItems')->willReturn([]);
        $method = $this->createMock(MethodInterface::class);
        $method->method('canUseForCountry')->willReturn(true);
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethodInstance')->willReturn($method);
        $quote->method('getPayment')->willReturn($payment);
        $quote->setData([
            'base_subtotal' => $baseSubtotal,
            'base_subtotal_with_discount' => $baseSubtotalWithDiscount,
        ]);
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($quote);

        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn(true);

        $manager = new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $this->createMock(ImageHelper::class),
            $this->createMock(UrlInterface::class),
            $this->createMock(ConfigProvider::class)
        );

        return json_decode($manager->initCheckout(true), true);
    }

    public function testDiscountCarriesItsAmountAndDisplayName(): void
    {
        $response = $this->initCheckout(100.0, 84.7, 'SAVE15');

        $this->assertEquals(
            ['Discount (SAVE15)' => ['discount_amount' => 1530, 'discount_display_name' => 'Discount (SAVE15)']],
            $response['discounts']
        );
    }

    public function testDiscountWithoutADescriptionIsNamedDiscount(): void
    {
        $response = $this->initCheckout(100.0, 90.0, null);

        $this->assertEquals(
            ['Discount' => ['discount_amount' => 1000, 'discount_display_name' => 'Discount']],
            $response['discounts']
        );
    }

    public function testNoDiscountsWhenTheCartHasNone(): void
    {
        $response = $this->initCheckout(100.0, 100.0, null);

        $this->assertArrayNotHasKey('discounts', $response);
    }
}
