<?php

class erLhcoreClassDesign
{

    private static $disabledTheme = array();
    private static $buildMode = false;

    public static function setBuildMode($buildMode) {
        self::$buildMode = $buildMode;
    } 
    
    public static function appendDisabledTheme($themeDisable)
    {
        self::$disabledTheme[] = $themeDisable;
    }

    public static function designJSStatic($path) {

        $configInstance = erConfigClassLhConfig::getInstance();

        $version = (int)$configInstance->getSetting('site', 'static_version', false);

        return self::design($path) . '?' . filemtime(self::design($path,true)) . '_' . $version;
    }

    /**
     * Script of a Svelte component, only views which use the component should include it.
     *
     * @param string $name entry of design/defaulttheme/js/svelte/rollup.config.js
     */
    public static function svelteComponent($name) {
        return '<script type="module" src="' . self::designJSStatic('js/svelte/public/build/' . $name . '.js') . '"></script>';
    }

    public static function design($path, $siteDir = false)
    {
        $configInstance = erConfigClassLhConfig::getInstance();

        $debugOutput = $configInstance->getSetting('site', 'debug_output');

        if ($debugOutput == true) {
            $logString = '';
            $debug = ezcDebug::getInstance();
        }

        $instance = erLhcoreClassSystem::instance();

        // Check extensions directories
        $extensions = $configInstance->getOverrideValue('site', 'extensions');
        foreach ($extensions as $ext) {
            $tplDir = $instance->SiteDir . 'extension/' . $ext . '/design/' . $ext . 'theme/' . $path;
            if (file_exists($tplDir)) {
                if ($debugOutput == true) {
                    $logString .= "Found IN - " . $tplDir . "<br/>";
                    $debug->log($logString, 0, array(
                        "source" => "erLhcoreClassDesign",
                        "category" => "designtpl - $path"
                    ));
                }
                if ($siteDir === false) {
                    return $instance->wwwDir() . '/extension/' . $ext . '/design/' . $ext . 'theme/' . $path;
                } else {
                    return $tplDir;
                }
            } else {
                if ($debugOutput == true)
                    $logString .= "Not found IN - " . $tplDir . "<br/>";
            }
        }

        foreach ($instance->ThemeSite as $designDirectory) {
            if (! in_array($designDirectory, self::$disabledTheme)) {

                $fileDir = $instance->SiteDir . 'design/' . $designDirectory . '/' . $path;

                if (file_exists($fileDir)) {

                    if ($debugOutput == true) {
                        $logString .= "Found IN - " . $fileDir . "<br/>";
                        $debug->log($logString, 0, array(
                            "source" => "erLhcoreClassDesign",
                            "category" => "design - $path"
                        ));
                    }
                    if ($siteDir === false) {
                        return $instance->wwwDir() . '/design/' . $designDirectory . '/' . $path;
                    } else {
                        return $fileDir;
                    }
                } else {
                    if ($debugOutput == true)
                        $logString .= "Not found IN - " . $fileDir . "<br/>";
                }
            }
        }

        if ($debugOutput == true)
            $debug->log($logString, 0, array(
                "source" => "shop",
                "erLhcoreClassDesign" => "design - $path"
            ));
    }

    public static function designtpldynamic($path) {
        return self::designtpl($path);
    }

