# K-Cart Version 2 — Changes & Integration Notes (`Vestiq_FashionAI`)

**Release:** K-Cart v2.0 (Built on K-Cart v1 · Magento Open Source 2.4.9 · PHP 8.5.14)  
**Integrated Repository:** `https://github.com/khailesh-kumar-sa/VestIq-Magento-Extension-Widget`  
**Local Clone:** `D:\magento-installers\VestIq-Magento-Extension-Widget`

---

## 1. Widget Repository Analysis

The VestIq repository contains two components:
1. **`magento-extension/app/code/Vestiq/FashionAI/`** — Installable Magento 2 module:
   - Service Contracts & REST APIs (`/rest/V1/vestiq/*`) for eligibility, customer image uploads, async try-on jobs, size recommendations, and outfit recommendations
   - EAV product attributes (`vestiq_tryon_required`, `vestiq_classification`, `vestiq_garment_category`, `vestiq_size_chart`, `vestiq_view_front/back/side1/side2/other`)
   - Custom DB tables (`vestiq_product_views`, `vestiq_tryon_jobs`, etc.) via `etc/db_schema.xml`
   - Storefront Product Detail Page widget (`vestiq-widget.js`, `vestiq-widget.css`, `tryon_widget.phtml`)
   - Floating persistent widget (`vestiq-persistent.js`, `persistent_widget.phtml`)
   - Admin product save validation plugin (`ProductSavePlugin.php`)
2. **`ai-service/`** — Optional Python FastAPI microservice (port `8443`) for image validation, folded-garment detection, size recommendation, and async virtual try-on inference.

**PHP 8.5 Compatibility Audit:** All PHP files in `Vestiq_FashionAI` passed `php -l` under **PHP 8.5.14** with **0 syntax errors**.

---

## 2. Attribute & Feature Mapping (K-Cart v1 → VestIq v2)

| Capability | K-Cart v1 (`Kcart_StoreManager`) | VestIq Original (`Vestiq_FashionAI`) | K-Cart v2 Integration |
|---|---|---|---|
| **Try-On Enable Flag** | `tryon` (`0` / `1`) | `vestiq_tryon_required` (`0` / `1`) | Bridged both ways: `EligibilityManagement` checks `vestiq_tryon_required \|\| tryon`; `SaveProduct.php` auto-syncs `vestiq_tryon_required = tryon`. |
| **4 Mandatory Primary Views** | `kcart_view_front`, `kcart_view_back`, `kcart_view_left`, `kcart_view_right` (`pub/media/kcart_views/`) | `vestiq_view_front` (`FRONT`), `vestiq_view_back` (`BACK`), `vestiq_view_side1` (`SIDE_1`), `vestiq_view_side2` (`SIDE_2`) (`pub/media/catalog/product/`) | `ImageValidator::resolvePrimaryViewMediaPath()` checks `kcart_view_*` first, then falls back to `vestiq_view_*`. |
| **Secondary Model Photos** | `kcart_secondary_images` (`pub/media/kcart_secondary/`, max 10, faces allowed) | Not supported | **Hard security block:** `ImageValidator` strictly rejects any path containing `kcart_secondary`. Secondary photos are NEVER encoded or sent to the AI service. |
| **Sizes** | `kcart_sizes` CSV + native Magento `Size` dropdown | `vestiq_size_chart` JSON | `EligibilityManagement::resolveAvailableSizes()` reads `kcart_sizes` first, then `vestiq_size_chart`, then default `XS..XL`. |
| **Classification** | Category tree (`Women`=3, `Men`=7, `Accessories`=10) | `vestiq_classification` | Auto-inferred from K-Cart categories when unset (`Women`→`FEMALE_EXCLUSIVE`, `Men`→`MALE_EXCLUSIVE`, `Accessories`→`UNISEX`, else `UNISEX`). |
| **Offline AI Service** | Not running by default | Blocks product eligibility (`PENDING`) | Local dev graceful fallback: format/size-checked primary views are marked `VALID` locally when `127.0.0.1:8443` is offline. |

---

## 3. Exact Files Modified

