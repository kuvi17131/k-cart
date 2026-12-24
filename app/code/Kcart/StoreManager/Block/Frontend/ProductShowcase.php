<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Block\Frontend;

use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class ProductShowcase extends Template
{
    private Registry $registry;

    public function __construct(
        Context $context,
        Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->registry = $registry;
    }

    public function getCurrentProduct()
    {
        return $this->registry->registry('current_product');
    }

    public function getCurrentProductViews(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        $gallery = $p->getMediaGalleryImages();
        $out = [];
        if ($gallery && $gallery->getSize() > 0) {
            $idx = 1;
            foreach ($gallery as $img) {
                $out[] = [
                    'label' => $idx === 1 ? 'Product View' : 'Detail View ' . $idx,
                    'url' => (string)$img->getUrl(),
                ];
                $idx++;
            }
        }
        return $out;
    }

    public function getCurrentProductSizes(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', (string)$p->getData('kcart_sizes')))));
    }

    public function getCurrentProductColors(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', (string)$p->getData('kcart_colors')))));
    }

    public function getCurrentProductGarmentType(): string
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return '';
        }
        $text = $p->getAttributeText('kcart_garment_type');
        return is_array($text) ? implode(', ', $text) : (string)$text;
    }

    public function getColorImageUrls(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        $raw = json_decode((string)$p->getData('kcart_color_images'), true);
        if (!is_array($raw) || empty($raw)) {
            return [];
        }
        $mediaBase = $this->_storeManager->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA) . 'catalog/product';
        $out = [];
        foreach ($raw as $color => $file) {
            if (is_string($color) && is_string($file) && $file !== '') {
                $out[strtolower(trim($color))] = [
                    'file' => $file,
                    'url'  => $mediaBase . $file,
                ];
            }
        }
        return $out;
    }
}
