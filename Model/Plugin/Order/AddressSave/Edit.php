<?php
/**
 * Astound
 * NOTICE OF LICENSE
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to codemaster@astoundcommerce.com so we can send you a copy immediately.
 *
 * @category  Affirm
 * @package   Astound_Affirm
 * @copyright Copyright (c) 2016 Astound, Inc. (http://www.astoundcommerce.com)
 * @license   http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Astound\Affirm\Model\Plugin\Order\AddressSave;

use Magento\Sales\Controller\Adminhtml\Order\Address;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Laminas\Http\Client;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Astound\Affirm\Api\AffirmLoggerInterface;

/**
 * Class Edit
 */
class Edit
{
    const TRANSACTION_ID = 'transaction_id';
    const CHARGE_ID = 'charge_id';
    const API_TRANSACTIONS_PATH = '/api/v1/transactions/';


    /**
     * Collection factory
     *
     * @var \Magento\Sales\Model\ResourceModel\Order\CollectionFactory
     */
    public $_collectionFactory;

    /**
     * Client factory
     *
     * @var \Laminas\Http\Client
     */
    public $httpClientFactory;

    /**
     * Construct
     *
     * @param CollectionFactory $collectionFactory
     */

    /**
     * Scope config
     *
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    public $scopeConfig;

    /**
     * Store manager
     *
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    public $_storeManager;

    /**
     * Affirm logging instance
     *
     * @var AffirmLoggerInterface
     */
    public $logger;

    public function __construct(
        CollectionFactory $collectionFactory,
        Client $httpClientFactory,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        AffirmLoggerInterface $logger
    ) {
        $this->_collectionFactory = $collectionFactory;
        $this->httpClientFactory = $httpClientFactory;
        $this->scopeConfig = $scopeConfig;
        $this->_storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * Plugin for edit order address in admin
     *
     * @param Address $controller
     * @param callable   $method
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function afterExecute($controller , $method)
    {

            $addressId = $controller->getRequest()->getParam('address_id');
            $orderCollection = $this->_collectionFactory->create()->addAttributeToSearchFilter(
                [
                    ['attribute' => 'billing_address_id', 'eq' => $addressId . '%'],
                    ['attribute' => 'shipping_address_id', 'eq' => $addressId . '%']
                ]
            )->load();

            $order = $orderCollection->getFirstItem();
        if ($this->isAffirmPaymentMethod($order)) {
            $transactionId = $order->getPayment()->getAdditionalInformation(self::TRANSACTION_ID) ?:
                $order->getPayment()->getAdditionalInformation(self::CHARGE_ID);
            $newAddress = $order->getShippingAddress()->getData();
            $street = explode(PHP_EOL, $newAddress['street']);
            $url = $this->getApiUrl("{$transactionId}");
            $data = array(
                'shipping' => array(
                    'name' => array(
                        'full' => $newAddress['firstname'] . ' ' . $newAddress['lastname']
                    ),
                    'address' => array(
                        'street1' => $street[0],
                        'street2' => isset($street[1]) ? $street[1]: '' ,
                        'region1_code' => $newAddress['region'],
                        'city' => $newAddress['city'],
                        'postal_code' => $newAddress['postcode'],
                        'country' => $newAddress['country_id']
                    )
                )
            );

            $log = [];
            $log['data'] = $data;
            $log['url'] = $url;

            try {
                $client = $this->httpClientFactory;
                $client->setUri($url);
                $client->setAuth($this->getPublicApiKey(), $this->getPrivateApiKey());
                $data = json_encode($data, JSON_UNESCAPED_SLASHES);
                $client->setEncType('application/json');
                $client->setRawBody($data);
                $client->setMethod('POST');
                $response = $client->send();
                $responseBody = $response->getBody();
                $log['response'] = json_decode($responseBody, true);
            } catch (\Exception $e) {
                $log['error'] = $e->getMessage();
                $this->logger->error('Affirm address update failed: ' . $e->getMessage(), ['source' => __METHOD__]);
            } finally {
                $this->logger->debug('Astound\Affirm\Model\Plugin\Order\AddressSave\Edit::afterExecute', $log);
            }
        }

        return $method;
    }

    public function getApiUrl($additionalPath)
    {
        $gateway = \Astound\Affirm\Model\Config::resolveApiUrl(
            $this->getIsSandboxMode() ? 'sandbox' : 'production',
            $this->scopeConfig->getValue(
                'payment/affirm_gateway/' . \Astound\Affirm\Model\Config::KEY_API_URL_OVERRIDE,
                ScopeInterface::SCOPE_STORE,
                $this->getStoreId()
            )
        );

        return trim($gateway, '/') . sprintf('%s%s', self::API_TRANSACTIONS_PATH, $additionalPath);
    }

    public function isAffirmPaymentMethod($order)
    {
        return $order->getId() && $order->getPayment()->getMethod() == ConfigProvider::CODE;
    }

    public function getPrivateApiKey()
    {
        return $this->getIsSandboxMode()
            ? $this->scopeConfig->getValue('payment/affirm_gateway/private_api_key_sandbox', ScopeInterface::SCOPE_STORE, $this->getStoreId())
            : $this->scopeConfig->getValue('payment/affirm_gateway/private_api_key_production', ScopeInterface::SCOPE_STORE, $this->getStoreId());
    }

    /**
     * Get public API key
     *
     * @return string
     */
    public function getPublicApiKey()
    {
        return $this->getIsSandboxMode()
            ? $this->scopeConfig->getValue('payment/affirm_gateway/public_api_key_sandbox', ScopeInterface::SCOPE_STORE, $this->getStoreId())
            : $this->scopeConfig->getValue('payment/affirm_gateway/public_api_key_production', ScopeInterface::SCOPE_STORE, $this->getStoreId());
    }

    /**
     * Get is sandbox mode
     *
     * @return boolean
     */
    public function getIsSandboxMode()
    {
        return $this->scopeConfig->getValue('payment/affirm_gateway/mode', ScopeInterface::SCOPE_STORE, $this->getStoreId()) == 'sandbox';
    }

    /**
     * Get store id
     *
     * @return string
     */
    public function getStoreId()
    {
        return $this->_storeManager->getStore()->getId();
    }
}
