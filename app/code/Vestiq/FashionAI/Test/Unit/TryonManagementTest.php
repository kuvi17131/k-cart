<?php
declare(strict_types=1);

namespace Vestiq\FashionAI\Test\Unit;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;
use Vestiq\FashionAI\Api\Data\TryonJobInterface;
use Vestiq\FashionAI\Api\Data\TryonJobInterfaceFactory;
use Vestiq\FashionAI\Api\Data\TryonResultInterfaceFactory;
use Vestiq\FashionAI\Api\EligibilityManagementInterface;
use Vestiq\FashionAI\Model\AiClient;
use Vestiq\FashionAI\Model\Config;
use Vestiq\FashionAI\Model\Data\EligibilityResult;
use Vestiq\FashionAI\Model\Data\TryonJob;
use Vestiq\FashionAI\Model\ProductView\ImageValidator;
use Vestiq\FashionAI\Model\TryonManagement;

class TryonManagementTest extends TestCase
{
    public function testStartTryonRejectsIneligibleProductServerSide(): void
    {
        $eligibilityResult = (new EligibilityResult())
            ->setEligible(false)
            ->setReasonCode('PRODUCT_VIEW_IMAGES_MISSING')
            ->setMessage('Missing views.');

        $eligibility = $this->createMock(EligibilityManagementInterface::class);
        $eligibility->method('getEligibility')->with(99)->willReturn($eligibilityResult);

        $jobFactory = $this->createMock(TryonJobInterfaceFactory::class);
        $jobFactory->method('create')->willReturn(new TryonJob());

        $service = new TryonManagement(
            $eligibility,
            $this->createMock(ProductRepositoryInterface::class),
            $this->createMock(ImageValidator::class),
            $jobFactory,
            $this->createMock(TryonResultInterfaceFactory::class),
            $this->createMock(ResourceConnection::class),
            $this->createMock(AiClient::class),
            $this->createMock(Config::class)
        );

        $job = $service->startTryon(99, 'tok', 'MALE', 'M');
        $this->assertFalse($job->getSuccess());
        $this->assertSame(TryonJobInterface::STATUS_FAILED, $job->getStatus());
        $this->assertSame('PRODUCT_VIEW_IMAGES_MISSING', $job->getErrorCode());
    }
}
