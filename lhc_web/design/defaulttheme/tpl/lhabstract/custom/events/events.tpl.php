<?php
$eventVariables = array();
foreach (erLhAbstractModelProactiveChatVariables::getList() as $eventVariable) {
    $eventVariables[] = array('id' => $eventVariable->id, 'name' => $eventVariable->name);
}
?>
<lhc-invitation-events data-lhc-loading
    events="<?php echo !empty($object->events) ? htmlspecialchars(erLhcoreClassChatEvent::getEventJson($object->events), ENT_QUOTES) : '[]'?>"
    variables="<?php echo erLhcoreClassRenderHelper::jsonAttribute($eventVariables)?>"></lhc-invitation-events>
