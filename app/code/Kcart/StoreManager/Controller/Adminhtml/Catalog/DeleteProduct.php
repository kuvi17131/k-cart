<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Controller\Adminhtml\Catalog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Registry;

class DeleteProduct extends Action
{
    public const ADMIN_RESOURCE = 'Kcart_StoreManager::manager';

    private ProductRepositoryInterface $productRepository;
    private Registry $registry;
    private TypeListInterface $cacheTypeList;

    public function __construct(
        Context $context,
        ProductRepositoryInterface $productRepository,
        Registry $registry,
        TypeListInterface $cacheTypeList
    ) {
        parent::__construct($context);
        $this->productRepository = $productRepository;
        $this->registry = $registry;
        $this->cacheTypeList = $cacheTypeList;
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $id = (int)$this->getRequest()->getParam('id');
        if ($id <= 0) {
            $this->messageManager->addErrorMessage(__('Invalid product ID.'));
            return $resultRedirect->setPath('*/*/index');
        }
        try {
            $this->registry->register('isSecureArea', true, true);
            $product = $this->productRepository->getById($id);
            $name = $product->getName();
            $this->productRepository->delete($product);
            foreach (['full_page', 'block_html', 'collections'] as $type) {
                $this->cacheTypeList->cleanType($type);
            }
            $this->messageManager->addSuccessMessage(__('Deleted product "%1".', $name));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Error deleting product: %1', $e->getMessage()));
        }
        return $resultRedirect->setPath('*/*/index');
    }
}
