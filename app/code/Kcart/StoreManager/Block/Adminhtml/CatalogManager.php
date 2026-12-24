<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\UrlInterface;

class CatalogManager extends Template
{
    private ProductCollectionFactory $productCollectionFactory;
    private CategoryCollectionFactory $categoryCollectionFactory;
    private StockRegistryInterface $stockRegistry;
    private ProductRepositoryInterface $productRepository;
    private EavConfig $eavConfig;

    public function __construct(
        Context $context,
        ProductCollectionFactory $productCollectionFactory,
        CategoryCollectionFactory $categoryCollectionFactory,
        StockRegistryInterface $stockRegistry,
        ProductRepositoryInterface $productRepository,
        EavConfig $eavConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->productCollectionFactory = $productCollectionFactory;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->stockRegistry = $stockRegistry;
        $this->productRepository = $productRepository;
        $this->eavConfig = $eavConfig;
    }

    public function getGarmentTypeOptions(): array
    {
        try {
            $attr = $this->eavConfig->getAttribute(Product::ENTITY, 'kcart_garment_type', 'kcart_color_images');
            if (!$attr || !$attr->getId()) {
                return [];
            }
            $opts = [];
            foreach ($attr->getSource()->getAllOptions(false) as $o) {
                if ((string)$o['value'] !== '') {
                    $opts[] = ['value' => (string)$o['value'], 'label' => (string)$o['label']];
                }
            }
            return $opts;
        } catch (\Throwable) {
            return [];
        }
    }

    public function getProducts(): array
    {
        $typeLabels = [];
        foreach ($this->getGarmentTypeOptions() as $o) {
            $typeLabels[$o['value']] = $o['label'];
        }

        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect([
            'name', 'price', 'status', 'small_image', 'short_description', 'description', 'weight',
            'kcart_sizes', 'kcart_colors', 'kcart_garment_type', 'kcart_color_images'
        ]);
        $collection->setOrder('entity_id', 'DESC');
        $mediaBase = $this->_storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . 'catalog/product';
        $items = [];
        foreach ($collection as $p) {
            $stock = $this->stockRegistry->getStockItem($p->getId());
            $img = (string)$p->getSmallImage();
            $imgUrl = ($img && $img !== 'no_selection') ? $mediaBase . $img : '';
            $gtVal = (string)$p->getData('kcart_garment_type', 'kcart_color_images');

            $rawColorMap = json_decode((string)$p->getData('kcart_color_images'), true) ?: [];
            $fileToColor = array_flip($rawColorMap);
            $gallery = [];
            try {
                $full = $this->productRepository->getById((int)$p->getId());
                foreach ($full->getMediaGalleryEntries() ?: [] as $entry) {
                    $file = (string)$entry->getFile();
                    if ($file !== '') {
                        $gallery[] = [
                            'file' => $file,
                            'url' => $mediaBase . $file,
                            'is_main' => in_array('image', $entry->getTypes() ?: [], true),
                            'color' => $fileToColor[$file] ?? '',
                        ];
                    }
                }
            } catch (\Throwable) {}

            $items[] = [
                'id' => (int)$p->getId(),
                'sku' => (string)$p->getSku(),
                'name' => (string)$p->getName(),
                'price' => (float)$p->getPrice(),
                'status' => (int)$p->getStatus(),
                'garment_type' => $gtVal,
                'garment_type_label' => $typeLabels[$gtVal] ?? '',
                'sizes' => array_values(array_filter(array_map('trim', explode(',', (string)$p->getData('kcart_sizes'))))),
                'colors' => array_values(array_filter(array_map('trim', explode(',', (string)$p->getData('kcart_colors'))))),
                'gallery' => $gallery,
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
