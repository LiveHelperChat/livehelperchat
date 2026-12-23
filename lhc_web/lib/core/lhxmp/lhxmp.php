<?php

/**
 * XMPP support was removed. Class is kept only because extensions use getBaseHost()
 */
class erLhcoreClassXMP {

	public static function getBaseHost() {
		if ( (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || ((!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] == 'on'))){
			return 'https://';
		}
		
		return 'http://';		
	}
}

?>
