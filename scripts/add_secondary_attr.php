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

$eavSetup = $om->get(EavSetupFactory::class)->create(['setup' => $om->get(ModuleDataSetupInterface::class)]);

if (!$eavSetup->getAttributeId(Product::ENTITY, 'kcart_secondary_images')) {
    $eavSetup->addAttribute(
        Product::ENTITY,
        'kcart_secondary_images',
        [
            'type' => 'text',
            'label' => 'Secondary Display Images (Model Photos — Restricted from Try-On)',
            'input' => 'textarea',
            'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'default' => '[]',
            'searchable' => false,
            'filterable' => false,
            'visible_on_front' => false,
            'used_in_product_listing' => false,
            'group' => 'General',
        ]
    );
    echo "Created attribute: kcart_secondary_images\n";
} else {
    echo "Attribute kcart_secondary_images already exists\n";
}