    public static function designtpl($path)
    {
        $configInstance = erConfigClassLhConfig::getInstance();

        $debugOutput = $configInstance->getSetting('site', 'debug_output');

        if ($debugOutput == true) {
            $logString = '';
            $debug = ezcDebug::getInstance();
        }

        $instance = erLhcoreClassSystem::instance();

        $isMultiInclude = strpos($path, '_multiinclude') !== false;
        $multiTemplates = array();

        // Check extensions directories
        $extensions = $configInstance->getOverrideValue('site', 'extensions');
        foreach ($extensions as $ext) {
            $tplDir = $instance->SiteDir . 'extension/' . $ext . '/design/' . $ext . 'theme/tpl/' . $path;
            if (file_exists($tplDir)) {
                if ($debugOutput == true) {
                    $logString .= "Found IN - " . $tplDir . "<br/>";
                }

                if ($isMultiInclude === false) {
                    if ($debugOutput == true) {
                        $debug->log($logString, 0, array(
                            "source" => "erLhcoreClassDesign",
                            "category" => "designtpl - $path"
                        ));
                    }
                    return $tplDir;
                } else {
                    $multiTemplates[] = $tplDir;
                }
            } else {
                if ($debugOutput == true)
                    $logString .= "Not found IN - " . $tplDir . "<br/>";
            }
        }

        // Check default themes
        foreach ($instance->ThemeSite as $designDirectory) {
            if (! in_array($designDirectory, self::$disabledTheme)) {
                $tplDir = $instance->SiteDir . 'design/' . $designDirectory . '/tpl/' . $path;

                if (file_exists($tplDir)) {

                    if ($debugOutput == true) {
                        $logString .= "Found IN - " . $tplDir . "<br/>";
                    }

                    if ($isMultiInclude === false) {
                        if ($debugOutput == true) {
                            $debug->log($logString, 0, array(
                                "source" => "erLhcoreClassDesign",
                                "category" => "designtpl - $path"
                            ));
                        }
                        return $tplDir;
                    } else {
                        $multiTemplates[] = $tplDir;
                    }
                } else {
                    if ($debugOutput == true)
                        $logString .= "Not found IN - " . $tplDir . "<br/>";
                }
            }
        }

        if ($isMultiInclude === true && ! empty($multiTemplates)) {

            // Only one template was found, return it instantly
            if (count($multiTemplates) == 1) {
                if ($debugOutput == true)
                    $debug->log($logString, 0, array(
                        "source" => "shop",
                        "erLhcoreClassDesign" => "designtpl - $path"
                    ));
                return array_shift($multiTemplates);
            }

            $multiTemplates = array_reverse($multiTemplates);
            $contentFile = '';
            foreach ($multiTemplates as $template) {
                $contentFile .= php_strip_whitespace($template);
            }

            // Atomic template compilation to avoid concurent request compiling and writing to the same file
            $fileName = 'cache/compiledtemplates/' . md5(time() . rand(0, 1000) . microtime() . $path . $instance->WWWDirLang . $instance->Language) . '.php';
            file_put_contents($fileName, $contentFile);

            $file = 'cache/compiledtemplates/' . md5('multi_' . $path . $instance->WWWDirLang . $instance->Language) . '.php';
            rename($fileName, $file);

            if ($debugOutput == true) {
                $logString .= "COMPILED MULTITEMPLATE - " . $file . "<br/>";
                $debug->log($logString, 0, array(
                    "source" => "shop",
                    "erLhcoreClassDesign" => "designtpl - $path"
                ));
            }

            return $file;
        }

        if ($debugOutput == true)
            $debug->log($logString, 0, array(
                "source" => "shop",
                "erLhcoreClassDesign" => "designtpl - $path"
            ));

        return 'design/defaulttheme/tpl/lhkernel/missing_template.tpl.php';
    }

    public static function imagePath($path, $useCDN = false, $id = 0)
    {
        $instance = erLhcoreClassSystem::instance();
        if ($useCDN == false) {
            return erConfigClassLhConfig::getInstance()->getSetting('cdn', 'full_img_cdn') . $instance->wwwDir() . '/albums/' . $path;
        } else {
            $cfg = erConfigClassLhConfig::getInstance();
            $cdnServers = $cfg->getSetting('cdn', 'images');
            return $cdnServers[$id % count($cdnServers)] . $instance->wwwDir() . '/albums/' . $path;
        }
    }

    public static function baseurlRerun($link = '')
    {
        $instance = erLhcoreClassSystem::instance();
        $link = ltrim($link, '/');
        return $instance->WWWDirLang . '/' . $link;
    }

    public static function baseurl($link = '')
    {
        $instance = erLhcoreClassSystem::instance();
        $link = ltrim($link, '/');
        return $instance->WWWDir . $instance->IndexFile . $instance->WWWDirLang . '/' . $link;
    }

