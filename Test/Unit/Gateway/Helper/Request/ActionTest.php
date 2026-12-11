<?php
namespace Astound\Affirm\Test\Unit\Gateway\Helper\Request;

use Astound\Affirm\Gateway\Helper\Request\Action;
use Astound\Affirm\Model\Config;
use Magento\Payment\Gateway\ConfigInterface;
use PHPUnit\Framework\TestCase;

class ActionTest extends TestCase
{
    private function action(array $values): Action
    {
        $config = $this->createMock(ConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            function ($field) use ($values) {
                return $values[$field] ?? null;
            }
        );

        return new Action(Action::API_TRANSACTIONS_PATH, $config);
    }

    public function testDefaultHostFollowsTheMode(): void
    {
        $this->assertSame(
            Config::API_URL_SANDBOX . '/api/v1/transactions/abc',
            $this->action(['mode' => 'sandbox'])->getUrl('abc')
        );
        $this->assertSame(
            Config::API_URL_PRODUCTION . '/api/v1/transactions/abc',
            $this->action(['mode' => 'production'])->getUrl('abc')
        );
    }

    public function testOverrideIsUsedInSandboxModeWithoutADoubleSlash(): void
    {
        $action = $this->action(['mode' => 'sandbox', Config::KEY_API_URL_OVERRIDE => 'https://api.thor.example.com/']);

        $this->assertSame('https://api.thor.example.com/api/v1/transactions/abc', $action->getUrl('abc'));
    }

    public function testOverrideIsIgnoredInProductionMode(): void
    {
        $action = $this->action(['mode' => 'production', Config::KEY_API_URL_OVERRIDE => 'https://api.thor.example.com']);

        $this->assertSame(Config::API_URL_PRODUCTION . '/api/v1/transactions/abc', $action->getUrl('abc'));
    }

    public function testAnInsecureOverrideIsIgnored(): void
    {
        $action = $this->action(['mode' => 'sandbox', Config::KEY_API_URL_OVERRIDE => 'http://api.thor.example.com']);

        $this->assertSame(Config::API_URL_SANDBOX . '/api/v1/transactions/abc', $action->getUrl('abc'));
    }
}
