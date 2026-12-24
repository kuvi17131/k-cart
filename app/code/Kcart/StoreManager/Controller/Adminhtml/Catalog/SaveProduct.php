<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Controller\Adminhtml\Catalog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Gallery\Processor as GalleryProcessor;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Framework\Indexer\IndexerRegistry;

class SaveProduct extends Action
{
    public const ADMIN_RESOURCE = 'Kcart_StoreManager::manager';

    private ProductRepositoryInterface $productRepository;
    private ProductFactory $productFactory;
    private Filesystem $filesystem;
    private TypeListInterface $cacheTypeList;
    private IndexerRegistry $indexerRegistry;
    private ProductCustomOptionRepositoryInterface $optionRepository;
    private OptionFactory $optionFactory;
    private ResourceConnection $resource;
    private GalleryProcessor $galleryProcessor;

    public function __construct(
        Context $context,
        ProductRepositoryInterface $productRepository,
        ProductFactory $productFactory,
        Filesystem $filesystem,
        TypeListInterface $cacheTypeList,
        IndexerRegistry $indexerRegistry,
        ProductCustomOptionRepositoryInterface $optionRepository,
        OptionFactory $optionFactory,
        ResourceConnection $resource,
        GalleryProcessor $galleryProcessor
    ) {
        parent::__construct($context);
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->filesystem = $filesystem;
        $this->cacheTypeList = $cacheTypeList;
        $this->indexerRegistry = $indexerRegistry;
        $this->optionRepository = $optionRepository;
        $this->optionFactory = $optionFactory;
        $this->resource = $resource;
        $this->galleryProcessor = $galleryProcessor;
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue();
        if (!$data) {
            return $resultRedirect->setPath('*/*/index');
        }

        try {
            $id = (int)($data['product_id'] ?? 0);
            $isNew = $id <= 0;

            if (!$isNew) {
                $product = $this->productRepository->getById($id, false, 0, true);
            } else {
                $sku = trim((string)($data['sku'] ?? ''));
                if ($sku === '') {
                    throw new \InvalidArgumentException('SKU is required.');
                }
                $product = $this->productFactory->create();
                $product->setTypeId('simple');
                $product->setAttributeSetId(4);
                $product->setSku($sku);
                $product->setWebsiteIds([1]);
                $product->setVisibility(Visibility::VISIBILITY_BOTH);
                $product->setTaxClassId(2);
            }

            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') {
                throw new \InvalidArgumentException('Product name is required.');
            }
            $product->setName($name);
            if ($isNew) {
                $slugBase = strtolower(trim((string)preg_replace("/[^a-zA-Z0-9]+/", "-", $name . "-" . $product->getSku()), "-"));
                $product->setUrlKey($slugBase ?: ("product-" . time()));
            }
            if (!$isNew && !empty($data['sku'])) {
                $product->setSku(trim((string)$data['sku']));
            }
            $product->setPrice((float)($data['price'] ?? 0));
            $product->setStatus((int)($data['status'] ?? Status::STATUS_ENABLED));
            $product->setWeight((float)($data['weight'] ?? 0.5));
            $product->setCustomAttribute('short_description', (string)($data['short_description'] ?? ''));
            $product->setCustomAttribute('description', (string)($data['description'] ?? ''));

            // Sizes
            $sizes = array_values(array_filter(array_map('trim', (array)($data['sizes'] ?? []))));
            $product->setCustomAttribute('kcart_sizes', implode(',', $sizes));
            $product->setCustomAttribute('kcart_garment_type', (string)($data['garment_type'] ?? ''));

            // Colors (checkboxes + optional custom comma-separated input)
            $colors = array_map('trim', (array)($data['colors'] ?? []));
            $customColorsRaw = trim((string)($data['custom_colors'] ?? ''));
            if ($customColorsRaw !== '') {
                foreach (explode(',', $customColorsRaw) as $cc) {
                    $cc = trim($cc);
                    if ($cc !== '') {
                        $colors[] = $cc;
                    }
                }
            }
            $colors = array_values(array_unique(array_filter($colors)));
            $product->setCustomAttribute('kcart_colors', implode(',', $colors));

            // Categories
            $catIds = array_filter(array_map('intval', (array)($data['category_ids'] ?? [])));
            if (!empty($catIds)) {
                $product->setCategoryIds(array_values($catIds));
            }

            // Stock
            $qty = max(0, (float)($data['qty'] ?? 0));
            $product->setStockData([
                'use_config_manage_stock' => 1,
                'manage_stock' => 1,
                'is_in_stock' => $qty > 0 ? 1 : 0,
                'qty' => $qty,
            ]);

            // Remove checked existing gallery images
            $removeFiles = array_values(array_filter((array)($data['remove_images'] ?? [])));
            if (!$isNew && !empty($removeFiles)) {
                $existingGallery = $product->getMediaGalleryEntries() ?: [];
                $kept = [];
                foreach ($existingGallery as $entry) {
                    if (!in_array((string)$entry->getFile(), $removeFiles, true)) {
                        $kept[] = $entry;
                    }
                }
                $product->setMediaGalleryEntries($kept);
            }

            // Upload regular product images (supports multiple + "Add More" inputs)
            $tmpDir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getAbsolutePath('kcart_tmp');
            if (!is_dir($tmpDir)) {
                @mkdir($tmpDir, 0775, true);
            }
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            $hasMainImage = !$isNew && trim((string)$product->getImage()) !== '' && trim((string)$product->getImage()) !== 'no_selection';

            if (isset($_FILES['product_images']) && is_array($_FILES['product_images']['name'])) {
                $names = $_FILES['product_images']['name'];
                foreach ($names as $idx => $origName) {
                    if (empty($origName) || ($_FILES['product_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    $ext = strtolower(pathinfo((string)$origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt, true)) {
                        continue;
                    }
                    $tmpName = (string)$_FILES['product_images']['tmp_name'][$idx];
                    $safeFile = 'prod_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $dest = $tmpDir . '/' . $safeFile;
                    if (move_uploaded_file($tmpName, $dest)) {
                        $roles = [];
                        if (!$hasMainImage) {
                            $roles = ['image', 'small_image', 'thumbnail'];
                            $hasMainImage = true;
                        }
                        $product->addImageToMediaGallery($dest, $roles, true, false);
                    }
                }
            }

            // Save optional Color -> Image mapping
            $colorImageMap = [];
            foreach ((array)($data['image_color'] ?? []) as $imgFile => $clrName) {
                $clrName = trim((string)$clrName);
                $imgFile = trim((string)$imgFile);
                if ($clrName !== "" && $imgFile !== "" && !in_array($imgFile, $removeFiles ?? [], true)) {
                    $colorImageMap[$clrName] = $imgFile;
                }
            }
            $product->setCustomAttribute('kcart_color_images', json_encode($colorImageMap));

            $savedProduct = $this->productRepository->save($product);

            // Sync native Magento customizable options: Size & Color
            $this->syncDropdownOption($savedProduct, 'Size', $sizes, 1, !empty($sizes));
            $this->syncDropdownOption($savedProduct, 'Color', $colors, 2, false);

            $hasAnyOpt = !empty($sizes) || !empty($colors);
            $conn = $this->resource->getConnection();
            $conn->update(
                $this->resource->getTableName('catalog_product_entity'),
                ['has_options' => $hasAnyOpt ? 1 : 0, 'required_options' => !empty($sizes) ? 1 : 0],
                ['entity_id = ?' => (int)$savedProduct->getId()]
            );

            foreach (['inventory', 'cataloginventory_stock', 'catalog_category_product', 'catalog_product_category', 'catalog_product_eav', 'catalog_product_price', 'catalogsearch_fulltext'] as $idx) {
                try { $this->indexerRegistry->get($idx)->reindexAll(); } catch (\Throwable $ignore) {}
            }
            foreach (['full_page', 'block_html', 'collections'] as $type) {
                $this->cacheTypeList->cleanType($type);
            }
            $this->messageManager->addSuccessMessage(__('Product "%1" saved successfully.', $name));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not save product: %1', $e->getMessage()));
        }

        return $resultRedirect->setPath('*/*/index');
    }

    private function syncDropdownOption($product, string $title, array $valuesList, int $sortOrder, bool $required): void
    {
        foreach ($this->optionRepository->getProductOptions($product) as $existingOpt) {
            if (strcasecmp((string)$existingOpt->getTitle(), $title) === 0) {
                $this->optionRepository->delete($existingOpt);
            }
        }
        if (empty($valuesList)) {
            return;
        }
        $values = [];
        $sort = 1;
        foreach ($valuesList as $val) {
            $values[] = [
                'title' => $val,
                'price' => 0,
                'price_type' => 'fixed',
                'sku' => $product->getSku() . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $val)),
                'sort_order' => $sort++,
            ];
        }
        $option = $this->optionFactory->create();
        $option->setProductSku($product->getSku())
               ->setTitle($title)
               ->setType('drop_down')
               ->setSortOrder($sortOrder)
               ->setIsRequire($required)
               ->setValues($values);
        $this->optionRepository->save($option);
    }
}
