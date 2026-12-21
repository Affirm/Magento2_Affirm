<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Controller\Adminhtml\Log;

use Astound\Affirm\Controller\Adminhtml\Log\SaveLevel;
use Astound\Affirm\Logger\DbHandler;
use Astound\Affirm\Model\Adminhtml\Source\LogLevel;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SaveLevelTest extends TestCase
{
    /**
     * @var WriterInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $writer;

    /**
     * @var TypeListInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $cache;

    /**
     * @var Json|\PHPUnit\Framework\MockObject\MockObject
     */
    private $json;

    private function controller(?string $level): SaveLevel
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with('level')->willReturn($level);
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);
        $this->json = $this->createMock(Json::class);
        $this->json->method('setHttpResponseCode')->willReturnSelf();
        $this->json->method('setData')->willReturnSelf();
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturn($this->json);
        $this->writer = $this->createMock(WriterInterface::class);
        $this->cache = $this->createMock(TypeListInterface::class);

        return new SaveLevel($context, $factory, $this->writer, $this->cache, new LogLevel());
    }

    #[DataProvider('levels')]
    public function testAListedLevelIsSavedAndTheConfigCacheCleaned(string $level): void
    {
        $controller = $this->controller($level);
        $this->writer->expects($this->once())->method('save')->with(DbHandler::CONFIG_PATH_LEVEL, $level);
        $this->cache->expects($this->once())->method('cleanType')->with('config');
        $this->json->expects($this->once())->method('setData')
            ->with($this->callback(fn($data) => $data['success'] === true));

        $controller->execute();
    }

    /**
     * @return array
     */
    public static function levels(): array
    {
        return ['debug' => ['100'], 'warning' => ['300'], 'critical' => ['500'], 'off' => ['0']];
    }

    #[DataProvider('badLevels')]
    public function testAnythingElseIsRefusedAndNothingSaved(?string $level): void
    {
        $controller = $this->controller($level);
        $this->writer->expects($this->never())->method('save');
        $this->cache->expects($this->never())->method('cleanType');
        $this->json->expects($this->once())->method('setHttpResponseCode')->with(400);

        $controller->execute();
    }

    /**
     * @return array
     */
    public static function badLevels(): array
    {
        return ['nothing' => [null], 'empty' => [''], 'a name' => ['warning'], 'not offered' => ['250'],
            'negative' => ['-1']];
    }
}
