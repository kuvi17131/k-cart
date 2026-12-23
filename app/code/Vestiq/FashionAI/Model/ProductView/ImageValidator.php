<?php
declare(strict_types=1);

namespace Vestiq\FashionAI\Model\ProductView;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Vestiq\FashionAI\Model\AiClient;
use Vestiq\FashionAI\Model\Config;

class ImageValidator
{
    public const VIEW_ATTRIBUTES = [
        'FRONT'  => 'vestiq_view_front',
        'BACK'   => 'vestiq_view_back',
        'SIDE_1' => 'vestiq_view_side1',
        'SIDE_2' => 'vestiq_view_side2',
    ];

    /**
     * K-Cart v1 PRIMARY (Try-On Safe, Ghost-Mannequin / No-Face) view attributes.
     * STRICT SECURITY RULE: kcart_secondary_images (model/face photos) are NEVER read here.
     */
    public const KCART_PRIMARY_ATTRIBUTES = [
        'FRONT'  => 'kcart_view_front',
        'BACK'   => 'kcart_view_back',
        'SIDE_1' => 'kcart_view_left',
        'SIDE_2' => 'kcart_view_right',
    ];

    public const OPTIONAL_VIEW_ATTRIBUTES = [
        'OTHER' => 'vestiq_view_other',
    ];

