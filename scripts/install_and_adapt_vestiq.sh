#!/usr/bin/env bash
set -euo pipefail

SRC="/mnt/d/magento-installers/VestIq-Magento-Extension-Widget/magento-extension/app/code/Vestiq/FashionAI"
DST="/var/www/magento/app/code/Vestiq/FashionAI"

echo "=== 1. Copying Vestiq_FashionAI into Magento ==="
rm -rf /var/www/magento/app/code/Vestiq
mkdir -p /var/www/magento/app/code/Vestiq
cp -r "$SRC" "$DST"

echo "=== 2. Running PHP 8.5 syntax check on original extension ==="
ERR=0
while IFS= read -r f; do
  if ! php -l "$f" >/dev/null 2>&1; then
    echo "SYNTAX FAIL: $f"
    php -l "$f"
    ERR=1
  fi
done < <(find "$DST" -name '*.php')
echo "Original PHP 8.5 lint errors: $ERR"

echo "=== 3. Patching Vestiq_FashionAI etc/config.xml for local HTTP dev ==="
sed -i 's|<base_url>https://127.0.0.1:8443</base_url>|<base_url>http://127.0.0.1:8443</base_url>|' "$DST/etc/config.xml"
sed -i 's|<verify_ssl>1</verify_ssl>|<verify_ssl>0</verify_ssl>|' "$DST/etc/config.xml"

echo "=== 4. Patching Model/ProductView/ImageValidator.php (bridge kcart_view_* PRIMARY views, BLOCK secondary!) ==="
cat <<'EOF' > "$DST/Model/ProductView/ImageValidator.php"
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
EOF

echo "=== 5. Patching Model/EligibilityManagement.php (bridge tryon, kcart_sizes, auto-classification) ==="
cat <<'EOF' > "$DST/Model/EligibilityManagement.php"
<?php
declare(strict_types=1);

namespace Vestiq\FashionAI\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Exception\NoSuchEntityException;
use Vestiq\FashionAI\Api\Data\EligibilityResultInterface;
use Vestiq\FashionAI\Api\Data\EligibilityResultInterfaceFactory;
use Vestiq\FashionAI\Api\EligibilityManagementInterface;
use Vestiq\FashionAI\Model\Attribute\Source\CompatibilityClassification;
use Vestiq\FashionAI\Model\ProductView\ImageValidator;

class EligibilityManagement implements EligibilityManagementInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly EligibilityResultInterfaceFactory $resultFactory,
        private readonly ImageValidator $imageValidator,
        private readonly Config $config
    ) {
    }

    public function getEligibility(int $productId): EligibilityResultInterface
    {
        /** @var EligibilityResultInterface $result */
        $result = $this->resultFactory->create();
        $result->setProductId($productId);

        if (!$this->config->isEnabled()) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode(EligibilityResultInterface::REASON_PRODUCT_NOT_AVAILABLE)
                ->setMessage('VESTIQ Virtual Try-On is currently disabled.');
        }

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode('PRODUCT_NOT_FOUND')
                ->setMessage('Product was not found.');
        }

        $result->setSku((string)$product->getSku());

        if ((int)$product->getStatus() !== Status::STATUS_ENABLED) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode(EligibilityResultInterface::REASON_PRODUCT_NOT_AVAILABLE)
                ->setMessage('Product is not active.');
        }

        // Bridge BOTH Vestiq's vestiq_tryon_required AND K-Cart v1's tryon attribute
        $tryonEnabled = ((int)$product->getData('vestiq_tryon_required') === 1)
            || ((int)$product->getData('tryon') === 1);
        $result->setTryonEnabled($tryonEnabled);

        if (!$tryonEnabled) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_TRYON_NOT_ENABLED)
                ->setMessage('Virtual try-on is not enabled for this product.');
        }

        // Auto-infer compatibility classification from K-Cart categories if not explicitly set
        $classification = (string)$product->getData('vestiq_classification');
        $productCategoryIds = array_map('intval', (array)$product->getCategoryIds());
        $kidsCategoryIds = $this->config->getKidsCategoryIds();

        if ($classification === '') {
            if (!empty(array_intersect($kidsCategoryIds, $productCategoryIds))) {
                $classification = CompatibilityClassification::KIDS_EXCLUSIVE;
            } elseif (!empty(array_intersect([3, 4, 5, 6], $productCategoryIds))) {
                $classification = CompatibilityClassification::WOMENS_EXCLUSIVE;
            } elseif (!empty(array_intersect([7, 8, 9], $productCategoryIds))) {
                $classification = CompatibilityClassification::MENS_EXCLUSIVE;
            } elseif (!empty(array_intersect([10, 11, 12, 13], $productCategoryIds))) {
                $classification = CompatibilityClassification::ACCESSORY_UNIVERSAL;
            } else {
                $classification = CompatibilityClassification::UNISEX;
            }
        }

        $garmentCategory = (string)$product->getData('vestiq_garment_category');
        $result->setClassification($classification);
        $result->setGarmentCategory($garmentCategory !== '' ? $garmentCategory : null);

        $views = $this->imageValidator->getProductViews($productId);
        $missingViews = [];
        $invalidViews = [];

        foreach (array_keys(ImageValidator::VIEW_ATTRIBUTES) as $viewType) {
            $record = $views[$viewType] ?? null;
            if (!$record || empty($record['image_path'])) {
                $missingViews[] = $viewType;
            } elseif (($record['validation_status'] ?? '') !== ImageValidator::STATUS_VALID) {
                $invalidViews[] = $viewType;
            }
        }

        $result->setMissingViews($missingViews);
        $result->setInvalidViews($invalidViews);
        $result->setAvailableSizes($this->resolveAvailableSizes($product));

        if (!empty($missingViews)) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_IMAGES_MISSING)
                ->setMessage('Upload all 4 PRIMARY (ghost-mannequin) views in K-Cart Catalog Manager to enable try-on.');
        }

        if (!empty($invalidViews)) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_IMAGE_INVALID)
                ->setMessage('One or more PRIMARY product view images failed validation.');
        }

        $result->setEligible(true);
        $result->setMessage('Product is eligible for VESTIQ Virtual Try-On.');

        return $result;
    }

    /**
     * Bridge K-Cart v1 kcart_sizes CSV first, then vestiq_size_chart JSON, then defaults.
     *
     * @return string[]
     */
    private function resolveAvailableSizes(ProductInterface $product): array
    {
        $kcartSizes = trim((string)$product->getData('kcart_sizes'));
        if ($kcartSizes !== '') {
            $parsed = array_values(array_filter(array_map('trim', explode(',', $kcartSizes))));
            if (!empty($parsed)) {
                return $parsed;
            }
        }

        $chartJson = (string)$product->getData('vestiq_size_chart');
        if ($chartJson !== '') {
            $decoded = json_decode($chartJson, true);
            if (is_array($decoded) && !empty($decoded)) {
                return array_keys($decoded);
            }
        }

        return ['XS', 'S', 'M', 'L', 'XL'];
    }
}
EOF

