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
                $classification = CompatibilityClassification::FEMALE_EXCLUSIVE;
            } elseif (!empty(array_intersect([7, 8, 9], $productCategoryIds))) {
                $classification = CompatibilityClassification::MALE_EXCLUSIVE;
            } elseif (!empty(array_intersect([10, 11, 12, 13], $productCategoryIds))) {
                $classification = CompatibilityClassification::UNISEX;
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
