<?php

namespace modules\siteModule\models;

use craft\elements\Asset;
use modules\siteModule\helpers\GumletHelpers;
use spacecatninja\imagerx\exceptions\ImagerException;
use spacecatninja\imagerx\helpers\ImagerHelpers;
use spacecatninja\imagerx\models\BaseTransformedImageModel;
use spacecatninja\imagerx\models\LocalSourceImageModel;
use spacecatninja\imagerx\models\TransformedImageInterface;

class GumletTransformedImageModel extends BaseTransformedImageModel implements TransformedImageInterface
{
    private string $gumletPath;

    public function __construct(
        string $imageUrl = null,
        Asset|string $source = null,
        private ?array $params = null,
        private ?GumletSettings $profileConfig = null
    ) {
        $this->source = $source;
        $this->gumletPath = GumletHelpers::getGumletFilePath($source, $profileConfig);

        $this->path = '';
        $this->extension = '';
        $this->mimeType = '';
        $this->size = 0;

        if ($imageUrl !== null) {
            $this->url = $imageUrl;
        }

        $this->width = 0;
        $this->height = 0;

        if ($params !== null && is_array($params)) {
            // Gumlet uses 'width' and 'height' parameters (also check 'w'/'h' for backwards compatibility)
            $width = $params['width'] ?? $params['w'] ?? null;
            $height = $params['height'] ?? $params['h'] ?? null;
            
            if ($width !== null && $height !== null) {
                $this->width = (int)$width;
                $this->height = (int)$height;
            } elseif ($width !== null || $height !== null) {
                if ($source !== null) {
                    [$sourceWidth, $sourceHeight] = $this->getSourceImageDimensions($source);

                    if ((int)$sourceWidth === 0 || (int)$sourceHeight === 0) {
                        if ($width !== null) {
                            $this->width = (int)$width;
                        }

                        if ($height !== null) {
                            $this->height = (int)$height;
                        }
                    } else {
                        // Use w/h for calculation, fallback to width/height
                        $calcParams = ['width' => $width, 'height' => $height, 'mode' => $params['mode'] ?? 'contain'];
                        [$w, $h] = $this->calculateTargetSize($calcParams, $sourceWidth, $sourceHeight);

                        $this->width = $w;
                        $this->height = $h;
                    }
                }
            } else {
                [$sourceWidth, $sourceHeight] = $this->getSourceImageDimensions($source);

                $this->width = $sourceWidth;
                $this->height = $sourceHeight;
            }
        } else {
            [$sourceWidth, $sourceHeight] = $this->getSourceImageDimensions($source);

            $this->width = $sourceWidth;
            $this->height = $sourceHeight;
        }
    }

    protected function getSourceImageDimensions($source): array
    {
        if ($source instanceof Asset) {
            return [$source->getWidth(), $source->getHeight()];
        }

        // For remote transformers like Gumlet, we don't download external images
        // Return 0,0 to avoid memory issues - dimensions will be calculated from params
        return [0, 0];
    }

    protected function calculateTargetSize($params, $sourceWidth, $sourceHeight): array
    {
        $mode = $params['mode'] ?? 'contain';
        
        if ($sourceWidth === 0 || $sourceHeight === 0) {
            return [(int)($params['width'] ?? 0), (int)($params['height'] ?? 0)];
        }
        
        $ratio = $sourceWidth / $sourceHeight;

        $w = isset($params['width']) ? (int)$params['width'] : null;
        $h = isset($params['height']) ? (int)$params['height'] : null;

        switch ($mode) {
            case 'contain':
            case 'clip':
                if ($w !== null && $h === null) {
                    return [$w, (int)round($w / $ratio)];
                }
                if ($h !== null && $w === null) {
                    return [(int)round($h * $ratio), $h];
                }
                if ($w !== null && $h !== null) {
                    return [$w, $h];
                }
                break;
            case 'crop':
            case 'scale':
                if ($w !== null && $h === null) {
                    return [$w, (int)round($w / $ratio)];
                }
                if ($h !== null && $w === null) {
                    return [(int)round($h * $ratio), $h];
                }
                if ($w !== null && $h !== null) {
                    return [$w, $h];
                }
                break;
        }

        return [$w ?? $sourceWidth, $h ?? $sourceHeight];
    }

    public function getSize(string $unit = 'b', int $precision = 2): float|int
    {
        return $this->size;
    }

    public function getIsNew(): bool
    {
        return false;
    }
}