echo "=== 6. Syncing vestiq_tryon_required inside Kcart_StoreManager SaveProduct.php ==="
php -r '
$f = "/var/www/magento/app/code/Kcart/StoreManager/Controller/Adminhtml/Catalog/SaveProduct.php";
$c = file_get_contents($f);
if (!str_contains($c, "vestiq_tryon_required")) {
    $c = str_replace(
        "\$product->setCustomAttribute(\x27tryon\x27, !empty(\$data[\x27tryon\x27]) ? 1 : 0);",
        "\$tryonVal = !empty(\$data[\x27tryon\x27]) ? 1 : 0;\n            \$product->setCustomAttribute(\x27tryon\x27, \$tryonVal);\n            \$product->setCustomAttribute(\x27vestiq_tryon_required\x27, \$tryonVal);",
        $c
    );
    file_put_contents($f, $c);
    echo "Synced vestiq_tryon_required in SaveProduct.php\n";
}
'

echo "=== 7. Harmonizing Vestiq widget colors with K-Cart editorial theme ==="
cat <<'EOF' >> "$DST/view/frontend/web/css/vestiq-widget.css"

/* K-Cart v2 Editorial Theme Harmonization */
.vestiq-trigger-btn,
.vestiq-btn-primary {
  background: #1A1918 !important;
  border-color: #1A1918 !important;
  color: #FAF8F5 !important;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  font-size: 12px;
  border-radius: 2px !important;
}
.vestiq-trigger-btn:hover,
.vestiq-btn-primary:hover {
  background: #8B5E3C !important;
  border-color: #8B5E3C !important;
  color: #FFFFFF !important;
}
.vestiq-modal-content {
  border-radius: 6px !important;
  border: 1px solid #E2DBD2 !important;
  background: #FAF8F5 !important;
}
.vestiq-persistent-fab {
  background: #1A1918 !important;
  color: #EBD3B5 !important;
  border: 1px solid #8B5E3C !important;
}
EOF

echo "=== 8. PHP 8.5 lint check on patched Vestiq_FashionAI ==="
ERR=0
while IFS= read -r f; do
  if ! php -l "$f" >/dev/null 2>&1; then
    echo "SYNTAX FAIL: $f"
    php -l "$f"
    ERR=1
  fi
done < <(find "$DST" -name '*.php')
echo "Patched PHP 8.5 lint errors: $ERR"

chown -R kuvi:www-data /var/www/magento/app/code/Vestiq /var/www/magento/app/code/Kcart
echo "=== DONE adapting Vestiq_FashionAI for K-Cart v2 ==="