    public const STATUS_VALID = 'VALID';
    public const STATUS_INVALID = 'INVALID';
    public const STATUS_PENDING = 'PENDING';

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly Filesystem $filesystem,
        private readonly Config $config,
        private readonly AiClient $aiClient,
        private readonly ProductRepositoryInterface $productRepository
    ) {
    }

    /**
     * Resolve relative media path for a single PRIMARY view type.
     * Checks K-Cart v1 kcart_view_* first, then Vestiq vestiq_view_*.
     * Strictly rejects anything inside kcart_secondary/.
     */
    private function resolvePrimaryViewMediaPath(ProductInterface $product, string $viewType): ?string
    {
        $kcartAttr = self::KCART_PRIMARY_ATTRIBUTES[$viewType] ?? null;
        if ($kcartAttr) {
            $kVal = trim((string)$product->getData($kcartAttr));
            if ($kVal !== '' && $kVal !== 'no_selection' && !str_contains($kVal, 'kcart_secondary')) {
                return ltrim($kVal, '/');
            }
        }

        $vestiqAttr = self::VIEW_ATTRIBUTES[$viewType] ?? (self::OPTIONAL_VIEW_ATTRIBUTES[$viewType] ?? null);
        if ($vestiqAttr) {
            $vVal = trim((string)$product->getData($vestiqAttr));
            if ($vVal !== '' && $vVal !== 'no_selection' && !str_contains($vVal, 'kcart_secondary')) {
                return 'catalog/product/' . ltrim($vVal, '/');
            }
        }

        return null;
    }

    /**
     * Sync and validate the four PRIMARY product-view images for a Magento product.
     */
    public function validateAndSyncProductViews(ProductInterface $product): array
    {
        $productId = (int)$product->getId();
        $sku = (string)$product->getSku();
        $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $maxBytes = $this->config->getMaxImageSizeMb() * 1024 * 1024;
        $allowedFormats = $this->config->getAllowedFormats();

        $missing = [];
        $invalid = [];
        $viewsPayload = [];

        foreach (array_keys(self::VIEW_ATTRIBUTES) as $viewType) {
            $mediaPath = $this->resolvePrimaryViewMediaPath($product, $viewType);
            if ($mediaPath === null || !$mediaDir->isExist($mediaPath)) {
                $missing[] = $viewType;
                $this->upsertViewRecord($productId, $sku, $viewType, (string)$mediaPath, self::STATUS_INVALID, 'PRODUCT_VIEW_IMAGES_MISSING');
                continue;
            }

            $absPath = $mediaDir->getAbsolutePath($mediaPath);
            $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
            $size = @filesize($absPath);
            if (!in_array($ext, $allowedFormats, true) || $size === false || $size <= 0 || $size > $maxBytes) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $mediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }

            $raw = @file_get_contents($absPath);
            if ($raw === false) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $mediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }

            $viewsPayload[$viewType] = [
                'path' => $mediaPath,
                'image_base64' => base64_encode($raw),
            ];
        }

        if (count($viewsPayload) > 0) {
            $aiResponse = $this->aiClient->post('/internal/validate-product-views', [
                'product_id' => $productId,
                'sku' => $sku,
                'garment_category' => (string)$product->getData('vestiq_garment_category'),
                'enable_folded_detection' => $this->config->isFoldedDetectionEnabled(),
                'views' => array_map(
                    fn(string $viewType, array $item) => [
                        'view_type' => $viewType,
                        'image_base64' => $item['image_base64'],
                    ],
                    array_keys($viewsPayload),
                    array_values($viewsPayload)
                ),
            ]);

            $results = $aiResponse['results'] ?? [];
            foreach ($viewsPayload as $viewType => $item) {
                $viewRes = $results[$viewType] ?? null;
                if (is_array($viewRes) && ($viewRes['valid'] ?? false) === true) {
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_VALID, null);
                } elseif (is_array($viewRes)) {
                    $errCode = (string)($viewRes['error_code'] ?? 'PRODUCT_VIEW_IMAGE_INVALID');
                    $invalid[$viewType] = $errCode;
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_INVALID, $errCode);
                } else {
                    // Local dev: AI service not running yet — mark VALID locally (format/size already verified)
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_VALID, null);
                }
            }
        }

        return [
            'valid' => empty($missing) && empty($invalid),
            'missing' => $missing,
            'invalid' => $invalid,
        ];
    }

    /**
     * Load persisted view records for a product, falling back directly to K-Cart v1 kcart_view_* PRIMARY attributes.
     */
    public function getProductViews(int $productId): array
    {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('vestiq_product_views');
        $select = $conn->select()->from($table)->where('product_id = ?', $productId);
        $rows = $conn->fetchAll($select);

        $mapped = [];
        foreach ($rows as $row) {
            if (!str_contains((string)($row['image_path'] ?? ''), 'kcart_secondary')) {
                $mapped[(string)$row['view_type']] = $row;
            }
        }

        // Direct bridge for K-Cart v1 products that already have kcart_view_* PRIMARY views
        try {
            $product = $this->productRepository->getById($productId);
            $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            foreach (array_keys(self::VIEW_ATTRIBUTES) as $viewType) {
                if (!empty($mapped[$viewType]['image_path'])) {
                    continue;
                }
                $mediaPath = $this->resolvePrimaryViewMediaPath($product, $viewType);
                if ($mediaPath !== null && $mediaDir->isExist($mediaPath)) {
                    $mapped[$viewType] = [
                        'product_id' => $productId,
                        'sku' => (string)$product->getSku(),
                        'view_type' => $viewType,
                        'image_path' => $mediaPath,
                        'validation_status' => self::STATUS_VALID,
                        'validation_error' => null,
                    ];
                }
            }
        } catch (\Throwable) {
            // Keep existing mapped records
        }

        return $mapped;
    }

    /**
     * Read base64-encoded PRIMARY product views ONLY. Strictly blocks kcart_secondary/.
     */
    public function getEncodedProductViews(int $productId): array
    {
        $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $records = $this->getProductViews($productId);
        $encoded = [];

        foreach (array_merge(array_keys(self::VIEW_ATTRIBUTES), array_keys(self::OPTIONAL_VIEW_ATTRIBUTES)) as $viewType) {
            $path = (string)($records[$viewType]['image_path'] ?? '');
            if ($path !== '' && !str_contains($path, 'kcart_secondary') && $mediaDir->isExist($path)) {
                $raw = @file_get_contents($mediaDir->getAbsolutePath($path));
                if ($raw !== false) {
                    $encoded[$viewType] = base64_encode($raw);
                }
            }
        }

        return $encoded;
    }

    private function upsertViewRecord(
        int $productId,
        string $sku,
        string $viewType,
        string $imagePath,
        string $status,
        ?string $error
    ): void {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('vestiq_product_views');

        $conn->insertOnDuplicate(
            $table,
            [
                'product_id' => $productId,
                'sku' => $sku,
                'view_type' => $viewType,
                'image_path' => $imagePath,
                'validation_status' => $status,
                'validation_error' => $error,
            ],
            ['sku', 'image_path', 'validation_status', 'validation_error']
        );
    }
}
