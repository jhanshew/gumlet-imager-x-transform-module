<?php

namespace modules\siteModule\helpers;

use craft\elements\Asset;
use craft\helpers\App;
use modules\siteModule\models\GumletSettings;

class GumletHelpers
{
    public static function getGumletFilePath(Asset|string $image, GumletSettings $config): string
    {
        if (is_string($image)) {
            if ($config->sourceIsWebProxy) {
                return $image;
            }
            $parsed = parse_url($image);
            if (isset($parsed['path'])) {
                return $parsed['path'];
            }
            return '/' . ltrim($image, '/');
        }

        if ($image instanceof Asset) {
            if ($config->sourceIsWebProxy) {
                $url = $image->getUrl();
                if ($url) {
                    return $url;
                }
                \Craft::error('Asset URL is empty for web proxy source', __METHOD__);
                return '';
            }

            try {
                $volume = $image->getVolume();
                $fs = $image->getVolume()->getFs();
            } catch (\yii\base\InvalidConfigException $e) {
                \Craft::error($e->getMessage(), __METHOD__);
                return '';
            }

            if ($config->useCloudSourcePath && property_exists($fs, 'subfolder') && $fs::class !== \craft\fs\Local::class) {
                $path = implode('/', array_filter([
                    App::parseEnv($fs->subfolder ?? ''),
                    App::parseEnv($volume->getSubpath()),
                    $image->getPath()
                ]));
            } else {
                $path = $image->getPath();
            }

            if (empty($path)) {
                \Craft::error('Empty path for asset: ' . ($image->id ?? 'unknown'), __METHOD__);
                return '';
            }

            if (!empty($config->addPath)) {
                if (is_string($config->addPath) && $config->addPath !== '') {
                    $path = implode('/', [$config->addPath, $path]);
                } elseif (is_array($config->addPath)) {
                    if (isset($config->addPath[$volume->handle])) {
                        $path = implode('/', [$config->addPath[$volume->handle], $path]);
                    }
                }
            }

            $path = \craft\helpers\FileHelper::normalizePath($path);
            $path = str_replace('\\', '/', $path);

            return '/' . ltrim($path, '/');
        }

        return '';
    }

    public static function buildGumletUrl(string $path, array $params, GumletSettings $config): string
    {
        if (empty($path)) {
            \Craft::error('Empty path provided to buildGumletUrl', __METHOD__);
            return '';
        }

        if ($config->sourceIsWebProxy && (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))) {
            $url = $path;
        } else {
            $scheme = $config->useHttps ? 'https' : 'http';
            $domain = $config->domain;
            
            if (empty($domain)) {
                \Craft::error('Empty Gumlet domain in config', __METHOD__);
                return '';
            }
            
            $url = $scheme . '://' . $domain . $path;
        }

        if (!empty($params)) {
            $queryString = http_build_query($params);
            if ($queryString) {
                $separator = strpos($url, '?') !== false ? '&' : '?';
                $url .= $separator . $queryString;
            }
        }

        if ($config->signKey) {
            $url = self::signUrl($url, $config->signKey);
        }

        return $url;
    }

    private static function signUrl(string $url, string $signKey): string
    {
        $parsed = parse_url($url);
        $path = $parsed['path'] ?? '';
        $query = $parsed['query'] ?? '';

        $signature = hash_hmac('sha256', $path . '?' . $query, $signKey);

        $separator = strpos($url, '?') !== false ? '&' : '?';
        return $url . $separator . 's=' . $signature;
    }
}
