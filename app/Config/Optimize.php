<?php

namespace Config;

/**
 * Optimization Configuration.
 *
 * NOTE: This class does not extend BaseConfig for performance reasons.
 *       So you cannot replace the property values with Environment Variables.
 */
class Optimize
{
    public function __construct()
    {
        $ci = strtolower((string) (env('CI') ?: '')) === 'true';
        $env = strtolower((string) (env('ENVIRONMENT') ?: ''));
        $ciEnvironment = strtolower((string) (env('CI_ENVIRONMENT') ?: ''));

        if ($ci || $env === 'ci' || $ciEnvironment === 'ci' || $ciEnvironment === 'testing') {
            $this->cacheConfig = false;
            $this->configCacheEnabled = false;
            $this->locatorCacheEnabled = false;
            $this->optimizeAutoloader = false;
        }

        // Spark reads the same writable/cache/FileLocatorCache as the website. In a plain git
        // checkout (no deploy step runs cache:clear) a cache written before `git pull` hides new
        // commands ("Command ... not found"), which broke the nightly launch check. Spark runs
        // are rare, so look files up fresh on the command line; web requests keep the cache.
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            $this->locatorCacheEnabled = false;
        }
    }

    // public function __construct()
    // {
    //     if (ENVIRONMENT !== 'ci') {
    //         throw new \RuntimeException(
    //             'php spark optimize is CI-only. Do not run on ops or production servers.'
    //         );
    //     }
    // }
    /**
     * --------------------------------------------------------------------------
     * Config Caching
     * --------------------------------------------------------------------------
     *
     * Keep disabled unless App config values are null-safe for cache hydration,
     * especially App::$appOverridesFolder which must remain a string.
     *
     * @see https://codeigniter.com/user_guide/concepts/factories.html#config-caching
     */
    public bool $cacheConfig = false;
    public bool $configCacheEnabled = false;

    /**
     * --------------------------------------------------------------------------
     * Config Caching
     * --------------------------------------------------------------------------
     *
     * @see https://codeigniter.com/user_guide/concepts/autoloader.html#file-locator-caching
     */
    public bool $locatorCacheEnabled = true;

    /**
     * --------------------------------------------------------------------------
     * Optimize Autoloader
     * --------------------------------------------------------------------------
     *
     * @see https://codeigniter.com/user_guide/concepts/autoloader.html#file-locator-caching
     */
    public bool $optimizeAutoloader = false;

}
