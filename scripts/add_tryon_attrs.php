<?php
declare(strict_types=1);

use Magento\Catalog\Model\Product;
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
$eavSetupFactory = $om->get(EavSetupFactory::class);
/** @var ModuleDataSetupInterface $setup */
$setup = $om->get(ModuleDataSetupInterface::class);
$eavSetup = $eavSetupFactory->create(['setup' => $setup]);

echo "=== 1. Ensuring 'tryon' boolean attribute ===\n";
if (!$eavSetup->getAttributeId(Product::ENTITY, 'tryon')) {
    $eavSetup->addAttribute(
        Product::ENTITY,
        'tryon',
        [
            'type' => 'int',
            'label' => 'Try-On Available',
            'input' => 'boolean',
            'source' => \Magento\Eav\Model\Entity\Attribute\Source\Boolean::class,
            'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'default' => 0,
            'searchable' => false,
            'filterable' => true,
            'comparable' => false,
            'visible_on_front' => true,
            'used_in_product_listing' => true,
            'unique' => false,
            'group' => 'General',
            'apply_to' => '',
        ]
    );
    echo "Created attribute: tryon\n";
} else {
    $eavSetup->updateAttribute(Product::ENTITY, 'tryon', 'used_in_product_listing', 1);
    $eavSetup->updateAttribute(Product::ENTITY, 'tryon', 'visible_on_front', 1);
    echo "Attribute 'tryon' already exists (verified listing flags)\n";
}

echo "=== 2. Ensuring 4-view image label attributes ===\n";
$views = [
    'kcart_view_front' => 'Front View Image',
    'kcart_view_back'  => 'Back View Image',
    'kcart_view_left'  => 'Left View Image',
    'kcart_view_right' => 'Right View Image',
];
foreach ($views as $code => $label) {
    if (!$eavSetup->getAttributeId(Product::ENTITY, $code)) {
        $eavSetup->addAttribute(
            Product::ENTITY,
            $code,
            [
                'type' => 'varchar',
                'label' => $label,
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
        echo "Created attribute: {$code}\n";
    }
}

echo "=== 3. Enabling tryon=1 on sample clothing products (Coat, Dress, Blazer) ===\n";
$productRepo = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
foreach (['KC-W-COAT-01', 'KC-W-DRESS-01', 'KC-M-BLZR-01'] as $sku) {
    try {
        $p = $productRepo->get($sku);
        $p->setCustomAttribute('tryon', 1);
        $productRepo->save($p);
        echo "Enabled tryon=1 for {$sku}\n";
    } catch (\Throwable $e) {
        echo "Skipped {$sku}: {$e->getMessage()}\n";
    }
}

echo "=== DONE attributes setup ===\n";
