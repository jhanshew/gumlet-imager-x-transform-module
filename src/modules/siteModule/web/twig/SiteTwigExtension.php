<?php

namespace modules\siteModule\web\twig;

use Craft;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;
use TailwindMerge\TailwindMerge;

/**
 * Twig extension
 */
class SiteTwigExtension extends AbstractExtension
{
    public function getFilters()
    {
        // Define custom Twig filters
        // (see https://twig.symfony.com/doc/3.x/advanced.html#filters)
        return [
            'fractionalize' => new TwigFilter('fractionalize', [$this, 'formatFraction']),
        ];
    }

    public function getFunctions()
    {
        // Define custom Twig functions
        // (see https://twig.symfony.com/doc/3.x/advanced.html#functions)
        return [
            new TwigFunction('getVideoMeta', [$this, 'getVideoMeta']),
            new TwigFunction('twMerge', function (...$args) {
                $tw = TailwindMerge::instance();
                return $tw->merge($args);
            }),
        ];
    }

    // public function getTests()
    // {
    //     // Define custom Twig tests
    //     // (see https://twig.symfony.com/doc/3.x/advanced.html#tests)
    //     return [
    //         new TwigTest('passwordy', function ($string) {
    //             $insecureChars = ['a', 'e', 'i', 'o', 's'];
    //             foreach ($insecureChars as $char) {
    //                 if (str_contains($string, $char)) {
    //                     return false;
    //                 }
    //             }
    //             return true;
    //         }),
    //     ];
    // }

    public function getVideoMeta($url) : ?array
    {
        if ($this->isYoutube($url)) {
            return [
                'id' => $this->getYoutubeId($url),
                'type' => 'youtube'
            ];
        }
        if ($this->isVimeo($url)) {
            return [
                'id' => $this->getVimeoId($url),
                'type' => 'vimeo'
            ];
        }

        return null;
    }

    public function isYoutube($url = null) : bool
    {
        if(strpos($url, 'youtube.com/') !== false) {
            return true;
        }
        if(strpos($url, 'youtu.be/') !== false) {
            return true;
        }
        return false;
    }

    public function isVimeo($url = null) : bool
    {
        return preg_match_all('/vimeo\.com/', $url);
    }

    public function getYoutubeId($url = null): string
    {
        if (preg_match("/^(?:http(?:s)?:\/\/)?(?:www\.)?(?:m\.)?(?:youtu\.be\/|youtube\.com\/(?:(?:watch)?\?(?:.*&)?v(?:i)?=|(?:embed|v|vi|user|shorts)\/))([^\?&\"'>]+)/", $url, $result)) {
            return $result[1];
        }
        return '';
    }

    public function getVimeoId($url = null): string
    {
        if(preg_match("/(https?:\/\/)?(www\.)?(player\.)?vimeo\.com\/?(showcase\/)*([0-9))([a-z]*\/)*([0-9]{6,11})[?]?.*/", $url, $output_array)) {
            return $output_array[6];
        }
        return '';
    }
}
