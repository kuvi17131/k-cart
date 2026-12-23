<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Controller\Adminhtml\Catalog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action
{
    public const ADMIN_RESOURCE = 'Kcart_StoreManager::manager';
    private PageFactory $resultPageFactory;

    public function __construct(Context $context, PageFactory $resultPageFactory)
    {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
    }

    public function execute()
    {
        $page = $this->resultPageFactory->create();
        $page->setActiveMenu('Kcart_StoreManager::catalog');
        $page->getConfig()->getTitle()->prepend(__('K-Cart Catalog Manager'));
        return $page;
    }
}
