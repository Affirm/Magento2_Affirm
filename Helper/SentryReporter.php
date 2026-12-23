<?php
namespace Astound\Affirm\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ResourceInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reports this module's exceptions to Affirm's Sentry project.
 *
 * The module runs inside a merchant's application, so it uses a private Sentry client: no global
 * error handlers, no request data, and nothing from a Sentry setup the merchant may have of their own.
 */
class SentryReporter implements ArgumentInterface
{
    const CONFIG_DSN = 'payment/affirm_gateway/sentry_dsn';
    const CONFIG_MODE = 'payment/affirm_gateway/mode';
    // The Sentry destination's lowest level (Logging in the admin); 0 is off
    const CONFIG_LEVEL = 'payment/affirm_gateway/log_level_sentry';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var ResourceInterface
     */
    private $moduleResource;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ResourceInterface $moduleResource
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ResourceInterface $moduleResource
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->moduleResource = $moduleResource;
    }

    /**
     * Report an exception. Never throws: reporting must not affect checkout.
     *
     * @param \Throwable $exception
     * @param string $transactionStep
     * @return void
     */
    public function captureException(\Throwable $exception, string $transactionStep)
    {
        try {
            // Absent when the module was copied into app/code rather than installed with Composer
            if (!class_exists(\Sentry\ClientBuilder::class)) {
                return;
            }
            $dsn = (string)$this->scopeConfig->getValue(self::CONFIG_DSN, ScopeInterface::SCOPE_STORE);
            if ($dsn === '') {
                return;
            }
            \Sentry\ClientBuilder::create([
                'dsn' => $dsn,
                'default_integrations' => false,
                'environment' => $this->getEnvironment(),
                'release' => $this->getRelease(),
                'server_name' => '',
                'http_connect_timeout' => 1,
                'http_timeout' => 2,
                'before_send' => function (\Sentry\Event $event) use ($transactionStep) {
                    return $this->sanitize($event, $transactionStep);
                },
            ])->getClient()->captureException($exception);
        } catch (\Throwable $e) {
            // Best-effort telemetry; a failed report should not mask the original error.
        }
    }

    /**
     * Settings for the storefront reporter. Empty when they cannot be read, so the page still renders.
     *
     * @return array
     */
    public function getBrowserConfig()
    {
        try {
            $dsn = (string)$this->scopeConfig->getValue(self::CONFIG_DSN, ScopeInterface::SCOPE_STORE);
            // Turned off in the admin, for the storefront as well as the server
            $level = $this->scopeConfig->getValue(self::CONFIG_LEVEL);

            return $dsn === '' || (is_scalar($level) && (string)$level === '0') ? [] : [
                'dsn' => $dsn,
                'environment' => $this->getEnvironment(),
                'release' => $this->getRelease(),
            ];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return string
     */
    private function getEnvironment()
    {
        $mode = $this->scopeConfig->getValue(self::CONFIG_MODE, ScopeInterface::SCOPE_STORE);

        return $mode === 'sandbox' ? 'sandbox' : 'live';
    }

    /**
     * @return string
     */
    private function getRelease()
    {
        return 'affirm-magento2@' . $this->moduleResource->getDbVersion('Astound_Affirm');
    }

    /**
     * Build a new event holding only what describes the error. Copying what is allowed, rather than removing
     * what is not, keeps out anything a merchant's own Sentry setup adds (Sentry 5 merges it into every event).
     *
     * @param \Sentry\Event $source
     * @param string $transactionStep
     * @return \Sentry\Event
     */
    private function sanitize(\Sentry\Event $source, string $transactionStep)
    {
        $exceptions = $source->getExceptions();
        foreach ($exceptions as $data) {
            // Messages can quote customer input, and stack frames can carry function arguments
            $data->setValue(preg_replace(
                ['/[^\s@"\'<>]+@[^\s@"\'<>]+\.[A-Za-z]{2,}/', '/\d{7,}/'],
                ['[email]', '[number]'],
                $data->getValue()
            ));
            $stacktrace = $data->getStacktrace();
            if ($stacktrace) {
                foreach ($stacktrace->getFrames() as $frame) {
                    $frame->setVars([]);
                }
            }
        }

        $event = \Sentry\Event::createEvent($source->getId());
        $event->setExceptions($exceptions);
        $event->setEnvironment($source->getEnvironment());
        $event->setRelease($source->getRelease());
        $event->setTags(['transaction_step' => $transactionStep]);
        $event->setOsContext($source->getOsContext());
        $event->setRuntimeContext($source->getRuntimeContext());

        return $event;
    }
}
