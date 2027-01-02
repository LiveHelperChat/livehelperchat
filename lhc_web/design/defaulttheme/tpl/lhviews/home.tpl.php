<?php
// Icons shown next to a view: type of the view => material icons
$viewScopeIcons = array(
    'mail' => array('mail'),
    'chat' => array('chat')
);
?>
<?php include(erLhcoreClassDesign::designtpl('lhviews/scope_icons_multiinclude.tpl.php')); ?>

<lhc-views id="views-home" class="d-block" default_view="<?php echo isset($default_view) ? $default_view : ''?>" scope_icons="<?php echo erLhcoreClassRenderHelper::jsonAttribute($viewScopeIcons)?>"></lhc-views>
