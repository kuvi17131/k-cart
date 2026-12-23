<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Controller\Adminhtml\Catalog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\MediaStorage\Model\File\UploaderFactory;

class SaveProduct extends Action
{
    public const ADMIN_RESOURCE = 'Kcart_StoreManager::manager';
    private const MAX_SECONDARY = 10;

    private const VIEWS = [
        'front' => ['field' => 'product_image_front', 'attr' => 'kcart_view_front', 'label' => 'Front View'],
        'back'  => ['field' => 'product_image_back',  'attr' => 'kcart_view_back',  'label' => 'Back View'],
        'left'  => ['field' => 'product_image_left',  'attr' => 'kcart_view_left',  'label' => 'Left View'],
        'right' => ['field' => 'product_image_right', 'attr' => 'kcart_view_right', 'label' => 'Right View'],
    ];

    private ProductRepositoryInterface $productRepository;
    private ProductFactory $productFactory;
    private UploaderFactory $uploaderFactory;
    private Filesystem $filesystem;
    private TypeListInterface $cacheTypeList;
    private IndexerRegistry $indexerRegistry;
    private CategoryCollectionFactory $categoryCollectionFactory;
    private ProductCustomOptionRepositoryInterface $optionRepository;
    private OptionFactory $optionFactory;
    private ResourceConnection $resource;

    public function __construct(
        Context $context,
        ProductRepositoryInterface $productRepository,
        ProductFactory $productFactory,
        UploaderFactory $uploaderFactory,
        Filesystem $filesystem,
        TypeListInterface $cacheTypeList,
        IndexerRegistry $indexerRegistry,
        CategoryCollectionFactory $categoryCollectionFactory,
        ProductCustomOptionRepositoryInterface $optionRepository,
        OptionFactory $optionFactory,
        ResourceConnection $resource
    ) {
        parent::__construct($context);
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->uploaderFactory = $uploaderFactory;
        $this->filesystem = $filesystem;
        $this->cacheTypeList = $cacheTypeList;
        $this->indexerRegistry = $indexerRegistry;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->optionRepository = $optionRepository;
        $this->optionFactory = $optionFactory;
        $this->resource = $resource;
    }

    private function isAccessoriesOnly(array $catIds): bool
    {
        if (empty($catIds)) {
            return false;
        }
        $col = $this->categoryCollectionFactory->create();
        $col->addAttributeToSelect(['name', 'url_key']);
        $col->addFieldToFilter('entity_id', ['in' => $catIds]);
        $hasAcc = false;
        $hasOther = false;
        foreach ($col as $cat) {
            $path = (string)$cat->getPath();
            $urlKey = strtolower((string)$cat->getUrlKey());
            $name = strtolower((string)$cat->getName());
            if ((int)$cat->getId() === 10 || str_contains($path, '/10/') || str_contains($urlKey, 'accessor') || str_contains($name, 'accessor')) {
                $hasAcc = true;
            } else {
                $hasOther = true;
            }
        }
        return $hasAcc && !$hasOther;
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

            $catIds = array_filter(array_map('intval', (array)($data['category_ids'] ?? [])));
            $isAccOnly = $this->isAccessoriesOnly($catIds);

            if (!$isAccOnly) {
                $missing = [];
                foreach (self::VIEWS as $key => $meta) {
                    $uploaded = isset($_FILES[$meta['field']]) && !empty($_FILES[$meta['field']]['name']);
                    $existing = !$isNew && trim((string)$product->getData($meta['attr'])) !== '';
                    if (!$uploaded && !$existing) {
                        $missing[] = $meta['label'];
                    }
                }
                if (!empty($missing)) {
                    throw new \InvalidArgumentException(
                        'All 4 PRIMARY (ghost-mannequin) product views are mandatory for clothing. Missing: ' . implode(', ', $missing) . '.'
                    );
                }
            }

            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') {
                throw new \InvalidArgumentException('Product name is required.');
            }
            $product->setName($name);
            if (!$isNew && !empty($data['sku'])) {
                $product->setSku(trim((string)$data['sku']));
            }
            $product->setPrice((float)($data['price'] ?? 0));
            $product->setStatus((int)($data['status'] ?? Status::STATUS_ENABLED));
            $product->setWeight((float)($data['weight'] ?? 0.5));
            $product->setCustomAttribute('short_description', (string)($data['short_description'] ?? ''));
            $product->setCustomAttribute('description', (string)($data['description'] ?? ''));
            $tryonVal = !empty($data['tryon']) ? 1 : 0;
            $product->setCustomAttribute('tryon', $tryonVal);
            $product->setCustomAttribute('vestiq_tryon_required', $tryonVal);

            $sizes = array_values(array_filter(array_map('trim', (array)($data['sizes'] ?? []))));
            $product->setCustomAttribute('kcart_sizes', implode(',', $sizes));

            if (!empty($catIds)) {
                $product->setCategoryIds(array_values($catIds));
            }

            $qty = max(0, (float)($data['qty'] ?? 0));
            $product->setStockData([
                'use_config_manage_stock' => 1,
                'manage_stock' => 1,
                'is_in_stock' => $qty > 0 ? 1 : 0,
                'qty' => $qty,
            ]);

