<?php

class erLhcoreClassTranslateDeepL {
    private static $translator;

    private static function getTranslator($apiKey){
        if (self::$translator == null){
            try {
                self::$translator = new DeepL\DeepLClient(
                    $apiKey,
                    []
                );
            } catch (DeepL\DeepLException $e) {
                throw new RuntimeException('Failed to initialize deepl translator class', 0, $e);
            }
        }
        return self::$translator;
    }

    public static function detectLanguage($apiKey, $text){
        if (empty($text)){
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Missing text to translate'));
        }
        if (empty($apiKey)){
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Missing DeepL API key'));
        }
        try{
            $languageCode = self::getTranslator($apiKey)->translateText($text, null, 'en-US')->detectedSourceLang;
            if (empty($languageCode)) {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Could not detect language'));
            }
            return $languageCode;
        } catch (Exception $e){
            erLhcoreClassLog::write(
                'DeepL detectLanguage failed: ' . $e->getMessage(),
                ezcLog::SUCCESS_AUDIT,
                array(
                    'source' => 'lhc',
                    'category' => 'translation',
                    'line' => __LINE__,
                    'file' => __FILE__,
                    'object_id' => 0
                )
            );
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Could not detect language'));
        }
    }

    public static $validMapping = [
        'en-us' => 'en-US',
        'en' => 'en-US',
        'en-gb' => 'en-GB',
        'pt' => 'pt-PT'
    ];

    public static function translate($apiKey, $text, $fromLanguage, $toLanguage, $formality = 'default', $modelType = 'default') {
        if (empty($text)){
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Missing text to translate'));
        }

        if ($fromLanguage == $toLanguage) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','From and To langauges should be different'));
        }

        try {
            // If formality is passed in the language code, use it but otherwise use the configured formality
            $splitLanguage = explode('_', $toLanguage, 2);
            $toLanguage = $splitLanguage[0];
            if (isset($splitLanguage[1])) {
                $formality = $splitLanguage[1] === 'less' ? 'prefer_less' : 'prefer_more';
            }
            if (!in_array($formality, ['default', 'prefer_more', 'prefer_less'])) {
                $formality = 'default';
            }

            $fromLanguage = explode('-',$fromLanguage)[0];

            if (isset(self::$validMapping[$toLanguage])) {
                $toLanguage = self::$validMapping[$toLanguage];
            }

            $options = ['formality' => $formality];
            if ($modelType !== 'default') {
                $options['model_type'] = $modelType;
            }

            $dataTranslated = self::getTranslator($apiKey)->translateText($text, $fromLanguage, $toLanguage, $options);

            //if ($dataTranslated->detectedSourceLang != $fromLanguage) {
            //    throw new RuntimeException("Detected langauge " . $dataTranslated->detectedSourceLang . " and provided from langauges [" . $fromLanguage . "] should be different");
            //}

            return $dataTranslated->text;

        } catch (Exception $e) {
            throw new RuntimeException("Failed translate from {$fromLanguage} to {$toLanguage}. ".ucfirst($e->getMessage()), 0, $e);
        }
    }
}
?>