    public static function baseurldirect($link = '')
    {
        $instance = erLhcoreClassSystem::instance();
        return $instance->WWWDir . $instance->IndexFile . '/' . ltrim($link, '/');
    }

    public static function baseurlsite()
    {
        $instance = erLhcoreClassSystem::instance();
        return $instance->WWWDir . $instance->IndexFile;
    }

    public static function designCSS($files)
    {
        $configInstance = erConfigClassLhConfig::getInstance();

        $debugOutput = $configInstance->getSetting('site', 'debug_output');
        $items = explode(';', $files);

        if ($debugOutput == true) {
            $logString = '';
            $debug = ezcDebug::getInstance();
        }

        $extensions = $configInstance->getOverrideValue('site', 'extensions');
        $instance = erLhcoreClassSystem::instance();

        $fileNameStaticName = md5($files . implode('_',$extensions) . '_' . implode('_',$instance->ThemeSite));
        $filenameStaticPath = $instance->SiteDir . '/design/defaulttheme/css/css_static/' . $fileNameStaticName . '.css';

        $version = (int)$configInstance->getSetting('site', 'static_version', false);
        
        if (self::$buildMode == false && $debugOutput == false && file_exists($filenameStaticPath)) {
            return $instance->wwwDir() . '/design/defaulttheme/css/css_static/' . $fileNameStaticName . '.css?' . filemtime($filenameStaticPath) . '_' . $version;
        }
        
        $filesToCompress = '';
        foreach ($items as $path) {
            $fileFound = false;

            /**
             * Check extension folders first
             */
            foreach ($extensions as $ext) {
                $fileDir = $instance->SiteDir . '/extension/' . $ext . '/design/' . $ext . 'theme/' . $path;
                if (file_exists($fileDir)) {

                    $fileContent = file_get_contents($fileDir);

                    if (preg_match_all("/url\(\s*[\'|\"]?([A-Za-z0-9_@\-\/\.\\%?&#]+)[\'|\"]?\s*\)/ix", $fileContent, $urlMatches)) {
                        $urlMatches = array_unique($urlMatches[1]);
                        foreach ($urlMatches as $match) {
                            $match = str_replace('\\', '/', $match);
                            // Replace path if it is realtive
                            if ($match[0] !== '/' and strpos($match, 'http:') === false) {
                                $appendMatch = '';
                                $matchOriginal = $match;

                                if (strpos($match, '?') !== false) {
                                    $matchParts = explode('?', $match);
                                    $match = $matchParts[0];
                                    $appendMatch = '?' . $matchParts[1];
                                }

                                $newMatchPath = self::design(str_replace('../', '', $match)) . $appendMatch;
                                $fileContent = str_replace($matchOriginal, $newMatchPath, $fileContent);
                            }
                        }
                    }

                    $filesToCompress .= $fileContent;
                    $fileFound = true;

                    if ($debugOutput == true) {
                        $logString .= "<b>Found IN - " . $fileDir . "</b><br/>";
                    }

                    break;
                } else {
                    if ($debugOutput == true)
                        $logString .= "Not found IN - " . $fileDir . "<br/>";
                }
            }

            /**
             * If not found in any extension use standard search
             */
            if ($fileFound == false) {
                // Check themes directories
                foreach ($instance->ThemeSite as $designDirectory) {
                    if (! in_array($designDirectory, self::$disabledTheme)) {

                        $fileDir = $instance->SiteDir . 'design/' . $designDirectory . '/' . $path;

                        if (file_exists($fileDir)) {

                            $fileContent = file_get_contents($fileDir);

                            if (preg_match_all("/url\(\s*[\'|\"]?([A-Za-z0-9_\-\/\.\\%?&#]+)[\'|\"]?\s*\)/ix", $fileContent, $urlMatches)) {
                                $urlMatches = array_unique($urlMatches[1]);

                                foreach ($urlMatches as $match) {
                                    $match = str_replace('\\', '/', $match);
                                    // Replace path if it is realtive
                                    if ($match[0] !== '/' and strpos($match, 'http:') === false) {
                                        $appendMatch = '';
                                        $matchOriginal = $match;

                                        if (strpos($match, '?') !== false) {
                                            $matchParts = explode('?', $match);
                                            $match = $matchParts[0];
                                            $appendMatch = '?' . $matchParts[1];
                                        }

                                        $newMatchPath = self::design(str_replace('../', '', $match)) . $appendMatch;
                                        $fileContent = str_replace($matchOriginal, $newMatchPath, $fileContent);
                                    }
                                }
                            }

                            $filesToCompress .= $fileContent;
                            $fileFound = true;

                            if ($debugOutput == true) {
                                $logString .= "<b>Found IN - " . $fileDir . "</b><br/>";
                            }

                            break;
                        } else {
                            if ($debugOutput == true)
                                $logString .= "Not found IN - " . $fileDir . "<br/>";
                        }
                    }
                }
            }
        }

        $sys = erLhcoreClassSystem::instance()->SiteDir;
        $filesToCompress = self::optimizeCSS($filesToCompress, 3);
        $fileName = md5($filesToCompress . $instance->WWWDirLang . $instance->Language);
        $file = $sys . 'cache/compiledtemplates/' . $fileName . '.css';

        if (! file_exists($file) && self::$buildMode == false) {
            file_put_contents($file, $filesToCompress);
        }

        if ($debugOutput == true)
            $debug->log($logString, 0, array(
                "source" => "shop",
                "erLhcoreClassDesign" => "designCSS - $path"
            ));

        if (self::$buildMode == true) {
            file_put_contents($filenameStaticPath, str_replace(['\'/design/','\'/extension/','url(/extension/','url(/design/'],['\'../../../../design/','\'../../../../extension/','../../../../extension/','url(../../../../design/'],$filesToCompress));
        }
        
        return $instance->wwwDir() . '/cache/compiledtemplates/' . $fileName . '.css';
    }

