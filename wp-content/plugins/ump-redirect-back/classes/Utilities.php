<?php
namespace UmpRb;

class Utilities
{
    /**
     * @var string
     */
    private static $parentMinimumVersion           = '8.9';
    /**
     * @var string
     */
    private static $parentPluginLocation           = '/plugins/indeed-membership-pro/indeed-membership-pro.php';
    /**
     * @var string
     */
    private static $addOnName                      = 'Ultimate Membership Pro Addon - Redirect Back';
    /**
     * @var string
     */
    private static $pluginParentName               = 'Ultimate Membership Pro';
    /**
     * @var string
     */
    private static $pluginParentConstantName       = 'IHC_PATH';
    /**
     * @var string
     */
    private static $langDomain                     = 'ump_rb';



    /**
     * @param none
     * @return bool
     */
    public static function canRun()
    {
        // check if ump is instaled
        if ( !defined( self::$pluginParentConstantName ) ){
            add_action( 'admin_notices', [ get_class(), 'adminNotice' ] );
            return false;
        }

        // check if ump version is not too old
        $parentCurrentVersion = self::getCurrentVersion( WP_CONTENT_DIR . self::$parentPluginLocation );
        if ( version_compare( self::$parentMinimumVersion, $parentCurrentVersion, '>' ) ){
            add_action( 'admin_notices', [ get_class(), 'adminNoticeVersion' ] );
            return false;
        }
        return true;
    }

    /**
     * @param string
     * @return string
     */
    private static function getCurrentVersion( $pluginName='' )
    {
        if ( ! function_exists('get_plugin_data') ){
            require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
        }
        $pluginData = get_plugin_data( $pluginName );
    		return isset( $pluginData['Version'] ) ? $pluginData['Version'] : 0;
    }

    /**
     * @param none
     * @return none
     */
    public static function adminNotice()
    {
        echo '<div class="error"><p><b>' . sprintf( __( '%s is inactive.</b> The %s plugin must be active for %s to work. Please install & activate %s.', self::$langDomain ), self::$addOnName, self::$pluginParentName, self::$addOnName, self::$pluginParentName )  . '</p></div>';
    }

    /**
     * @param none
     * @return none
     */
    public static function adminNoticeVersion()
    {
        echo '<div class="error"><p>' . sprintf( __( 'In order to use %s you must have %s starting with v.%s.', self::$langDomain ), self::$addOnName, self::$pluginParentName, self::$parentMinimumVersion )  . '</p></div>';
    }

}
