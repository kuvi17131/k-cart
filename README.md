# K-Cart — Magento Open Source 2.4.9 Custom Theme & Admin Manager

Backup repository for **K-Cart** custom storefront and admin code (no secrets, no `env.php`, no `auth.json`, no `vendor/`).

## Included
- **`app/design/frontend/Kcart/theme/`** — Custom editorial storefront theme extending `Magento/luma`
  - Warm alabaster ivory / obsidian charcoal / antique bronze palette (`Cormorant Garamond` + `Inter`)
  - Custom `K-CART` SVG logo, announcement bar, sticky nav, quick-filter pill bar
  - Equal-height `3:4` product cards with aligned images & Add to Cart buttons
  - Scroll-down editorial Product Detail Page showcase (`kc-pdp-showcase`)
- **`app/code/Kcart/StoreManager/`** — Custom Magento Admin module (**K-Cart → Catalog Manager**)
  - Dashboard stats (Total Products, Active Products, Try-On Enabled, Categories)
  - Product CRUD with **`Size` dropdown** (`XS–XXL`, `Free Size`) synced to native Magento customizable options
  - **`tryon` boolean attribute** for future Virtual Try-On widget (zero visible Try-On UI on storefront; clean `#kcart-product-data` JSON payload exposing `primary_views` only)
  - **Primary Images (`Front`, `Back`, `Left`, `Right`):** ghost-mannequin / no-face — mandatory for Clothing, optional for Accessories
  - **Secondary Images (up to 10, optional):** model photos allowed for storefront display only, strictly excluded from `#kcart-product-data` (`"secondary_images_accessible": false`)
  - Category CRUD with automatic tree path, level & child count maintenance
  - Auto-reindexing and cache clearing on save
- **`media/kcart/`** — Editorial campaign & studio product images
- **`scripts/`** — PowerShell helpers (`start-magento.ps1`, `stop-magento.ps1`, `backup-magento.ps1`, `xdebug-on/off.ps1`) & attribute setup scripts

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
