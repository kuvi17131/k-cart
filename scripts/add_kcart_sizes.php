<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product\Option\ValueFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Setup\ModuleDataSetupInterface;

require '/var/www/magento/app/bootstrap.php';
$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

/** @var EavSetupFactory $eavSetupFactory */
$eavSetup = $om->get(EavSetupFactory::class)->create(['setup' => $om->get(ModuleDataSetupInterface::class)]);

echo "=== 1. Ensuring 'kcart_sizes' attribute ===\n";
if (!$eavSetup->getAttributeId(Product::ENTITY, 'kcart_sizes')) {
    $eavSetup->addAttribute(
        Product::ENTITY,
        'kcart_sizes',
        [
            'type' => 'varchar',
            'label' => 'Available Sizes',
            'input' => 'text',
            'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'default' => '',
            'searchable' => false,
            'filterable' => false,
            'visible_on_front' => false,
            'used_in_product_listing' => false,
            'group' => 'General',
        ]
    );
    echo "Created attribute: kcart_sizes\n";
}

echo "=== 2. Adding native Size customizable option to existing products ===\n";
$productCol = $om->get(\Magento\Catalog\Model\ResourceModel\Product\CollectionFactory::class)->create();
$productCol->addAttributeToSelect(['name', 'sku', 'kcart_sizes']);
/** @var ProductRepositoryInterface $productRepo */
$productRepo = $om->get(ProductRepositoryInterface::class);
/** @var OptionFactory $optionFactory */
$optionFactory = $om->get(OptionFactory::class);
/** @var ProductCustomOptionRepositoryInterface $optionRepo */
$optionRepo = $om->get(ProductCustomOptionRepositoryInterface::class);
$action = $om->get(\Magento\Catalog\Model\Product\Action::class);

foreach ($productCol as $item) {
    $sku = (string)$item->getSku();
    $isAcc = str_starts_with($sku, 'KC-A-');
    $sizes = $isAcc ? ['Free Size'] : ['XS', 'S', 'M', 'L', 'XL'];

    $product = $productRepo->getById((int)$item->getId());
    $hasSizeOpt = false;
    foreach ($optionRepo->getProductOptions($product) as $opt) {
        if (strcasecmp((string)$opt->getTitle(), 'Size') === 0) {
            $hasSizeOpt = true;
            break;
        }
    }

    if (!$hasSizeOpt) {
        $values = [];
        $sort = 1;
        foreach ($sizes as $s) {
            $values[] = [
                'title' => $s,
                'price' => 0,
                'price_type' => 'fixed',
                'sku' => $sku . '-' . strtoupper(str_replace(' ', '', $s)),
                'sort_order' => $sort++,
            ];
        }
        $option = $optionFactory->create();
        $option->setProductSku($sku)
               ->setTitle('Size')
               ->setType('drop_down')
               ->setSortOrder(1)
               ->setIsRequire(true)
               ->setValues($values);
        $optionRepo->save($option);
        echo "Added Size option (" . implode(', ', $sizes) . ") to {$sku}\n";
    } else {
        echo "Size option already exists on {$sku}\n";
    }
    $action->updateAttributes([(int)$item->getId()], ['kcart_sizes' => implode(',', $sizes)], 0);
}

echo "=== DONE sizes setup ===\n";
