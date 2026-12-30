<?php
declare(strict_types=1);

namespace Astound\Affirm\Controller\Adminhtml\Log;

use Astound\Affirm\Model\ResourceModel\Log;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;

/**
 * Deletes every Affirm log entry, whatever the grid shows
 */
class DeleteAll extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Astound_Affirm::logs';

    /**
     * @var Log
     */
    private $logResource;

    /**
     * @param Context $context
     * @param Log $logResource
     */
    public function __construct(Context $context, Log $logResource)
    {
        parent::__construct($context);
        $this->logResource = $logResource;
    }

    /**
     * @return Redirect
     */
    public function execute()
    {
        $this->messageManager->addSuccessMessage(
            __('%1 log entries were deleted.', $this->logResource->deleteAll())
        );

        return $this->resultRedirectFactory->create()->setPath('affirm/log/index');
    }
}