### Inside `app/code/Vestiq/FashionAI/`
1. **`etc/config.xml`**
   - Changed `<base_url>` from `https://127.0.0.1:8443` → `http://127.0.0.1:8443` for local dev.
   - Changed `<verify_ssl>` from `1` → `0` for local dev.
2. **`Model/ProductView/ImageValidator.php`**
   - Added `KCART_PRIMARY_ATTRIBUTES` constant (`FRONT`→`kcart_view_front`, `BACK`→`kcart_view_back`, `SIDE_1`→`kcart_view_left`, `SIDE_2`→`kcart_view_right`).
   - Added `ProductRepositoryInterface` DI dependency to read K-Cart v1 attributes directly.
   - Added `resolvePrimaryViewMediaPath()` that checks `kcart_view_*` first, falls back to `vestiq_view_*`, and **strictly blocks `kcart_secondary/`**.
   - Updated `getProductViews()` and `getEncodedProductViews()` to never expose secondary images and to auto-resolve K-Cart v1 primary views.
   - Added graceful local fallback when the Python AI service is offline (marks validated format/size images `VALID`).
3. **`Model/EligibilityManagement.php`**
   - Accepts either `vestiq_tryon_required == 1` OR `tryon == 1`.
   - Auto-infers `vestiq_classification` from K-Cart categories (`Women`, `Men`, `Accessories`) when not explicitly assigned.
   - Reads available sizes from K-Cart's `kcart_sizes` first, then `vestiq_size_chart`, then `['XS','S','M','L','XL']`.
4. **`view/frontend/web/css/vestiq-widget.css`**
   - Appended K-Cart v2 editorial theme harmonization rules (`#1A1918` obsidian, `#8B5E3C` antique bronze, `#FAF8F5` alabaster ivory, `#E2DBD2` warm stone).

### Inside `app/code/Kcart/StoreManager/`
5. **`Controller/Adminhtml/Catalog/SaveProduct.php`**
   - Auto-syncs `vestiq_tryon_required` whenever Admin toggles **Enable Virtual Try-On (`tryon`)** in **K-Cart → Catalog Manager**.
   - Keeps `kcart_secondary_images` completely isolated in `pub/media/kcart_secondary/`.

### Preserved from K-Cart Version 1 (Unchanged & Compatible)
- Editorial storefront theme (`app/design/frontend/Kcart/theme/`)
- `K-Cart → Catalog Manager` Admin CRUD for Products & Categories
- Ghost-mannequin upload warning guidelines
- Primary (4 views mandatory for clothing, optional for Accessories) vs Secondary (up to 10 model photos, restricted from Try-On) separation
- Native Magento `Size` dropdown on product pages, Cart, Checkout & Orders
- Editorial scroll-down PDP lookbook showcase (`kc-pdp-showcase`)
- Hidden `#kcart-product-data` JSON metadata (`"secondary_images_accessible": false`)
- `KCART15` 15% coupon, Cash On Delivery, Free Shipping over \$75

---

## 4. Security & Privacy Verification
- **Secondary Image Isolation:** `kcart_secondary_images` (`pub/media/kcart_secondary/`) is excluded from:
  - `ImageValidator::resolvePrimaryViewMediaPath()`
  - `ImageValidator::getProductViews()`
  - `ImageValidator::getEncodedProductViews()`
  - `#kcart-product-data` JSON (`"secondary_images_accessible": false`)
- **Primary Image Requirement:** Virtual Try-On requires all 4 PRIMARY (ghost-mannequin / no-face) views before marking a product `eligible: true`.

---

## 5. Starting the Optional Python AI Service (`ai-service/`)
When you want live AI inference (recommended only when enough RAM is free):
```powershell
cd D:\magento-installers\VestIq-Magento-Extension-Widget\ai-service
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
uvicorn main:app --host 127.0.0.1 --port 8443
```
*(In **Admin → Stores → Configuration → VESTIQ → AI Service**, you can configure the Base URL, API token, and timeout anytime.)*

---

## 6. Deployment Commands Used
```bash
bin/magento module:enable Vestiq_FashionAI
php -d memory_limit=2G bin/magento setup:upgrade
php -d memory_limit=2G bin/magento setup:di:compile
bin/magento cache:flush
```
