<?php

// Dedicated REST API endpoint for group chats sync. Used by the mobile app.
// Request must pass REST API authentication (validateRequest).
$groupChatSyncRestAPI = true;

include 'modules/lhgroupchat/sync.php';
?>
