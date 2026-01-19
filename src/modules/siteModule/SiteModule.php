<?php

namespace modules\siteModule;

use Craft;
use modules\siteModule\transformers\GumletTransformer;
use modules\siteModule\web\twig\SiteTwigExtension;
use spacecatninja\imagerx\ImagerX;
use spacecatninja\imagerx\events\RegisterTransformersEvent;
use yii\base\Event;
use yii\base\Module as BaseModule;

// use modules\siteModule\behaviors\Event as EventBehavior;
// use yii\base\Event;
// use craft\elements\Entry;
// use craft\events\DefineBehaviorsEvent;

/**
 * SiteModule module
 *
 * @method static SiteModule getInstance()
 */
class SiteModule extends BaseModule
{
    public function init(): void
    {
        Craft::setAlias('@modules/siteModule', __DIR__);

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->request->isConsoleRequest) {
            $this->controllerNamespace = 'modules\\siteModule\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\siteModule\\controllers';
        }

        parent::init();

        // Defer most setup tasks until Craft is fully initialized
        Craft::$app->onInit(function () {
            $this->attachEventHandlers();
            // ...
        });

        Craft::$app->view->registerTwigExtension(new SiteTwigExtension());
    }

    private function attachEventHandlers(): void
    {
        Event::on(
            ImagerX::class,
            ImagerX::EVENT_REGISTER_TRANSFORMERS,
            function (RegisterTransformersEvent $event) {
                $event->transformers['gumlet'] = GumletTransformer::class;
            }
        );
    }
}
