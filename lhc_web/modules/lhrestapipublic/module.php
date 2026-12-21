<?php

$Module = array("name" => "Live helper Chat Public REST API service");

$ViewList = array();

$ViewList['isonlinechat'] = array(
    'params' => array('chat_id')
);

$ViewList['isonline'] = array(
    'params' => array()
);

$ViewList['lang'] = array(
    'params' => array('ns')
);

$ViewList['addmsguser'] = array(
    'params' => array()
);

// Closes chat from visitor perspective
$ViewList['closechatasvisitor'] = array(
    'params' => array()
);

$FunctionList = array();

?>
