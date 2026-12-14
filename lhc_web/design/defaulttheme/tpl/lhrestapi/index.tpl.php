<h1><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','Rest API');?></h1>

<ul>
    <li><a href="<?php echo erLhcoreClassDesign::baseurl('abstract/list')?>/RestAPIKey"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','Rest API Keys');?></a></li>
    <li><a href="<?php echo erLhcoreClassDesign::baseurl('abstract/list')?>/RestAPIKeyRemote"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','Rest API Remote Keys');?></a></li>
    <?php $aiMcpEnabledInSettings = \LiveHelperChat\Mcp\ServerFactory::isMcpEnabledInSettings(); $aiHelpEnabledInSettings = \LiveHelperChat\Mcp\ServerFactory::isAiHelpEnabledInSettings(); ?>
    <?php if (erLhcoreClassUser::instance()->hasAccessTo('lhaimcp','use')) : ?>
    <li><a href="<?php echo erLhcoreClassDesign::baseurl('aimcp/key')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','MCP Setup');?></a><?php if (!$aiMcpEnabledInSettings && !$aiHelpEnabledInSettings) : ?> <span class="badge bg-secondary ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Disabled in settings.ini.php');?></span><?php endif; ?></li>
    <?php endif; ?>
    <?php if ($aiHelpEnabledInSettings && erLhcoreClassUser::instance()->hasAccessTo('lhaimcp','use_ai_help')) : ?>
    <li><a href="<?php echo erLhcoreClassDesign::baseurl('aimcp/help')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/index','AI Help');?></a></li>
    <?php endif; ?>
</ul>