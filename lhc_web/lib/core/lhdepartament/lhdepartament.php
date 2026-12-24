<?php

class erLhcoreClassDepartament{

   public static function getSession()
   {
        if ( !isset( self::$persistentSession ) )
        {
            self::$persistentSession = new ezcPersistentSession(
                ezcDbInstance::get(),
                new ezcPersistentCodeManager( './pos/lhdepartament' )
            );
        }
        return self::$persistentSession;
   }

   public static function resetSession()
   {
       self::$persistentSession = null;
   }

   private static $persistentSession;

}


?>
