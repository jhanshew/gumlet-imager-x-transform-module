<?php
use craft\helpers\App;

// return [
//     'transformer' => 'servd',
//     'fillTransforms' => true
// ];

return [
    'defaultProfile' => 'default',
    'profiles' => [
        'default' => [
            'domain' => App::env('GUMLET_DOMAIN') ?: 'kd-gumlet.gumlet.io',
            'useHttps' => true,
            'useCloudSourcePath' => true,
            'signKey' => App::env('GUMLET_SIGNING_KEY') ?: '',
            'defaultParams' => [
                'format' => 'auto',
                'quality' => 80,
            ],
        ]
    ],
];
