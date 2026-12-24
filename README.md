# K-Cart — Magento Open Source 2.4.9 Storefront & Admin Manager

Clean, modern clothing & accessories e-commerce backup repository built on **Magento Open Source 2.4.9** (PHP 8.5, Nginx 1.30, MariaDB 12.3, OpenSearch 3, Valkey 9). No secrets, no `env.php`, no `auth.json`, no `vendor/`.

## Included
- **`app/design/frontend/Kcart/theme/`** — Custom editorial storefront theme extending `Magento/luma`
  - Warm alabaster ivory / obsidian charcoal / antique bronze palette (`Cormorant Garamond` + `Inter`)
  - Custom `K-CART` SVG logo, announcement bar, sticky nav, quick-filter pill bar (*Women*, *Western*, *Modern*, *Indian*, *Winter*, *Outerwear*, *Dresses*, *Knitwear*, *Men*, *Tailoring*, *Shirts*, *Accessories*)
  - Equal-height `3:4` product cards with aligned images & Add to Cart buttons
  - Crisp 2-column Product Detail Page layout with **clickable circular color swatches** (auto-switching the gallery image when mapped) & scroll-down editorial showcase
- **`app/code/Kcart/StoreManager/`** — Custom Magento Admin module (**K-Cart → Catalog Manager**)
  - Dashboard stats (Total Products, Active Products, Categories, Low Stock `<10`)
  - Product & Category CRUD with auto-unique `url_key` generation and full MSI/OpenSearch reindexing on save
  - **`Garment Type`** (`Upper`, `Bottom`, `Full`, `Outerwear`, `Dress`, `Accessory`, `Footwear`, `Other`)
  - **`Size`** dropdown (`XS–XXL`, `Free Size`) & **multi-color options** (preset checkboxes + custom colors) synced to native Magento customizable options
  - **Multi-image uploader** (`+ Add More Images`) with per-image **Color** mapping (`kcart_color_images`) and **Remove** checkboxes
- **`media/kcart/`** — Generated editorial campaign & studio product images
- **`scripts/`** — PowerShell helpers (`start-magento.ps1`, `stop-magento.ps1`, `backup-magento.ps1`, `xdebug-on/off.ps1`), upload limit config (`fix_upload_limits.sh`), and catalog seed scripts (`add_kcart_colors.php`, `add_garment_type.php`, `seed_more_products.php`, `seed_women_styles.php`)

## Restore / Deploy on Magento 2.4.9
```bash
cp -r app/design/frontend/Kcart /var/www/magento/app/design/frontend/
cp -r app/code/Kcart /var/www/magento/app/code/
mkdir -p /var/www/magento/pub/media/kcart && cp media/kcart/*.jpg /var/www/magento/pub/media/kcart/
cd /var/www/magento
bin/magento module:enable Kcart_StoreManager
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento indexer:reindex
bin/magento cache:flush
```
