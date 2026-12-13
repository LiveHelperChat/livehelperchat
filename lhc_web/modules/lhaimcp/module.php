<?php

$Module = array( "name" => "AI MCP Server",
				 'variable_params' => true );

$ViewList = array();

$ViewList['mcp'] = array(
    'params' => array(),
    'uparams' => array(),
);

$ViewList['key'] = array(
    'params' => array(),
    'uparams' => array(),
    'functions' => array( 'use'),
);

$ViewList['help'] = array(
    'params' => array(),
    'uparams' => array(),
    'functions' => array( 'use_ai_help'),
);

$ViewList['ask'] = array(
    'params' => array(),
    'uparams' => array(),
    'functions' => array( 'use_ai_help'),
);

$ViewList['testai'] = array(
    'params' => array(),
    'uparams' => array(),
    'functions' => array( 'use'),
);

$FunctionList['use'] = array('explain' => 'Allow operator to set API key for MCP and AI Help');
$FunctionList['use_ai_help'] = array('explain' => 'Allow operator to use built-in AI Help assistant');
$FunctionList['run_select'] = array('explain' => 'Allow operator to run read-only database SELECT queries via AI Help');

?>