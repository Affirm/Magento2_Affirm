<?php
declare(strict_types=1);

namespace Astound\Affirm\Controller\Adminhtml\Log;

use Astound\Affirm\Logger\DbHandler;
use Astound\Affirm\Model\Adminhtml\Source\LogLevel;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Saves the level of the Affirm error log, chosen above the log grid. The form key is checked by Magento for every
 * admin POST.
 */
class SaveLevel extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Astound_Affirm::logs';

    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var WriterInterface
     */
    private $configWriter;

    /**
     * @var TypeListInterface
     */
    private $cacheTypeList;

    /**
     * @var LogLevel
     */
    private $levels;

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param WriterInterface $configWriter
     * @param TypeListInterface $cacheTypeList
     * @param LogLevel $levels
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        WriterInterface $configWriter,
        TypeListInterface $cacheTypeList,
        LogLevel $levels
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->configWriter = $configWriter;
        $this->cacheTypeList = $cacheTypeList;
        $this->levels = $levels;
    }

    /**
     * @return Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $level = (string)$this->getRequest()->getParam('level');
        $allowed = array_map(function ($option) {
            return (string)$option['value'];
        }, $this->levels->toOptionArray());
        if (!in_array($level, $allowed, true)) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => __('Choose one of the listed levels.')
            ]);
        }

        $this->configWriter->save(DbHandler::CONFIG_PATH_LEVEL, $level);
        // The handler reads the setting from the config cache on every record
        $this->cacheTypeList->cleanType('config');

        return $result->setData(['success' => true, 'message' => __('Saved.')]);
    }
}
