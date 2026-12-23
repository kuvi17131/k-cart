<?php
declare(strict_types=1);

namespace Vestiq\FashionAI\Api;

use Vestiq\FashionAI\Api\Data\EligibilityResultInterface;

interface EligibilityManagementInterface
{
    /**
     * Check VESTIQ virtual try-on eligibility for a Magento product.
     *
     * @param int $productId
     * @return EligibilityResultInterface
     */
    public function getEligibility(int $productId): EligibilityResultInterface;
}
