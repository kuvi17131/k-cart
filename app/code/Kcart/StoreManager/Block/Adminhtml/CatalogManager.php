<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\UrlInterface;

class CatalogManager extends Template
{
    private ProductCollectionFactory $productCollectionFactory;
    private CategoryCollectionFactory $categoryCollectionFactory;
    private StockRegistryInterface $stockRegistry;

    public function __construct(
        Context $context,
        ProductCollectionFactory $productCollectionFactory,
        CategoryCollectionFactory $categoryCollectionFactory,
        StockRegistryInterface $stockRegistry,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->productCollectionFactory = $productCollectionFactory;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->stockRegistry = $stockRegistry;
    }

    public function getProducts(): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect([
            'name', 'price', 'status', 'small_image', 'short_description', 'description', 'weight',
            'tryon', 'kcart_view_front', 'kcart_view_back', 'kcart_view_left', 'kcart_view_right', 'kcart_sizes', 'kcart_secondary_images'
        ]);
        $collection->setOrder('entity_id', 'DESC');
        $mediaUrl = $this->_storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $mediaBase = $mediaUrl . 'catalog/product';
        $items = [];
        foreach ($collection as $p) {
            $stock = $this->stockRegistry->getStockItem($p->getId());
            $img = (string)$p->getSmallImage();
            $imgUrl = ($img && $img !== 'no_selection') ? $mediaBase . $img : '';
            $views = [];
            foreach (['front', 'back', 'left', 'right'] as $v) {
                $val = trim((string)$p->getData('kcart_view_' . $v));
                $views[$v] = $val !== '' ? $mediaUrl . ltrim($val, '/') : '';
            }
            $items[] = [
                'id' => (int)$p->getId(),
                'sku' => (string)$p->getSku(),
                'name' => (string)$p->getName(),
                'price' => (float)$p->getPrice(),
                'status' => (int)$p->getStatus(),
                'tryon' => (int)$p->getData('tryon') === 1,
                'sizes' => array_values(array_filter(array_map('trim', explode(',', (string)$p->getData('kcart_sizes', 'kcart_secondary_images'))))),
                'views' => $views,
                'secondary_images' => array_values(array_map(fn($path) => ['path' => $path, 'url' => $mediaUrl . ltrim($path, '/')], (json_decode((string)$p->getData('kcart_secondary_images'), true) ?: []))),
                'qty' => (float)$stock->getQty(),
                'in_stock' => (bool)$stock->getIsInStock(),
                'weight' => (float)($p->getWeight() ?: 0.5),
                'short_description' => (string)$p->getShortDescription(),
                'description' => (string)$p->getDescription(),
                'category_ids' => array_map('intval', $p->getCategoryIds()),
                'image_url' => $imgUrl,
                'native_edit_url' => $this->getUrl('catalog/product/edit', ['id' => $p->getId()]),
            ];
        }
        return $items;
    }

    public function getCategories(): array
    {
        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToSelect(['name', 'is_active', 'parent_id', 'level']);
        $collection->addFieldToFilter('level', ['gteq' => 2]);
        $collection->setOrder('path', 'ASC');
        $cats = [];
        foreach ($collection as $c) {
            $cats[] = [
                'id' => (int)$c->getId(),
                'name' => (string)$c->getName(),
                'level' => (int)$c->getLevel(),
                'parent_id' => (int)$c->getParentId(),
                'is_active' => (bool)$c->getIsActive(),
                'product_count' => (int)$c->getProductCount(),
            ];
        }
        return $cats;
    }

    public function getSaveProductUrl(): string { return $this->getUrl('kcart_manager/catalog/saveproduct'); }
    public function getDeleteProductUrl(int $id): string { return $this->getUrl('kcart_manager/catalog/deleteproduct', ['id' => $id]); }
    public function getSaveCategoryUrl(): string { return $this->getUrl('kcart_manager/catalog/savecategory'); }
    public function getStorefrontUrl(): string { return $this->_storeManager->getStore()->getBaseUrl(); }
}
