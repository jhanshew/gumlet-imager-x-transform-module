<?php

namespace modules\siteModule\transformers;

use Craft;
use craft\base\Component;
use craft\elements\Asset;
use modules\siteModule\helpers\GumletHelpers;
use modules\siteModule\models\GumletSettings;
use modules\siteModule\models\GumletTransformedImageModel;
use spacecatninja\imagerx\exceptions\ImagerException;
use spacecatninja\imagerx\services\ImagerService;
use spacecatninja\imagerx\transformers\TransformerInterface;

class GumletTransformer extends Component implements TransformerInterface
{
    /**
     * Transform key translations from ImagerX to Gumlet API.
     * Only keys that need to be renamed should be listed here.
     * Most keys (width, height, quality, mode, format, etc.) pass through unchanged.
     */
    public static array $transformKeyTranslate = [
        'bgColor' => 'fill-color',
        'ratio' => 'ar',
    ];

    public function transform(Asset|string $image, array $transforms): ?array
    {
        if (empty($image)) {
            Craft::error('Empty image provided to GumletTransformer', __METHOD__);
            return null;
        }

        $transformedImages = [];

        foreach ($transforms as $transform) {
            try {
                $transformedImages[] = $this->getTransformedImage($image, $transform);
            } catch (\Throwable $e) {
                Craft::error('Error transforming image with Gumlet: ' . $e->getMessage(), __METHOD__);
                Craft::error($e->getTraceAsString(), __METHOD__);
                throw $e;
            }
        }

        return $transformedImages;
    }

    private function getTransformedImage(Asset|string $image, array $transform): GumletTransformedImageModel
    {
        $config = ImagerService::getConfig();

        // Get profile from transform or default to 'default'
        // Note: gumletProfile is not a property on ConfigModel, so we get it from transform directly
        $profile = $transform['gumletProfile'] ?? 'default';
        
        // Get gumletConfig from Craft's config system
        // Since gumletConfig is a custom property not defined in Settings model,
        // we need to read it from the config file directly
        try {
            $configFile = Craft::$app->getConfig()->getConfigFromFile('imager-x');
            $gumletConfigArr = $configFile['gumletConfig'] ?? null;
        } catch (\Exception $e) {
            Craft::error('Error reading imager-x config file: ' . $e->getMessage(), __METHOD__);
            $gumletConfigArr = null;
        }
        
        // Fallback: try accessing from config model as dynamic property
        if ($gumletConfigArr === null) {
            try {
                if (isset($config->gumletConfig)) {
                    $gumletConfigArr = $config->gumletConfig;
                }
            } catch (\Exception $e) {
                // Property doesn't exist, continue
            }
        }

        if (!is_array($gumletConfigArr)) {
            $msg = 'gumletConfig is not set in Imager X config. Please add gumletConfig to your config/imager-x.php file.';
            Craft::error($msg, __METHOD__);
            throw new ImagerException($msg);
        }

        if (!isset($gumletConfigArr[$profile])) {
            $msg = 'Gumlet profile "' . $profile . '" does not exist in gumletConfig. Available profiles: ' . implode(', ', array_keys($gumletConfigArr));
            Craft::error($msg, __METHOD__);
            throw new ImagerException($msg);
        }

        $gumletConfig = new GumletSettings($gumletConfigArr[$profile]);

        $params = $this->createParams($transform, $image, $gumletConfig);
        
        $path = GumletHelpers::getGumletFilePath($image, $gumletConfig);
        
        if (empty($path)) {
            $msg = 'Could not determine file path for image.';
            Craft::error($msg, __METHOD__);
            throw new ImagerException($msg);
        }
        
        $url = GumletHelpers::buildGumletUrl($path, $params, $gumletConfig);
        
        if (empty($url)) {
            $msg = 'Could not build Gumlet URL.';
            Craft::error($msg, __METHOD__);
            throw new ImagerException($msg);
        }

        // Debug: Log the URL and params to verify width is included
        if (Craft::$app->getConfig()->getGeneral()->devMode) {
            Craft::info('Gumlet URL: ' . $url . ' | Params: ' . json_encode($params), __METHOD__);
        }

        return new GumletTransformedImageModel($url, $image, $params, $gumletConfig);
    }

