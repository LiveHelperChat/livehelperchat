<?php

$Module = array("name" => "Live helper Chat Public REST API service");

$ViewList = array();

$ViewList['onlineimage'] = array(
    'params' => array(),
    'uparams' => array('user_id','department'),
    'multiple_arguments' => array('department')
);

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
