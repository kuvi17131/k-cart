<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Setup\ModuleDataSetupInterface;

require '/var/www/magento/app/bootstrap.php';
$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$eavSetup = $om->get(EavSetupFactory::class)->create(['setup' => $om->get(ModuleDataSetupInterface::class)]);

if (!$eavSetup->getAttributeId(Product::ENTITY, 'kcart_colors')) {
    $eavSetup->addAttribute(
        Product::ENTITY,
        'kcart_colors',
        [
            'type' => 'varchar',
            'label' => 'Available Colors',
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
    echo "Created attribute: kcart_colors\n";
}

// Seed sensible default Color option on existing products
$defaultColorMap = [
    'KC-W-COAT-01'  => ['Camel', 'Black', 'Beige'],
    'KC-W-DRESS-01' => ['Black', 'Ivory', 'Maroon'],
    'KC-W-KNIT-01'  => ['Beige', 'Ivory', 'Grey'],
    'KC-M-BLZR-01'  => ['Navy', 'Black', 'Grey'],
    'KC-M-SHRT-01'  => ['Ivory', 'White', 'Blue'],
    'KC-A-TOTE-01'  => ['Brown', 'Black', 'Beige'],
    'KC-A-SUN-01'   => ['Brown', 'Black'],
    'KC-A-WTCH-01'  => ['Gold', 'Brown', 'Black'],
];

$productCol = $om->get(\Magento\Catalog\Model\ResourceModel\Product\CollectionFactory::class)->create();
$productCol->addAttributeToSelect(['name', 'sku', 'kcart_colors']);
$productRepo = $om->get(ProductRepositoryInterface::class);
$optionFactory = $om->get(OptionFactory::class);
$optionRepo = $om->get(ProductCustomOptionRepositoryInterface::class);
$action = $om->get(\Magento\Catalog\Model\Product\Action::class);
$res = $om->get(ResourceConnection::class);
$conn = $res->getConnection();

foreach ($productCol as $item) {
    $sku = (string)$item->getSku();
    $colors = $defaultColorMap[$sku] ?? ['Black', 'White', 'Red', 'Blue'];
    $product = $productRepo->getById((int)$item->getId());

    $hasColor = false;
    foreach ($optionRepo->getProductOptions($product) as $opt) {
        if (strcasecmp((string)$opt->getTitle(), 'Color') === 0) {
            $hasColor = true;
            break;
        }
    }
    if (!$hasColor) {
        $values = [];
        $sort = 1;
        foreach ($colors as $clr) {
            $values[] = [
                'title' => $clr,
                'price' => 0,
                'price_type' => 'fixed',
                'sku' => $sku . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $clr)),
                'sort_order' => $sort++,
            ];
        }
        $option = $optionFactory->create();
        $option->setProductSku($sku)
               ->setTitle('Color')
               ->setType('drop_down')
               ->setSortOrder(2)
               ->setIsRequire(false)
               ->setValues($values);
        $optionRepo->save($option);
        echo "Added Color option (" . implode(', ', $colors) . ") to {$sku}\n";
    }
    $action->updateAttributes([(int)$item->getId()], ['kcart_colors' => implode(',', $colors)], 0);
    $conn->update(
        $res->getTableName('catalog_product_entity'),
        ['has_options' => 1, 'required_options' => 1],
        ['entity_id = ?' => (int)$item->getId()]
    );
}
echo "=== DONE kcart_colors setup ===\n";
