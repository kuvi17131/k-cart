<?php
declare(strict_types=1);

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CatColFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;

require '/var/www/magento/app/bootstrap.php';
$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$catFactory = $om->get(CategoryFactory::class);
$catRepo = $om->get(CategoryRepositoryInterface::class);
$catColFactory = $om->get(CatColFactory::class);
$productFactory = $om->get(ProductFactory::class);
$productRepo = $om->get(ProductRepositoryInterface::class);
$optionFactory = $om->get(OptionFactory::class);
$optionRepo = $om->get(ProductCustomOptionRepositoryInterface::class);
$eavConfig = $om->get(EavConfig::class);
$res = $om->get(ResourceConnection::class);
$conn = $res->getConnection();
$catTable = $res->getTableName('catalog_category_entity');

function ensureWomenSubcat($catFactory, $catRepo, $catColFactory, $conn, $catTable, string $name, string $urlKey): int
{
    $existing = $catColFactory->create()
        ->addAttributeToFilter('url_key', $urlKey)
        ->addFieldToFilter('parent_id', 3)
        ->getFirstItem();
    if ($existing && $existing->getId()) {
        return (int)$existing->getId();
    }
    $parent = $catRepo->get(3, 0);
    $cat = $catFactory->create();
    $cat->setName($name);
    $cat->setUrlKey($urlKey);
    $cat->setParentId(3);
    $cat->setPath($parent->getPath());
    $cat->setIncludeInMenu(true);
    $cat->setIsAnchor(true);
    $cat->setIsActive(true);
    $saved = $catRepo->save($cat);
    $newId = (int)$saved->getId();
    $conn->update($catTable, ['path' => '1/2/3/' . $newId, 'level' => 3], ['entity_id = ?' => $newId]);
    echo "Created Women subcategory: {$name} (ID: {$newId}, /women/{$urlKey}.html)\n";
    return $newId;
}

$westernId = ensureWomenSubcat($catFactory, $catRepo, $catColFactory, $conn, $catTable, 'Western', 'women-western');
$modernId  = ensureWomenSubcat($catFactory, $catRepo, $catColFactory, $conn, $catTable, 'Modern', 'women-modern');
$indianId  = ensureWomenSubcat($catFactory, $catRepo, $catColFactory, $conn, $catTable, 'Indian', 'women-indian');
$winterId  = ensureWomenSubcat($catFactory, $catRepo, $catColFactory, $conn, $catTable, 'Winter', 'women-winter');

// Update children counts for Women (3), Default (2), Root (1)
foreach ([3, 2, 1] as $pid) {
    $ppath = (string)$conn->fetchOne("SELECT path FROM {$catTable} WHERE entity_id = ?", [$pid]);
    $cnt = (int)$conn->fetchOne("SELECT COUNT(*) FROM {$catTable} WHERE path LIKE ?", [$ppath . '/%']);
    $conn->update($catTable, ['children_count' => $cnt], ['entity_id = ?' => $pid]);
}

// Garment type option map
$gtAttr = $eavConfig->getAttribute(Product::ENTITY, 'kcart_garment_type');
$gtMap = [];
foreach ($gtAttr->getSource()->getAllOptions(false) as $o) {
    $gtMap[strtolower(trim((string)$o['label']))] = (string)$o['value'];
}

