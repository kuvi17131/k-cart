<?php
declare(strict_types=1);

namespace Kcart\StoreManager\Block\Frontend;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class TryonData extends Template
{
    private CollectionFactory $productCollectionFactory;
    private Registry $registry;

    public function __construct(
        Context $context,
        CollectionFactory $productCollectionFactory,
        Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->productCollectionFactory = $productCollectionFactory;
        $this->registry = $registry;
    }

    public function getCurrentProduct()
    {
        return $this->registry->registry('current_product');
    }

    /**
     * PRIMARY (Try-On Safe) views ONLY: Front, Back, Left, Right (no face / ghost-mannequin).
     * NEVER includes secondary images!
     */
    public function getPrimaryTryonViews(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        $mediaUrl = $this->_storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $out = [];
        foreach (['front' => 'Front View', 'back' => 'Back View', 'left' => 'Left View', 'right' => 'Right View'] as $key => $label) {
            $val = trim((string)$p->getData('kcart_view_' . $key));
            if ($val !== '') {
                $out[$key] = ['label' => $label, 'url' => $mediaUrl . ltrim($val, '/'), 'role' => 'primary'];
            }
        }
        return $out;
    }

    /**
     * SECONDARY (Storefront Display ONLY) model photos — strictly restricted from Try-On widget.
     */
    public function getSecondaryDisplayImages(): array
    {
        $p = $this->getCurrentProduct();
        if (!$p) {
            return [];
        }
        $decoded = json_decode((string)$p->getData('kcart_secondary_images'), true);
        if (!is_array($decoded) || empty($decoded)) {
            return [];
        }
        $mediaUrl = $this->_storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $out = [];
        $idx = 1;
        foreach ($decoded as $path) {
            if (!is_string($path) || trim($path) === '') {
                continue;
            }
            $out[] = [
                'label' => 'Lookbook ' . $idx++,
                'url' => $mediaUrl . ltrim($path, '/'),
                'role' => 'secondary',
            ];
        }
        return $out;
    }

    /**
     * Showcase gallery for PDP scroll-down section (secondary lookbook + primary views, or gallery fallback).
     */
    public function getCurrentProductViews(): array
    {
        $combined = array_merge($this->getSecondaryDisplayImages(), array_values($this->getPrimaryTryonViews()));
        if (!empty($combined)) {
            return $combined;
        }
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
                    'label' => $idx === 1 ? 'Studio View' : 'Detail View ' . $idx,
                    'url' => (string)$img->getUrl(),
                    'role' => 'primary',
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
}