            $mediaWrite = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $viewsDir = $mediaWrite->getAbsolutePath('kcart_views');
            $secondaryDir = $mediaWrite->getAbsolutePath('kcart_secondary');
            $tmpDir = $mediaWrite->getAbsolutePath('kcart_tmp');
            foreach ([$viewsDir, $secondaryDir, $tmpDir] as $dir) {
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
            }

            // 1. PRIMARY IMAGES (Try-On Safe — kcart_views/)
            foreach (self::VIEWS as $key => $meta) {
                if (isset($_FILES[$meta['field']]) && !empty($_FILES[$meta['field']]['name'])) {
                    $uploader = $this->uploaderFactory->create(['fileId' => $meta['field']]);
                    $uploader->setAllowedExtensions(['jpg', 'jpeg', 'png', 'webp']);
                    $uploader->setAllowRenameFiles(true);
                    $uploader->setFilesDispersion(false);
                    $res = $uploader->save($viewsDir);
                    if (!empty($res['file'])) {
                        $savedName = ltrim($res['file'], '/');
                        $product->setCustomAttribute($meta['attr'], 'kcart_views/' . $savedName);
                        $tmpCopy = $tmpDir . '/' . $key . '_' . $savedName;
                        @copy($viewsDir . '/' . $savedName, $tmpCopy);
                        $roles = ($key === 'front') ? ['image', 'small_image', 'thumbnail'] : [];
                        $product->addImageToMediaGallery($tmpCopy, $roles, true, false);
                    }
                }
            }

            // 2. SECONDARY IMAGES (Storefront Display Only — Model/Face Allowed, Max 10, STRICTLY RESTRICTED from Try-On)
            $existingSecondary = [];
            if (!$isNew) {
                $decoded = json_decode((string)$product->getData('kcart_secondary_images'), true);
                if (is_array($decoded)) {
                    $existingSecondary = array_values(array_filter($decoded, 'is_string'));
                }
            }
            // Remove any secondary images checked for deletion
            $removeList = (array)($data['remove_secondary'] ?? []);
            if (!empty($removeList)) {
                $existingSecondary = array_values(array_filter(
                    $existingSecondary,
                    fn($path) => !in_array($path, $removeList, true)
                ));
            }

            // Process newly uploaded multiple secondary images
            if (isset($_FILES['secondary_images']) && is_array($_FILES['secondary_images']['name'])) {
                $names = $_FILES['secondary_images']['name'];
                $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
                $newFilesCount = 0;
                foreach ($names as $idx => $origName) {
                    if (empty($origName) || ($_FILES['secondary_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    $newFilesCount++;
                }
                if (count($existingSecondary) + $newFilesCount > self::MAX_SECONDARY) {
                    throw new \InvalidArgumentException(
                        'Maximum ' . self::MAX_SECONDARY . ' secondary display images allowed per product. Currently kept: ' . count($existingSecondary) . '.'
                    );
                }
                foreach ($names as $idx => $origName) {
                    if (empty($origName) || ($_FILES['secondary_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    $ext = strtolower(pathinfo((string)$origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt, true)) {
                        continue;
                    }
                    $tmpName = (string)$_FILES['secondary_images']['tmp_name'][$idx];
                    $safeFile = 'sec_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($tmpName, $secondaryDir . '/' . $safeFile)) {
                        $existingSecondary[] = 'kcart_secondary/' . $safeFile;
                    }
                }
            }
            $product->setCustomAttribute('kcart_secondary_images', json_encode(array_slice($existingSecondary, 0, self::MAX_SECONDARY)));

            $savedProduct = $this->productRepository->save($product);

            // Sync native Magento "Size" customizable option + ensure has_options/required_options flags
            if (!empty($sizes)) {
                foreach ($this->optionRepository->getProductOptions($savedProduct) as $existingOpt) {
                    if (strcasecmp((string)$existingOpt->getTitle(), 'Size') === 0) {
                        $this->optionRepository->delete($existingOpt);
                    }
                }
                $values = [];
                $sort = 1;
                foreach ($sizes as $s) {
                    $values[] = [
                        'title' => $s,
                        'price' => 0,
                        'price_type' => 'fixed',
                        'sku' => $savedProduct->getSku() . '-' . strtoupper(str_replace(' ', '', $s)),
                        'sort_order' => $sort++,
                    ];
                }
                $option = $this->optionFactory->create();
                $option->setProductSku($savedProduct->getSku())
                       ->setTitle('Size')
                       ->setType('drop_down')
                       ->setSortOrder(1)
                       ->setIsRequire(true)
                       ->setValues($values);
                $this->optionRepository->save($option);

                $conn = $this->resource->getConnection();
                $conn->update(
                    $this->resource->getTableName('catalog_product_entity'),
                    ['has_options' => 1, 'required_options' => 1],
                    ['entity_id = ?' => (int)$savedProduct->getId()]
                );
            }

            foreach (['catalog_category_product', 'catalog_product_category', 'catalog_product_price', 'cataloginventory_stock', 'catalogsearch_fulltext'] as $idx) {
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
}