    public static function mb_wordwrap($str, $width = 75, $break = "\n", $cut = false)
    {
        $lines = explode($break, $str);
        foreach ($lines as &$line) {
            $line = rtrim($line);
            if (mb_strlen($line) <= $width)
                continue;
            $words = explode(' ', $line);
            $line = '';
            $actual = '';
            foreach ($words as $word) {
                if (mb_strlen($actual . $word) <= $width)
                    $actual .= $word . ' ';
                else {
                    if ($actual != '')
                        $line .= rtrim($actual) . $break;
                    $actual = $word;
                    if ($cut) {
                        while (mb_strlen($actual) > $width) {
                            $line .= mb_substr($actual, 0, $width) . $break;
                            $actual = mb_substr($actual, $width);
                        }
                    }
                    $actual .= ' ';
                }
            }
            $line .= trim($actual);
        }
        return implode($break, $lines);
    }

    public static function shrt($string = '', $max = 10, $append = '...', $wordrap = 30, $encQuates = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $fromBothSides = false)
    {
        $string = str_replace('&nbsp;', ' ', $string);
        $string = str_replace(array(
            '[b]',
            '[/b]',
            '[b]',
            '[/b]',
            '[ul]',
            '[/ul]',
            '[li]',
            '[/li]',
            '[i]',
            '[/i]'
        ), '', strip_tags($string));

        $string = self::mb_wordwrap($string, $wordrap, "\n", true);

        if (mb_strlen($string) <= $max) {
            return htmlspecialchars($string, $encQuates);
        }

        if ($fromBothSides === true) {
            $appendLength = mb_strlen($append);

            // Short text: keep only a 5 character preview to avoid exposing most of it
            $totalLength = mb_strlen($string) <= $max + $appendLength ? 5 : $max;

            $contentLength = max(0, $totalLength - $appendLength);
            $leftLength = (int)ceil($contentLength / 2);
            $rightLength = $contentLength - $leftLength;

            $startPart = $leftLength > 0 ? mb_substr($string, 0, $leftLength) : '';
            $endPart = $rightLength > 0 ? mb_substr($string, -$rightLength) : '';

            return htmlspecialchars($startPart . $append . $endPart, $encQuates);
        }

        $cutted = mb_strcut($string, 0, $max, 'UTF-8') . $append;

        return htmlspecialchars($cutted, $encQuates);
    }

