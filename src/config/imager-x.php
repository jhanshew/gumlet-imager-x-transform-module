<?php
use craft\helpers\App;

// return [
//     'transformer' => 'servd',
//     'fillTransforms' => true
// ];

return [
    'transformer' => 'gumlet',
    'useForCpThumbs' => true,
    'useForNativeTransforms' => true,
    'cacheRemoteFiles' => false,
    'fillTransforms' => false,
    'gumletConfig' => [
        'default' => [
            'domain' => App::env('GUMLET_DOMAIN') ?: 'kd-gumlet.gumlet.io',
            'useHttps' => true,
            'useCloudSourcePath' => true,
            'getExternalImageDimensions' => false,
            'signKey' => App::env('GUMLET_SIGNING_KEY') ?: '',
            'defaultParams' => [
                'format' => 'auto',
                'quality' => 80,
            ],
        ]
    ],
];