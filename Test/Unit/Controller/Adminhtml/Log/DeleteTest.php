<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Controller\Adminhtml\Log;

use Astound\Affirm\Controller\Adminhtml\Log\DeleteAll;
use Astound\Affirm\Controller\Adminhtml\Log\MassDelete;
use Astound\Affirm\Model\Log;
use Astound\Affirm\Model\ResourceModel\Log as LogResource;
use Astound\Affirm\Model\ResourceModel\Log\Collection;
use Astound\Affirm\Model\ResourceModel\Log\CollectionFactory;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\TestCase;

class DeleteTest extends TestCase
{
    /**
     * @var ManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $messages;

    /**
     * @var Redirect|\PHPUnit\Framework\MockObject\MockObject
     */
    private $redirect;

    private function context(): Context
    {
        $this->messages = $this->createMock(ManagerInterface::class);
        $this->redirect = $this->createMock(Redirect::class);
        $this->redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($this->redirect);
        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')->willReturn($this->messages);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        return $context;
    }

    public function testMassDeleteDeletesTheSelectedEntriesAndGoesBackToTheGrid(): void
    {
        $entries = [$this->createMock(Log::class), $this->createMock(Log::class)];
        foreach ($entries as $entry) {
            $entry->expects($this->once())->method('delete');
        }
        $collection = $this->createMock(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($entries));
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($this->createMock(Collection::class));
        $filter = $this->createMock(Filter::class);
        $filter->method('getCollection')->willReturn($collection);

        $controller = new MassDelete($this->context(), $filter, $factory);
        $this->messages->expects($this->once())->method('addSuccessMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('affirm/log/index');

        $this->assertSame($this->redirect, $controller->execute());
    }

    public function testDeleteAllClearsTheTableAndGoesBackToTheGrid(): void
    {
        $resource = $this->createMock(LogResource::class);
        $resource->expects($this->once())->method('deleteAll')->willReturn(7);

        $controller = new DeleteAll($this->context(), $resource);
        $this->messages->expects($this->once())->method('addSuccessMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('affirm/log/index');

        $this->assertSame($this->redirect, $controller->execute());
    }
}
