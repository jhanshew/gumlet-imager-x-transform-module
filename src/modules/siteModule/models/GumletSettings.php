<?php

namespace modules\siteModule\models;

use craft\base\Model;

class GumletSettings extends Model
{
    public string $domain = '';

    public bool $useHttps = true;

    public string $signKey = '';

    public bool $sourceIsWebProxy = false;

    public bool $useCloudSourcePath = true;

    public string|array $addPath = '';

    public bool $getExternalImageDimensions = true;

    public array $defaultParams = [];

    public bool $excludeFromPurge = false;

    public function __construct($config = [])
    {
        parent::__construct($config);

        if (!empty($config)) {
            \Yii::configure($this, $config);
        }
    }
}
