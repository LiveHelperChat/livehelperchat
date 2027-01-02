<?php
#[\AllowDynamicProperties]
class erLhcoreClassModelCannedMsgReplace
{
    use erLhcoreClassDBTrait;

    public static $dbTable = 'lh_canned_msg_replace';

    public static $dbTableId = 'id';

    public static $dbSessionHandler = 'erLhcoreClassChat::getSession';

    public static $dbSortOrder = 'DESC';

    public function getState()
    {
        return array(
            'id' => $this->id,
            'identifier' => $this->identifier,
            'default' => $this->default,
            'conditions' => $this->conditions,
            'configuration' => $this->configuration,
            'active_from' => $this->active_from,
            'active_to' => $this->active_to,
            'repetitiveness' => $this->repetitiveness,
            'days_activity' => $this->days_activity,
            'time_zone' => $this->time_zone,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'muser_id' => $this->muser_id,
        );
    }

    public function __get($var)
    {
        switch ($var) {

            case 'days_activity_array':
            case 'conditions_array':
            case 'configuration_array':
                $varSystem = str_replace('_array','', $var);
                $jsonData = json_decode($this->{$varSystem},true);
                if ($jsonData !== null) {
                    $this->$var = $jsonData;
                } else {
                    $this->$var = $this->$varSystem;
                }

                if (!is_array($this->$var)) {
                    $this->$var = array();
                }

                return $this->$var;

            case 'is_active':
                $this->is_active = false;

                if ($this->repetitiveness == 0) {
                    $this->is_active = true;
                } elseif ($this->repetitiveness == 1) {

                    $dayShort = array(
                        1 => 'mod',
                        2 => 'tud',
                        3 => 'wed',
                        4 => 'thd',
                        5 => 'frd',
                        6 => 'sad',
                        7 => 'sud'
                    );

                    $daysActivity = $this->days_activity_array;

                    $dateTime = new DateTime('now',($this->time_zone != '' ? new DateTimeZone($this->time_zone) : null));

                    if (
                        isset($daysActivity[$dayShort[$dateTime->format('N')]]['start']) &&
                        isset($daysActivity[$dayShort[$dateTime->format('N')]]['end']) &&
                        (int)$daysActivity[$dayShort[$dateTime->format('N')]]['start'] <= (int)$dateTime->format('Hi') &&
                        (int)$daysActivity[$dayShort[$dateTime->format('N')]]['end'] >= (int)$dateTime->format('Hi')
                    ) {
                        $this->is_active = true;
                    }

                } elseif ($this->repetitiveness == 2) {
                    $this->is_active = $this->active_from <= time() && $this->active_to >= time();
                } elseif ($this->repetitiveness == 3) {
                    $dateTime = new DateTime('now',($this->time_zone != '' ? new DateTimeZone($this->time_zone) : null));

                    $dateTime->setTimestamp((int)$this->active_from);
                    $fromCompare = $dateTime->format('mdHi');

                    $dateTime->setTimestamp((int)$this->active_to);
                    $toCompare = $dateTime->format('mdHi');

                    $dateTime->setTimestamp(time());
                    $currentCompare = $dateTime->format('mdHi');

                    $this->is_active = (int)$fromCompare <= (int)$currentCompare && (int)$toCompare >= (int)$currentCompare;
                }

                return $this->is_active;

            case 'active_from_edit':
                $activeFromTS = $this->active_from > 0 ? $this->active_from : time();
                $dateTime = new DateTime('now',($this->time_zone != '' ? new DateTimeZone($this->time_zone) : null));
                $dateTime->setTimestamp((int)$activeFromTS);
                $this->active_from_edit = $dateTime->format('Y-m-d\TH:i');
                return $this->active_from_edit;

            case 'active_to_edit':
                $activeFromTS = $this->active_to > 0 ? $this->active_to : time();
                $dateTime = new DateTime('now',($this->time_zone != '' ? new DateTimeZone($this->time_zone) : null));
                $dateTime->setTimestamp((int)$activeFromTS);
                $this->active_to_edit = $dateTime->format('Y-m-d\TH:i');
                return $this->active_to_edit;

            default:
                break;
        }
    }

