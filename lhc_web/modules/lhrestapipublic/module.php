<?php

$Module = array("name" => "Live helper Chat Public REST API service");

$ViewList = array();

$ViewList['onlineimage'] = array(
    'params' => array(),
    'uparams' => array('user_id','department'),
    'multiple_arguments' => array('department')
);

$ViewList['isonlineuser'] = array(
    'params' => array('user_id')
);

$ViewList['isonlinechat'] = array(
    'params' => array('chat_id')
);

$ViewList['isonline'] = array(
    'params' => array()
);

$ViewList['isonlinedepartment'] = array(
    'params' => array('department_id')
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
