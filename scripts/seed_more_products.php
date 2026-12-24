<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;

require '/var/www/magento/app/bootstrap.php';
$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$productFactory = $om->get(ProductFactory::class);
$productRepo = $om->get(ProductRepositoryInterface::class);
$optionFactory = $om->get(OptionFactory::class);
$optionRepo = $om->get(ProductCustomOptionRepositoryInterface::class);
$eavConfig = $om->get(EavConfig::class);
$res = $om->get(ResourceConnection::class);
$conn = $res->getConnection();

// Map garment type label -> option_id
$gtAttr = $eavConfig->getAttribute(Product::ENTITY, 'kcart_garment_type');
$gtMap = [];
foreach ($gtAttr->getSource()->getAllOptions(false) as $o) {
    $gtMap[strtolower(trim((string)$o['label']))] = (string)$o['value'];
}

function syncOpt($optionRepo, $optionFactory, $sku, string $title, array $vals, int $sortOrder, bool $required): void
{
    if (empty($vals)) return;
    $values = [];
    $s = 1;
    foreach ($vals as $v) {
        $values[] = [
            'title' => $v,
            'price' => 0,
            'price_type' => 'fixed',
            'sku' => $sku . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v)),
            'sort_order' => $s++,
        ];
    }
    $opt = $optionFactory->create();
    $opt->setProductSku($sku)->setTitle($title)->setType('drop_down')->setSortOrder($sortOrder)->setIsRequire($required)->setValues($values);
    $optionRepo->save($opt);
}

$items = [
    // Shirts with rich multi-color options
    [
        'sku' => 'KC-M-SHRT-02',
        'name' => 'Relaxed Linen Resort Shirt',
        'price' => 78.00,
        'qty' => 50,
        'cats' => [7, 9],
        'gt' => 'upper',
        'sizes' => ['S', 'M', 'L', 'XL', 'XXL'],
        'colors' => ['White', 'Ivory', 'Beige', 'Blue', 'Olive'],
        'short' => 'Breathable European linen shirt with relaxed collar and mother-of-pearl buttons.',
        'desc' => 'Lightweight washed linen crafted for warm days and effortless layering. Cut in a comfortable modern silhouette with subtle curved hem.',
    ],
    [
        'sku' => 'KC-M-SHRT-03',
        'name' => 'Classic Poplin Dress Shirt',
        'price' => 89.00,
        'qty' => 45,
        'cats' => [7, 9],
        'gt' => 'upper',
        'sizes' => ['S', 'M', 'L', 'XL'],
        'colors' => ['White', 'Blue', 'Black', 'Pink', 'Grey'],
        'short' => 'Crisp long-staple cotton poplin tailored for office and evening wear.',
        'desc' => 'High-thread-count poplin with wrinkle-resistant finish, spread collar, and precision single-needle stitching.',
    ],
    [
        'sku' => 'KC-M-SHRT-04',
        'name' => 'Brushed Cotton Overshirt',
        'price' => 112.00,
        'qty' => 35,
        'cats' => [7, 9],
        'gt' => 'outerwear',
        'sizes' => ['S', 'M', 'L', 'XL'],
        'colors' => ['Olive', 'Navy', 'Camel', 'Black', 'Brown'],
        'short' => 'Mid-weight twill overshirt with dual chest pockets and matte buttons.',
        'desc' => 'Versatile transitional piece designed to wear open over tees or buttoned as a structured shirt-jacket.',
    ],
    [
        'sku' => 'KC-W-SHRT-01',
        'name' => 'Tailored Silk Button-Down Shirt',
        'price' => 135.00,
        'qty' => 40,
        'cats' => [3, 6],
        'gt' => 'upper',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Ivory', 'Black', 'Maroon', 'Pink', 'Gold'],
        'short' => 'Fluid matte silk blouse with concealed placket and softly draped cuffs.',
        'desc' => 'Timeless women\'s shirt transitioning seamlessly from desk to dinner with a flattering relaxed fit.',
    ],
    [
        'sku' => 'KC-M-POLO-01',
        'name' => 'Fine Merino Knit Polo',
        'price' => 98.00,
        'qty' => 40,
        'cats' => [7, 9],
        'gt' => 'upper',
        'sizes' => ['S', 'M', 'L', 'XL'],
        'colors' => ['Black', 'Navy', 'Ivory', 'Beige', 'Green'],
        'short' => 'Ultra-soft merino wool short-sleeve polo with ribbed trim.',
        'desc' => 'Knitted from breathable extra-fine merino wool with a sleek three-button placket for refined casual styling.',
    ],

    // Accessories
    [
        'sku' => 'KC-A-BELT-01',
        'name' => 'Full-Grain Italian Leather Belt',
        'price' => 65.00,
        'qty' => 60,
        'cats' => [10, 11],
        'gt' => 'accessory',
        'sizes' => ['S', 'M', 'L', 'XL'],
        'colors' => ['Black', 'Brown', 'Camel'],
        'short' => 'Vegetable-tanned leather belt with brushed antique brass buckle.',
        'desc' => 'Hand-finished edges and durable brass hardware designed to develop a rich patina over years of daily wear.',
    ],
    [
        'sku' => 'KC-A-WALT-01',
        'name' => 'Slim Bifold Leather Wallet',
        'price' => 58.00,
        'qty' => 55,
        'cats' => [10, 11],
        'gt' => 'accessory',
        'sizes' => ['Free Size'],
        'colors' => ['Black', 'Brown', 'Navy', 'Maroon'],
        'short' => 'Compact RFID-shielded calfskin wallet with 6 card slots.',
        'desc' => 'Engineered to stay ultra-slim in tailored pockets while holding cards, notes, and receipts securely.',
    ],
    [
        'sku' => 'KC-A-SCRF-01',
        'name' => 'Brushed Cashmere Wrap Scarf',
        'price' => 92.00,
        'qty' => 40,
        'cats' => [10],
        'gt' => 'accessory',
        'sizes' => ['Free Size'],
        'colors' => ['Camel', 'Beige', 'Black', 'Grey', 'Maroon'],
        'short' => 'Oversized fringed scarf spun from pure brushed cashmere.',
        'desc' => 'Generously proportioned for warmth and effortless draping over wool coats, blazers, or evening wear.',
    ],
    [
        'sku' => 'KC-A-SUN-02',
        'name' => 'Brushed Metal Aviator Sunglasses',
        'price' => 118.00,
        'qty' => 35,
        'cats' => [10, 12],
        'gt' => 'accessory',
        'sizes' => ['Free Size'],
        'colors' => ['Gold', 'Black', 'Silver'],
        'short' => 'Lightweight titanium-blend aviator frames with UV400 polarized lenses.',
        'desc' => 'Balanced nose pads and anti-reflective polarized lenses for all-day clarity and timeless appeal.',
    ],
    [
        'sku' => 'KC-A-WTCH-02',
        'name' => 'Classic Steel Mesh Chronograph',
        'price' => 225.00,
        'qty' => 25,
        'cats' => [10, 13],
        'gt' => 'accessory',
        'sizes' => ['Free Size'],
        'colors' => ['Black', 'Gold', 'Silver', 'Blue'],
        'short' => 'Minimalist stainless steel chronograph with quick-release mesh strap.',
        'desc' => '40mm case featuring sapphire-coated glass, 5 ATM water resistance, and precision Japanese quartz movement.',
    ],
];

