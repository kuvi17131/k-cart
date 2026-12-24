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

if (!$eavSetup->getAttributeId(Product::ENTITY, 'kcart_garment_type')) {
    $eavSetup->addAttribute(
        Product::ENTITY,
        'kcart_garment_type',
        [
            'type' => 'varchar',
            'label' => 'Garment Type',
            'input' => 'select',
            'source' => \Magento\Eav\Model\Entity\Attribute\Source\Table::class,
            'option' => [
                'values' => ['Upper', 'Bottom', 'Full', 'Outerwear', 'Dress', 'Accessory', 'Footwear', 'Other'],
            ],
            'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'default' => '',
            'searchable' => true,
            'filterable' => true,
            'comparable' => false,
            'visible_on_front' => true,
            'used_in_product_listing' => true,
            'group' => 'General',
        ]
    );
    echo "Created attribute: kcart_garment_type\n";
} else {
    echo "Attribute kcart_garment_type already exists\n";
}

// Map option labels to option_ids
$attr = $om->get(\Magento\Eav\Model\Config::class)->getAttribute(Product::ENTITY, 'kcart_garment_type');
$labelToId = [];
foreach ($attr->getSource()->getAllOptions(false) as $opt) {
    $labelToId[strtolower(trim((string)$opt['label']))] = (string)$opt['value'];
}

$skuDefaults = [
    'KC-W-COAT-01'  => 'outerwear',
    'KC-W-DRESS-01' => 'full',
    'KC-W-KNIT-01'  => 'upper',
    'KC-M-BLZR-01'  => 'outerwear',
    'KC-M-SHRT-01'  => 'upper',
    'KC-A-TOTE-01'  => 'accessory',
    'KC-A-SUN-01'   => 'accessory',
    'KC-A-WTCH-01'  => 'accessory',
    'Sk-Re-15'      => 'full',
    'DUB-COAT-002'  => 'outerwear',
    'DUB-PANT-001'  => 'bottom',
];

$col = $om->get(\Magento\Catalog\Model\ResourceModel\Product\CollectionFactory::class)->create();
$col->addAttributeToSelect(['sku', 'name']);
$action = $om->get(\Magento\Catalog\Model\Product\Action::class);

foreach ($col as $p) {
    $sku = (string)$p->getSku();
    $name = strtolower((string)$p->getName());
    $typeKey = $skuDefaults[$sku] ?? null;
    if (!$typeKey) {
        if (str_contains($name, 'pant') || str_contains($name, 'trouser') || str_contains($name, 'jean')) {
            $typeKey = 'bottom';
        } elseif (str_contains($name, 'shirt') || str_contains($name, 'top') || str_contains($name, 'sweater')) {
            $typeKey = 'upper';
        } elseif (str_contains($name, 'coat') || str_contains($name, 'blazer') || str_contains($name, 'jacket')) {
            $typeKey = 'outerwear';
        } elseif (str_contains($name, 'saree') || str_contains($name, 'dress') || str_contains($name, 'suit')) {
            $typeKey = 'full';
        } else {
            $typeKey = 'other';
        }
    }
    if (isset($labelToId[$typeKey])) {
        $action->updateAttributes([(int)$p->getId()], ['kcart_garment_type' => $labelToId[$typeKey]], 0);
        echo "Set {$sku} -> " . ucfirst($typeKey) . "\n";
    }
}
echo "=== DONE kcart_garment_type setup ===\n";
