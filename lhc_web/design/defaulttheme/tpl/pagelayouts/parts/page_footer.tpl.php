<script>if (typeof confLH !== 'undefined') {confLH.page_render_time = <?php echo round((microtime(true) - (isset($_SERVER['REQUEST_TIME_FLOAT']) ? $_SERVER['REQUEST_TIME_FLOAT'] : erLhcoreClassLazyDatabaseConfiguration::$connectionStartTime)) * 1000, 2)?>;}</script>
<?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/page_footer_js.tpl.php'));?>
<?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/page_footer_js_extension_multiinclude.tpl.php'));?>