    public static function designJS($files, $filesHash = '')
    {
        $configInstance = erConfigClassLhConfig::getInstance();

        $debugOutput = $configInstance->getSetting('site', 'debug_output');
        $items = explode(';', $files);

        if ($debugOutput == true) {
            $logString = '';
            $debug = ezcDebug::getInstance();
        }

        $filesToCompress = '';
        $instance = erLhcoreClassSystem::instance();
        $extensions = $configInstance->getOverrideValue('site', 'extensions');

        if (empty($filesHash)) {
            $filesHash = $files;
        }

        $version = (int)$configInstance->getSetting('site', 'static_version', false);

        $fileNameStaticName = md5($filesHash . implode('_',$extensions) . '_' . implode('_',$instance->ThemeSite));
        $filenameStaticPath = $instance->SiteDir . '/design/defaulttheme/js/js_static/' . $fileNameStaticName . '.js';

        if (self::$buildMode == false && $debugOutput == false && file_exists($filenameStaticPath)) {
            return $instance->wwwDir() . '/design/defaulttheme/js/js_static/' . $fileNameStaticName . '.js?' . filemtime($filenameStaticPath) . '_' . $version;
        }

        foreach ($items as $path) {
            $fileFound = false;

            /**
             * Check extension folders first
             */
            foreach ($extensions as $ext) {
                $fileDir = $instance->SiteDir . '/extension/' . $ext . '/design/' . $ext . 'theme/' . $path;
                if (file_exists($fileDir)) {

                    $fileContent = file_get_contents($fileDir);

                    // normalize line feeds
                    $script = str_replace(array(
                        "\r\n",
                        "\r"
                    ), "\n", $fileContent);

                    // remove multiline comments
                    $script = preg_replace('!(?:\n|\s|^)/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $script);
                    $script = preg_replace('!(?:;)/\*[^*]*\*+([^/][^*]*\*+)*/!', ';', $script);

                    // remove whitespace from start & end of line + singelline comment + multiple linefeeds
                    $script = preg_replace(array(
                        '/\n\s+/',
                        '/\s+\n/',
                        '#\n\s*//.*#',
                        '/\n+/'
                    ), "\n", $script);

                    $filesToCompress .= $script . "\n";

                    $fileFound = true;

                    if ($debugOutput == true) {
                        $logString .= "<b>Found IN - " . $fileDir . "</b><br/>";
                    }

                    break;
                } else {
                    if ($debugOutput == true)
                        $logString .= "Not found IN - " . $fileDir . "<br/>";
                }
            }

            if ($fileFound == false) {
                foreach ($instance->ThemeSite as $designDirectory) {
                    if (! in_array($designDirectory, self::$disabledTheme)) {
                        $fileDir = $instance->SiteDir . 'design/' . $designDirectory . '/' . $path;

                        if (file_exists($fileDir)) {

                            $fileContent = file_get_contents($fileDir);

                            // normalize line feeds
                            $script = str_replace(array(
                                "\r\n",
                                "\r"
                            ), "\n", $fileContent);

                            // remove multiline comments
                            $script = preg_replace('!(?:\n|\s|^)/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $script);
                            $script = preg_replace('!(?:;)/\*[^*]*\*+([^/][^*]*\*+)*/!', ';', $script);

                            // remove whitespace from start & end of line + singelline comment + multiple linefeeds
                            $script = preg_replace(array(
                                '/\n\s+/',
                                '/\s+\n/',
                                '#\n\s*//.*#',
                                '/\n+/'
                            ), "\n", $script);

                            $filesToCompress .= $script . "\n";

                            $fileFound = true;

                            if ($debugOutput == true) {
                                $logString .= "<b>Found IN - " . $fileDir . "</b><br/>";
                            }

                            break;
                        } else {
                            if ($debugOutput == true)
                                $logString .= "Not found IN - " . $fileDir . "<br/>";
                        }
                    }
                }
            }
        }

        $sys = erLhcoreClassSystem::instance()->SiteDir;
        $fileName = md5($filesToCompress . $instance->WWWDirLang . $instance->Language);
        $file = $sys . 'cache/compiledtemplates/' . $fileName . '.js';

        if (! file_exists($file) && self::$buildMode == false) {
            file_put_contents($file, $filesToCompress);
        }

        if ($debugOutput == true)
            $debug->log($logString, 0, array(
                "source" => "shop",
                "erLhcoreClassDesign" => "designJS - $path"
            ));

        if (self::$buildMode == true) {
            file_put_contents($filenameStaticPath, $filesToCompress);
        }

        return $instance->wwwDir() . '/cache/compiledtemplates/' . $fileName . '.js';
    }

    /**
     * 'compress' css code by removing whitespace
     *
     * @param string $css
     *            Concated Css string
     * @param int $packLevel
     *            Level of packing, values: 2-3
     * @return string
     */
    static function optimizeCSS($css, $packLevel)
    {
        // normalize line feeds
        $css = str_replace(array(
            "\r\n",
            "\r"
        ), "\n", $css);

        // remove multiline comments
        $css = preg_replace('!(?:\n|\s|^)/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);
        $css = preg_replace('!(?:;)/\*[^*]*\*+([^/][^*]*\*+)*/!', ';', $css);

        // remove whitespace from start and end of line + multiple linefeeds
        $css = preg_replace(array(
            '/\n\s+/',
            '/\s+\n/',
            '/\n+/'
        ), "\n", $css);

        if ($packLevel > 2) {
            // remove space around ':' and ','
            $css = preg_replace(array(
                '/:\s+/',
                '/\s+:/'
            ), ':', $css);
            $css = preg_replace(array(
                '/,\s+/',
                '/\s+,/'
            ), ',', $css);

            // remove unnecesery line breaks
            $css = str_replace(array(
                ";\n",
                '; '
            ), ';', $css);
            $css = str_replace(array(
                "}\n",
                "\n}",
                ';}'
            ), '}', $css);
            $css = str_replace(array(
                "{\n",
                "\n{",
                '{;'
            ), '{', $css);

            // optimize css
            $css = str_replace(array(
                ' 0em',
                ' 0px',
                ' 0pt',
                ' 0pc'
            ), ' 0', $css);
            $css = str_replace(array(
                ':0em',
                ':0px',
                ':0pt',
                ':0pc'
            ), ':0', $css);
            $css = str_replace(' 0 0 0 0;', ' 0;', $css);
            $css = str_replace(':0 0 0 0;', ':0;', $css);

            // these should use regex to work on all colors
            $css = str_replace(array(
                '#ffffff',
                '#FFFFFF'
            ), '#fff', $css);
            $css = str_replace('#000000', '#000', $css);
        }
        return $css;
    }

    public static function importMap(){
        $_siteDir = erLhcoreClassSystem::instance()->SiteDir;
        $_staticVersion = (int)erConfigClassLhConfig::getInstance()->getSetting('site', 'static_version', false);
        $_imports = [];

        // Svelte build files
        $_svelteBuildDir = $_siteDir . 'design/defaulttheme/js/svelte/public/build/';
        $_svelteBuildUrl = self::design('js/svelte/public/build');

        foreach (glob($_svelteBuildDir . '*.js') as $_jsFile) {
            $_absUrl = $_svelteBuildUrl . '/' . basename($_jsFile);
            $_imports[$_absUrl] = $_absUrl . '?'. filemtime($_svelteBuildDir) . '_' . $_staticVersion;
        }

        // Admin dist files (React app chunks)
        $_distBuildDir = $_siteDir . 'design/defaulttheme/js/admin/dist/';
        $_distBuildUrl = self::design('js/admin/dist');

        foreach (glob($_distBuildDir . '*.js') as $_jsFile) {
            $_absUrl = $_distBuildUrl . '/' . basename($_jsFile);
            $_imports[$_absUrl] = $_absUrl . '?'. filemtime($_distBuildDir) . '_' . $_staticVersion;
        }

        return '<script type="importmap">' . json_encode(['imports' => $_imports], JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }

    private static $moduleTranslations = null;
}

?>