    private function createParams(array $transform, Asset|string $image, GumletSettings $gumletConfig): array
    {
        $config = ImagerService::getConfig();

        $r = [];

        if (isset($transform['gumletParams'])) {
            $transform['transformerParams'] = array_merge($transform['transformerParams'] ?? [], $transform['gumletParams']);
            unset($transform['gumletParams']);

            Craft::$app->deprecator->log(__METHOD__, 'The `gumletParams` transform parameter has been deprecated, use `transformerParams` instead.');
        }

        if (is_array($gumletConfig->defaultParams)) {
            $transform['transformerParams'] = array_merge($gumletConfig->defaultParams, $transform['transformerParams'] ?? []);
        }

        // Normalize shorthand keys to full names (in case they come from config)
        // Gumlet API uses full param names: width, height, quality, format
        $shorthandToFull = [
            'w' => 'width',
            'h' => 'height',
            'q' => 'quality',
            'f' => 'format',
        ];
        
        if (isset($transform['transformerParams'])) {
            foreach ($shorthandToFull as $short => $full) {
                if (isset($transform['transformerParams'][$short]) && !isset($transform['transformerParams'][$full])) {
                    $transform['transformerParams'][$full] = $transform['transformerParams'][$short];
                    unset($transform['transformerParams'][$short]);
                } elseif (isset($transform['transformerParams'][$short])) {
                    // If both exist, prefer full name and remove shorthand
                    unset($transform['transformerParams'][$short]);
                }
            }
        }

        // Check if ratio is provided - if so, we'll use 'ar' and skip 'height'
        // (ImagerX may have calculated height from ratio, but Gumlet should use ar instead)
        $ratioProvided = isset($transform['ratio']) 
            || isset($transform['transformerParams']['ratio']);

        foreach (self::$transformKeyTranslate as $key => $val) {
            if (isset($transform[$key])) {
                $value = $transform[$key];
                
                // Translate ratio format from "16/9" to "16:9" for Gumlet
                // Also handle numeric ratios (e.g., 1.777) by converting to string format
                if ($key === 'ratio') {
                    if (is_numeric($value)) {
                        // Convert numeric ratio to Gumlet format (e.g., 1.777 -> "16:9" isn't possible,
                        // but we can pass it as a decimal which Gumlet accepts)
                        $value = (string)$value;
                    } elseif (is_string($value)) {
                        $value = str_replace('/', ':', $value);
                    }
                }
                
                $r[$val] = $value;
                unset($transform[$key]);
            }
        }

        // Set default quality if not provided (Gumlet uses 'quality' not 'q')
        if (!isset($transform['quality']) && !isset($r['quality'])) {
            $ext = null;

            if ($image instanceof Asset) {
                $ext = $image->getExtension();
            }

            if (is_string($image)) {
                $pathParts = pathinfo($image);
                $ext = $pathParts['extension'] ?? '';
            }

            $r['quality'] = $this->getQualityFromExtension($ext, $transform);
        }

        unset(
            $transform['jpegQuality'],
            $transform['pngCompressionLevel'],
            $transform['webpQuality']
        );

        // Check if width/height are set (could be in transform or already in $r)
        // For mode detection, treat ratio as equivalent to height (Gumlet will use ar to determine dimensions)
        $hasWidth = isset($transform['width']) || isset($r['width']);
        $hasHeight = isset($transform['height']) || isset($r['height']);
        $hasRatioOrHeight = $hasHeight || $ratioProvided || isset($r['ar']);
        
        if (!isset($transform['mode'])) {
            if ($hasWidth && $hasRatioOrHeight) {
                $r['mode'] = 'crop';
            } else {
                $r['mode'] = 'contain';
            }
        } else {
            $mode = $transform['mode'];
            switch ($mode) {
                case 'fit':
                    $r['mode'] = 'contain';
                    break;
                case 'stretch':
                    $r['mode'] = 'scale';
                    break;
                case 'croponly':
                    $r['mode'] = 'crop';
                    break;
                case 'letterbox':
                    $r['mode'] = 'fill';
                    $letterboxDef = $config->getSetting('letterbox', $transform);
                    $r['fill-color'] = $this->getLetterboxColor($letterboxDef);
                    unset($transform['letterbox']);
                    break;
                default:
                    $r['mode'] = 'crop';
                    break;
            }
        }

        if (!($hasWidth && $hasRatioOrHeight) && $r['mode'] === 'crop') {
            $r['mode'] = 'contain';
        }

        if ($r['mode'] === 'crop' && !isset($transform['crop'])) {
            $position = $config->getSetting('position', $transform);
            if ($position) {
                $positionParts = explode(' ', $position);
                if (count($positionParts) >= 2) {
                    $left = str_replace('%', '', $positionParts[0]);
                    $top = str_replace('%', '', $positionParts[1]);
                    $r['crop'] = 'focalpoint';
                    $r['fp-x'] = ((float)$left) / 100;
                    $r['fp-y'] = ((float)$top) / 100;

                    if (isset($transform['cropZoom'])) {
                        $r['fp-z'] = $transform['cropZoom'];
                    }
                }
            }
        }

        unset(
            $transform['mode'],
            $transform['cropZoom'],
            $transform['position'],
            $transform['letterbox']
        );

        if (isset($transform['transformerParams'])) {
            foreach ($transform['transformerParams'] as $key => $val) {
                // Skip height if ratio is provided - Gumlet will use 'ar' instead
                if ($key === 'height' && $ratioProvided) {
                    continue;
                }
                
                // Don't overwrite width/height if they were already set from transform
                if (!in_array($key, ['width', 'height']) || !isset($r[$key])) {
                    // Translate keys if needed (e.g., 'ratio' -> 'ar')
                    $translatedKey = self::$transformKeyTranslate[$key] ?? $key;
                    
                    // Translate ratio format from "16/9" to "16:9" for Gumlet
                    if ($key === 'ratio') {
                        if (is_numeric($val)) {
                            $val = (string)$val;
                        } elseif (is_string($val)) {
                            $val = str_replace('/', ':', $val);
                        }
                    }
                    
                    $r[$translatedKey] = $val;
                }
            }

            unset($transform['transformerParams']);
        }

        // Pass remaining transform params to Gumlet
        // Only exclude ImagerX-specific params that Gumlet doesn't understand
        foreach ($transform as $key => $val) {
            // Skip height if ratio is provided - Gumlet will use 'ar' instead
            // (ImagerX may have calculated height from ratio, but we want Gumlet to handle it)
            if ($key === 'height' && $ratioProvided) {
                continue;
            }
            
            if (!in_array($key, ['effects', 'preeffects', 'allowUpscale', 'cacheEnabled', 'cacheDuration', 'interlace', 'resizeFilter', 'smartResizeEnabled', 'removeMetadata', 'hashFilename', 'hashRemoteUrl', 'watermark', 'customEncoderOptions'])) {
                // Translate keys if needed (e.g., 'ratio' -> 'ar')
                $translatedKey = self::$transformKeyTranslate[$key] ?? $key;
                
                // Translate ratio format from "16/9" to "16:9" for Gumlet
                if ($key === 'ratio') {
                    if (is_numeric($val)) {
                        $val = (string)$val;
                    } elseif (is_string($val)) {
                        $val = str_replace('/', ':', $val);
                    }
                }
                
                $r[$translatedKey] = $val;
            }
        }

        // Handle upscale prevention (only when not using ar, since we need explicit height)
        if (!$config->getSetting('allowUpscale', $transform) && !$ratioProvided) {
            if ($r['mode'] === 'crop' && $image instanceof Asset && isset($r['width'], $r['height']) && ($r['width'] > $image->getWidth() || $r['height'] > $image->getHeight())) {
                $sourceRatio = $image->getHeight() / $image->getWidth();
                $transformRatio = (int)$r['height'] / (int)$r['width'];

                if ($sourceRatio > $transformRatio) {
                    $r['width'] = $image->getWidth();
                    $r['height'] = ceil($image->getWidth() * $transformRatio);
                } else {
                    $r['height'] = $image->getHeight();
                    $r['width'] = ceil($image->getHeight() / $transformRatio);
                }
            }
        }

        // Remove empty values
        foreach ($r as $key => $val) {
            if ($val === '') {
                unset($r[$key]);
            }
        }

        // If ratio (ar) is provided, remove height from params
        // Gumlet will calculate height from width + ar
        if ($ratioProvided && isset($r['ar'])) {
            unset($r['height']);
        }

        // Ensure width and height are preserved as integers for Gumlet API
        if (isset($r['width'])) {
            $r['width'] = (int)$r['width'];
        }
        if (isset($r['height'])) {
            $r['height'] = (int)$r['height'];
        }

        return $r;
    }

    private function getLetterboxColor($letterboxDef): string
    {
        $color = $letterboxDef['color'];
        $opacity = $letterboxDef['opacity'];

        $color = str_replace('#', '', $color);

        if (strlen($color) === 3) {
            $opacity = dechex($opacity * 15);
            return $opacity . $color;
        }

        if (strlen($color) === 6) {
            $opacity = dechex($opacity * 255);
            $val = $opacity . $color;
            if (strlen($val) === 7) {
                $val = '0' . $val;
            }
            return $val;
        }

        if (strlen($color) === 4 || strlen($color) === 8) {
            return $color;
        }

        return '0fff';
    }

    private function getQualityFromExtension(string $ext, array $transform = null): string
    {
        $config = ImagerService::getConfig();

        if ($ext == 'png') {
            $pngCompression = $config->getSetting('pngCompressionLevel', $transform);
            return max(100 - ($pngCompression * 10), 1);
        } elseif ($ext == 'webp') {
            return $config->getSetting('webpQuality', $transform);
        }

        return $config->getSetting('jpegQuality', $transform);
    }
}
