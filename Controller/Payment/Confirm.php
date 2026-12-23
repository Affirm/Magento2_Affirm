<?php

/**
 *
 *  * BSD 3-Clause License
 *  *
 *  * Copyright (c) 2018, Affirm
 *  * All rights reserved.
 *  *
 *  * Redistribution and use in source and binary forms, with or without
 *  * modification, are permitted provided that the following conditions are met:
 *  *
 *  *  Redistributions of source code must retain the above copyright notice, this
 *  *   list of conditions and the following disclaimer.
 *  *
 *  *  Redistributions in binary form must reproduce the above copyright notice,
 *  *   this list of conditions and the following disclaimer in the documentation
 *  *   and/or other materials provided with the distribution.
 *  *
 *  *  Neither the name of the copyright holder nor the names of its
 *  *   contributors may be used to endorse or promote products derived from
 *  *   this software without specific prior written permission.
 *  *
 *  * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 *  * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 *  * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 *  * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 *  * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 *  * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 *  * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 *  * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 *  * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 *  * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 */

namespace Astound\Affirm\Controller\Payment;

use Magento\Checkout\Model\Session;
use Astound\Affirm\Model\Checkout;
use Astound\Affirm\Model\CheckoutFlowType;
use Astound\Affirm\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\GuestCartRepositoryInterface;
use Astound\Affirm\Model\Payment\ConfirmUrlSignature;
use Magento\Quote\Api\CartRepositoryInterface;


/**
 * Class Confirm
 *
 * @package Astound\Affirm\Controller\Payment
 */
class Confirm implements CsrfAwareActionInterface
{
    /**
     * Checkout session
     *
     * @var \Magento\Checkout\Model\Session
     */
    public $checkoutSession;

    /**
     * Store sales quote
     *
     * @var \Magento\Quote\Model\Quote
     */
    public $quote;

    /**
     * @var \Magento\Framework\Controller\ResultFactory
     */
    public $resultFactory;

    /**
     * @var MessageManagerInterface
     */
    public $messageManager;

    /**
     * @var EventManagerInterface
     */
    public $_eventManager;

    /**
     * @var RequestInterface
     */
    public $request;

    /**
     * Affirm checkout instance
     *
     * @var \Astound\Affirm\Model\Checkout
     */
    public $checkout;

    /**
     * @var GuestCartRepositoryInterface
     */
    public $guestCartRepository;

    /**
     * @var ConfirmUrlSignature
     */
    public $confirmUrlSignature;

    /**
     * @var CartRepositoryInterface
     */
    public $cartRepository;

    /**
     * @var Config
     */
    public $affirmConfig;

    /**
     * Inject objects to the Confirm action
     *
     * @param Session                   $checkoutSession
     * @param ResultFactory             $resultFactory
     * @param MessageManagerInterface   $messageManager
     * @param EventManagerInterface     $_eventManager
     * @param RequestInterface          $request
     */
    public function __construct(
        Checkout                $checkout,
        Session $checkoutSession,
        ResultFactory $resultFactory,
        MessageManagerInterface $messageManager,
        EventManagerInterface $_eventManager,
        RequestInterface $request,
        GuestCartRepositoryInterface $guestCartRepository,
        ConfirmUrlSignature $confirmUrlSignature,
        CartRepositoryInterface $cartRepository,
        Config $affirmConfig
    ) {
        $this->affirmConfig = $affirmConfig;
        $this->guestCartRepository = $guestCartRepository;
        $this->confirmUrlSignature = $confirmUrlSignature;
        $this->cartRepository = $cartRepository;
        $this->checkout = $checkout;
        $this->checkoutSession = $checkoutSession;
        $this->quote = $checkoutSession->getQuote();
        $this->resultFactory = $resultFactory;
        $this->messageManager = $messageManager;
        $this->_eventManager = $_eventManager;
        $this->request = $request;
    }
 
    /**
     * @inheritDoc
     */
    public function createCsrfValidationException(
        RequestInterface $request
    ): ?InvalidRequestException {
        return null;
    }
 
    /**
     * @inheritDoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }      

    /**
     * The quote of a product page Express purchase, named by its masked id in the confirmation URL (the internal
     * id is never exposed). It is not the quote in the shopper's session, and Affirm's cross-site POST may not
     * carry the session at all.
     *
     * @param string $cartId The express_cart_id of the confirmation URL
     * @return \Magento\Quote\Model\Quote
     * @throws LocalizedException When it names a quote that cannot be used
     */
    private function loadProductQuote($cartId)
    {
        try {
            $quote = $this->guestCartRepository->get((string)$cartId);
        } catch (NoSuchEntityException $e) {
            // No cart has this id: a mistyped or made-up one, or one removed since. Not necessarily one that was used
            throw new LocalizedException(__('We could not find an Affirm checkout for this cart.'));
        }
        // The repository returns the quote whether or not it is still active
        if (!$quote->getIsActive()) {
            throw new LocalizedException(__('This Affirm checkout has already been used or has expired.'));
        }
        // The init route makes a guest quote, never put in anyone's session, so a quote with a customer was not made
        // by it (or was taken since): it is refused rather than placed for that customer. A logged in shopper is
        // assigned to the quote only afterwards, by useExpressProductQuote().
        if ($quote->getCustomerId()) {
            throw new LocalizedException(__('This Affirm checkout can no longer be used. Please start again.'));
        }
        return $quote;
    }

