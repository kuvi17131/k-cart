<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Controller\Adminhtml\Catalog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\CategoryRepository;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerRegistry;

class SaveCategory extends Action
{
    public const ADMIN_RESOURCE = 'Kcart_StoreManager::manager';

    private CategoryFactory $categoryFactory;
    private CategoryRepository $categoryRepository;
    private TypeListInterface $cacheTypeList;
    private ResourceConnection $resource;
    private IndexerRegistry $indexerRegistry;

    public function __construct(
        Context $context,
        CategoryFactory $categoryFactory,
        CategoryRepository $categoryRepository,
        TypeListInterface $cacheTypeList,
        ResourceConnection $resource,
        IndexerRegistry $indexerRegistry
    ) {
        parent::__construct($context);
        $this->categoryFactory = $categoryFactory;
        $this->categoryRepository = $categoryRepository;
        $this->cacheTypeList = $cacheTypeList;
        $this->resource = $resource;
        $this->indexerRegistry = $indexerRegistry;
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue();
        try {
            $id = (int)($data['category_id'] ?? 0);
            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') {
                throw new \InvalidArgumentException('Category name is required.');
            }
            $parentId = (int)($data['parent_id'] ?? 2);
            $isActive = (bool)(int)($data['is_active'] ?? 1);

            if ($id > 0) {
                $category = $this->categoryRepository->get($id, 0);
                $category->setName($name);
                $category->setIsActive($isActive);
                $this->categoryRepository->save($category);
            } else {
                $parent = $this->categoryRepository->get($parentId, 0);
                $category = $this->categoryFactory->create();
                $category->setName($name);
                $category->setParentId($parentId);
                $category->setPath($parent->getPath());
                $category->setIncludeInMenu(true);
                $category->setIsAnchor(true);
                $category->setIsActive($isActive);
                $saved = $this->categoryRepository->save($category);

                // Ensure exact path, level, and parent children_count
                $newId = (int)$saved->getId();
                $newPath = rtrim($parent->getPath(), '/') . '/' . $newId;
                $newLevel = (int)$parent->getLevel() + 1;
                $conn = $this->resource->getConnection();
                $table = $this->resource->getTableName('catalog_category_entity');
                $conn->update($table, ['path' => $newPath, 'level' => $newLevel], ['entity_id = ?' => $newId]);
                $parentIds = array_map('intval', explode('/', $parent->getPath()));
                foreach ($parentIds as $pid) {
                    $count = (int)$conn->fetchOne(
                        "SELECT COUNT(*) FROM {$table} WHERE path LIKE ?",
                        [$conn->fetchOne("SELECT path FROM {$table} WHERE entity_id = ?", [$pid]) . '/%']
                    );
                    $conn->update($table, ['children_count' => $count], ['entity_id = ?' => $pid]);
                }
            }

            foreach (['catalog_category_product', 'catalog_product_category', 'catalogsearch_fulltext'] as $idx) {
                try { $this->indexerRegistry->get($idx)->reindexAll(); } catch (\Throwable $ignore) {}
            }
            foreach (['full_page', 'block_html', 'collections', 'layout'] as $type) {
                $this->cacheTypeList->cleanType($type);
            }
            $this->messageManager->addSuccessMessage(__('Category "%1" saved successfully.', $name));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not save category: %1', $e->getMessage()));
        }
        return $resultRedirect->setPath('*/*/index');
    }
}
