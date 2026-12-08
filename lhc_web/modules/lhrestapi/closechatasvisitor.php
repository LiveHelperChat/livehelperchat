<?php
erLhcoreClassLog::write(
    json_encode(array(
        'ip' => erLhcoreClassIPDetect::getIP(),
        'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
        'referer' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'request_uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
        'method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
        'endpoint' => 'restapi/closechatasvisitor',
        'replacement' => 'restapipublic/closechatasvisitor',
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
    ezcLog::SUCCESS_AUDIT,
    array(
        'source' => 'lhc',
        'category' => 'depreciations',
        'line' => __LINE__,
        'file' => 'modules/lhrestapi/closechatasvisitor.php',
        'object_id' => 0,
        'user_id' => 0
    )
);

include 'modules/lhrestapipublic/closechatasvisitor.php';
?>
