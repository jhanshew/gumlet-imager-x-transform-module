# Gumlet Transformer for Imager X

A custom transformer module for [Imager X](https://plugins.craftcms.com/imager-x) that enables image transformations via [Gumlet](https://www.gumlet.com/) CDN in Craft CMS.

## Requirements

- **Craft CMS** 5.0 or later
- **PHP** 8.2 or later
- **Imager X** 5.0 or later
- **Gumlet account** with a configured source

### Optional

- [Imager X Power Pack](https://github.com/spacecatninja/craft-imager-x-power-pack) - Provides additional Twig macros for responsive images

## Installation

### 1. Copy Module Files

Copy the contents of the `src/` folder to your Craft project:

```
src/
├── config/
│   ├── app.php                          → config/app.php (merge with existing)
│   └── imager-x.php                     → config/imager-x.php
└── modules/
    └── siteModule/                      → modules/siteModule/
```

If you already have a `config/app.php` file, merge the module registration:

```php
<?php

use craft\helpers\App;
use modules\siteModule\SiteModule;

return [
    'id' => App::env('CRAFT_APP_ID') ?: 'CraftCMS',
    'modules' => [
        'site-module' => SiteModule::class,
        // ... other modules
    ],
    'bootstrap' => ['site-module'],
];
```

### 2. Register the Module Namespace

Add the module namespace to your `composer.json`:

```json
{
    "autoload": {
        "psr-4": {
            "modules\\siteModule\\": "modules/siteModule/"
        }
    }
}
```

Then run:

```bash
composer dump-autoload
```

### 3. Configure Environment Variables

Add your Gumlet credentials to your `.env` file:

```env
GUMLET_DOMAIN="your-subdomain.gumlet.io"
GUMLET_SIGNING_KEY="your-signing-key"
```

The signing key is optional but recommended for production use.

## Configuration

### Imager X Configuration

The `config/imager-x.php` file configures Imager X to use the Gumlet transformer:

```php
<?php

use craft\helpers\App;

return [
    // Use the Gumlet transformer
    'transformer' => 'gumlet',
    
    // Use Gumlet for control panel thumbnails
    'useForCpThumbs' => true,
    
    // Use Gumlet for native Craft transforms
    'useForNativeTransforms' => true,
    
    // Don't cache remote files locally
    'cacheRemoteFiles' => false,
    
    // Don't fill missing transforms
    'fillTransforms' => false,
    
    // Gumlet configuration profiles
    'gumletConfig' => [
        'default' => [
            'domain' => App::env('GUMLET_DOMAIN') ?: '',
            'useHttps' => true,
            'useCloudSourcePath' => true,
            'getExternalImageDimensions' => false,
            'signKey' => App::env('GUMLET_SIGNING_KEY') ?: '',
            'defaultParams' => [
                'format' => 'auto',
                'quality' => 80,
            ],
        ],
        // Add additional profiles as needed
        // 'high-quality' => [
        //     'domain' => App::env('GUMLET_DOMAIN') ?: '',
        //     'defaultParams' => [
        //         'format' => 'auto',
        //         'quality' => 95,
        //     ],
        // ],
    ],
];
```

### Gumlet Profile Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `domain` | string | `''` | Your Gumlet subdomain (e.g., `your-subdomain.gumlet.io`) |
| `useHttps` | bool | `true` | Use HTTPS for Gumlet URLs |
| `signKey` | string | `''` | Signing key for URL authentication |
| `sourceIsWebProxy` | bool | `false` | Set to `true` if using Gumlet's Web Proxy source |
| `useCloudSourcePath` | bool | `true` | Include cloud storage subfolder in paths |
| `addPath` | string\|array | `''` | Additional path prefix (string for all volumes, array keyed by volume handle) |
| `getExternalImageDimensions` | bool | `true` | Fetch dimensions for external images |
| `defaultParams` | array | `[]` | Default Gumlet parameters applied to all transforms |

## Usage

### Basic Transform

```twig
{% set image = entry.heroImage.one() %}
{% set transformed = craft.imager.transformImage(image, { width: 800 }) %}
<img src="{{ transformed.url }}" width="{{ transformed.width }}" height="{{ transformed.height }}">
```

### Responsive Images with Srcset

```twig
{% set image = entry.heroImage.one() %}
{% set sizes = [
    { width: 1200 },
    { width: 800 },
    { width: 400 }
] %}
{% set transforms = craft.imager.transformImage(image, sizes, { 
    ratio: '16:9',
    mode: 'crop'
}) %}

<img 
    src="{{ transforms[0].url }}"
    srcset="{{ craft.imager.srcset(transforms) }}"
    sizes="100vw"
    width="{{ transforms[0].width }}"
    height="{{ transforms[0].height }}"
    alt="{{ image.alt }}">
```

### Using a Specific Profile

```twig
{% set transformed = craft.imager.transformImage(image, { 
    width: 800,
    gumletProfile: 'high-quality'
}) %}
```

## Transform Parameters

### Standard Parameters

| Parameter | Type | Description |
|-----------|------|-------------|
| `width` | int | Target width in pixels |
| `height` | int | Target height in pixels |
| `quality` | int | Image quality (1-100) |
| `format` | string | Output format (`auto`, `webp`, `avif`, `jpeg`, `png`) |
| `mode` | string | Resize mode (see below) |
| `ratio` | string | Aspect ratio (e.g., `'16:9'`, `'4:3'`) |
| `position` | string | Focal point position (e.g., `'50% 50%'`) |

### Resize Modes

| ImagerX Mode | Gumlet Mode | Description |
|--------------|-------------|-------------|
| `crop` | `crop` | Crop to exact dimensions |
| `fit` | `contain` | Fit within dimensions, preserve aspect ratio |
| `stretch` | `scale` | Scale to exact dimensions |
| `croponly` | `crop` | Crop without resizing |
| `letterbox` | `fill` | Fit with letterboxing |

### Aspect Ratio Behavior

- When `ratio` is provided (e.g., `'16:9'`), the transformer uses Gumlet's `ar` parameter
- When `height` is explicitly provided, `ratio` is ignored
- Ratio format supports both `'16:9'` and `'16/9'` syntax (automatically converted)

### Additional Gumlet Parameters

Pass any additional Gumlet parameters via `transformerParams`:

```twig
{% set transformed = craft.imager.transformImage(image, {
    width: 800,
    transformerParams: {
        blur: 10,
        brightness: 1.2,
        contrast: 1.1
    }
}) %}
```

## Gumlet Source Setup

### S3/Cloud Storage Source

1. In Gumlet dashboard, create a new source
2. Select your cloud storage provider (S3, Google Cloud, etc.)
3. Configure the bucket and credentials
4. Note your Gumlet subdomain

Set `useCloudSourcePath: true` in your config to include the storage subfolder in image paths.

### Web Proxy Source

1. In Gumlet dashboard, create a Web Proxy source
2. Set your website URL as the origin
3. Note your Gumlet subdomain

Set `sourceIsWebProxy: true` in your config:

```php
'gumletConfig' => [
    'default' => [
        'domain' => App::env('GUMLET_DOMAIN'),
        'sourceIsWebProxy' => true,
        // ...
    ],
],
```

## URL Signing

For production environments, enable URL signing to prevent unauthorized transformations:

1. Generate a signing key in your Gumlet dashboard
2. Add it to your `.env` file:
   ```env
   GUMLET_SIGNING_KEY="your-32-character-signing-key"
   ```
3. The transformer automatically signs all URLs when a key is configured

## Troubleshooting

### Images Not Loading

1. Verify your Gumlet domain is correct
2. Check that your Gumlet source can access your images
3. Enable Craft's dev mode to see debug logs:
   ```php
   Craft::info('Gumlet URL: ' . $url, __METHOD__);
   ```

### Wrong Image Paths

If images aren't found, check the `useCloudSourcePath` and `addPath` settings:

```php
'gumletConfig' => [
    'default' => [
        // Include S3 subfolder in path
        'useCloudSourcePath' => true,
        
        // Or add a custom path prefix
        'addPath' => 'assets',
        
        // Or per-volume paths
        'addPath' => [
            'images' => 'uploads/images',
            'documents' => 'uploads/docs',
        ],
    ],
],
```

### Signature Errors

If you see signature errors:

1. Ensure the signing key matches exactly between Gumlet and your `.env`
2. Check for any URL encoding issues
3. Verify the signing key hasn't been rotated

## License

This module is provided as-is for use in Craft CMS projects.

## Credits

- Built for use with [Imager X](https://plugins.craftcms.com/imager-x) by SpaceCatNinja
- Transforms images via [Gumlet](https://www.gumlet.com/) CDN