    public function getValueReplace($params)
    {
        $value = $this->default;
        $conditionArray = $this->conditions_array;

        uasort($conditionArray, function ($a, $b) {
            return (isset($a['priority']) && isset($b['priority']) && $a['priority'] < $b['priority']) ? 1 : 0;
        });

        if (!isset($params['user'])) {
            $params['user'] = new stdClass();
        }

        foreach ($conditionArray as $condition) {
            // Check if department matches
            if (
                (isset($condition['dep_id']) && $condition['dep_id'] > 0 && $condition['dep_id'] != $params['chat']->dep_id && (!isset($condition['dep_ids']) || empty($condition['dep_ids']))) ||
                (isset($condition['dep_ids']) && !empty($condition['dep_ids']) && !in_array((string)$params['chat']->dep_id,$condition['dep_ids']))
            ) {
                 continue;
            }

            // We do final check here
            $isValid = true;

            if (isset($condition['conditions'])) {
                $groupedConditions = [];
                $conditionItems = $condition['conditions'];

                foreach ($condition['conditions'] as $indexCondition => $conditionItem) {
                    $subItems[] = $indexCondition;
                    if (isset($conditionItem['logic']) && $conditionItem['logic'] == 'or') {
                        $nextConditionChild = true;
                    } else {
                        $nextConditionChild = false;
                    }
                    if ($nextConditionChild === false) {
                        $groupedConditions[] = $subItems;
                        $subItems = array();
                    }
                }

                if (!empty($subItems)) {
                    $groupedConditions[] = $subItems;
                }

                foreach ($groupedConditions as $groupedConditionItems) {
                    $isValidSubItem = false;
                    foreach ($groupedConditionItems as $groupedConditionItem) {
                        if (!isset($conditionItems[$groupedConditionItem])) {
                            continue;
                        }
                        
                        $conditionsCurrent = $conditionItems[$groupedConditionItem];

                        $conditionItemValid = false;

                        // Condition row might be incomplete (no comparator/value selected), skip evaluation safely
                        $conditionAttr = isset($conditionsCurrent['field']) ? $conditionsCurrent['field'] : '';
                        $comparator = isset($conditionsCurrent['comparator']) ? $conditionsCurrent['comparator'] : '';
                        if (strpos($conditionAttr, '{args.') !== false) {
                            $matchesValues = array();
                            preg_match_all('~\{args\.((?:[^\{\}\}]++|(?R))*)\}~', $conditionAttr, $matchesValues);
                            if (!empty($matchesValues[0])) {
                                foreach ($matchesValues[0] as $indexElement => $elementValue) {
                                    $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('user' => $params['user'], 'chat' => $params['chat']), $matchesValues[1][$indexElement], '.');
                                    $conditionAttr = str_replace($elementValue, $valueAttribute['found'] == true ? $valueAttribute['value'] : 0, $conditionAttr);
                                }
                            }
                        } else if (str_starts_with($conditionAttr,'{condition')) {
                            $conditionAttr = erLhcoreClassGenericBotWorkflow::translateMessage($conditionAttr, array('user' => $params['user'], 'chat' => $params['chat'], 'args' => ['chat' => $params['chat']]));
                        }

                        $valueAttr = isset($conditionsCurrent['value']) ? $conditionsCurrent['value'] : '';

                        if (strpos($valueAttr, '{args.') !== false) {
                            $matchesValues = array();
                            preg_match_all('~\{args\.((?:[^\{\}\}]++|(?R))*)\}~', $valueAttr, $matchesValues);
                            if (!empty($matchesValues[0])) {
                                foreach ($matchesValues[0] as $indexElement => $elementValue) {
                                    $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('user' => $params['user'], 'chat' => $params['chat']), $matchesValues[1][$indexElement], '.');
                                    $valueAttr = str_replace($elementValue, $valueAttribute['found'] == true ? $valueAttribute['value'] : 0, $valueAttr);
                                }
                            }
                        } else if (str_starts_with($valueAttr,'{condition')) {
                            $valueAttr = erLhcoreClassGenericBotWorkflow::translateMessage($valueAttr, array('user' => $params['user'], 'chat' => $params['chat'], 'args' => ['chat' => $params['chat']]));
                        }

                        $replaceArray = array(
                            '{time}' => time()
                        );

                        // Remove internal variables
                        $conditionAttr = str_replace(array_keys($replaceArray), array_values($replaceArray), $conditionAttr);
                        $valueAttr = str_replace(array_keys($replaceArray), array_values($replaceArray), $valueAttr);

                        if (!in_array($comparator,['like','notlike','contains'])) {
                            // Remove spaces
                            $conditionAttr = preg_replace('/\s+/', '', $conditionAttr);
                            $valueAttr = preg_replace('/\s+/', '', $valueAttr);

                            // Allow only mathematical operators
                            $conditionAttrMath = preg_replace("/[^\(\)\.\*\-\/\+0-9]+/", "", $conditionAttr);
                            $valueAttrMath = preg_replace("/[^\(\)\.\*\-\/\+0-9]+/", "", $valueAttr);

                            if ($conditionAttrMath != '' && $conditionAttrMath == $conditionAttr) {
                                // Evaluate if there is mathematical rules
                                try {
                                    eval('$conditionAttr = ' . $conditionAttrMath . ";");
                                } catch (ParseError $e) {
                                    // Do nothing
                                }
                            }

                            if ($valueAttrMath != '' && $valueAttrMath == $valueAttr) {
                                // Evaluate if there is mathematical rules
                                try {
                                    eval('$valueAttr = ' . $valueAttrMath . ";");
                                } catch (ParseError $e) {
                                    // Do nothing
                                }
                            }
                        }

                        if ($comparator == 'eq' && ($conditionAttr == $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'lt' && ($conditionAttr < $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'lte' && ($conditionAttr <= $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'neq' && ($conditionAttr != $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'gte' && ($conditionAttr >= $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'gt' && ($conditionAttr > $valueAttr)) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'like' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                                'pattern' => $valueAttr,
                                'msg' => $conditionAttr,
                                'words_typo' => 0,
                            ))['found'] == true) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'notlike' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                                'pattern' => $valueAttr,
                                'msg' => $conditionAttr,
                                'words_typo' => 0,
                            ))['found'] == false) {
                            $conditionItemValid = true;
                        } else if ($comparator == 'contains' && strrpos($conditionAttr,$valueAttr) !== false) {
                            $conditionItemValid = true;
                        }

                        if ($conditionItemValid == true) {
                            $isValidSubItem = true;
                        }
                    }

                    if ($isValidSubItem == false) {
                        $isValid = false;
                        break; // No point to check anything else
                    }
                }
            }

            if ($isValid === true) {
                if (isset($condition['cannedRepeatPeriod']) && $condition['cannedRepeatPeriod'] == \erLhcoreClassModelCannedMsg::REP_DAILY) {

                    $isValid = false;

                    $dayShort = array(
                        1 => 'mod',
                        2 => 'tud',
                        3 => 'wed',
                        4 => 'thd',
                        5 => 'frd',
                        6 => 'sad',
                        7 => 'sud'
                    );

                    $dateTime = new DateTime('now', (isset($condition['time_zone']) && $condition['time_zone'] != '' ? new DateTimeZone($condition['time_zone']) : null));

                    if (isset($condition[$dayShort[$dateTime->format('N')].'StartTime']) &&
                        isset($condition[$dayShort[$dateTime->format('N')] . 'EndTime'])) {

                        $dateTimeStart = new DateTime($condition[$dayShort[$dateTime->format('N')].'StartTime'], new DateTimeZone('UTC'));
                        if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                            $dateTimeStart->setTimezone(new DateTimeZone($condition['time_zone']));
                        }

                        $dateTimeEnd =  new DateTime($condition[$dayShort[$dateTime->format('N')].'EndTime'], new DateTimeZone('UTC'));
                        if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                            $dateTimeEnd->setTimezone(new DateTimeZone($condition['time_zone']));
                        }

                        $isValid = (int)$dateTimeStart->format('Hi') <= (int)$dateTime->format('Hi') && (int)$dateTimeEnd->format('Hi') >= (int)$dateTime->format('Hi');
                    }

                } elseif (isset($condition['cannedRepeatPeriod']) && $condition['cannedRepeatPeriod'] == \erLhcoreClassModelCannedMsg::REP_PERIOD) {
                    $isValid = false;

                    if (isset($condition['active_from']) &&
                        isset($condition['active_to'])) {

                        $dateTimeStart = new DateTime($condition['active_from'], new DateTimeZone('UTC'));
                        if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                            $dateTimeStart->setTimezone(new DateTimeZone($condition['time_zone']));
                        }

                        $dateTimeEnd = new DateTime($condition['active_to'],new DateTimeZone('UTC'));
                        if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                            $dateTimeEnd->setTimezone(new DateTimeZone($condition['time_zone']));
                        }

                        $isValid = $dateTimeStart->getTimestamp() <= time() && $dateTimeEnd->getTimestamp() >= time();
                    }

                } elseif (isset($condition['cannedRepeatPeriod']) && $condition['cannedRepeatPeriod'] == \erLhcoreClassModelCannedMsg::REP_PERIOD_REP) {

                    $dateTime = new DateTime('now', (isset($condition['time_zone']) && $condition['time_zone'] != '' ? new DateTimeZone($condition['time_zone']) : null));

                    $dateTimeStart = new DateTime($condition['active_from'],  new DateTimeZone('UTC'));
                    if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                        $dateTimeStart->setTimezone(new DateTimeZone($condition['time_zone']));
                    }

                    $fromCompare = $dateTimeStart->format('mdHi');

                    $dateTimeTo = new DateTime($condition['active_to'], new DateTimeZone('UTC') );
                    if (isset($condition['time_zone']) && $condition['time_zone'] != '') {
                        $dateTimeTo->setTimezone(new DateTimeZone($condition['time_zone']));
                    }

                    $toCompare = $dateTimeTo->format('mdHi');

                    $dateTime->setTimestamp(time());
                    $currentCompare = $dateTime->format('mdHi');

                    $isValid = (int)$fromCompare <= (int)$currentCompare && (int)$toCompare >= (int)$currentCompare;
                }
            }

            // Group is valid we can execute bot and trigger against specific chat
            if ($isValid === true) {
                $value = $condition['value'];
                break;
            }
        }

        if (strpos($value, '{chunk_implode__') !== false) {
            preg_match_all('/\{chunk_implode__(.+?)__(.*?)(?:__suffix__(.*?))?(?:__prefix__(.*?))?\}/', $value, $chunkMatches, PREG_SET_ORDER);
            foreach ($chunkMatches as $cm) {
                $chunkIdentifier = $cm[1];
                $chunkGlue = $cm[2];
                $chunkSuffix = isset($cm[3]) ? $cm[3] : '';
                $chunkPrefix = isset($cm[4]) ? $cm[4] : '';
                $db = ezcDbInstance::get();
                $stmt = $db->prepare(
                    "SELECT c.`content` FROM `lh_abstract_content_chunk` c " .
                    "INNER JOIN `lh_abstract_content_chunk_dep` d ON c.`id` = d.`chunk_id` " .
                    "WHERE c.`identifier` = :identifier AND d.`dep_id` = :dep_id AND c.`in_active` = 0"
                );
                $stmt->bindValue(':identifier', $chunkIdentifier, PDO::PARAM_STR);
                $stmt->bindValue(':dep_id', (int)$params['chat']->dep_id, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                $imploded = implode($chunkGlue, $rows);
                if (!empty($rows)) {
                    $imploded = $chunkPrefix . $imploded . $chunkSuffix;
                }
                $value = str_replace($cm[0], $imploded, $value);
            }
        }

        if (preg_match('/\{[a-zA-Z0-9_]/', $value)) {
            // Value is inserted in another message, so visitor values are escaped as that message needs
            $paramsEscape = array_intersect_key($params, array_flip(['as_html', 'as_js', 'as_reaction', 'keep_visitor_mask', 'brace_mask']));

            return erLhcoreClassGenericBotWorkflow::translateMessage($value, array('chat' => $params['chat'], 'args' => array_diff_key($params, $paramsEscape)) + $paramsEscape);
        } else {
            return $value;
        }

    }

    public $id = null;
    public $identifier = '';
    public $default = '';
    public $conditions = '';
    public $configuration = '';
    public $created_at = 0;
    public $updated_at = 0;
    public $muser_id = 0;

    // Activity data
    public $active_from = '';
    public $active_to = '';
    public $repetitiveness = '';
    public $days_activity = '';
    public $time_zone = '';



}

?>