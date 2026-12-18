<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

if (!class_exists('erLhAbstractModelSurvey', false)) {
    class erLhAbstractModelSurvey
    {
        public static $items = [];
        public $id = 0;
        public $alias = '';

        public static function make($id, $alias)
        {
            $survey = new self();
            $survey->id = $id;
            $survey->alias = $alias;
            return $survey;
        }

        public static function fetch($id)
        {
            return isset(self::$items[(int)$id]) ? self::$items[(int)$id] : false;
        }

        public static function findOne($params = [])
        {
            foreach (self::$items as $item) {
                if (isset($params['filter']['alias']) && $item->alias === $params['filter']['alias']) {
                    return $item;
                }
            }
            return false;
        }
    }
}

if (!class_exists('erLhAbstractModelWidgetTheme', false)) {
    class erLhAbstractModelWidgetTheme
    {
        public static $items = [];
        public $id = 0;
        public $widget_survey = 0;

        public static function fetch($id)
        {
            if (!isset(self::$items[(int)$id])) {
                return false;
            }
            $theme = new self();
            $theme->id = self::$items[(int)$id]->id;
            $theme->widget_survey = self::$items[(int)$id]->widget_survey;
            return $theme;
        }
    }
}

if (!class_exists('erLhcoreClassModelDepartament', false)) {
    class erLhcoreClassModelDepartament
    {
        public $bot_configuration_array = [];
    }
}
