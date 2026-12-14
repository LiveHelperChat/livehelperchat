<?php include(erLhcoreClassDesign::designtpl('lhsystem/configuration_links/restapi_pre.tpl.php'));?>
<?php if ($system_configuration_rest_api_enabled == true && $currentUser->hasAccessTo('lhrestapi','use_admin')) : ?>
    <li><a href="<?php echo erLhcoreClassDesign::baseurl('restapi/index')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/configuration','Rest API');?></a></li>
    <li class="search-only-item" style="display: none;"><a href="<?php echo erLhcoreClassDesign::baseurl('abstract/list')?>/RestAPIKey"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','Rest API Keys');?></a></li>
    <li class="search-only-item" style="display: none;"><a href="<?php echo erLhcoreClassDesign::baseurl('abstract/list')?>/RestAPIKeyRemote"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','Rest API Remote Keys');?></a></li>
    <?php if ($currentUser->hasAccessTo('lhaimcp','use')) : ?>
    <li class="search-only-item" style="display: none;"><a href="<?php echo erLhcoreClassDesign::baseurl('aimcp/key')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','MCP Setup');?></a></li>
    <?php endif; ?>
    <?php if (\LiveHelperChat\Mcp\ServerFactory::isAiHelpEnabledInSettings() && $currentUser->hasAccessTo('lhaimcp','use_ai_help')) : ?>
    <li class="search-only-item" style="display: none;"><a href="<?php echo erLhcoreClassDesign::baseurl('aimcp/help')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','AI Help');?></a></li>
    <?php endif; ?>
<?php endif; ?>