    /**
     * Use the quote the confirm URL was made for. Affirm's cross-site POST may arrive without the session cookie, so
     * the session has no quote; and a session can also hold another quote than the one Affirm's token is for (the
     * cart was rebuilt, or checkout was started again). The signed quote_id in the URL was made together with the
     * Affirm checkout, so when it is valid and names another active guest quote, that one wins. Anything else
     * (no URL params, a bad or expired signature, a quote no longer active) leaves the session's quote as it is.
     * Only when Checkout Flow Type is redirect: the modal returns in the shopper's own page, and its confirm URL
     * carries no signed quote.
     *
     * @return void
     */
    private function restoreQuoteIfSessionLost()
    {
        if ($this->affirmConfig->getCheckoutFlowType() !== CheckoutFlowType::CHECKOUT_FLOW_REDIRECT) {
            return;
        }
        $sessionQuoteId = $this->quote ? $this->quote->getId() : null;
        $hasSessionQuote = $sessionQuoteId && $this->quote->getGrandTotal();
        $quoteId = $this->request->getParam('quote_id');
        if (!is_scalar($quoteId)) {
            // ?quote_id[]=1 is not a quote id
            $quoteId = null;
        }
        if ($hasSessionQuote && (!$quoteId || (string)$quoteId === (string)$sessionQuoteId)) {
            return;
        }
        // A logged in shopper's own cart is not replaced from a URL
        if ($hasSessionQuote && $this->quote->getCustomerId()) {
            return;
        }
        if (!$this->confirmUrlSignature->isValid(
            $quoteId,
            $this->request->getParam('quote_exp'),
            $this->request->getParam('quote_sig')
        )) {
            return;
        }
        try {
            $quote = $this->cartRepository->getActive((int)$quoteId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return;
        }
        // Only recover guest quotes; customer quotes still require their own session.
        if ($quote->getCustomerId()) {
            return;
        }
        $this->checkoutSession->replaceQuote($quote);
        $this->quote = $quote;
        $this->checkout->quote = $quote;
    }

    /**
     * Dispatch request
     *
     * @return void
     * @throws \Magento\Framework\Exception\NotFoundException
     */
    public function execute()
    {
    
        $token = $this->request->getPostValue('checkout_token');
        // Set by a product page Express purchase only
        $cartId = $this->request->getParam('express_cart_id');
        $isProductDetailCheckout = $cartId !== null;
        /** @var \Magento\Framework\Controller\Result\Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        if ($token) {
            try {
                $cartQuoteId = null;
                if ($isProductDetailCheckout) {
                    // The shopper's own cart, if the session has one: the order is not placed from it
                    $cartQuoteId = $this->quote->getItemsCount() ? $this->quote->getId() : null;
                    $productQuote = $this->loadProductQuote($cartId);
                    $this->checkout->useExpressProductQuote($productQuote);
                    $this->quote = $productQuote;
                } else {
                    // Session cookie not sent back on Affirm's cross-site POST: recover the guest quote
                    $this->restoreQuoteIfSessionLost();
                }
                $this->checkout->place($token);
                if ($isProductDetailCheckout && $cartQuoteId) {
                    // The success page clears the session's quote; the cart comes back after that
                    // with the quote of this order, so only this order's success page puts it back
                    $this->checkoutSession->setAffirmExpressRestoreQuoteId($cartQuoteId)
                        ->setAffirmExpressOrderQuoteId($this->quote->getId());
                }
                // prepare session to success or cancellation page
                $this->checkoutSession->clearHelperData();

                // "last successful quote"
                $quoteId = $this->quote->getId();
                $this->checkoutSession->setLastQuoteId($quoteId)->setLastSuccessQuoteId($quoteId);

                // an order may be created
                $order = $this->checkout->getOrder();
                if ($order) {
                    $this->checkoutSession->setLastOrderId($order->getId())
                        ->setLastRealOrderId($order->getIncrementId())
                        ->setLastOrderStatus($order->getStatus());
                }
                $this->_eventManager->dispatch(
                    'affirm_place_order_success',
                    ['order' => $order, 'quote' => $this->quote ]
                );
                return $resultRedirect->setPath('checkout/onepage/success');
            } catch (LocalizedException $e) {
                $this->messageManager->addExceptionMessage(
                    $e,
                    $e->getMessage()
                );
                return $resultRedirect->setPath('checkout/cart');
            } catch (\Exception $e) {
                $this->messageManager->addExceptionMessage(
                    $e,
                    __('We can\'t place the order.')
                );
                return $resultRedirect->setPath('checkout/cart');
            }
        }
    }
}
