<?php

class erLhcoreClassTranslateAWS {

    public static function detectLanguage($paramsExecution, $text)
    {
        if (empty($text)) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Missing text to translate'));
        }

        $params = [
            'version'     => 'latest',
            'region'      => $paramsExecution['aws_region']
        ];

        if ($paramsExecution['aws_access_key'] != '' && $paramsExecution['aws_secret_key']) {
            $params['credentials'] = [
                'key'    => $paramsExecution['aws_access_key'],
                'secret' => $paramsExecution['aws_secret_key']
            ];
        }

        try {
            $awsTranslate = new Aws\Translate\TranslateClient($params);

            $result = $awsTranslate->translateText([
                'SourceLanguageCode' => 'auto', // REQUIRED
                'TargetLanguageCode' => 'de', // REQUIRED
                'Text' => $text, // REQUIRED
            ]);

            $languageCode = $result->get('SourceLanguageCode');

            if (empty($languageCode)) {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Could not detect language'));
            }

            return $languageCode;
        } catch (Exception $e) {
            erLhcoreClassLog::write(
                'AWS detectLanguage failed: ' . $e->getMessage(),
                ezcLog::SUCCESS_AUDIT,
                array(
                    'source' => 'lhc',
                    'category' => 'translation',
                    'line' => __LINE__,
                    'file' => __FILE__,
                    'object_id' => 0
                )
            );
            throw $e;
        }
    }

    public static function translate($paramsExecution, $text, $from, $to)
    {
        if (empty($text)) {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/translation','Missing text to translate'));
        }

        $params = [
            'version'     => 'latest',
            'region'      => $paramsExecution['aws_region']
        ];

        if ($paramsExecution['aws_access_key'] != '' && $paramsExecution['aws_secret_key']) {
            $params['credentials'] = [
                'key'    => $paramsExecution['aws_access_key'],
                'secret' => $paramsExecution['aws_secret_key']
            ];
        }

        $awsTranslate = new Aws\Translate\TranslateClient($params);

        if (is_array($text)) {

            foreach ($text as $index => $wordItem) {

                $result = $awsTranslate->translateText([
                    'SourceLanguageCode' => $from, // REQUIRED
                    'TargetLanguageCode' => $to, // REQUIRED
                    'Text' => $wordItem['source'], // REQUIRED
                ]);

                $text[$index]['target'] = $result->get('TranslatedText');
            }

            return $text;

        } else {
            $result = $awsTranslate->translateText([
                'SourceLanguageCode' => $from, // REQUIRED
                'TargetLanguageCode' => $to, // REQUIRED
                'Text' => $text, // REQUIRED
            ]);
            return $result->get('TranslatedText');
        }
    }
}
?>