foreach ($items as $data) {
    try {
        $productRepo->get($data['sku']);
        echo "Exists: {$data['sku']} (skipping)\n";
        continue;
    } catch (NoSuchEntityException $e) {}

    $p = $productFactory->create();
    $p->setSku($data['sku']);
    $p->setName($data['name']);
    $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $data['name'] . '-' . $data['sku']), '-'));
    $p->setUrlKey($slug);
    $p->setAttributeSetId(4);
    $p->setTypeId('simple');
    $p->setStatus(Status::STATUS_ENABLED);
    $p->setVisibility(Visibility::VISIBILITY_BOTH);
    $p->setWebsiteIds([1]);
    $p->setTaxClassId(2);
    $p->setPrice($data['price']);
    $p->setWeight(0.4);
    $p->setCategoryIds($data['cats']);
    $p->setCustomAttribute('short_description', $data['short']);
    $p->setCustomAttribute('description', $data['desc']);
    $p->setCustomAttribute('kcart_sizes', implode(',', $data['sizes']));
    $p->setCustomAttribute('kcart_colors', implode(',', $data['colors']));
    if (isset($gtMap[$data['gt']])) {
        $p->setCustomAttribute('kcart_garment_type', $gtMap[$data['gt']]);
    }
    $p->setStockData([
        'use_config_manage_stock' => 1,
        'manage_stock' => 1,
        'is_in_stock' => 1,
        'qty' => $data['qty'],
    ]);

    $saved = $productRepo->save($p);
    syncOpt($optionRepo, $optionFactory, $saved->getSku(), 'Size', $data['sizes'], 1, true);
    syncOpt($optionRepo, $optionFactory, $saved->getSku(), 'Color', $data['colors'], 2, false);
    $conn->update(
        $res->getTableName('catalog_product_entity'),
        ['has_options' => 1, 'required_options' => 1],
        ['entity_id = ?' => (int)$saved->getId()]
    );
    echo "Created: {$data['name']} ({$data['sku']}) | Colors: " . implode(', ', $data['colors']) . "\n";
}
echo "=== DONE seeding 10 sample products ===\n";
