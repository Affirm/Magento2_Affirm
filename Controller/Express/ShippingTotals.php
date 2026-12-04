<?php
namespace Astound\Affirm\Controller\Express;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\QuoteResolver;
use Astound\Affirm\Model\Express\ShippingTotalsCalculator;
use Astound\Affirm\Model\Express\StoreCurrencyValidator;
use Astound\Affirm\Model\Express\AffirmSignatureValidator;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Express Checkout Shipping & Totals endpoint (Affirm -> merchant, server to server).
 * Reachable at /affirm/express/shippingtotals; the only authentication is the Affirm signature.
 *
 * This is a storefront controller on purpose, not a webapi.xml route (so it is not in /swagger): Affirm needs
 * a 422 body of {"errors": [{"error_code", "message", "fields"}]}, which Magento's REST error rendering cannot
 * produce. Request/response contract, signature and error codes: docs/express-checkout-shipping-totals.md
 */
class ShippingTotals implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /** @var Http */
    private $request;

    /** @var JsonFactory */
    private $jsonFactory;

    /** @var Config */
    private $config;

    /** @var AffirmSignatureValidator */
    private $signatureValidator;

    /** @var StoreCurrencyValidator */
    private $storeCurrencyValidator;

    /** @var QuoteResolver */
    private $quoteResolver;

    /** @var ShippingTotalsCalculator */
    private $calculator;

    /** @var Logger */
    private $logger;

    public function __construct(
        Http $request,
        JsonFactory $jsonFactory,
        Config $config,
        AffirmSignatureValidator $signatureValidator,
        StoreCurrencyValidator $storeCurrencyValidator,
        QuoteResolver $quoteResolver,
        ShippingTotalsCalculator $calculator,
        Logger $logger
    ) {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->config = $config;
        $this->signatureValidator = $signatureValidator;
        $this->storeCurrencyValidator = $storeCurrencyValidator;
        $this->quoteResolver = $quoteResolver;
        $this->calculator = $calculator;
        $this->logger = $logger;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result =$this->jsonFactory->create();
        try {
            if (!$this->config->isExpressCheckoutEnabled()) {
                return $result->setHttpResponseCode(404)->setData([]);
            }
            if (stripos((string)$this->request->getHeader('Content-Type'), 'application/json') !== 0) {
                return $result->setHttpResponseCode(415)->setData([]);
            }

            $rawBody = (string)$this->request->getContent();
            $signature = $this->signatureValidator->validateRequest(
                header: (string)$this->request->getHeader(AffirmSignatureValidator::HEADER),
                rawBody: $rawBody,
                privateKey: (string)$this->config->getPrivateApiKey()
            );
            if (!$signature->isValid()) {
                $this->logger->warning(
                    'Affirm express shipping-totals: ' . Errors::UNAUTHORIZED . ' - '
                    . $signature->getReason() . ' (' . $signature->getDetail() . ')'
                );
                return $result->setHttpResponseCode(401)->setData(Errors::UNAUTHORIZED_RESPONSE);
            }

            $shippingTotalsRequest = ShippingTotalsRequest::fromJson($rawBody);
            if (!$shippingTotalsRequest->isValid()) {
                return $this->errorsResponse(result: $result, errors: $shippingTotalsRequest->getErrors());
            }
            // A currency the store does not accept can never match an order, so reject it before the quote lookup
            $currencyError = $this->storeCurrencyValidator->validate($shippingTotalsRequest->getCurrency());
            if ($currencyError !== null) {
                return $this->errorsResponse(result: $result, errors: [$currencyError]);
            }

            $quoteResolution = $this->quoteResolver->resolve(
                orderId: $shippingTotalsRequest->getOrderId(),
                currency: $shippingTotalsRequest->getCurrency()
            );
            if ($quoteResolution->hasErrors()) {
                return $this->errorsResponse(result: $result, errors: [$quoteResolution->getError()]);
            }
            $quote = $quoteResolution->getQuote();
            $shipping = $shippingTotalsRequest->getShipping();
            // Street and name are left out: only what decides shippability is logged
            $this->logger->debug('Affirm express shipping-totals request', [
                'order_id' => $shippingTotalsRequest->getOrderId(),
                'currency' => $shippingTotalsRequest->getCurrency(),
                'city' => $shipping['city'] ?? null,
                'state' => $shipping['state'] ?? null,
                'zipcode' => $shipping['zipcode'] ?? null,
                'country' => $shipping['country'] ?? null,
            ]);
            $shippingCalculation = $this->calculator->calculate(
                quote: $quote,
                shipping: $shippingTotalsRequest->getShipping(),
                currency: $shippingTotalsRequest->getCurrency()
            );
            if ($shippingCalculation->hasErrors()) {
                return $this->errorsResponse(result: $result, errors: [$shippingCalculation->getError()]);
            }

            $response = new ShippingTotalsResponse(
                orderId: $shippingTotalsRequest->getOrderId(),
                currency: $shippingTotalsRequest->getCurrency(),
                subtotal: $this->calculator->getSubtotal(
                    quote: $quote,
                    currency: $shippingTotalsRequest->getCurrency()
                ),
                shippingOptions: $shippingCalculation->getOptions()
            );
            $this->logger->debug('Affirm express shipping-totals response', [
                'order_id' => $shippingTotalsRequest->getOrderId(),
                'shipping_options' => $response->getShippingOptions(),
            ]);
            return $result->setHttpResponseCode(200)->setData($response->toArray());
        } catch (\Throwable $e) {
            // The exception as context, so the log has its class and trace and not just the message
            $this->logger->error('Affirm express shipping-totals failed: ' . $e->getMessage(), ['exception' => $e]);
            // 500, not 422: Affirm treats 422 as a final rejection, and an unexpected failure (a database outage, a
            // carrier fatal) may well be gone on a retry.
            return $result->setHttpResponseCode(500)->setData(Errors::INTERNAL_SERVER_ERROR_RESPONSE);
        }
    }

    /**
     * Log the errors and answer 422 with them, in Affirm's {"errors": [...]} shape.
     *
     * @param \Magento\Framework\Controller\Result\Json $result
     * @param array[] $errors Each { error_code, message, fields? }
     * @return \Magento\Framework\Controller\Result\Json
     */
    private function errorsResponse($result, array $errors)
    {
        $this->logger->warning('Affirm express shipping-totals: ' . implode('; ', array_map(
            function ($error) {
                return $error['error_code'] . ' - ' . $error['message'];
            },
            $errors
        )));
        return $result->setHttpResponseCode(422)->setData(['errors' => $errors]);
    }

    /**
     * Required by CsrfAwareActionInterface, but never used here: it only runs when validateForCsrf() returns
     * false, and this action always returns true, so Magento never builds a CSRF failure. Returning null keeps
     * the interface satisfied.
     *
     * @inheritDoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Magento rejects every POST that lacks a form key unless the action implements CsrfAwareActionInterface.
     * Affirm calls this endpoint server to server and has no session or form key, so returning true skips that
     * check. Authentication is the X-Affirm-Signature check in execute() instead.
     *
     * @inheritDoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
