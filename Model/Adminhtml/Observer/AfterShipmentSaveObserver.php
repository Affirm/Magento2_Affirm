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

namespace Astound\Affirm\Model\Adminhtml\Observer;

use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Laminas\Http\Client;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Astound\Affirm\Api\AffirmLoggerInterface;

/**
 * Customer Observer Model
 */
class AfterShipmentSaveObserver implements ObserverInterface
{
    /**#@+
     * Define constants
     */
    const TRANSACTION_ID = 'transaction_id';
    const CHARGE_ID = 'charge_id';
    const API_TRANSACTIONS_PATH = '/api/v1/transactions/';
    /**#@-*/

    /**
     * Order repository
     *
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    private $orderRepository;

    /**
     * Client factory
     *
     * @var \Laminas\Http\Client
     */
    public $httpClientFactory;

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

    /**
     * Construct
     *
     * @param OrderRepositoryInterface $orderRepository
     * @param Client        $httpClientFactory
     * @param ScopeConfigInterface     $scopeConfig
     * @param AffirmLoggerInterface                   $logger
     */
    public function __construct(
        OrderRepositoryInterface $orderRepository,
        Client $httpClientFactory,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        AffirmLoggerInterface $logger
    ) {
        $this->orderRepository = $orderRepository;
        $this->httpClientFactory = $httpClientFactory;
        $this->scopeConfig = $scopeConfig;
        $this->_storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * Send call to Affirm
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $shipment = $observer->getEvent()->getShipment();
        $orderId = $shipment->getOrderId();
        $order = $this->orderRepository->get((int) $orderId);
        $log = [];

        if ($this->isAffirmPaymentMethod($order)) {
            $tracks = $shipment->getTracks();
            $carriers = [];
            $confirmation = [];
            foreach ($tracks as $track) {
                $carriers[] = $track->getTitle();
                $confirmation[] = $track->getTrackNumber();
            }
            $shippingCarrier = implode(',', $carriers);
            $shippingConfirmation = implode(',', $confirmation);
            $orderIncrementId = $order->getIncrementId();
            $orderAdditionalInfo = $order->getPayment()->getAdditionalInformation();
            $transactionId = $orderAdditionalInfo[self::TRANSACTION_ID] ?:
                $orderAdditionalInfo[self::CHARGE_ID];
            $url = $this->getApiUrl($transactionId);
            $data = [
                'order_id' => $orderIncrementId,
                'shipping_carrier' => $shippingCarrier,
                'shipping_confirmation' => $shippingConfirmation
            ];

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
                $this->logger->error('Affirm shipment update failed: ' . $e->getMessage(), ['source' => __METHOD__]);
            } finally {
                $this->logger->debug('Astound\Affirm\Model\Adminhtml\Observer\AfterShipmentSaveObserver::execute', $log);
            }
        }
    }

    /**
     * Is Affirm payment method
     *
     * @param $order
     * @return bool
     */
    public function isAffirmPaymentMethod($order)
    {
        return $order->getId() && $order->getPayment()->getMethod() == ConfigProvider::CODE;
    }

    /**
     * Get private API key
     *
     * @return string
     */
    public function getPrivateApiKey()
    {
        return $this->scopeConfig->getValue(
            'payment/affirm_gateway/private_api_key_' . \Astound\Affirm\Model\Config::resolveEnvironment($this->getMode()),
            ScopeInterface::SCOPE_STORE,
            $this->getStoreId()
        );
    }

    /**
     * Get public API key
     *
     * @return string
     */
    public function getPublicApiKey()
    {
        return $this->scopeConfig->getValue(
            'payment/affirm_gateway/public_api_key_' . \Astound\Affirm\Model\Config::resolveEnvironment($this->getMode()),
            ScopeInterface::SCOPE_STORE,
            $this->getStoreId()
        );
    }

    /**
     * Get API url
     *
     * @param string $additionalPath
     * @return string
     */
    public function getApiUrl($additionalPath)
    {
        $gateway = \Astound\Affirm\Model\Config::resolveApiUrl(
            $this->getMode(),
            $this->scopeConfig->getValue(
                'payment/affirm_gateway/' . \Astound\Affirm\Model\Config::KEY_API_URL_OVERRIDE,
                ScopeInterface::SCOPE_STORE,
                $this->getStoreId()
            )
        );

        return trim($gateway, '/') . sprintf('%s%s', self::API_TRANSACTIONS_PATH, $additionalPath);
    }

    /**
     * Get configured mode (sandbox, stage, stage_live or production)
     *
     * @return string
     */
    public function getMode()
    {
        return $this->scopeConfig->getValue('payment/affirm_gateway/mode', ScopeInterface::SCOPE_STORE, $this->getStoreId());
    }

    /**
     * Get is sandbox mode
     *
     * @return boolean
     */
    public function getIsSandboxMode()
    {
        return $this->getMode() == 'sandbox';
    }

    /**
     * Get store id
     *
     * @return int
     */
    public function getStoreId()
    {
        return $this->_storeManager->getStore()->getId();
    }
}
