<script type="text/javascript" src="<?php echo erLhcoreClassDesign::designJS('vendor/metisMenu/metisMenu.min.js;js/sidebar.js');?>"></script>
<?php echo erLhcoreClassDesign::importMap();?>
<script type="module" src="<?php echo erLhcoreClassDesign::designJSStatic('js/svelte/public/build/main.js');?>"></script>
<?php echo isset($Result['additional_footer_js']) ? $Result['additional_footer_js'] : ''?>