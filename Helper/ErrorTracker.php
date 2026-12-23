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

namespace Astound\Affirm\Helper;

use \Magento\Framework\Module\ResourceInterface;
use Magento\Framework\HTTP\AsyncClientInterface;
use Magento\Framework\HTTP\AsyncClient\Request;
use Astound\Affirm\Model\Config as ConfigAffirm;
use Magento\Framework\App\ProductMetadataInterface;

/**
 * Error tracker helper - sends error back to Affirm for monitoring
 *
 * @package Astound\Affirm\Helper
 */
class ErrorTracker
{

    /**#@+
     * Define constants
     */
    const POST = 'POST';
    const MAX_TRACE_FRAMES = 10;

    // The error_types accepted at the Affirm endpoint
    const INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';
    const INVALID_AMOUNT = 'INVALID_AMOUNT';
    const TRANSACTION_DECLINED = 'TRANSACTION_DECLINED';

    const TRACKER_PATH = '/api/v1/partnersolutions/platform/tracker';
    /**#@-*/

    /**
     * Affirm config model
     *
     * @var \Astound\Affirm\Model\Config
     */
    public $affirmConfig;

    /**
     * @var AsyncClientInterface
     */
    private $httpClient;

    /**
     * Product metadata
     *
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    public $productMetadata;

    /**
     * Product metadata
     *
     * @var ResourceInterface
     */
    public $moduleResource;

    /**
     * @var SentryReporter
     */
    private $sentryReporter;

    /**
     * Constructor
     * @param ResourceInterface $moduleResource
     * @param AsyncClientInterface $httpClient
     * @param ConfigAffirm $configAffirm
     * @param ProductMetadataInterface $productMetadata
     * @param SentryReporter $sentryReporter
     */
    public function __construct(
        ResourceInterface $moduleResource,
        AsyncClientInterface $httpClient,
        ConfigAffirm $configAffirm,
        ProductMetadataInterface $productMetadata,
        SentryReporter $sentryReporter
    ) {
        $this->moduleResource = $moduleResource;
        $this->httpClient = \Magento\Framework\App\ObjectManager::getInstance()->get(AsyncClientInterface::class);
        $this->affirmConfig = $configAffirm;
        $this->productMetadata = $productMetadata;
        $this->sentryReporter = $sentryReporter;
    }

    /**
     * Sends error information back to Affirm to be logged and monitored
     * If the exception is given, we will also send back information about the exception like the stack trace.
     * If the error message is not given, we default to the error type or (if given) the exception message.
     *
     * @param string $transaction_step
     * @param string $error_message
     * @param string $error_type
     * @param \Exception $exception
     * @param bool $is_telesales
     */
    public function logErrorToAffirm(
        string $transaction_step,
        string $error_type,
        ?string $error_message=null,
        ?\Exception $exception=null,
        bool $is_telesales=false
    )
    {
        // Declines carry no exception and are expected, so only failures go to Sentry
        if ($exception) {
            $this->sentryReporter->captureException($exception, $transaction_step);
        }

        // Form the object
        $extension_data = (object)[
            'platform'=>'magento',
            'environment'=>$this->affirmConfig->getMode() == 'sandbox' ? 'sandbox' : 'live',
            'language'=>'php',
            'code_version'=>phpversion(),
            'extension_version'=>$is_telesales ? 
                                    'affirm_telesales_' . $this->moduleResource->getDbVersion('Affirm_Telesales') : 
                                    $this->moduleResource->getDbVersion('Astound_Affirm'),
            'platform_version' => $this->productMetadata->getVersion() . ' ' . $this->productMetadata->getEdition()
        ];
        if ($exception) {
            $error_data = (object)[
                'error_type'=>$error_type,
                'error_message'=>$error_message ? $error_message : $exception->getMessage(),
                'error_class'=>get_class($exception),
                'trace'=>$this->formatStackTraces($exception)
            ];
        } else {
            $error_data = (object)[
                'error_type'=>$error_type,
                'error_message'=>$error_message ? $error_message : $error_type
            ];
        }

        $error_tracker_obj = (object)[
            "extension_data"=>$extension_data,
            "transaction_step"=>$transaction_step,
            "error_data"=>$error_data
        ];

        $gateway = $this->affirmConfig->getApiUrl();
        $tracker_endpoint = $gateway . self::TRACKER_PATH;

        $headers = [
            'Content-Type'=>'application/json',
            'Authorization'=>'Basic ' . base64_encode($this->affirmConfig->getPublicApiKey() . ':' . 
                $this->affirmConfig->getPrivateApiKey())
        ];

        $response = $this->httpClient->request(
            new Request(
                $tracker_endpoint,
                self::POST,
                $headers,
                json_encode($error_tracker_obj)
            )
        );

        // Resolve the deferred promise, or the request never actually goes out.
        try {
            $response->get();
        } catch (\Throwable $e) {
            // Best-effort telemetry; a failed report should not mask the original error.
        }
    }

    /**
     * Format the stack traces for the custom endpoint
     * @param \Exception $exception
     * @return array
     */
    private function formatStackTraces(\Exception $exception)
    {
        $frames = array_slice($exception->getTrace(), 0, self::MAX_TRACE_FRAMES);

        $trace = [];
        foreach ($frames as $frame) {
            array_push($trace, (object)[
                "filename"=>$frame['file'],
                "lineno"=>$frame['line'],
                "method"=>$frame['function']
            ]);
        }

        return $trace;
    }
}
