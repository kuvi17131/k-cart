<?php
declare(strict_types=1);

namespace Vestiq\FashionAI\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Vestiq\FashionAI\Api\EligibilityManagementInterface;
use Vestiq\FashionAI\Api\RecommendationManagementInterface;
use Vestiq\FashionAI\Model\Attribute\Source\CompatibilityClassification;

class RecommendationManagement implements RecommendationManagementInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly EligibilityManagementInterface $eligibilityManagement,
        private readonly AiClient $aiClient,
        private readonly Config $config
    ) {
    }

    public function recommend(
        string $modelCategory,
        ?string $occasion = null,
        ?string $theme = null,
        ?string $colorPreference = null,
        ?string $stylePreference = null,
        ?string $sizePreference = null,
        ?string $productCategory = null,
        ?string $sessionToken = null
    ): array {
        if (!$this->config->isEnabled()) {
            return [
                'success' => false,
                'error_code' => 'AI_SERVICE_UNAVAILABLE',
                'message' => 'VESTIQ is currently disabled.',
                'recommendations' => [],
            ];
        }

        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('status', Status::STATUS_ENABLED)
            ->setPageSize(100)
            ->create();

        $productList = $this->productRepository->getList($searchCriteria);
        $kidsCategoryIds = $this->config->getKidsCategoryIds();
        $catalogueItems = [];

        foreach ($productList->getItems() as $product) {
            $productId = (int)$product->getId();
            $classification = (string)$product->getData('vestiq_classification');
            $productCatIds = array_map('intval', (array)$product->getCategoryIds());

            if ($classification === '' && !empty(array_intersect($kidsCategoryIds, $productCatIds))) {
                $classification = CompatibilityClassification::KIDS_EXCLUSIVE;
            }

            if ($classification === '') {
                continue;
            }

            $eligibility = $this->eligibilityManagement->getEligibility($productId);

            $catalogueItems[] = [
                'product_id' => $productId,
                'sku' => (string)$product->getSku(),
                'name' => (string)$product->getName(),
                'price' => (float)$product->getPrice(),
                'url' => (string)$product->getProductUrl(),
                'classification' => $classification,
                'garment_category' => (string)$product->getData('vestiq_garment_category'),
                'color' => (string)$product->getAttributeText('color'),
                'tryon_eligible' => $eligibility->getEligible(),
                'available_sizes' => $eligibility->getAvailableSizes(),
            ];
        }

        $response = $this->aiClient->post('/internal/recommendations', [
            'model_category' => strtoupper(trim($modelCategory)),
            'occasion' => $occasion,
            'theme' => $theme,
            'color_preference' => $colorPreference,
            'style_preference' => $stylePreference,
            'size_preference' => $sizePreference,
            'product_category' => $productCategory,
            'session_token' => $sessionToken,
            'catalogue' => $catalogueItems,
        ]);

        if (!($response['success'] ?? false)) {
            return [
                'success' => false,
                'error_code' => (string)($response['error_code'] ?? 'AI_SERVICE_UNAVAILABLE'),
                'message' => (string)($response['message'] ?? 'Unable to generate recommendations.'),
                'recommendations' => [],
            ];
        }

        return $response;
    }
}