function syncOpt2($optionRepo, $optionFactory, $sku, string $title, array $vals, int $sortOrder, bool $required): void
{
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
    // Western
    [
        'sku' => 'KC-W-WEST-01',
        'name' => 'High-Rise Tailored Denim Jeans',
        'price' => 94.00,
        'qty' => 45,
        'cats' => [3, $westernId],
        'gt' => 'bottom',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Blue', 'Black', 'White', 'Grey'],
        'short' => 'Structured organic cotton straight-leg denim in a flattering high rise.',
        'desc' => 'Classic Western wardrobe staple featuring five-pocket styling, antique brass rivets, and a crisp ankle-grazing leg.',
    ],
    [
        'sku' => 'KC-W-WEST-02',
        'name' => 'Cropped Utility Denim Jacket',
        'price' => 118.00,
        'qty' => 35,
        'cats' => [3, $westernId],
        'gt' => 'outerwear',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Blue', 'Black', 'Ivory', 'Olive'],
        'short' => 'Modern boxy denim jacket with tonal topstitching and chest flap pockets.',
        'desc' => 'Easy layering piece designed to pair effortlessly over midi dresses, tees, or tailored trousers.',
    ],
    // Modern
    [
        'sku' => 'KC-W-MOD-01',
        'name' => 'Minimalist Co-Ord Linen Set',
        'price' => 148.00,
        'qty' => 35,
        'cats' => [3, $modernId],
        'gt' => 'full',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Beige', 'Ivory', 'Black', 'Olive', 'Camel'],
        'short' => 'Two-piece relaxed sleeveless top and wide-leg pleated trousers.',
        'desc' => 'Contemporary architectural silhouette crafted from breathable linen blend for refined daytime elegance.',
    ],
    [
        'sku' => 'KC-W-MOD-02',
        'name' => 'Sculpted Asymmetric Midi Skirt',
        'price' => 86.00,
        'qty' => 40,
        'cats' => [3, $modernId],
        'gt' => 'bottom',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Black', 'Ivory', 'Brown', 'Navy'],
        'short' => 'High-waisted draped midi skirt with clean side-zip closure.',
        'desc' => 'Fluid modern drape tailored to move gracefully with every step — pairs cleanly with tucked shirts or knitwear.',
    ],
    // Indian
    [
        'sku' => 'KC-W-IND-01',
        'name' => 'Handloom Silk Anarkali Kurta Set',
        'price' => 165.00,
        'qty' => 30,
        'cats' => [3, $indianId],
        'gt' => 'full',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],
        'colors' => ['Maroon', 'Gold', 'Navy', 'Green', 'Pink'],
        'short' => 'Flared festive silk kurta with matching palazzo pants and organza dupatta.',
        'desc' => 'Timeless Indian craftsmanship featuring subtle zari border detailing, breathable cotton lining, and graceful volume.',
    ],
    [
        'sku' => 'KC-W-IND-02',
        'name' => 'Embroidered Cotton Chikankari Kurti',
        'price' => 72.00,
        'qty' => 50,
        'cats' => [3, $indianId],
        'gt' => 'upper',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],
        'colors' => ['White', 'Ivory', 'Pink', 'Blue', 'Green'],
        'short' => 'Hand-embroidered straight-cut cotton kurti for everyday grace.',
        'desc' => 'Lightweight mulmul cotton adorned with delicate tonal embroidery — pair with straight trousers, denim, or palazzos.',
    ],
    // Winter
    [
        'sku' => 'KC-W-WIN-01',
        'name' => 'Belted Merino Wool Trench Coat',
        'price' => 245.00,
        'qty' => 25,
        'cats' => [3, $winterId, 4],
        'gt' => 'outerwear',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Camel', 'Black', 'Brown', 'Grey'],
        'short' => 'Full-length double-faced merino wool coat with self-tie waist belt.',
        'desc' => 'Luxuriously warm winter outerwear engineered with deep welt pockets, storm flap collar, and smooth satin lining.',
    ],
    [
        'sku' => 'KC-W-WIN-02',
        'name' => 'Chunky Cable-Knit Turtleneck Sweater',
        'price' => 115.00,
        'qty' => 45,
        'cats' => [3, $winterId, 6],
        'gt' => 'upper',
        'sizes' => ['XS', 'S', 'M', 'L', 'XL'],
        'colors' => ['Ivory', 'Beige', 'Camel', 'Maroon', 'Black'],
        'short' => 'Cozy heavyweight wool-blend turtleneck with classic cable knit texture.',
        'desc' => 'Designed for chilly mornings with a plush high neck, dropped shoulders, and softly ribbed cuffs and hem.',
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
    $p->setWeight(0.5);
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
    syncOpt2($optionRepo, $optionFactory, $saved->getSku(), 'Size', $data['sizes'], 1, true);
    syncOpt2($optionRepo, $optionFactory, $saved->getSku(), 'Color', $data['colors'], 2, false);
    $conn->update(
        $res->getTableName('catalog_product_entity'),
        ['has_options' => 1, 'required_options' => 1],
        ['entity_id = ?' => (int)$saved->getId()]
    );
    echo "Created: {$data['name']} ({$data['sku']}) | Colors: " . implode(', ', $data['colors']) . "\n";
}

// Add Western / Modern / Indian / Winter quick pills to homepage CMS
$homeContent = (string)$conn->fetchOne("SELECT content FROM cms_page WHERE identifier='home'");
if ($homeContent && !str_contains($homeContent, 'women-indian.html')) {
    $insert = '<a class="kc-pill" href="/women/women-western.html">Western</a>'
            . '<a class="kc-pill" href="/women/women-modern.html">Modern</a>'
            . '<a class="kc-pill" href="/women/women-indian.html">Indian</a>'
            . '<a class="kc-pill" href="/women/women-winter.html">Winter</a>';
    $homeContent = str_replace(
        '<a class="kc-pill" href="/women/women-knitwear.html">Knitwear</a>',
        '<a class="kc-pill" href="/women/women-knitwear.html">Knitwear</a>' . $insert,
        $homeContent
    );
    $conn->update('cms_page', ['content' => $homeContent], ['identifier = ?' => 'home']);
    echo "Added Western / Modern / Indian / Winter pills to homepage!\n";
}
echo "=== DONE Women style categories & products ===\n";
